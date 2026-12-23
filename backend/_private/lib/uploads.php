<?php
declare(strict_types=1);

/**
 * Media uploads stored on the hosting file system under public_html/uploads.
 * Only real image files are accepted; file names are random and PHP execution is disabled there.
 */

const NK_ALLOWED_UPLOAD_MIMES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/x-icon' => 'ico',
    'image/vnd.microsoft.icon' => 'ico',
    'image/gif' => null, // rejected below
];

function nk_uploads_dir(): string
{
    $dir = (string) nk_config()['uploads']['dir'];
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return rtrim($dir, '/');
}

function nk_upload_public_url(string $relative): string
{
    return rtrim((string) nk_config()['uploads']['url_prefix'], '/') . '/' . ltrim($relative, '/');
}

/**
 * Convert an uploaded/downloaded JPEG, PNG or WebP image to optimized WebP files in the same folder:
 *   <base>.webp        main image (max width 1600)
 *   <base>-card.webp   card/gallery image (max width 800)
 *   <base>-thumb.webp  logo/thumbnail image (max width 160)
 * The original file is removed after a successful conversion.
 * Returns ['url' => '/uploads/YYYY/MM/<base>.webp', 'relative' => 'YYYY/MM/<base>.webp'] or null when
 * GD/WebP is not available or the image is too large to process safely.
 */
function nk_optimize_image_file(string $absolutePath, string $relativeDir): ?array
{
    if (!function_exists('imagescale')) {
        return null;
    }
    $info = @getimagesize($absolutePath);
    if ($info === false) {
        return null;
    }
    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    $mime = (string) ($info['mime'] ?? '');
    // Skip very large images so the conversion never exhausts shared-hosting memory.
    if ($width < 1 || $height < 1 || ($width * $height) > 16000000) {
        return null;
    }

    // Pick the best encoder this PHP build supports: WebP first, then JPEG/PNG.
    $save = null;
    $outExt = '';
    if (function_exists('imagewebp')) {
        $outExt = 'webp';
        $save = static fn($image, string $file, int $quality): bool => (bool) @imagewebp($image, $file, $quality);
    } elseif ($mime === 'image/jpeg' && function_exists('imagejpeg')) {
        $outExt = 'jpg';
        $save = static fn($image, string $file, int $quality): bool => (bool) @imagejpeg($image, $file, $quality);
    } elseif ($mime === 'image/png' && function_exists('imagepng')) {
        $outExt = 'png';
        $save = static fn($image, string $file, int $quality): bool => (bool) @imagepng($image, $file, 8);
    }
    if ($save === null) {
        return null;
    }

    switch ($mime) {
        case 'image/jpeg':
            $source = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($absolutePath) : false;
            break;
        case 'image/png':
            $source = function_exists('imagecreatefrompng') ? @imagecreatefrompng($absolutePath) : false;
            break;
        case 'image/webp':
            $source = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false;
            break;
        default:
            return null;
    }
    if (!$source) {
        return null;
    }
    if (!imageistruecolor($source)) {
        @imagepalettetotruecolor($source);
    }
    imagealphablending($source, false);
    imagesavealpha($source, true);

    $dir = dirname($absolutePath);
    $base = pathinfo($absolutePath, PATHINFO_FILENAME);
    $targets = [
        'main' => ['', 1600, 82],
        'card' => ['-card', 800, 78],
        'thumb' => ['-thumb', 160, 80],
    ];
    $made = [];
    foreach ($targets as $key => [$suffix, $maxWidth, $quality]) {
        $targetWidth = min($width, $maxWidth);
        $targetHeight = max(1, (int) round($height * $targetWidth / $width));
        if ($targetWidth === $width) {
            $resized = $source;
        } else {
            $resized = @imagescale($source, $targetWidth, $targetHeight, IMG_BICUBIC);
            if (!$resized) {
                continue;
            }
        }
        $file = $dir . '/' . $base . $suffix . '.' . $outExt;
        $ok = $save($resized, $file, $quality);
        if ($resized !== $source) {
            imagedestroy($resized);
        }
        if ($ok && is_file($file)) {
            @chmod($file, 0644);
            $made[$key] = $relativeDir . '/' . $base . $suffix . '.' . $outExt;
        }
    }
    imagedestroy($source);

    if (empty($made['main'])) {
        foreach ($made as $relative) {
            @unlink($dir . '/' . basename($relative));
        }
        return null;
    }
    // Only remove the original when the main copy has a different file name.
    if (basename($absolutePath) !== $base . '.' . $outExt) {
        @unlink($absolutePath);
    }
    return ['url' => nk_upload_public_url($made['main']), 'relative' => $made['main']];
}

/**
 * Return the URL of a generated variant (-card or -thumb) when it exists, otherwise the original URL.
 */
