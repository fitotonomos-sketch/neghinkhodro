<?php
declare(strict_types=1);

/**
 * Server-side HTML rendering for vehicle detail pages (used by vehicle.php
 * so crawlers and social previews receive the complete page without JavaScript).
 */

function nk_esc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function nk_format_price($price, bool $visible = true): string
{
    $amount = is_numeric($price) ? (float) $price : 0.0;
    if (!$visible || $amount <= 0) {
        return 'استعلام قیمت';
    }
    return nk_fa_number($amount);
}

function nk_render_vehicle_card(array $vehicle, bool $featured = false): string
{
    $name = trim(((string) ($vehicle['name'] ?? '')) . ' ' . ((string) ($vehicle['model'] ?? '')));
    $href = '/vehicle/' . rawurlencode((string) ($vehicle['slug'] ?? '')) . '/';
    $image = nk_safe_media_url($vehicle['image_card'] ?? $vehicle['image'] ?? null);
    $imageAlt = (string) ($vehicle['image_alt'] ?? '') !== ''
        ? (string) $vehicle['image_alt']
        : ($name . '، نمای بیرونی ' . (string) ($vehicle['color'] ?? ''));
    $mileage = (int) ($vehicle['mileage'] ?? 0);
    $shortSpecs = [
        $mileage > 0 ? nk_fa_number($mileage) . ' کیلومتر' : 'کارکرد نامشخص',
        (string) ($vehicle['transmission'] ?? '') !== '' ? (string) $vehicle['transmission'] : 'گیربکس نامشخص',
        (string) ($vehicle['fuel'] ?? '') !== '' ? (string) $vehicle['fuel'] : 'سوخت نامشخص',
    ];
    $showPrice = ($vehicle['price_visible'] ?? true) !== false && (float) ($vehicle['price'] ?? 0) > 0;
    $badge = (string) ($vehicle['badge'] ?? '');
    $status = (string) ($vehicle['status'] ?? '');
    $year = (int) ($vehicle['year'] ?? 0);

    $specsHtml = '';
    foreach ($shortSpecs as $item) {
        $specsHtml .= '<span>' . nk_esc($item) . '</span>';
    }

    return '<article class="vehicle-card' . ($featured ? ' vehicle-card-featured' : '') . '"'
        . ' data-vehicle-card'
        . ' data-name="' . nk_esc(trim(((string) ($vehicle['name'] ?? '')) . ' ' . ((string) ($vehicle['model'] ?? '')) . ' ' . ((string) ($vehicle['trim'] ?? '')))) . '"'
        . ' data-brand="' . nk_esc($vehicle['brand'] ?? '') . '"'
        . ' data-category="' . nk_esc($vehicle['category'] ?? '') . '"'
        . ' data-year="' . nk_esc($vehicle['year'] ?? '') . '"'
        . ' data-price="' . ($showPrice ? nk_esc($vehicle['price'] ?? '') : '') . '"'
        . ' data-created-at="' . nk_esc($vehicle['created_at'] ?? '') . '"'
        . ' data-status="' . nk_esc($status) . '"'
        . ' data-fuel="' . nk_esc($vehicle['fuel'] ?? '') . '"'
        . ' data-transmission="' . nk_esc($vehicle['transmission'] ?? '') . '"'
        . ' data-drivetrain="' . nk_esc($vehicle['drivetrain'] ?? '') . '"'
        . ' data-condition="' . nk_esc($vehicle['condition'] ?? '') . '"'
        . ' data-mileage="' . nk_esc($vehicle['mileage'] ?? 0) . '">'
        . '<a class="vehicle-card-image" href="' . $href . '" aria-label="مشاهده مشخصات ' . nk_esc($name) . '">'
        . '<img src="' . nk_esc($image) . '" alt="' . nk_esc($imageAlt) . '" loading="lazy" decoding="async" width="1264" height="848" />'
        . '<span class="card-image-shade" aria-hidden="true"></span>'
        . (($featured || $badge !== '') ? '<span class="card-badge">' . nk_esc($badge !== '' ? $badge : 'انتخاب ویژه نگین') . '</span>' : '')
        . ($status !== '' ? '<span class="card-status">' . nk_esc($status) . '</span>' : '')
        . '<span class="card-image-action" aria-hidden="true">مشاهده خودرو <span>←</span></span>'
        . '</a>'
        . '<div class="card-body">'
        . '<div class="card-title-row"><div class="card-title-group">'
        . '<h3><a href="' . $href . '">' . nk_esc($vehicle['name'] ?? '') . '</a></h3>'
        . (((string) ($vehicle['model'] ?? '')) !== '' ? '<span class="card-model">' . nk_esc($vehicle['model']) . '</span>' : '')
        . '</div>'
        . ($year > 0 ? '<span class="card-year">' . nk_esc(nk_fa_number($year)) . '</span>' : '')
        . '</div>'
        . (((string) ($vehicle['trim'] ?? '')) !== '' ? '<p class="card-trim">' . nk_esc($vehicle['trim']) . '</p>' : '')
        . '<div class="card-specs" aria-label="مشخصات کوتاه خودرو">' . $specsHtml . '</div>'
        . '<div class="card-footer">'
        . '<div class="card-price-wrap"><span class="card-price-label">قیمت خودرو</span>'
        . '<div class="card-price">' . nk_esc(nk_format_price($vehicle['price'] ?? null, ($vehicle['price_visible'] ?? true) !== false)) . ($showPrice ? '<small>تومان</small>' : '') . '</div>'
        . '</div>'
        . '<a class="card-arrow" href="' . $href . '" aria-label="جزئیات ' . nk_esc($name) . '">'
        . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M19 12H5m7 7-7-7 7-7" /></svg>'
        . '</a></div></div></article>';
}

