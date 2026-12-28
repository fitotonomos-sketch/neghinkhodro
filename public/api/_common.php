<?php
declare(strict_types=1);

/**
 * Shared helpers for Negin Khodro public PHP endpoints on Apache/LiteSpeed (ParsVDS).
 * Uses ONLY the public Supabase anon/publishable key from _private/sitemap-config.php.
 */

function negin_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }
    $configPath = dirname(__DIR__) . '/_private/sitemap-config.php';
    $loaded = is_file($configPath) ? require $configPath : [];
    $config = is_array($loaded) ? $loaded : [];
    return $config;
}

function negin_is_privileged_key(string $key): bool
{
    if (str_starts_with($key, 'sb_secret_')) {
        return true;
    }
    $parts = explode('.', $key);
    if (count($parts) < 2) {
        return false;
    }
    $payload = strtr($parts[1], '-_', '+/');
    $payload = base64_decode(str_pad($payload, (int)(ceil(strlen($payload) / 4) * 4), '='), true);
    if ($payload === false) {
        return false;
    }
    $claims = json_decode($payload, true);
    return is_array($claims) && ($claims['role'] ?? '') === 'service_role';
}

function negin_supabase_credentials(): ?array
{
    $config = negin_config();
    $siteUrl = rtrim((string)($config['site_url'] ?? 'https://neghinkhodro.com'), '/');
    $supabaseUrl = rtrim((string)($config['supabase_url'] ?? ''), '/');
    $supabaseKey = trim((string)($config['supabase_anon_key'] ?? ''));

    if (
        !filter_var($supabaseUrl, FILTER_VALIDATE_URL) ||
        !str_starts_with($supabaseUrl, 'https://') ||
        str_contains($supabaseUrl, 'your_project_ref') ||
        $supabaseKey === '' ||
        negin_is_privileged_key($supabaseKey)
    ) {
        return null;
    }

    return [
        'site_url' => $siteUrl,
        'supabase_url' => $supabaseUrl,
        'supabase_key' => $supabaseKey,
    ];
}

function negin_cache_dir(): string
{
    $dir = dirname(__DIR__) . '/_private/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function negin_cache_file(string $key): string
{
    $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) ?: 'default';
    return negin_cache_dir() . '/' . $safe . '-' . substr(hash('sha256', $key), 0, 16) . '.cache';
}

/**
 * Returns ['fresh' => bool, 'body' => string, 'mtime' => int] or null.
 */
function negin_cache_read(string $key, int $ttlSeconds, int $maxStaleSeconds = 3600): ?array
{
    $file = negin_cache_file($key);
    if (!is_file($file)) {
        return null;
    }
    $mtime = @filemtime($file);
    if ($mtime === false) {
        return null;
    }
    $age = time() - $mtime;
    if ($age > $maxStaleSeconds) {
        return null;
    }
    $body = @file_get_contents($file);
    if (!is_string($body) || $body === '') {
        return null;
    }
    return [
        'fresh' => $age <= $ttlSeconds,
        'body' => $body,
        'mtime' => $mtime,
    ];
}

function negin_cache_write(string $key, string $body): void
{
    $dir = negin_cache_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return;
    }
    $target = negin_cache_file($key);
    $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $body, LOCK_EX) !== false) {
        @rename($tmp, $target);
    } else {
        @unlink($tmp);
    }
}

function negin_supabase_get(string $pathAndQuery, int $connectTimeout = 3, int $timeout = 6): ?string
{
    $creds = negin_supabase_credentials();
    if ($creds === null) {
        return null;
    }

    $endpoint = $creds['supabase_url'] . $pathAndQuery;
    $headers = [
        'apikey: ' . $creds['supabase_key'],
        'Authorization: Bearer ' . $creds['supabase_key'],
        'Accept: application/json',
        'Accept-Encoding: gzip',
    ];

    if (function_exists('curl_init')) {
        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
        ]);
        $candidate = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (is_string($candidate) && $status >= 200 && $status < 300) {
            return $candidate;
        }
        return null;
    }

    if (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $streamHeaders = [
            'apikey: ' . $creds['supabase_key'],
            'Authorization: Bearer ' . $creds['supabase_key'],
            'Accept: application/json',
        ];
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $streamHeaders),
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $candidate = @file_get_contents($endpoint, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $responseHeader) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $responseHeader, $statusMatch)) {
                $status = (int)$statusMatch[1];
            }
        }
        if (is_string($candidate) && $status >= 200 && $status < 300) {
            return $candidate;
        }
    }

    return null;
}

function negin_send_json_cached(string $body, int $maxAge = 60, int $swr = 300, string $cacheStatus = 'HIT'): void
{
    $etag = '"' . substr(hash('sha256', $body), 0, 20) . '"';
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=' . $maxAge . ', stale-while-revalidate=' . $swr);
    header('ETag: ' . $etag);
    header('X-Negin-Cache: ' . $cacheStatus);

    $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag)) {
        http_response_code(304);
        exit;
    }

    echo $body;
    exit;
}