function nk_media_variant($url, string $variant): string
{
    $url = is_string($url) ? $url : '';
    if ($url === '') {
        return '';
    }
    $prefix = rtrim((string) nk_config()['uploads']['url_prefix'], '/') . '/';
    if (!str_starts_with($url, $prefix)) {
        return $url;
    }
    $relative = substr($url, strlen($prefix));
    if ($relative === '' || str_contains($relative, '..') || str_contains($relative, '\\')) {
        return $url;
    }
    $base = preg_replace('~\.[a-z0-9]+$~i', '', $relative);
    if (is_string($base)) {
        foreach (['webp', 'jpg', 'png'] as $ext) {
            $candidate = $base . '-' . $variant . '.' . $ext;
            if (is_file(nk_uploads_dir() . '/' . $candidate)) {
                return nk_upload_public_url($candidate);
            }
        }
    }
    return $url;
}

/**
 * Handle a single uploaded image field.
 * Returns ['url' => '/uploads/2026/12/xxxx.webp', 'relative' => '2026/12/xxxx.webp'].
 */
function nk_handle_upload(array $file): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        nk_error('فایل ارسالی نامعتبر است.', 422);
    }
    if ((int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        nk_error('فایلی انتخاب نشده است.', 422);
    }
    $maxBytes = (int) nk_config()['uploads']['max_bytes'];
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        nk_error('بارگذاری فایل ناموفق بود. محدودیت حجم یا تنظیمات سرور را بررسی کنید.', 422);
    }
    if (!is_uploaded_file((string) $file['tmp_name'])) {
        nk_error('فایل ارسالی معتبر نیست.', 422);
    }
    $size = (int) $file['size'];
    if ($size <= 0 || $size > $maxBytes) {
        nk_error('حجم تصویر بیش از حد مجاز است (حداکثر ' . (int) floor($maxBytes / 1048576) . ' مگابایت).', 422);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file((string) $file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];
    if (!isset($allowed[$mime])) {
        nk_error('فقط تصویر JPG، PNG، WebP یا آیکن مجاز است.', 422);
    }

    if ($mime !== 'image/x-icon' && $mime !== 'image/vnd.microsoft.icon') {
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false) {
            nk_error('فایل ارسالی یک تصویر معتبر نیست.', 422);
        }
    }

    $ext = $allowed[$mime];
    $relativeDir = gmdate('Y/m');
    $targetDir = nk_uploads_dir() . '/' . $relativeDir;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        nk_error('پوشه بارگذاری قابل ایجاد نیست.', 500);
    }

    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $target = $targetDir . '/' . $name;
    if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
        nk_error('ذخیره فایل روی سرور ناموفق بود.', 500);
    }
    @chmod($target, 0644);

    $relative = $relativeDir . '/' . $name;
    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $optimized = nk_optimize_image_file($target, $relativeDir);
        if ($optimized !== null) {
            return $optimized;
        }
    }
    return ['url' => nk_upload_public_url($relative), 'relative' => $relative];
}

/**
 * Return file count and total bytes of the uploads directory.
 */
function nk_uploads_stats(): array
{
    $dir = nk_uploads_dir();
    $count = 0;
    $bytes = 0;
    if (!is_dir($dir)) {
        return ['count' => 0, 'bytes' => 0];
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if ($item->isFile() && $item->getFilename() !== '.htaccess' && $item->getFilename() !== '.gitkeep') {
            $count++;
            $bytes += $item->getSize();
        }
    }
    return ['count' => $count, 'bytes' => $bytes];
}

/**
 * Delete a local uploaded file referenced by a /uploads/ URL.
 */
function nk_delete_local_upload(?string $url): void
{
    if (!is_string($url) || !str_starts_with($url, '/uploads/')) {
        return;
    }
    $relative = substr($url, strlen('/uploads/'));
    if ($relative === '' || str_contains($relative, '..') || str_contains($relative, '\\')) {
        return;
    }
    $path = nk_uploads_dir() . '/' . ltrim($relative, '/');
    $realDir = realpath(nk_uploads_dir());
    $realFile = realpath($path);
    if ($realDir && $realFile && str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR) && is_file($realFile)) {
        @unlink($realFile);
        $basePath = preg_replace('~\.[a-z0-9]+$~i', '', $realFile);
        if (is_string($basePath)) {
            foreach (['webp', 'jpg', 'png'] as $ext) {
                foreach (['-card', '-thumb'] as $suffix) {
                    $variantFile = $basePath . $suffix . '.' . $ext;
                    if (str_starts_with($variantFile, $realDir . DIRECTORY_SEPARATOR) && is_file($variantFile)) {
                        @unlink($variantFile);
                    }
                }
            }
        }
    }
}
