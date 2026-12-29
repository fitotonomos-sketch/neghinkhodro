<?php
declare(strict_types=1);

require_once __DIR__ . '/_common.php';

$slug = trim((string)($_GET['slug'] ?? ''));
if (
    $slug === '' ||
    strlen($slug) > 200 ||
    $slug === '.' ||
    $slug === '..' ||
    str_contains($slug, '/') ||
    str_contains($slug, '\\') ||
    str_contains($slug, "\0")
) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"invalid_slug"}';
    exit;
}

$cacheKey = 'public-vehicle-' . $slug;
$ttl = 60;
$maxStale = 3600;

$cached = negin_cache_read($cacheKey, $ttl, $maxStale);
if ($cached !== null && $cached['fresh']) {
    negin_send_json_cached($cached['body'], 60, 300, 'HIT');
}

$select = implode(',', [
    'id',
    'slug',
    'brand_id',
    'category_id',
    'name',
    'model',
    'trim',
    'year',
    'price',
    'price_visible',
    'mileage',
    'fuel_type',
    'transmission',
    'drivetrain',
    'condition',
    'status',
    'description',
    'main_image',
    'gallery_json',
    'featured',
    'show_on_home',
    'sort_order',
    'engine_cc',
    'power_hp',
    'exterior_color',
    'interior_color',
    'technical_specs',
    'seo_title',
    'meta_description',
    'image_alt',
    'created_at',
    'updated_at',
    'brand:brands(name,slug)',
    'category:categories(name,slug)',
]);

$query = http_build_query([
    'select' => $select,
    'slug' => 'eq.' . $slug,
    'status' => 'eq.available',
    'limit' => '1',
]);

$body = negin_supabase_get('/rest/v1/vehicles?' . $query, 3, 6);
if ($body !== null) {
    $rows = json_decode($body, true);
    if (is_array($rows)) {
        $item = (isset($rows[0]) && is_array($rows[0])) ? $rows[0] : null;
        $normalized = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($normalized)) {
            negin_cache_write($cacheKey, $normalized);
            negin_send_json_cached($normalized, 60, 300, 'MISS');
        }
    }
}

if ($cached !== null) {
    negin_send_json_cached($cached['body'], 15, 300, 'STALE');
}

http_response_code(502);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo '{"error":"vehicle_unavailable"}';
