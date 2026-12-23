<?php
declare(strict_types=1);

/**
 * Negin Khodro REST API - single front controller (plain PHP, no framework).
 * Apache rewrites /api/* to this file.
 */

require __DIR__ . '/../_private/lib/bootstrap.php';
require __DIR__ . '/../_private/lib/auth.php';
require __DIR__ . '/../_private/lib/public-vehicles.php';
require __DIR__ . '/../_private/lib/uploads.php';
require __DIR__ . '/../_private/lib/backup.php';

nk_security_headers();

/**
 * Extract route segments below /api/.
 */
function nk_api_route(): array
{
    $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $route = '';
    $pos = strpos($path, '/api/');
    if ($pos !== false) {
        $route = substr($path, $pos + 5);
    } elseif (preg_match('~^/api/?$~', $path)) {
        $route = '';
    } else {
        $route = (string) ($_GET['route'] ?? '');
    }
    $route = trim($route, '/');
    if ($route === 'index.php') {
        $route = '';
    }
    if ($route === '') {
        return [];
    }
    return array_map('rawurldecode', explode('/', $route));
}

function nk_admin_vehicle_row(array $row): array
{
    $row['price_visible'] = (int) ($row['price_visible'] ?? 1) !== 0;
    $row['featured'] = (int) ($row['featured'] ?? 0) !== 0;
    $row['show_on_home'] = (int) ($row['show_on_home'] ?? 0) !== 0;
    $row['price'] = $row['price'] !== null ? (float) $row['price'] : null;
    $row['year'] = $row['year'] !== null ? (int) $row['year'] : null;
    $row['engine_cc'] = $row['engine_cc'] !== null ? (int) $row['engine_cc'] : null;
    $row['power_hp'] = $row['power_hp'] !== null ? (int) $row['power_hp'] : null;
    $row['mileage'] = $row['mileage'] !== null ? (int) $row['mileage'] : null;
    $row['sort_order'] = (int) ($row['sort_order'] ?? 0);
    $row['gallery_json'] = nk_json_decode_value($row['gallery_json'] ?? '[]', []);
    $row['technical_specs'] = nk_json_decode_value($row['technical_specs'] ?? '[]', []);
    $row['created_at'] = nk_iso_date($row['created_at'] ?? null);
    $row['updated_at'] = nk_iso_date($row['updated_at'] ?? null);
    return $row;
}

function nk_str(array $in, string $key, int $max, bool $required = false): ?string
{
    if (!array_key_exists($key, $in)) {
        return null;
    }
    $value = $in[$key];
    if ($value === null) {
        return '';
    }
    if (!is_string($value) && !is_numeric($value)) {
        nk_error("مقدار «{$key}» نامعتبر است.", 422);
    }
    $value = trim((string) $value);
    if (mb_strlen($value, 'UTF-8') > $max) {
        nk_error("طول مقدار «{$key}» بیش از حد مجاز است (حداکثر {$max} نویسه).", 422);
    }
    if ($required && $value === '') {
        nk_error("مقدار «{$key}» الزامی است.", 422);
    }
    return $value;
}

function nk_int_or_null(array $in, string $key, int $min, int $max): ?int
{
    if (!array_key_exists($key, $in)) {
        return null;
    }
    $value = $in[$key];
    if ($value === null || $value === '') {
        return null;
    }
    if (is_bool($value) || !is_numeric($value) || (float) $value != (int) $value) {
        nk_error("مقدار «{$key}» باید عدد صحیح باشد.", 422);
    }
    $int = (int) $value;
    if ($int < $min || $int > $max) {
        nk_error("مقدار «{$key}» خارج از محدوده مجاز است.", 422);
    }
    return $int;
}

function nk_bool(array $in, string $key, bool $default = false): bool
{
    if (!array_key_exists($key, $in)) {
        return $default;
    }
    $value = $in[$key];
    return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
}

function nk_uuid_or_null(array $in, string $key): ?string
{
    if (!array_key_exists($key, $in)) {
        return null;
    }
    $value = $in[$key];
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_string($value) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value)) {
        nk_error("شناسه «{$key}» نامعتبر است.", 422);
    }
    return strtolower($value);
}

