<?php
declare(strict_types=1);

/**
 * One-time importer: copy existing Supabase data (PostgREST) into the MySQL database.
 * The Supabase URL/key are provided per request and are never written to disk.
 *
 * Public tables (brands, categories, vehicles, settings) can be read with the public anon key.
 * inquiries require a service_role key (keep it secret; it is used only in memory).
 * When download_media is enabled, images hosted on Supabase Storage are copied into /uploads.
 */

function nk_sb_request(string $url, string $key, int $timeout = 20): string
{
    $headers = [
        'apikey: ' . $key,
        'Authorization: Bearer ' . $key,
        'Accept: application/json',
    ];
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Supabase request failed (' . $status . '): ' . ($error ?: substr((string) $body, 0, 200)));
        }
        return (string) $body;
    }
    if (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $header, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Supabase request failed (' . $status . ')');
        }
        return (string) $body;
    }
    throw new RuntimeException('Neither cURL nor allow_url_fopen is available for outbound HTTP.');
}

function nk_sb_fetch_table(string $baseUrl, string $key, string $table, int $maxRows = 50000): array
{
    $rows = [];
    for ($offset = 0; $offset < $maxRows; $offset += 1000) {
        $url = $baseUrl . '/rest/v1/' . rawurlencode($table) . '?select=' . rawurlencode('*') . '&limit=1000&offset=' . $offset;
        $json = nk_sb_request($url, $key);
        $batch = json_decode($json, true);
        if (!is_array($batch)) {
            throw new RuntimeException("Invalid JSON for table {$table}");
        }
        foreach ($batch as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        if (count($batch) < 1000) {
            break;
        }
    }
    return $rows;
}

function nk_sb_download_media(string $url, string $key): ?string
{
    if (!preg_match('~^https://~i', $url)) {
        return null;
    }
    try {
        $binary = nk_sb_request($url, $key, 25);
    } catch (Throwable $e) {
        nk_log('Media download failed', ['url' => $url, 'error' => $e->getMessage()]);
        return null;
    }
    if (strlen($binary) > (int) nk_config()['uploads']['max_bytes']) {
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->buffer($binary);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'];
    if (!isset($map[$mime])) {
        return null;
    }
    if ($mime !== 'image/x-icon' && $mime !== 'image/vnd.microsoft.icon') {
        if (@getimagesizefromstring($binary) === false) {
            return null;
        }
    }
    $relativeDir = gmdate('Y/m');
    $dir = nk_uploads_dir() . '/' . $relativeDir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }
    $name = bin2hex(random_bytes(16)) . '.' . $map[$mime];
    $absolute = $dir . '/' . $name;
    if (@file_put_contents($absolute, $binary) === false) {
        return null;
    }
    @chmod($absolute, 0644);
    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $optimized = nk_optimize_image_file($absolute, $relativeDir);
        if ($optimized !== null) {
            return $optimized['url'];
        }
    }
    return nk_upload_public_url($relativeDir . '/' . $name);
}

function nk_sb_maybe_localize_media($value, string $key, bool $download, array &$cache): string
{
    if (!is_string($value)) {
        return '';
    }
    $value = trim($value);
    if ($value === '' || str_starts_with($value, '/') || !$download) {
        return $value;
    }
    if (!preg_match('~^https://~i', $value)) {
        return '';
    }
    if (array_key_exists($value, $cache)) {
        return $cache[$value];
    }
    $local = nk_sb_download_media($value, $key);
    $cache[$value] = $local ?? $value;
    return $cache[$value];
}

function nk_iso_to_mysql(?string $iso): ?string
{
    if (!$iso) {
        return null;
    }
    $ts = strtotime($iso);
    return $ts === false ? null : gmdate('Y-m-d H:i:s', $ts);
}

