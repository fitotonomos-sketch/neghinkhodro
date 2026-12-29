<?php
declare(strict_types=1);

require_once __DIR__ . '/api/_common.php';

$creds = negin_supabase_credentials();
$siteUrl = $creds['site_url'] ?? rtrim((string)(negin_config()['site_url'] ?? 'https://neghinkhodro.com'), '/');
$templatePath = __DIR__ . '/vehicle/index.html';

if (!is_file($templatePath)) {
    http_response_code(500);
    exit('Vehicle page template is missing.');
}

$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$slug = '';
if (preg_match('~^/vehicle/([^/]+)/?$~', $path, $match)) {
    $slug = rawurldecode($match[1]);
} else {
    $slug = trim((string)($_GET['slug'] ?? ''));
}
if ($slug === '' || strlen($slug) > 200 || $slug === '.' || $slug === '..' || str_contains($slug, '/') || str_contains($slug, "\\") || str_contains($slug, "\0")) {
    http_response_code(404);
    exit('Vehicle not found.');
}

$vehicle = null;
$lookupSucceeded = false;
if ($creds !== null) {
    $cacheKey = 'vehicle-seo-' . $slug;
    $cached = negin_cache_read($cacheKey, 60, 3600);

    if ($cached !== null && $cached['fresh']) {
        $rows = json_decode($cached['body'], true);
        if (is_array($rows)) {
            $lookupSucceeded = true;
            if (isset($rows[0]) && is_array($rows[0])) $vehicle = $rows[0];
        }
    } else {
        $query = http_build_query([
            'select' => 'slug,name,model,seo_title,meta_description,description,main_image,year,mileage,fuel_type,transmission,exterior_color,trim,brand:brands(name)',
            'slug' => 'eq.' . $slug,
            'status' => 'eq.available',
            'limit' => '1',
        ]);
        $responseBody = negin_supabase_get('/rest/v1/vehicles?' . $query, 3, 6);
        if (is_string($responseBody)) {
            $rows = json_decode($responseBody, true);
            if (is_array($rows) && ($rows === [] || (isset($rows[0]) && is_array($rows[0])))) {
                $lookupSucceeded = true;
                negin_cache_write($cacheKey, $responseBody);
                if (isset($rows[0]) && is_array($rows[0])) $vehicle = $rows[0];
            }
        } elseif ($cached !== null) {
            $rows = json_decode($cached['body'], true);
            if (is_array($rows)) {
                $lookupSucceeded = true;
                if (isset($rows[0]) && is_array($rows[0])) $vehicle = $rows[0];
            }
        }
    }
}

$html = file_get_contents($templatePath);
if ($html === false) {
    http_response_code(500);
    exit('Unable to read vehicle page template.');
}

