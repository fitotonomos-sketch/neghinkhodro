<?php
declare(strict_types=1);

/**
 * Live XML sitemap generated from MySQL. Falls back to static routes if the database is unavailable.
 */

require __DIR__ . '/_private/lib/bootstrap.php';
require __DIR__ . '/_private/lib/public-vehicles.php';

nk_security_headers();

$siteUrl = 'https://neghinkhodro.com';
$paths = ['/', '/vehicles/', '/about/', '/guide/', '/contact/', '/privacy/', '/terms/'];

try {
    $config = nk_config();
    $siteUrl = rtrim((string) $config['site_url'], '/');
    $pdo = nk_db();
    $stmt = $pdo->query("SELECT slug FROM vehicles WHERE status = 'available' ORDER BY sort_order ASC, created_at DESC");
    foreach ($stmt->fetchAll() as $row) {
        $slug = trim((string) ($row['slug'] ?? ''));
        if ($slug === '' || str_contains($slug, '/') || str_contains($slug, '\\')) {
            continue;
        }
        $paths[] = '/vehicle/' . rawurlencode($slug) . '/';
    }
} catch (Throwable $e) {
    nk_log('Sitemap database lookup failed', ['error' => $e->getMessage()]);
}

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach (array_values(array_unique($paths)) as $path) {
    $loc = htmlspecialchars($siteUrl . $path, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    $xml .= '<url><loc>' . $loc . '</loc></url>';
}
$xml .= '</urlset>';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Content-Type-Options: nosniff');
echo $xml;