function nk_import_from_supabase(PDO $pdo, array $options): array
{
    $baseUrl = rtrim(trim((string) ($options['url'] ?? '')), '/');
    $key = trim((string) ($options['key'] ?? ''));
    $download = !empty($options['download_media']);
    $includePrivate = !empty($options['include_private']);

    if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !preg_match('~^https://[^/]+$~', $baseUrl)) {
        throw new InvalidArgumentException('آدرس Supabase باید یک دامنه HTTPS معتبر بدون مسیر باشد.');
    }
    if ($key === '') {
        throw new InvalidArgumentException('کلید Supabase را وارد کنید.');
    }

    $result = ['brands' => 0, 'categories' => 0, 'vehicles' => 0, 'settings' => 0, 'inquiries' => 0, 'media' => 0, 'skipped' => 0];
    $mediaCache = [];
    $pdo->beginTransaction();

    try {
        // Brands
        $brandMap = [];
        $brands = nk_sb_fetch_table($baseUrl, $key, 'brands');
        foreach ($brands as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $slug = trim((string) ($row['slug'] ?? ''));
            if ($name === '' || $slug === '') {
                continue;
            }
            $logo = nk_sb_maybe_localize_media($row['logo_url'] ?? null, $key, $download, $mediaCache);
            if ($logo !== '' && str_starts_with($logo, '/uploads/')) {
                $result['media']++;
            }
            $existing = $pdo->prepare('SELECT id FROM brands WHERE slug = :slug LIMIT 1');
            $existing->execute([':slug' => $slug]);
            $localId = $existing->fetchColumn();
            if ($localId) {
                $pdo->prepare('UPDATE brands SET name = :name, logo_url = :logo, sort_order = :sort WHERE id = :id')->execute([
                    ':name' => $name, ':logo' => $logo !== '' ? $logo : null, ':sort' => (int) ($row['sort_order'] ?? 0), ':id' => $localId,
                ]);
                $brandMap[(string) $row['id']] = (string) $localId;
            } else {
                $newId = nk_uuid();
                $pdo->prepare('INSERT INTO brands (id, name, slug, logo_url, sort_order) VALUES (:id, :name, :slug, :logo, :sort)')->execute([
                    ':id' => $newId, ':name' => $name, ':slug' => $slug, ':logo' => $logo !== '' ? $logo : null, ':sort' => (int) ($row['sort_order'] ?? 0),
                ]);
                $brandMap[(string) $row['id']] = $newId;
            }
            $result['brands']++;
        }

        // Categories
        $categoryMap = [];
        $categories = nk_sb_fetch_table($baseUrl, $key, 'categories');
        foreach ($categories as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $slug = trim((string) ($row['slug'] ?? ''));
            if ($name === '' || $slug === '') {
                continue;
            }
            $existing = $pdo->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
            $existing->execute([':slug' => $slug]);
            $localId = $existing->fetchColumn();
            if ($localId) {
                $pdo->prepare('UPDATE categories SET name = :name, sort_order = :sort WHERE id = :id')->execute([
                    ':name' => $name, ':sort' => (int) ($row['sort_order'] ?? 0), ':id' => $localId,
                ]);
                $categoryMap[(string) $row['id']] = (string) $localId;
            } else {
                $newId = nk_uuid();
                $pdo->prepare('INSERT INTO categories (id, name, slug, sort_order) VALUES (:id, :name, :slug, :sort)')->execute([
                    ':id' => $newId, ':name' => $name, ':slug' => $slug, ':sort' => (int) ($row['sort_order'] ?? 0),
                ]);
                $categoryMap[(string) $row['id']] = $newId;
            }
            $result['categories']++;
        }

        // Vehicles
        $vehicles = nk_sb_fetch_table($baseUrl, $key, 'vehicles');
        foreach ($vehicles as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $slug = trim((string) ($row['slug'] ?? ''));
            if ($name === '' || $slug === '') {
                $result['skipped']++;
                continue;
            }
            $mainImage = nk_sb_maybe_localize_media($row['main_image'] ?? null, $key, $download, $mediaCache);
            if ($mainImage !== '' && str_starts_with($mainImage, '/uploads/')) {
                $result['media']++;
            }
            $gallery = [];
            if (is_array($row['gallery_json'] ?? null)) {
                foreach ($row['gallery_json'] as $item) {
                    $local = nk_sb_maybe_localize_media($item, $key, $download, $mediaCache);
                    if ($local !== '') {
                        if (str_starts_with($local, '/uploads/')) {
                            $result['media']++;
                        }
                        $gallery[] = $local;
                    }
                }
            }
            $specs = [];
            if (is_array($row['technical_specs'] ?? null)) {
                foreach ($row['technical_specs'] as $spec) {
                    if (is_array($spec) && isset($spec['key'], $spec['value'])) {
                        $specs[] = ['key' => (string) $spec['key'], 'value' => (string) $spec['value']];
                    }
                }
            }
            $status = (string) ($row['status'] ?? 'available');
            if (!in_array($status, ['available', 'reserved', 'sold', 'unavailable'], true)) {
                $status = 'available';
            }
            $condition = (string) ($row['condition'] ?? 'used');
            if (!in_array($condition, ['new', 'used'], true)) {
                $condition = 'used';
            }
            $brandId = isset($row['brand_id'], $brandMap[(string) $row['brand_id']]) ? $brandMap[(string) $row['brand_id']] : null;
            $categoryId = isset($row['category_id'], $categoryMap[(string) $row['category_id']]) ? $categoryMap[(string) $row['category_id']] : null;

            $data = [
                'slug' => $slug,
                'brand_id' => $brandId,
                'category_id' => $categoryId,
                'name' => $name,
                'model' => $row['model'] ?? null,
                'trim' => $row['trim'] ?? null,
                'year' => isset($row['year']) && $row['year'] !== null ? (int) $row['year'] : null,
                'price' => isset($row['price']) && $row['price'] !== null ? (int) round((float) $row['price']) : null,
                'price_visible' => !empty($row['price_visible']) ? 1 : 0,
                'engine_cc' => isset($row['engine_cc']) ? (int) $row['engine_cc'] : null,
                'power_hp' => isset($row['power_hp']) ? (int) $row['power_hp'] : null,
                'fuel_type' => $row['fuel_type'] ?? null,
                'transmission' => $row['transmission'] ?? null,
                'drivetrain' => $row['drivetrain'] ?? null,
                'mileage' => isset($row['mileage']) ? (int) $row['mileage'] : null,
                'exterior_color' => $row['exterior_color'] ?? null,
                'interior_color' => $row['interior_color'] ?? null,
                'condition' => $condition,
                'status' => $status,
                'description' => $row['description'] ?? null,
                'main_image' => $mainImage !== '' ? $mainImage : '/images/vehicle-placeholder.jpg',
                'gallery_json' => json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'technical_specs' => json_encode($specs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'featured' => !empty($row['featured']) ? 1 : 0,
                'show_on_home' => !empty($row['show_on_home']) ? 1 : 0,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'seo_title' => $row['seo_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
                'image_alt' => $row['image_alt'] ?? null,
            ];
            $existing = $pdo->prepare('SELECT id FROM vehicles WHERE slug = :slug LIMIT 1');
            $existing->execute([':slug' => $slug]);
            $localId = $existing->fetchColumn();
            if ($localId) {
                $sets = [];
                $params = [':id' => $localId];
                foreach ($data as $col => $val) {
                    $sets[] = "`{$col}` = :{$col}";
                    $params[':' . $col] = $val;
                }
                $sets[] = 'updated_at = UTC_TIMESTAMP()';
                $pdo->prepare('UPDATE vehicles SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
            } else {
                $newId = nk_uuid();
                $data['id'] = $newId;
                $cols = array_keys($data);
                $params = [];
                foreach ($data as $col => $val) {
                    $params[':' . $col] = $val;
                }
                $pdo->prepare('INSERT INTO vehicles (`' . implode('`,`', $cols) . '`) VALUES (:' . implode(',:', $cols) . ')')->execute($params);
            }
            $result['vehicles']++;
        }

        // Settings
        $settings = nk_sb_fetch_table($baseUrl, $key, 'settings');
        $allowedKeys = ['identity', 'assets', 'homepage', 'contact', 'social', 'footer', 'floating', 'content'];
        foreach ($settings as $row) {
            $settingKey = (string) ($row['key'] ?? '');
            if (!in_array($settingKey, $allowedKeys, true) || !is_array($row['value'] ?? null)) {
                continue;
            }
            $value = $row['value'];
            if ($settingKey === 'assets' && $download) {
                foreach (['logo', 'favicon', 'banner', 'og_image'] as $assetKey) {
                    if (!empty($value[$assetKey]) && is_string($value[$assetKey])) {
                        $local = nk_sb_maybe_localize_media($value[$assetKey], $key, $download, $mediaCache);
                        if ($local !== '' && str_starts_with($local, '/uploads/')) {
                            $result['media']++;
                        }
                        if ($local !== '') {
                            $value[$assetKey] = $local;
                        }
                    }
                }
            }
            if ($settingKey === 'content') {
                $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = :key');
                $stmt->execute([':key' => 'content']);
                $existingValue = nk_json_decode_value($stmt->fetchColumn() ?: '{}', []);
                $value = array_replace(is_array($existingValue) ? $existingValue : [], $value);
            }
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                continue;
            }
            $pdo->prepare(
                'INSERT INTO settings (`key`, value, updated_at) VALUES (:key, :value, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = UTC_TIMESTAMP()'
            )->execute([':key' => $settingKey, ':value' => $encoded]);
            $result['settings']++;
        }

        // Inquiries (private data - requires a key that can read the table)
        if ($includePrivate) {
            try {
                $inquiries = nk_sb_fetch_table($baseUrl, $key, 'inquiries', 10000);
                foreach ($inquiries as $row) {
                    $name = trim((string) ($row['name'] ?? ''));
                    $phone = trim((string) ($row['phone'] ?? ''));
                    $message = trim((string) ($row['message'] ?? ''));
                    if ($name === '' || $phone === '' || $message === '') {
                        continue;
                    }
                    $status = (string) ($row['status'] ?? 'pending');
                    if (!in_array($status, ['pending', 'resolved'], true)) {
                        $status = 'pending';
                    }
                    $created = nk_iso_to_mysql($row['created_at'] ?? null);
                    $pdo->prepare(
                        'INSERT IGNORE INTO inquiries (id, name, phone, vehicle_name, message, status, admin_note, created_at)
                         VALUES (:id, :name, :phone, :vehicle_name, :message, :status, :admin_note, COALESCE(:created_at, UTC_TIMESTAMP()))'
                    )->execute([
                        ':id' => nk_uuid(),
                        ':name' => mb_substr($name, 0, 100, 'UTF-8'),
                        ':phone' => preg_replace('/[^0-9]/', '', $phone) ?? '',
                        ':vehicle_name' => isset($row['vehicle_name']) ? mb_substr((string) $row['vehicle_name'], 0, 150, 'UTF-8') : null,
                        ':message' => $message,
                        ':status' => $status,
                        ':admin_note' => isset($row['admin_note']) && $row['admin_note'] !== null ? (string) $row['admin_note'] : null,
                        ':created_at' => $created,
                    ]);
                    $result['inquiries']++;
                }
            } catch (Throwable $e) {
                $result['inquiries_error'] = 'درخواست‌ها وارد نشدند (کلید باید دسترسی خواندن inquiries داشته باشد): ' . $e->getMessage();
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $result;
}
