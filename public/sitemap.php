<?php
declare(strict_types=1);

require_once __DIR__ . '/api/_common.php';

$creds = negin_supabase_credentials();
$siteUrl = $creds['site_url'] ?? rtrim((string)(negin_config()['site_url'] ?? 'https://neghinkhodro.com'), '/');

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Content-Type-Options: nosniff');

$cacheKey = 'sitemap-xml-v1';
$cached = negin_cache_read($cacheKey, 300, 7200);
if ($cached !== null && $cached['fresh']) {
    header('X-Negin-Cache: HIT');
    echo $cached['body'];
    exit;
}

$urls = [
    '/' => null,
    '/vehicles/' => null,
    '/about/' => null,
    '/guide/' => null,
    '/contact/' => null,
    '/privacy/' => null,
    '/terms/' => null,
];

$validSite = filter_var($siteUrl, FILTER_VALIDATE_URL) && str_starts_with($siteUrl, 'https://');
$fetchedOk = false;

if ($validSite && $creds !== null) {
    // Supabase REST commonly caps a response at 1,000 rows; paginate to avoid truncating large inventories.
    for ($offset = 0; $offset < 50000; $offset += 1000) {
        $query = http_build_query([
            'select' => 'slug',
            'status' => 'eq.available',
            'order' => 'slug.asc',
            'limit' => 1000,
            'offset' => $offset,
        ]);
        $responseBody = negin_supabase_get('/rest/v1/vehicles?' . $query, 3, 6);

        if (!is_string($responseBody)) {
            break;
        }

        $vehicles = json_decode($responseBody, true);
        if (!is_array($vehicles)) {
            break;
        }

        $fetchedOk = true;
        foreach ($vehicles as $vehicle) {
            if (!is_array($vehicle)) {
                continue;
            }
            $slug = trim((string)($vehicle['slug'] ?? ''));
            if ($slug === '' || str_contains($slug, '/') || str_contains($slug, "\\")) {
                continue;
            }

            $path = '/vehicle/' . rawurlencode($slug) . '/';
            $urls[$path] = true;
        }

        if (count($vehicles) < 1000) {
            break;
        }
    }
}

if (!$fetchedOk && $cached !== null) {
    header('X-Negin-Cache: STALE');
    echo $cached['body'];
    exit;
}

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($urls as $path => $_unused) {
    $loc = htmlspecialchars($siteUrl . $path, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    $xml .= '<url><loc>' . $loc . '</loc></url>';
}
$xml .= '</urlset>';

if ($fetchedOk) {
    negin_cache_write($cacheKey, $xml);
}
header('X-Negin-Cache: MISS');
echo $xml;
