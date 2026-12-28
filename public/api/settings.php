<?php
declare(strict_types=1);

require_once __DIR__ . '/_common.php';

$cacheKey = 'public-site-settings-v1';
$ttl = 120;
$maxStale = 7200;

$cached = negin_cache_read($cacheKey, $ttl, $maxStale);
if ($cached !== null && $cached['fresh']) {
    negin_send_json_cached($cached['body'], 120, 600, 'HIT');
}

$query = http_build_query([
    'select' => 'key,value',
    'key' => 'in.(identity,assets,content,contact,social,footer,homepage,floating)',
    'order' => 'key.asc',
]);

$body = negin_supabase_get('/rest/v1/settings?' . $query, 3, 6);
if ($body !== null) {
    $decoded = json_decode($body, true);
    if (is_array($decoded)) {
        $normalized = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($normalized)) {
            negin_cache_write($cacheKey, $normalized);
            negin_send_json_cached($normalized, 120, 600, 'MISS');
        }
    }
}

if ($cached !== null) {
    negin_send_json_cached($cached['body'], 30, 600, 'STALE');
}

http_response_code(502);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo '{"error":"settings_unavailable"}';