function nk_display($value): string
{
    return ($value === null || trim((string) $value) === '') ? '—' : (string) $value;
}

function nk_vehicle_spec_group(string $title, string $english, array $items): string
{
    $rows = '';
    foreach ($items as [$label, $value]) {
        $text = nk_display($value);
        if ($text === '—') {
            continue;
        }
        $rows .= '<div class="spec-item"><span>' . nk_esc($label) . '</span><strong>' . nk_esc($text) . '</strong></div>';
    }
    if ($rows === '') {
        return '';
    }
    return '<section class="spec-group" aria-label="' . nk_esc($title) . '">'
        . '<header class="spec-group-heading"><h3>' . nk_esc($title) . '</h3><span>' . nk_esc($english) . '</span></header>'
        . '<div class="spec-group-grid">' . $rows . '</div></section>';
}

function nk_render_vehicle_detail(array $vehicle, array $related = []): string
{
    $name = (string) ($vehicle['name'] ?? '');
    $model = (string) ($vehicle['model'] ?? '');
    $trim = (string) ($vehicle['trim'] ?? '');
    $vehicleTitle = trim($name . ' ' . $model);
    $image = nk_safe_media_url($vehicle['image'] ?? null);
    $priceText = nk_format_price($vehicle['price'] ?? null, ($vehicle['price_visible'] ?? true) !== false);
    $priceVisible = ($vehicle['price_visible'] ?? true) !== false && (float) ($vehicle['price'] ?? 0) > 0;
    $gallery = is_array($vehicle['gallery'] ?? null) ? $vehicle['gallery'] : [];
    $galleryCards = is_array($vehicle['gallery_cards'] ?? null) ? $vehicle['gallery_cards'] : [];
    $technicalSpecs = is_array($vehicle['technical_specs'] ?? null) ? $vehicle['technical_specs'] : [];
    $year = ((int) ($vehicle['year'] ?? 0)) > 0 ? nk_fa_number((int) $vehicle['year']) : '—';
    $mileageText = (isset($vehicle['mileage']) && $vehicle['mileage'] !== null && $vehicle['mileage'] !== '')
        ? nk_fa_number($vehicle['mileage']) . ' کیلومتر'
        : null;

    $relatedMarkup = '';
    if ($related) {
        $cards = '';
        foreach ($related as $item) {
            $cards .= nk_render_vehicle_card($item);
        }
        $relatedMarkup = '<section class="section related-vehicles-section" id="related-vehicles" aria-labelledby="related-title">'
            . '<div class="container"><div class="section-heading"><div><div class="eyebrow">YOU MAY ALSO LIKE</div><h2 id="related-title">خودروهای مشابه</h2><p>گزینه‌های دیگری از همین برند برای بررسی بیشتر</p></div>'
            . '<a class="text-link" href="/vehicles/">مشاهده همه خودروها <span aria-hidden="true">←</span></a></div>'
            . '<div class="vehicle-grid">' . $cards . '</div></div></section>';
    }

    $galleryMarkup = '';
    if ($gallery) {
        $items = '';
        foreach ($gallery as $index => $item) {
            $url = nk_safe_media_url($item);
            $thumb = nk_safe_media_url($galleryCards[$index] ?? $item, '');
            $items .= '<a href="' . nk_esc($url) . '" target="_blank" rel="noopener noreferrer" aria-label="نمایش تصویر ' . ($index + 1) . ' از ' . nk_esc($vehicleTitle) . '">'
                . '<img src="' . nk_esc($thumb !== '' ? $thumb : $url) . '" alt="' . nk_esc($vehicleTitle) . '، تصویر ' . ($index + 1) . '" loading="lazy" decoding="async" width="1264" height="848" /></a>';
        }
        $galleryMarkup = '<div class="vehicle-gallery" aria-label="گالری تصاویر خودرو">' . $items . '</div>';
    }

    $additionalSpecs = '';
    if ($technicalSpecs) {
        $specItems = '';
        foreach ($technicalSpecs as $item) {
            if (!is_array($item)) {
                continue;
            }
            $specItems .= '<div class="spec-item"><span>' . nk_esc(nk_display($item['key'] ?? null)) . '</span><strong>' . nk_esc(nk_display($item['value'] ?? null)) . '</strong></div>';
        }
        $additionalSpecs = '<section class="section-tight technical-spec-section" aria-labelledby="technical-title">'
            . '<div class="section-heading"><div><div class="eyebrow">TECHNICAL DETAILS</div><h2 id="technical-title">جزئیات فنی تکمیلی</h2></div></div>'
            . '<div class="spec-groups"><section class="spec-group"><header class="spec-group-heading"><h3>اطلاعات فنی ثبت‌شده</h3><span>ADDITIONAL FEATURES</span></header>'
            . '<div class="spec-group-grid">' . $specItems . '</div></section></div></section>';
    }

    $identity = nk_vehicle_spec_group('مشخصات شناسایی', 'VEHICLE IDENTITY', [
        ['برند', $vehicle['brand'] ?? null],
        ['مدل', $model],
        ['تیپ', $trim],
        ['سال ساخت', ((int) ($vehicle['year'] ?? 0)) > 0 ? nk_fa_number((int) $vehicle['year']) : null],
        ['دسته‌بندی', $vehicle['category'] ?? null],
        ['وضعیت', $vehicle['status'] ?? null],
        ['شرایط خودرو', $vehicle['condition'] ?? null],
    ]);

    $powertrain = nk_vehicle_spec_group('پیشرانه و عملکرد', 'POWERTRAIN', [
        ['حجم موتور', $vehicle['engine'] ?? null],
        ['قدرت موتور', $vehicle['power'] ?? null],
        ['نوع سوخت', $vehicle['fuel'] ?? null],
        ['گیربکس', $vehicle['transmission'] ?? null],
        ['محور محرک', $vehicle['drivetrain'] ?? null],
    ]);

    $body = nk_vehicle_spec_group('بدنه و کابین', 'EXTERIOR & INTERIOR', [
        ['رنگ بدنه', $vehicle['color'] ?? null],
        ['رنگ کابین', $vehicle['interior_color'] ?? null],
        ['کارکرد', $mileageText],
    ]);

    $alt = (string) ($vehicle['image_alt'] ?? '') !== '' ? (string) $vehicle['image_alt'] : ($vehicleTitle . '، نمای بیرونی ' . (string) ($vehicle['color'] ?? ''));
    $status = (string) ($vehicle['status'] ?? '');
    $description = (string) ($vehicle['description'] ?? '');

    return '<section class="page-hero vehicle-page-hero" id="vehicle-overview" aria-labelledby="vehicle-title">'
        . '<div class="container">'
        . '<nav class="breadcrumbs" aria-label="مسیر صفحه"><a href="/">خانه</a><span>/</span><a href="/vehicles/">خودروها</a><span>/</span><span aria-current="page">' . nk_esc($name) . '</span></nav>'
        . '<div class="vehicle-heading-layout"><div class="page-heading"><div class="eyebrow">NEGIN KHODRO · VEHICLE COLLECTION</div>'
        . '<h1 id="vehicle-title">' . nk_esc($vehicleTitle) . '</h1>' . ($trim !== '' ? '<p>' . nk_esc($trim) . '</p>' : '') . '</div>'
        . (((int) ($vehicle['year'] ?? 0)) > 0 ? '<div class="vehicle-year-mark"><span>MODEL YEAR</span><strong>' . nk_esc($year) . '</strong></div>' : '')
        . '</div></div></section>'
        . '<section class="section vehicle-detail-section" id="vehicle-details" aria-labelledby="vehicle-title">'
        . '<div class="container detail-grid"><main class="detail-main">'
        . '<div class="detail-media-shell"><div class="detail-photo"><img src="' . nk_esc($image) . '" alt="' . nk_esc($alt) . '" width="1264" height="848" fetchpriority="high" decoding="async" />'
        . '<span class="detail-photo-caption">NEGIN KHODRO / VEHICLE SHOWCASE</span></div>' . $galleryMarkup . '</div>'
        . '<section class="section-tight vehicle-spec-section" id="vehicle-specifications" aria-labelledby="specifications-title">'
        . '<div class="section-heading"><div><div class="eyebrow">VEHICLE SPECIFICATIONS</div><h2 id="specifications-title">مشخصات خودرو</h2><p>اطلاعات شناسایی، پیشرانه، عملکرد و جزئیات بدنه خودرو</p></div></div>'
        . '<div class="spec-groups">' . $identity . $powertrain . $body . '</div></section>'
        . '<section class="content-block vehicle-description-block" id="vehicle-description" aria-labelledby="description-title">'
        . '<div class="eyebrow">ABOUT THIS VEHICLE</div><h2 id="description-title">درباره این خودرو</h2>'
        . '<p>' . nk_esc($description !== '' ? $description : 'برای دریافت توضیحات تکمیلی این خودرو با کارشناسان نگین خودرو تماس بگیرید.') . '</p>'
        . '<p>برای دریافت گزارش کارشناسی، هماهنگی بازدید یا آگاهی از جزئیات بیشتر، مشاوران نگین خودرو آماده پاسخ‌گویی هستند.</p>'
        . '</section>' . $additionalSpecs . '</main>'
        . '<aside class="detail-summary" aria-label="خلاصه و درخواست مشاوره خودرو">'
        . '<div class="summary-topline"><span class="summary-kicker">NEGIN SELECTED</span>' . ($status !== '' ? '<span class="summary-status">' . nk_esc($status) . '</span>' : '') . '</div>'
        . '<h2>' . nk_esc($vehicleTitle) . '</h2>' . ($trim !== '' ? '<p class="detail-trim">' . nk_esc($trim) . '</p>' : '')
        . '<div class="detail-price-block"><span>قیمت اعلامی</span><div class="detail-price">' . nk_esc($priceText) . ($priceVisible ? '<small>تومان</small>' : '') . '</div></div>'
        . '<div class="summary-stat"><span>کارکرد</span><strong>' . nk_esc($mileageText ?? 'اعلام نشده') . '</strong></div>'
        . '<div class="summary-stat"><span>سال ساخت</span><strong>' . nk_esc($year) . '</strong></div>'
        . '<div class="summary-stat"><span>گیربکس</span><strong>' . nk_esc(nk_display($vehicle['transmission'] ?? null)) . '</strong></div>'
        . '<div class="summary-stat"><span>سوخت</span><strong>' . nk_esc(nk_display($vehicle['fuel'] ?? null)) . '</strong></div>'
        . '<a class="button summary-primary-action" href="/#contact-inquiry">درخواست مشاوره و بازدید <span aria-hidden="true">←</span></a>'
        . '<a class="button button-outline summary-secondary-action" href="/contact/" data-setting-href="contact.whatsapp" target="_blank" rel="noopener noreferrer">گفت‌وگو در واتس‌اپ</a>'
        . '<p class="form-help">قیمت نهایی و شرایط معامله پس از هماهنگی با مشاور فروش اعلام می‌شود.</p>'
        . '<div class="summary-trust-note"><span aria-hidden="true">✦</span> همراهی تخصصی در انتخاب و خرید خودرو</div>'
        . '</aside></div></section>' . $relatedMarkup;
}

