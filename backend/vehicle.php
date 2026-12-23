<?php
declare(strict_types=1);

/**
 * Vehicle detail front controller.
 * Apache rewrites /vehicle/<slug>/ here; this script reads the vehicle from MySQL,
 * fills the static shell with complete server-rendered content and SEO metadata,
 * and the browser script refreshes the content from /api/public/vehicles/<slug>.
 */

require __DIR__ . '/_private/lib/bootstrap.php';
require __DIR__ . '/_private/lib/public-vehicles.php';
require __DIR__ . '/_private/lib/vehicle-render.php';

nk_security_headers();

$templatePath = __DIR__ . '/vehicle/index.html';
if (!is_file($templatePath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Vehicle page template is missing.');
}

$html = file_get_contents($templatePath);
if ($html === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Unable to read vehicle page template.');
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$slug = '';
if (preg_match('~^/vehicle/([^/]+)/?$~', $path, $match)) {
    $slug = rawurldecode($match[1]);
} else {
    $slug = trim((string) ($_GET['slug'] ?? ''));
}
if ($slug === '' || $slug === '.' || $slug === '..' || str_contains($slug, '/') || str_contains($slug, '\\') || str_contains($slug, "\0") || mb_strlen($slug, 'UTF-8') > 190) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    exit('Vehicle not found.');
}

$siteUrl = nk_site_url();
$vehicle = null;
$related = [];
$lookupSucceeded = false;

try {
    $pdo = nk_db();
    $vehicle = nk_fetch_public_vehicle_by_slug($pdo, $slug);
    $lookupSucceeded = true;
    if ($vehicle) {
        foreach (nk_fetch_public_vehicles($pdo) as $item) {
            if ($item['slug'] !== $vehicle['slug'] && $item['brand'] === $vehicle['brand']) {
                $related[] = $item;
                if (count($related) >= 3) {
                    break;
                }
            }
        }
    }
} catch (Throwable $e) {
    nk_log('Vehicle page lookup failed', ['slug' => $slug, 'error' => $e->getMessage()]);
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$setMetaName = static function (string $html, string $name, string $content): string {
    $pattern = '~<meta name="' . preg_quote($name, '~') . '" content="[^"]*"\s*/?>~i';
    return preg_replace($pattern, '<meta name="' . $name . '" content="' . htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">', $html, 1) ?? $html;
};
$setMetaProperty = static function (string $html, string $property, string $content): string {
    $pattern = '~<meta property="' . preg_quote($property, '~') . '" content="[^"]*"\s*/?>~i';
    return preg_replace($pattern, '<meta property="' . $property . '" content="' . htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">', $html, 1) ?? $html;
};

if (!$vehicle) {
    header('Content-Type: text/html; charset=utf-8');
    if (!$lookupSucceeded) {
        // Temporary database problem: keep the shell usable with a 503 status.
        $html = preg_replace('~<title>.*?</title>~is', '<title>موقتاً در دسترس نیست | نگین خودرو</title>', $html, 1) ?? $html;
        $html = preg_replace('~<link rel="canonical" href="[^"]*"\s*/?>~i', '', $html, 1) ?? $html;
        $html = $setMetaName($html, 'robots', 'noindex,follow');
        $html = preg_replace(
            '~<!--NK_VEHICLE_START-->.*?<!--NK_VEHICLE_END-->~s',
            '<section class="section"><div class="container empty-state"><span class="eyebrow">TEMPORARILY UNAVAILABLE</span><h1>بارگذاری اطلاعات خودرو ممکن نشد</h1><p>اتصال به پایگاه داده موقتاً در دسترس نیست. لطفاً چند لحظه بعد دوباره تلاش کنید.</p><a class="button" href="/vehicles/">بازگشت به فهرست خودروها</a></div></section>',
            $html,
            1
        ) ?? $html;
        $html = str_replace('data-has-initial="false"', 'data-has-initial="true"', $html);
        http_response_code(503);
        header('Retry-After: 60');
        header('Cache-Control: no-store');
        echo $html;
        exit;
    }

    $html = preg_replace('~<title>.*?</title>~is', '<title>خودرو پیدا نشد | نگین خودرو</title>', $html, 1) ?? $html;
    $html = preg_replace('~<link rel="canonical" href="[^"]*"\s*/?>~i', '', $html, 1) ?? $html;
    $html = $setMetaName($html, 'robots', 'noindex,follow');
    $html = $setMetaName($html, 'description', 'این خودرو در حال حاضر در فهرست موجودی نگین خودرو قرار ندارد.');
    $html = $setMetaProperty($html, 'og:title', 'خودرو پیدا نشد | نگین خودرو');
    $html = $setMetaProperty($html, 'og:description', 'این خودرو در حال حاضر در فهرست موجودی نگین خودرو قرار ندارد.');
    $html = $setMetaProperty($html, 'og:url', $siteUrl . '/vehicles/');
    $html = preg_replace(
        '~<!--NK_VEHICLE_START-->.*?<!--NK_VEHICLE_END-->~s',
        '<section class="section"><div class="container empty-state"><span class="eyebrow">VEHICLE NOT AVAILABLE</span><h1>این خودرو در دسترس نیست</h1><p>ممکن است خودرو فروخته شده یا از فهرست موجودی خارج شده باشد.</p><a class="button" href="/vehicles/">بازگشت به فهرست خودروها</a></div></section>',
        $html,
        1
    ) ?? $html;
    $html = str_replace('data-has-initial="false"', 'data-has-initial="true"', $html);
    http_response_code(404);
    header('Cache-Control: no-store');
    echo $html;
    exit;
}

$name = trim((string) ($vehicle['name'] ?? 'خودرو'));
$model = trim((string) ($vehicle['model'] ?? ''));
$fullName = trim($name . ' ' . $model);
$title = trim((string) ($vehicle['seo_title'] ?? '')) ?: ($fullName . ' | نگین خودرو');
if (!str_contains($title, 'نگین خودرو')) {
    $title .= ' | نگین خودرو';
}
$description = trim((string) ($vehicle['meta_description'] ?? ''));
if ($description === '') {
    $description = trim((string) ($vehicle['description'] ?? 'مشاهده مشخصات و جزئیات خودرو در نگین خودرو.'));
}
$description = mb_substr($description, 0, 300, 'UTF-8');
$image = trim((string) ($vehicle['image'] ?? ''));
if (str_starts_with($image, '/') && !str_starts_with($image, '//')) {
    $image = $siteUrl . $image;
}
if (!filter_var($image, FILTER_VALIDATE_URL) || !str_starts_with($image, 'https://')) {
    $image = $siteUrl . '/images/showroom-social.jpg';
}
$canonical = $siteUrl . '/vehicle/' . rawurlencode($slug) . '/';

$markup = nk_render_vehicle_detail($vehicle, $related);
$jsonLd = nk_render_vehicle_jsonld($vehicle, $canonical);

$html = preg_replace('~<title>.*?</title>~is', '<title>' . $escape($title) . '</title>', $html, 1) ?? $html;
$html = $setMetaName($html, 'description', $description);
$html = preg_replace('~<link rel="canonical" href="[^"]*"\s*/?>~i', '<link rel="canonical" href="' . $escape($canonical) . '">', $html, 1) ?? $html;
$html = $setMetaProperty($html, 'og:type', 'product');
$html = $setMetaProperty($html, 'og:title', $title);
$html = $setMetaProperty($html, 'og:description', $description);
$html = $setMetaProperty($html, 'og:url', $canonical);
$html = $setMetaProperty($html, 'og:image', $image);
$html = $setMetaName($html, 'twitter:title', $title);
$html = $setMetaName($html, 'twitter:description', $description);
$html = $setMetaName($html, 'robots', 'index,follow');
$html = preg_replace('~<!--NK_VEHICLE_START-->.*?<!--NK_VEHICLE_END-->~s', $markup, $html, 1) ?? $html;
$html = str_replace('data-has-initial="false"', 'data-has-initial="true" data-vehicle-slug="' . $escape($slug) . '"', $html);
$html = preg_replace('~</head>~i', '<script id="vehicle-jsonld" type="application/ld+json">' . $jsonLd . '</script></head>', $html, 1) ?? $html;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Content-Type-Options: nosniff');
echo $html;
