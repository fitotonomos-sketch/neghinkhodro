<?php
declare(strict_types=1);

require_once __DIR__ . '/_common.php';

$cacheKey = 'public-inventory-cards-v1';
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
    'main_image',
    'featured',
    'show_on_home',
    'sort_order',
    'exterior_color',
    'image_alt',
    'created_at',
    'updated_at',
    'brand:brands(name,slug)',
    'category:categories(name,slug)',
]);

$query = http_build_query([
    'select' => $select,
    'status' => 'eq.available',
    'order' => 'sort_order.asc,created_at.desc',
]);

$body = negin_supabase_get('/rest/v1/vehicles?' . $query, 3, 6);
if ($body !== null) {
    $decoded = json_decode($body, true);
    if (is_array($decoded)) {
        $normalized = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
echo '{"error":"inventory_unavailable"}';