function nk_render_vehicle_jsonld(array $vehicle, string $canonicalUrl): string
{
    $vehicleTitle = trim(((string) ($vehicle['name'] ?? '')) . ' ' . ((string) ($vehicle['model'] ?? '')));
    $data = [
        '@context' => 'https://schema.org',
        '@type' => 'Vehicle',
        'name' => $vehicleTitle,
        'url' => $canonicalUrl,
        'description' => (string) ($vehicle['description'] ?? ''),
        'image' => (string) ($vehicle['image'] ?? ''),
    ];
    $brand = ((string) ($vehicle['brand'] ?? '') === 'بدون برند') ? '' : trim((string) ($vehicle['brand'] ?? ''));
    if ($brand !== '') {
        $data['brand'] = ['@type' => 'Brand', 'name' => $brand];
    }
    if ((int) ($vehicle['year'] ?? 0) > 0) {
        $data['vehicleModelDate'] = (string) $vehicle['year'];
    }
    if (isset($vehicle['mileage']) && $vehicle['mileage'] !== null && $vehicle['mileage'] !== '') {
        $data['mileageFromOdometer'] = ['@type' => 'QuantitativeValue', 'value' => (int) $vehicle['mileage'], 'unitCode' => 'KMT'];
    }
    foreach (['fuelType' => 'fuel', 'vehicleTransmission' => 'transmission', 'color' => 'color', 'vehicleConfiguration' => 'trim', 'category' => 'category'] as $jsonKey => $field) {
        $value = (string) ($vehicle[$field] ?? '');
        if ($value !== '' && $value !== '—') {
            $data[$jsonKey] = $value;
        }
    }
    return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