function nk_unique_slug(PDO $pdo, string $table, string $baseSlug, ?string $ignoreId = null): string
{
    if (!in_array($table, ['vehicles', 'brands', 'categories'], true)) {
        throw new InvalidArgumentException('Invalid table');
    }
    $base = nk_normalize_slug($baseSlug);
    $candidate = $base;
    for ($i = 0; $i < 20; $i++) {
        if ($ignoreId !== null) {
            $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE slug = :slug AND id <> :id LIMIT 1");
            $stmt->execute([':slug' => $candidate, ':id' => $ignoreId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE slug = :slug LIMIT 1");
            $stmt->execute([':slug' => $candidate]);
        }
        if (!$stmt->fetch()) {
            return $candidate;
        }
        $candidate = mb_substr($base, 0, 150, 'UTF-8') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }
    return mb_substr($base, 0, 140, 'UTF-8') . '-' . bin2hex(random_bytes(4));
}

/**
 * Build a sanitized vehicle payload. With $partial=true only supplied keys are returned.
 */
function nk_vehicle_payload(PDO $pdo, array $in, bool $partial, ?string $existingId = null): array
{
    $data = [];
    $has = static fn(string $k): bool => !$partial || array_key_exists($k, $in);

    if ($has('name')) {
        $name = nk_str($in, 'name', 200, true);
        if ($name === null || $name === '') {
            nk_error('نام خودرو را وارد کنید.', 422);
        }
        $data['name'] = $name;
    } elseif (!$partial) {
        nk_error('نام خودرو را وارد کنید.', 422);
    }

    foreach ([
        'model' => 150, 'trim' => 200, 'fuel_type' => 60, 'transmission' => 60,
        'drivetrain' => 60, 'exterior_color' => 80, 'interior_color' => 80,
        'description' => 20000, 'main_image' => 500, 'seo_title' => 255,
        'meta_description' => 500, 'image_alt' => 255,
    ] as $field => $max) {
        if ($has($field)) {
            $value = nk_str($in, $field, $max);
            $data[$field] = ($value === null || $value === '') ? null : $value;
        }
    }

    if ($has('slug')) {
        $slugProvided = nk_str($in, 'slug', 190);
        if ($slugProvided !== null && $slugProvided !== '') {
            $data['slug'] = nk_unique_slug($pdo, 'vehicles', $slugProvided, $existingId);
        } elseif (!$partial) {
            $data['slug'] = nk_unique_slug($pdo, 'vehicles', (string) ($data['name'] ?? 'vehicle'), null);
        }
    } elseif (!$partial) {
        $data['slug'] = nk_unique_slug($pdo, 'vehicles', (string) ($data['name'] ?? 'vehicle'), null);
    }

    if ($has('year')) {
        $data['year'] = nk_int_or_null($in, 'year', 1900, 2200);
    }
    if ($has('price')) {
        if (!array_key_exists('price', $in) || $in['price'] === null || $in['price'] === '') {
            $data['price'] = null;
        } else {
            if (!is_numeric($in['price']) || (float) $in['price'] < 0 || (float) $in['price'] > 999999999999999) {
                nk_error('قیمت خودرو نامعتبر است.', 422);
            }
            $data['price'] = (int) round((float) $in['price']);
        }
    }
    foreach (['engine_cc' => [0, 100000], 'power_hp' => [0, 5000], 'mileage' => [0, 10000000], 'sort_order' => [-1000000, 1000000]] as $field => [$min, $max]) {
        if ($has($field)) {
            $value = nk_int_or_null($in, $field, $min, $max);
            $data[$field] = ($value === null && $field !== 'sort_order') ? null : ($value ?? 0);
        }
    }
    if ($has('price_visible')) {
        $data['price_visible'] = nk_bool($in, 'price_visible', true) ? 1 : 0;
    }
    if ($has('featured')) {
        $data['featured'] = nk_bool($in, 'featured') ? 1 : 0;
    }
    if ($has('show_on_home')) {
        $data['show_on_home'] = nk_bool($in, 'show_on_home') ? 1 : 0;
    }
    if ($has('status')) {
        $status = (string) ($in['status'] ?? 'available');
        if (!in_array($status, ['available', 'reserved', 'sold', 'unavailable'], true)) {
            nk_error('وضعیت خودرو نامعتبر است.', 422);
        }
        $data['status'] = $status;
    }
    if ($has('condition')) {
        $condition = (string) ($in['condition'] ?? 'used');
        if (!in_array($condition, ['new', 'used'], true)) {
            nk_error('شرایط خودرو نامعتبر است.', 422);
        }
        $data['condition'] = $condition;
    }
    if ($has('brand_id')) {
        $data['brand_id'] = nk_uuid_or_null($in, 'brand_id');
    }
    if ($has('category_id')) {
        $data['category_id'] = nk_uuid_or_null($in, 'category_id');
    }

    if ($has('gallery_json')) {
        $gallery = $in['gallery_json'] ?? [];
        if (!is_array($gallery)) {
            nk_error('گالری تصاویر نامعتبر است.', 422);
        }
        $clean = [];
        foreach ($gallery as $item) {
            $url = nk_safe_media_url($item, '');
            if ($url !== '') {
                $clean[] = $url;
            }
        }
        $data['gallery_json'] = json_encode(array_values(array_slice($clean, 0, 50)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if ($has('technical_specs')) {
        $specs = $in['technical_specs'] ?? [];
        if (!is_array($specs)) {
            nk_error('مشخصات فنی نامعتبر است.', 422);
        }
        $clean = [];
        foreach ($specs as $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = trim((string) ($item['key'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));
            if ($key !== '' && mb_strlen($key, 'UTF-8') <= 120 && mb_strlen($value, 'UTF-8') <= 300) {
                $clean[] = ['key' => $key, 'value' => $value];
            }
        }
        $data['technical_specs'] = json_encode(array_values(array_slice($clean, 0, 100)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    if (!$partial) {
        $data += [
            'price_visible' => 1,
            'featured' => 0,
            'show_on_home' => 0,
            'sort_order' => 0,
            'status' => 'available',
            'condition' => 'used',
            'gallery_json' => '[]',
            'technical_specs' => '[]',
        ];
    }

    return $data;
}

function nk_admin_bootstrap(PDO $pdo, array $admin): array
{
    $vehicles = array_map('nk_admin_vehicle_row', $pdo->query('SELECT * FROM vehicles ORDER BY sort_order ASC, created_at DESC')->fetchAll());

    $inquiryRows = $pdo->query('SELECT * FROM inquiries ORDER BY created_at DESC LIMIT 500')->fetchAll();
    $inquiries = array_map(static function (array $row): array {
        $row['created_at'] = nk_iso_date($row['created_at'] ?? null);
        $row['updated_at'] = nk_iso_date($row['updated_at'] ?? null);
        return $row;
    }, $inquiryRows);

    $brands = $pdo->query('SELECT * FROM brands ORDER BY sort_order ASC, name ASC')->fetchAll();
    $categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

    $settings = [];
    foreach ($pdo->query('SELECT `key`, value FROM settings')->fetchAll() as $row) {
        $settings[$row['key']] = nk_json_decode_value($row['value'], new stdClass());
    }

    return [
        'admin' => $admin + ['csrf_token' => nk_csrf_token()],
        'vehicles' => $vehicles,
        'inquiries' => $inquiries,
        'brands' => $brands,
        'categories' => $categories,
        'settings' => $settings,
        'storage' => nk_uploads_stats(),
    ];
}

// ---------------------------------------------------------------------------
// Dispatch
// ---------------------------------------------------------------------------

try {
    $segments = nk_api_route();
    $method = nk_request_method();
    $pdo = nk_db();

    // ----- Public API -----
    if (($segments[0] ?? '') === 'public') {
        $resource = $segments[1] ?? '';

        if ($resource === 'vehicles' && $method === 'GET') {
            if (isset($segments[2]) && $segments[2] !== '') {
                $vehicle = nk_fetch_public_vehicle_by_slug($pdo, $segments[2]);
                if (!$vehicle) {
                    nk_error('این خودرو در دسترس نیست.', 404);
                }
                nk_json(['vehicle' => $vehicle], 200, ['Cache-Control' => 'public, max-age=30, stale-while-revalidate=60']);
            }
            nk_json(['vehicles' => nk_fetch_public_vehicles($pdo)], 200, ['Cache-Control' => 'public, max-age=30, stale-while-revalidate=60']);
        }

        if ($resource === 'settings' && $method === 'GET') {
            nk_json(['settings' => nk_public_settings($pdo)], 200, ['Cache-Control' => 'public, max-age=30, stale-while-revalidate=60']);
        }

        if ($resource === 'csrf' && $method === 'GET') {
            nk_json(['token' => nk_csrf_token()], 200, ['Cache-Control' => 'no-store']);
        }

        if ($resource === 'inquiries' && $method === 'POST') {
            nk_require_same_origin();
            nk_require_csrf();
            $in = nk_input();

            // Honeypot: bots fill the hidden "website" field.
            if (trim((string) ($in['website'] ?? '')) !== '') {
                nk_json(['ok' => true], 201);
            }

            $name = trim((string) ($in['name'] ?? ''));
            $rawPhone = trim((string) ($in['phone'] ?? ''));
            $phone = strtr($rawPhone, [
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ]);
            $phone = preg_replace('/[^0-9]/', '', $phone) ?? '';
            $vehicleName = trim((string) ($in['vehicle_name'] ?? ''));
            $message = trim((string) ($in['message'] ?? ''));

            $nameLen = mb_strlen($name, 'UTF-8');
            $messageLen = mb_strlen($message, 'UTF-8');
            $vehicleLen = mb_strlen($vehicleName, 'UTF-8');
            if ($nameLen < 2 || $nameLen > 100) {
                nk_error('نام و نام خانوادگی باید بین ۲ تا ۱۰۰ نویسه باشد.', 422);
            }
            if (strlen($phone) < 7 || strlen($phone) > 15) {
                nk_error('شماره تماس معتبر وارد کنید (۷ تا ۱۵ رقم).', 422);
            }
            if ($vehicleLen < 1 || $vehicleLen > 150) {
                nk_error('موضوع درخواست را انتخاب کنید.', 422);
            }
            if ($messageLen < 2 || $messageLen > 2000) {
                nk_error('پیام باید بین ۲ تا ۲۰۰۰ نویسه باشد.', 422);
            }

            $ip = nk_client_ip();
            $rate = $pdo->prepare('SELECT COUNT(*) FROM inquiries WHERE ip_address = :ip AND created_at > (UTC_TIMESTAMP() - INTERVAL 10 MINUTE)');
            $rate->execute([':ip' => $ip]);
            if ((int) $rate->fetchColumn() >= 5) {
                nk_error('تعداد درخواست‌ها زیاد است. لطفاً چند دقیقه بعد دوباره تلاش کنید.', 429);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO inquiries (id, name, phone, vehicle_name, message, status, created_at)
                 VALUES (:id, :name, :phone, :vehicle_name, :message, :status, UTC_TIMESTAMP())'
            );
            $stmt->execute([
                ':id' => nk_uuid(),
                ':name' => $name,
                ':phone' => $phone,
                ':vehicle_name' => $vehicleName,
                ':message' => $message,
                ':status' => 'pending',
            ]);
            nk_json(['ok' => true, 'message' => 'درخواست شما با موفقیت ثبت شد.'], 201, ['Cache-Control' => 'no-store']);
        }

        nk_error('مسیر درخواستی پیدا نشد.', 404);
    }

    // ----- Admin auth -----
    if (($segments[0] ?? '') === 'admin') {
        $section = $segments[1] ?? '';

        if ($section === 'auth') {
            $action = $segments[2] ?? '';
            if ($action === 'login' && $method === 'POST') {
                nk_require_same_origin();
                nk_require_csrf();
                $in = nk_input();
                $admin = nk_login($pdo, (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), nk_client_ip());
                nk_json(['ok' => true, 'admin' => $admin], 200, ['Cache-Control' => 'no-store']);
            }
            if ($action === 'logout' && $method === 'POST') {
                nk_require_same_origin();
                nk_require_csrf();
                nk_destroy_session();
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            if ($action === 'session' && $method === 'GET') {
                $admin = nk_admin();
                if (!$admin) {
                    nk_json(['authenticated' => false, 'csrf_token' => nk_csrf_token()], 200, ['Cache-Control' => 'no-store']);
                }
                nk_json(['authenticated' => true, 'admin' => $admin, 'csrf_token' => nk_csrf_token()], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // Every other admin endpoint requires a valid session and CSRF token for writes.
        if ($method !== 'GET') {
            nk_require_same_origin();
            nk_require_csrf();
        }

        if ($section === 'bootstrap' && $method === 'GET') {
            $admin = nk_require_admin();
            nk_json(nk_admin_bootstrap($pdo, $admin), 200, ['Cache-Control' => 'no-store']);
        }

        if ($section === 'account' && ($segments[2] ?? '') === 'password' && $method === 'POST') {
            $admin = nk_require_admin();
            $in = nk_input();
            nk_change_password($pdo, $admin, (string) ($in['current_password'] ?? ''), (string) ($in['new_password'] ?? ''));
            nk_json(['ok' => true, 'message' => 'رمز عبور تغییر کرد.'], 200, ['Cache-Control' => 'no-store']);
        }

        if ($section === 'uploads' && $method === 'POST') {
            nk_require_admin(['super_admin', 'admin', 'editor']);
            if (!isset($_FILES['file'])) {
                nk_error('فایلی ارسال نشده است.', 422);
            }
            $result = nk_handle_upload($_FILES['file']);
            nk_json(['ok' => true, 'url' => $result['url']], 201, ['Cache-Control' => 'no-store']);
        }

        // ----- Vehicles -----
        if ($section === 'vehicles') {
            $id = $segments[2] ?? '';
            if ($id === 'bulk-delete' && $method === 'POST') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $in = nk_input();
                $ids = is_array($in['ids'] ?? null) ? $in['ids'] : [];
                $ids = array_values(array_filter(array_map(static fn($v) => is_string($v) ? strtolower($v) : '', $ids), static fn($v) => preg_match('/^[0-9a-f\-]{36}$/', $v) === 1));
                if (!$ids) {
                    nk_error('شناسه‌ای برای حذف ارسال نشد.', 422);
                }
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("DELETE FROM vehicles WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                nk_json(['ok' => true, 'deleted' => $stmt->rowCount()], 200, ['Cache-Control' => 'no-store']);
            }
            if ($method === 'POST') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $in = nk_input();
                $data = nk_vehicle_payload($pdo, $in, false);
                $id = nk_uuid();
                $data['id'] = $id;
                $columns = array_keys($data);
                $sql = 'INSERT INTO vehicles (`' . implode('`,`', $columns) . '`) VALUES (:' . implode(',:', $columns) . ')';
                $params = [];
                foreach ($data as $key => $value) {
                    $params[':' . $key] = $value;
                }
                $pdo->prepare($sql)->execute($params);
                $stmt = $pdo->prepare('SELECT * FROM vehicles WHERE id = :id');
                $stmt->execute([':id' => $id]);
                nk_json(['ok' => true, 'vehicle' => nk_admin_vehicle_row($stmt->fetch() ?: [])], 201, ['Cache-Control' => 'no-store']);
            }
            if ($id !== '' && $method === 'PATCH') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $stmt = $pdo->prepare('SELECT id FROM vehicles WHERE id = :id');
                $stmt->execute([':id' => $id]);
                if (!$stmt->fetch()) {
                    nk_error('خودرو پیدا نشد.', 404);
                }
                $in = nk_input();
                $data = nk_vehicle_payload($pdo, $in, true, $id);
                if ($data) {
                    $sets = [];
                    $params = [':id' => $id];
                    foreach ($data as $key => $value) {
                        $sets[] = "`{$key}` = :{$key}";
                        $params[':' . $key] = $value;
                    }
                    $sets[] = 'updated_at = UTC_TIMESTAMP()';
                    $pdo->prepare('UPDATE vehicles SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
                }
                $stmt = $pdo->prepare('SELECT * FROM vehicles WHERE id = :id');
                $stmt->execute([':id' => $id]);
                nk_json(['ok' => true, 'vehicle' => nk_admin_vehicle_row($stmt->fetch() ?: [])], 200, ['Cache-Control' => 'no-store']);
            }
            if ($id !== '' && $method === 'DELETE') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $stmt = $pdo->prepare('DELETE FROM vehicles WHERE id = :id');
                $stmt->execute([':id' => $id]);
                if ($stmt->rowCount() === 0) {
                    nk_error('خودرو پیدا نشد.', 404);
                }
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Taxonomy (brands / categories) -----
        if ($section === 'brands' || $section === 'categories') {
            $table = $section;
            $id = $segments[2] ?? '';
            if ($method === 'POST') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $in = nk_input();
                $name = nk_str($in, 'name', 150, true);
                if ($name === null || $name === '') {
                    nk_error('نام را وارد کنید.', 422);
                }
                $slug = nk_unique_slug($pdo, $table, (string) ($in['slug'] ?? $name), null);
                $newId = nk_uuid();
                $sort = nk_int_or_null($in, 'sort_order', -1000000, 1000000) ?? 0;
                $pdo->prepare("INSERT INTO {$table} (id, name, slug, sort_order) VALUES (:id, :name, :slug, :sort)")->execute([
                    ':id' => $newId, ':name' => $name, ':slug' => $slug, ':sort' => $sort,
                ]);
                $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = :id");
                $stmt->execute([':id' => $newId]);
                nk_json(['ok' => true, 'item' => $stmt->fetch()], 201, ['Cache-Control' => 'no-store']);
            }
            if ($id !== '' && $method === 'DELETE') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $field = $table === 'brands' ? 'brand_id' : 'category_id';
                $check = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE {$field} = :id");
                $check->execute([':id' => $id]);
                if ((int) $check->fetchColumn() > 0) {
                    nk_error('ابتدا خودروهای وابسته را به مورد دیگری منتقل کنید.', 409);
                }
                $stmt = $pdo->prepare("DELETE FROM {$table} WHERE id = :id");
                $stmt->execute([':id' => $id]);
                if ($stmt->rowCount() === 0) {
                    nk_error('مورد پیدا نشد.', 404);
                }
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Inquiries -----
        if ($section === 'inquiries') {
            $id = $segments[2] ?? '';
            if ($id === '') {
                nk_error('مسیر درخواستی پیدا نشد.', 404);
            }
            if ($method === 'PATCH') {
                nk_require_admin(['super_admin', 'admin', 'editor']);
                $in = nk_input();
                $sets = [];
                $params = [':id' => $id];
                if (array_key_exists('status', $in)) {
                    $status = (string) $in['status'];
                    if (!in_array($status, ['pending', 'resolved'], true)) {
                        nk_error('وضعیت درخواست نامعتبر است.', 422);
                    }
                    $sets[] = 'status = :status';
                    $params[':status'] = $status;
                }
                if (array_key_exists('admin_note', $in)) {
                    $note = trim((string) ($in['admin_note'] ?? ''));
                    if (mb_strlen($note, 'UTF-8') > 2000) {
                        nk_error('یادداشت مدیر بیش از حد طولانی است.', 422);
                    }
                    $sets[] = 'admin_note = :admin_note';
                    $params[':admin_note'] = $note === '' ? null : $note;
                }
                if (!$sets) {
                    nk_error('داده‌ای برای به‌روزرسانی ارسال نشد.', 422);
                }
                $sets[] = 'updated_at = UTC_TIMESTAMP()';
                $stmt = $pdo->prepare('UPDATE inquiries SET ' . implode(', ', $sets) . ' WHERE id = :id');
                $stmt->execute($params);
                if ($stmt->rowCount() === 0) {
                    $exists = $pdo->prepare('SELECT COUNT(*) FROM inquiries WHERE id = :id');
                    $exists->execute([':id' => $id]);
                    if ((int) $exists->fetchColumn() === 0) {
                        nk_error('درخواست پیدا نشد.', 404);
                    }
                }
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            if ($method === 'DELETE') {
                nk_require_admin(['super_admin', 'admin']);
                $stmt = $pdo->prepare('DELETE FROM inquiries WHERE id = :id');
                $stmt->execute([':id' => $id]);
                if ($stmt->rowCount() === 0) {
                    nk_error('درخواست پیدا نشد.', 404);
                }
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Settings -----
        if ($section === 'settings') {
            $key = $segments[2] ?? '';
            $allowedKeys = ['identity', 'assets', 'homepage', 'contact', 'social', 'footer', 'floating', 'content'];
            if ($method === 'PUT') {
                nk_require_admin(['super_admin', 'admin']);
                if (!in_array($key, $allowedKeys, true)) {
                    nk_error('کلید تنظیمات نامعتبر است.', 422);
                }
                $in = nk_input();
                if (!array_key_exists('value', $in) || !is_array($in['value'])) {
                    nk_error('مقدار تنظیمات باید یک شیء JSON باشد.', 422);
                }
                $value = $in['value'];
                $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($encoded === false || strlen($encoded) > 300000) {
                    nk_error('حجم تنظیمات بیش از حد مجاز است.', 422);
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO settings (`key`, value, updated_at) VALUES (:key, :value, UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = UTC_TIMESTAMP()'
                );
                $stmt->execute([':key' => $key, ':value' => $encoded]);
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Backups -----
        if ($section === 'backups') {
            $admin = nk_require_admin(['super_admin', 'admin']);
            if (!isset($segments[2]) && $method === 'GET') {
                nk_json(['backups' => nk_list_backups()], 200, ['Cache-Control' => 'no-store']);
            }
            if (!isset($segments[2]) && $method === 'POST') {
                $meta = nk_create_backup($pdo);
                nk_json(['ok' => true, 'backup' => $meta], 201, ['Cache-Control' => 'no-store']);
            }
            $name = $segments[2] ?? '';
            if (($segments[3] ?? '') === 'download' && $method === 'GET') {
                $path = nk_backup_path($name);
                if (!$path) {
                    nk_error('فایل بکاپ پیدا نشد.', 404);
                }
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $name . '"');
                header('Content-Length: ' . filesize($path));
                header('Cache-Control: no-store');
                header('X-Content-Type-Options: nosniff');
                readfile($path);
                exit;
            }
            if ($name !== '' && $method === 'DELETE') {
                $path = nk_backup_path($name);
                if (!$path) {
                    nk_error('فایل بکاپ پیدا نشد.', 404);
                }
                @unlink($path);
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Admin accounts (super_admin only) -----
        if ($section === 'admins') {
            $admin = nk_require_admin(['super_admin']);
            $id = $segments[2] ?? '';

            if ($id === '' && $method === 'GET') {
                $rows = $pdo->query('SELECT id, email, name, role, is_active, last_login_at, created_at FROM admins ORDER BY id ASC')->fetchAll();
                foreach ($rows as &$row) {
                    $row['is_active'] = (int) $row['is_active'] === 1;
                    $row['last_login_at'] = nk_iso_date($row['last_login_at'] ?? null);
                    $row['created_at'] = nk_iso_date($row['created_at'] ?? null);
                }
                unset($row);
                nk_json(['admins' => $rows, 'roles' => NK_ROLES], 200, ['Cache-Control' => 'no-store']);
            }
            if ($id === '' && $method === 'POST') {
                $in = nk_input();
                $email = mb_strtolower(trim((string) ($in['email'] ?? '')), 'UTF-8');
                $password = (string) ($in['password'] ?? '');
                $name = trim((string) ($in['name'] ?? ''));
                $role = (string) ($in['role'] ?? 'admin');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    nk_error('ایمیل معتبر وارد کنید.', 422);
                }
                if (mb_strlen($password, 'UTF-8') < 8) {
                    nk_error('رمز عبور باید حداقل ۸ نویسه باشد.', 422);
                }
                if (!in_array($role, NK_ROLES, true)) {
                    nk_error('نقش نامعتبر است.', 422);
                }
                if (mb_strlen($name, 'UTF-8') > 120) {
                    nk_error('نام بیش از حد طولانی است.', 422);
                }
                $exists = $pdo->prepare('SELECT id FROM admins WHERE email = :email');
                $exists->execute([':email' => $email]);
                if ($exists->fetch()) {
                    nk_error('این ایمیل قبلاً ثبت شده است.', 409);
                }
                $pdo->prepare('INSERT INTO admins (email, password_hash, name, role) VALUES (:email, :hash, :name, :role)')->execute([
                    ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':name' => $name,
                    ':role' => $role,
                ]);
                nk_json(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201, ['Cache-Control' => 'no-store']);
            }
            if ($id !== '' && $method === 'PATCH') {
                $targetId = (int) $id;
                if ($targetId <= 0) {
                    nk_error('شناسه مدیر نامعتبر است.', 422);
                }
                $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = :id');
                $stmt->execute([':id' => $targetId]);
                $target = $stmt->fetch();
                if (!$target) {
                    nk_error('مدیر پیدا نشد.', 404);
                }
                $in = nk_input();
                $sets = [];
                $params = [':id' => $targetId];
                if (array_key_exists('name', $in)) {
                    $name = trim((string) $in['name']);
                    if (mb_strlen($name, 'UTF-8') > 120) {
                        nk_error('نام بیش از حد طولانی است.', 422);
                    }
                    $sets[] = 'name = :name';
                    $params[':name'] = $name;
                }
                if (array_key_exists('role', $in)) {
                    $role = (string) $in['role'];
                    if (!in_array($role, NK_ROLES, true)) {
                        nk_error('نقش نامعتبر است.', 422);
                    }
                    if ($targetId === (int) $admin['id'] && $role !== $admin['role']) {
                        nk_error('نمی‌توانید نقش حساب خودتان را تغییر دهید.', 422);
                    }
                    $sets[] = 'role = :role';
                    $params[':role'] = $role;
                }
                if (array_key_exists('is_active', $in)) {
                    $active = nk_bool($in, 'is_active') ? 1 : 0;
                    if ($targetId === (int) $admin['id'] && $active === 0) {
                        nk_error('نمی‌توانید حساب خودتان را غیرفعال کنید.', 422);
                    }
                    $sets[] = 'is_active = :active';
                    $params[':active'] = $active;
                }
                if (array_key_exists('password', $in) && (string) $in['password'] !== '') {
                    $password = (string) $in['password'];
                    if (mb_strlen($password, 'UTF-8') < 8) {
                        nk_error('رمز عبور باید حداقل ۸ نویسه باشد.', 422);
                    }
                    $sets[] = 'password_hash = :hash';
                    $params[':hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                if (!$sets) {
                    nk_error('داده‌ای برای به‌روزرسانی ارسال نشد.', 422);
                }
                $sets[] = 'updated_at = UTC_TIMESTAMP()';
                $pdo->prepare('UPDATE admins SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            if ($id !== '' && $method === 'DELETE') {
                $targetId = (int) $id;
                if ($targetId === (int) $admin['id']) {
                    nk_error('نمی‌توانید حساب خودتان را حذف کنید.', 422);
                }
                $count = (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'super_admin' AND is_active = 1")->fetchColumn();
                $stmt = $pdo->prepare('SELECT role, is_active FROM admins WHERE id = :id');
                $stmt->execute([':id' => $targetId]);
                $target = $stmt->fetch();
                if (!$target) {
                    nk_error('مدیر پیدا نشد.', 404);
                }
                if ($target['role'] === 'super_admin' && (int) $target['is_active'] === 1 && $count <= 1) {
                    nk_error('حداقل یک مدیر ارشد فعال باید باقی بماند.', 422);
                }
                $pdo->prepare('DELETE FROM admins WHERE id = :id')->execute([':id' => $targetId]);
                nk_json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
            }
            nk_error('مسیر درخواستی پیدا نشد.', 404);
        }

        // ----- Tools: one-time Supabase import -----
        if ($section === 'tools' && ($segments[2] ?? '') === 'supabase-import' && $method === 'POST') {
            nk_require_admin(['super_admin']);
            require_once NK_PRIVATE . '/lib/supabase-import.php';
            $in = nk_input();
            $result = nk_import_from_supabase($pdo, [
                'url' => (string) ($in['url'] ?? ''),
                'key' => (string) ($in['key'] ?? ''),
                'download_media' => !empty($in['download_media']),
                'include_private' => !empty($in['include_private']),
            ]);
            nk_json(['ok' => true, 'result' => $result], 200, ['Cache-Control' => 'no-store']);
        }

        nk_error('مسیر درخواستی پیدا نشد.', 404);
    }

    // ----- Cron: create a backup (token protected) -----
    if (($segments[0] ?? '') === 'cron' && ($segments[1] ?? '') === 'backup') {
        $token = (string) ($_GET['token'] ?? ($_SERVER['HTTP_X_CRON_TOKEN'] ?? ''));
        $expected = (string) (nk_config()['security']['cron_token'] ?? '');
        if ($expected === '' || $expected === 'CHANGE_ME' || $token === '' || !hash_equals($expected, $token)) {
            nk_error('توکن کرون نامعتبر است.', 403);
        }
        $meta = nk_create_backup($pdo);
        nk_json(['ok' => true, 'backup' => $meta], 201, ['Cache-Control' => 'no-store']);
    }

    nk_error('مسیر درخواستی پیدا نشد.', 404);
} catch (PDOException $e) {
    nk_log('Database error', ['message' => $e->getMessage(), 'route' => $segments ?? []]);
    if ((string) $e->getCode() === '23000') {
        nk_error('این مقدار تکراری است یا به داده‌ای وابسته ارجاع می‌دهد.', 409);
    }
    nk_error('خطای پایگاه داده. لطفاً بعداً دوباره تلاش کنید.', 500);
} catch (Throwable $e) {
    nk_log('Unhandled API error', ['message' => $e->getMessage(), 'route' => $segments ?? []]);
    nk_error('خطای داخلی سرور. لطفاً بعداً دوباره تلاش کنید.', 500);
}
