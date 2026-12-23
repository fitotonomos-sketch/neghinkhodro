<?php
declare(strict_types=1);

require_once __DIR__ . '/uploads.php';

/**
 * Public vehicle queries and output mapping.
 * The output shape matches the old browser-side mapVehicle() result.
 */

const NK_STATUS_LABELS = [
    'available' => 'موجود',
    'reserved' => 'رزرو شده',
    'sold' => 'فروخته شده',
    'unavailable' => 'ناموجود',
];

const NK_CONDITION_LABELS = [
    'new' => 'نو',
    'used' => 'کارکرده',
];

function nk_public_vehicle_select_sql(): string
{
    return 'SELECT v.*, b.name AS brand_name, b.slug AS brand_slug, c.name AS category_name, c.slug AS category_slug
        FROM vehicles v
        LEFT JOIN brands b ON b.id = v.brand_id
        LEFT JOIN categories c ON c.id = v.category_id';
}

function nk_map_public_vehicle(array $row): array
{
    $priceVisible = (int) ($row['price_visible'] ?? 1) !== 0;
    $price = $row['price'] !== null ? (float) $row['price'] : 0.0;

    $galleryRaw = nk_json_decode_value($row['gallery_json'] ?? '[]', []);
    $gallery = [];
    if (is_array($galleryRaw)) {
        foreach ($galleryRaw as $item) {
            $url = nk_safe_media_url($item, '');
            if ($url !== '') {
                $gallery[] = $url;
            }
        }
    }

    $specsRaw = nk_json_decode_value($row['technical_specs'] ?? '[]', []);
    $specs = [];
    if (is_array($specsRaw)) {
        foreach ($specsRaw as $spec) {
            if (is_array($spec) && isset($spec['key'], $spec['value'])) {
                $specs[] = ['key' => (string) $spec['key'], 'value' => (string) $spec['value']];
            }
        }
    }

    $year = isset($row['year']) ? (int) $row['year'] : 0;
    $mileage = isset($row['mileage']) ? (int) $row['mileage'] : 0;
    $name = (string) ($row['name'] ?? '');
    $model = (string) ($row['model'] ?? '');
    $condition = (string) ($row['condition'] ?? '');
    $status = (string) ($row['status'] ?? '');
    $image = nk_safe_media_url($row['main_image'] ?? '');
    $galleryCards = array_map(static fn(string $url): string => nk_media_variant($url, 'card'), $gallery);

    return [
        'id' => (string) ($row['id'] ?? ''),
        'slug' => (string) ($row['slug'] ?? ''),
        'brand_id' => $row['brand_id'] ?? null,
        'category_id' => $row['category_id'] ?? null,
        'name' => $name,
        'model' => $model,
        'trim' => (string) ($row['trim'] ?? ''),
        'year' => $year,
        'price' => $priceVisible ? $price : null,
        'price_visible' => $priceVisible,
        'engine_cc' => $row['engine_cc'] !== null ? (int) $row['engine_cc'] : null,
        'power_hp' => $row['power_hp'] !== null ? (int) $row['power_hp'] : null,
        'fuel_type' => (string) ($row['fuel_type'] ?? ''),
        'transmission' => (string) ($row['transmission'] ?? ''),
        'drivetrain' => (string) ($row['drivetrain'] ?? ''),
        'mileage' => $mileage,
        'exterior_color' => (string) ($row['exterior_color'] ?? ''),
        'interior_color' => (string) ($row['interior_color'] ?? ''),
        'condition' => NK_CONDITION_LABELS[$condition] ?? ($condition !== '' ? $condition : '—'),
        'status' => NK_STATUS_LABELS[$status] ?? ($status !== '' ? $status : '—'),
        'description' => (string) ($row['description'] ?? '') !== ''
            ? (string) $row['description']
            : 'برای دریافت اطلاعات بیشتر با مشاوران نگین خودرو تماس بگیرید.',
        'main_image' => (string) ($row['main_image'] ?? ''),
        'image' => $image,
        'image_card' => nk_media_variant($image, 'card'),
        'image_thumb' => nk_media_variant($image, 'thumb'),
        'image_alt' => (string) ($row['image_alt'] ?? '') !== ''
            ? (string) $row['image_alt']
            : trim($name . ' ' . $model),
        'featured' => (int) ($row['featured'] ?? 0) !== 0,
        'show_on_home' => (int) ($row['show_on_home'] ?? 0) !== 0,
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'seo_title' => (string) ($row['seo_title'] ?? ''),
        'meta_description' => (string) ($row['meta_description'] ?? ''),
        'gallery' => $gallery,
        'gallery_cards' => $galleryCards,
        'technical_specs' => $specs,
        'brand' => (string) ($row['brand_name'] ?? '') !== '' ? (string) $row['brand_name'] : 'بدون برند',
        'category' => (string) ($row['category_name'] ?? '') !== '' ? (string) $row['category_name'] : 'سایر',
        'brandSlug' => (string) ($row['brand_slug'] ?? ''),
        'categorySlug' => (string) ($row['category_slug'] ?? ''),
        'fuel' => (string) ($row['fuel_type'] ?? '') !== '' ? (string) $row['fuel_type'] : '—',
        'engine' => $row['engine_cc'] !== null && (int) $row['engine_cc'] > 0
            ? nk_fa_number((int) $row['engine_cc']) . ' سی‌سی'
            : '—',
        'power' => $row['power_hp'] !== null && (int) $row['power_hp'] > 0
            ? nk_fa_number((int) $row['power_hp']) . ' اسب بخار'
            : '—',
        'color' => (string) ($row['exterior_color'] ?? '') !== '' ? (string) $row['exterior_color'] : '—',
        'badge' => (int) ($row['featured'] ?? 0) !== 0 ? 'منتخب نگین' : '',
        'created_at' => nk_iso_date($row['created_at'] ?? null),
        'updated_at' => nk_iso_date($row['updated_at'] ?? null),
    ];
}

function nk_fetch_public_vehicles(PDO $pdo): array
{
    $stmt = $pdo->query(
        nk_public_vehicle_select_sql() . " WHERE v.status = 'available' ORDER BY v.sort_order ASC, v.created_at DESC"
    );
    $rows = $stmt->fetchAll();
    return array_map('nk_map_public_vehicle', $rows);
}

function nk_fetch_public_vehicle_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare(
        nk_public_vehicle_select_sql() . " WHERE v.slug = :slug AND v.status = 'available' LIMIT 1"
    );
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch();
    return $row ? nk_map_public_vehicle($row) : null;
}

function nk_public_settings(PDO $pdo): array
{
    $keys = ['identity', 'assets', 'content', 'contact', 'social', 'footer', 'homepage', 'floating'];
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT `key`, value FROM settings WHERE `key` IN ($placeholders)");
    $stmt->execute($keys);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[$row['key']] = nk_json_decode_value($row['value'], new stdClass());
    }
    if (isset($result['assets']) && is_array($result['assets'])) {
        $logo = $result['assets']['logo'] ?? '';
        if (is_string($logo) && $logo !== '') {
            $result['assets']['logo_thumb'] = nk_media_variant($logo, 'thumb');
        }
    }
    return $result;
}