if (!$vehicle) {
    header('Content-Type: text/html; charset=utf-8');

    if (!$lookupSucceeded) {
        // Preserve the last build's page if Supabase is temporarily unreachable.
        // Unicode slugs may be written as UTF-8 or percent-encoded depending on the build filesystem.
        $fallbackTemplates = [
            __DIR__ . '/vehicle/' . $slug . '/index.html',
            __DIR__ . '/vehicle/' . rawurlencode($slug) . '/index.html',
        ];
        foreach (array_unique($fallbackTemplates) as $fallbackTemplate) {
            if (is_file($fallbackTemplate)) {
                header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
                readfile($fallbackTemplate);
                exit;
            }
        }
    }

    // A successful empty result means the slug is not public. A failed lookup is temporary.
    $html = preg_replace('~<meta name="robots" content="[^"]*"\s*/?>~i', '<meta name="robots" content="noindex,follow">', $html, 1) ?? $html;
    header('Cache-Control: no-store');
    if ($lookupSucceeded) {
        http_response_code(404);
    } else {
        http_response_code(503);
        header('Retry-After: 60');
    }
    echo $html;
    exit;
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$name = trim((string)($vehicle['name'] ?? 'خودرو'));
$model = trim((string)($vehicle['model'] ?? ''));
$fullName = trim($name . ' ' . $model);
$title = trim((string)($vehicle['seo_title'] ?? '')) ?: ($fullName . ' | نگین خودرو');
$description = trim((string)($vehicle['meta_description'] ?? ''));
if ($description === '') $description = trim((string)($vehicle['description'] ?? 'مشاهده مشخصات و جزئیات خودرو در نگین خودرو.'));
if (function_exists('mb_substr')) {
    $description = mb_substr($description, 0, 300, 'UTF-8');
} elseif (preg_match('/^.{0,300}/us', $description, $matches)) {
    $description = $matches[0];
}
$image = trim((string)($vehicle['main_image'] ?? ''));
if (str_starts_with($image, '/') && !str_starts_with($image, '//')) $image = $siteUrl . $image;
if (!filter_var($image, FILTER_VALIDATE_URL) || !str_starts_with($image, 'https://')) $image = $siteUrl . '/images/showroom-social.jpg';
$canonical = $siteUrl . '/vehicle/' . rawurlencode($slug) . '/';

$html = preg_replace('~<title>.*?</title>~is', '<title>' . $escape($title) . '</title>', $html, 1) ?? $html;
$html = preg_replace('~<meta name="description" content="[^"]*"\s*/?>~i', '<meta name="description" content="' . $escape($description) . '">', $html, 1) ?? $html;
$html = preg_replace('~<link rel="canonical" href="[^"]*"\s*/?>~i', '<link rel="canonical" href="' . $escape($canonical) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta property="og:type" content="[^"]*"\s*/?>~i', '<meta property="og:type" content="product">', $html, 1) ?? $html;
$html = preg_replace('~<meta property="og:title" content="[^"]*"\s*/?>~i', '<meta property="og:title" content="' . $escape($title) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta property="og:description" content="[^"]*"\s*/?>~i', '<meta property="og:description" content="' . $escape($description) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta property="og:url" content="[^"]*"\s*/?>~i', '<meta property="og:url" content="' . $escape($canonical) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta property="og:image" content="[^"]*"\s*/?>~i', '<meta property="og:image" content="' . $escape($image) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta name="twitter:title" content="[^"]*"\s*/?>~i', '<meta name="twitter:title" content="' . $escape($title) . '">', $html, 1) ?? $html;
$html = preg_replace('~<meta name="twitter:description" content="[^"]*"\s*/?>~i', '<meta name="twitter:description" content="' . $escape($description) . '">', $html, 1) ?? $html;

$brandData = $vehicle['brand'] ?? null;
$brandName = '';
if (is_array($brandData)) {
    if (isset($brandData['name']) && is_string($brandData['name'])) {
        $brandName = trim($brandData['name']);
    } elseif (isset($brandData[0]['name']) && is_string($brandData[0]['name'])) {
        $brandName = trim($brandData[0]['name']);
    }
}

$jsonLd = array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'Vehicle',
    'name' => $fullName,
    'url' => $canonical,
    'brand' => $brandName !== '' ? ['@type' => 'Brand', 'name' => $brandName] : null,
    'image' => $image,
    'description' => $description,
    'vehicleModelDate' => isset($vehicle['year']) && $vehicle['year'] !== '' ? (string)$vehicle['year'] : null,
    'mileageFromOdometer' => isset($vehicle['mileage']) && $vehicle['mileage'] !== '' && is_numeric($vehicle['mileage']) ? [
        '@type' => 'QuantitativeValue', 'value' => $vehicle['mileage'] + 0, 'unitCode' => 'KMT'
    ] : null,
    'fuelType' => $vehicle['fuel_type'] ?? null,
    'vehicleTransmission' => $vehicle['transmission'] ?? null,
    'color' => $vehicle['exterior_color'] ?? null,
    'vehicleConfiguration' => $vehicle['trim'] ?? null,
], static fn($value): bool => $value !== null && $value !== '');
$json = json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($json !== false) $html = preg_replace('~</head>~i', '<script id="vehicle-jsonld" type="application/ld+json">' . $json . '</script></head>', $html, 1) ?? $html;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Content-Type-Options: nosniff');
echo $html;
