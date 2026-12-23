<?php
declare(strict_types=1);

/**
 * Negin Khodro - shared bootstrap for the plain PHP backend.
 * No Composer, no framework, PHP 8.1+ (target: PHP 8.4).
 */

if (!defined('NK_PRIVATE')) {
    define('NK_PRIVATE', dirname(__DIR__));
}
if (!defined('NK_ROOT')) {
    define('NK_ROOT', dirname(NK_PRIVATE));
}

date_default_timezone_set('UTC');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
$nkLogDir = NK_PRIVATE . '/logs';
if (!is_dir($nkLogDir)) {
    @mkdir($nkLogDir, 0750, true);
}
ini_set('error_log', $nkLogDir . '/php-error.log');

/**
 * Load and cache the private configuration array.
 */
function nk_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $path = NK_PRIVATE . '/config.php';
    if (!is_file($path)) {
        throw new RuntimeException('Private configuration file is missing. Run install.php or create _private/config.php.');
    }

    $loaded = require $path;
    if (!is_array($loaded)) {
        throw new RuntimeException('Private configuration file is invalid.');
    }

    $config = array_replace_recursive([
        'site_url' => 'https://neghinkhodro.com',
        'db' => [
            'host' => 'localhost',
            'port' => 3306,
            'name' => '',
            'user' => '',
            'pass' => '',
            'charset' => 'utf8mb4',
        ],
        'security' => [
            'session_name' => 'nk_admin_session',
            'session_idle_seconds' => 43200,
            'cron_token' => '',
            'trust_proxy' => false,
        ],
        'uploads' => [
            'max_bytes' => 5242880,
            'url_prefix' => '/uploads',
            'dir' => NK_ROOT . '/uploads',
        ],
        'backup' => [
            'keep' => 10,
            'dir' => NK_PRIVATE . '/backups',
        ],
    ], $loaded);

    return $config;
}

function nk_site_url(): string
{
    return rtrim((string) nk_config()['site_url'], '/');
}

function nk_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    try {
        $trustProxy = (bool) (nk_config()['security']['trust_proxy'] ?? false);
    } catch (Throwable $e) {
        $trustProxy = false;
    }
    if ($trustProxy && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

function nk_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');
}

/**
 * Shared PDO connection (MySQL 8, utf8mb4, exceptions, native prepares).
 */
function nk_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = nk_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        (int) $db['port'],
        $db['name'],
        $db['charset'] ?? 'utf8mb4'
    );
    $pdo = new PDO($dsn, (string) $db['user'], (string) $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'",
    ]);

    return $pdo;
}

function nk_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
}

function nk_json($data, int $status = 200, array $headers = []): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }
    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function nk_error(string $message, int $status = 400, array $extra = []): void
{
    nk_json(['ok' => false, 'error' => $message] + $extra, $status);
}

function nk_request_method(): string
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'POST' && isset($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {
        $override = strtoupper((string) $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']);
        if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
            return $override;
        }
    }
    return $method;
}

function nk_raw_body(): string
{
    static $raw = null;
    if (is_string($raw)) {
        return $raw;
    }
    $raw = (string) file_get_contents('php://input');
    return $raw;
}

/**
 * Decode JSON body (or form data) into an associative array.
 */
function nk_input(): array
{
    static $input = null;
    if (is_array($input)) {
        return $input;
    }
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $raw = nk_raw_body();
    if (str_contains($contentType, 'application/json') || ($raw !== '' && ($raw[0] === '{' || $raw[0] === '['))) {
        $decoded = json_decode($raw, true);
        $input = is_array($decoded) ? $decoded : [];
        return $input;
    }
    $input = $_POST ?: [];
    return $input;
}

function nk_client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return substr($ip, 0, 45);
}

function nk_log(string $message, array $context = []): void
{
    $line = '[' . gmdate('Y-m-d H:i:s') . '] ' . $message;
    if ($context) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    error_log($line);
}

function nk_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $security = nk_config()['security'];
    session_name((string) ($security['session_name'] ?? 'nk_admin_session'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => nk_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

function nk_csrf_token(): string
{
    nk_session_start();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Reject a request when the CSRF token is missing or invalid.
 */
function nk_require_csrf(): void
{
    nk_session_start();
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    $given = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
    if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
        nk_error('توکن امنیتی نامعتبر یا منقضی شده است. صفحه را دوباره بارگذاری کنید.', 419);
    }
}

/**
 * Basic same-origin check for browser write requests (when Origin is present).
 */
function nk_require_same_origin(): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '' || $origin === 'null') {
        return;
    }
    $host = parse_url($origin, PHP_URL_HOST);
    $port = parse_url($origin, PHP_URL_PORT);
    $originHost = $host ? $host . ($port ? ':' . $port : '') : '';
    $allowedHosts = [];
    $site = parse_url(nk_site_url());
    if (!empty($site['host'])) {
        $allowedHosts[] = $site['host'] . (!empty($site['port']) ? ':' . $site['port'] : '');
    }
    $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($requestHost !== '') {
        $allowedHosts[] = $requestHost;
    }
    if ($originHost === '' || !in_array(strtolower($originHost), array_map('strtolower', $allowedHosts), true)) {
        nk_error('درخواست از منبع نامعتبر رد شد.', 403);
    }
}

/**
 * Read a JSON column value as an array/scalar.
 */
function nk_json_decode_value($value, $fallback = [])
{
    if (is_array($value)) {
        return $value;
    }
    if (!is_string($value) || $value === '') {
        return $fallback;
    }
    $decoded = json_decode($value, true);
    return json_last_error() === JSON_ERROR_NONE ? $decoded : $fallback;
}

/**
 * Convert Latin digits to Persian digits and add thousands separators.
 */
function nk_fa_number($number): string
{
    if ($number === null || $number === '' || !is_numeric($number)) {
        return '—';
    }
    $formatted = number_format((float) $number, 0, '.', '٬');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function nk_iso_date(?string $mysqlDatetime): ?string
{
    if ($mysqlDatetime === null || $mysqlDatetime === '' || $mysqlDatetime === '0000-00-00 00:00:00') {
        return null;
    }
    $ts = strtotime($mysqlDatetime . ' UTC');
    if ($ts === false) {
        return null;
    }
    return gmdate('Y-m-d\TH:i:s\Z', $ts);
}

/**
 * Validate a public media URL/path. Relative site paths and HTTPS URLs are accepted.
 */
function nk_safe_media_url($value, string $fallback = '/images/vehicle-placeholder.jpg'): string
{
    if (!is_string($value)) {
        return $fallback;
    }
    $candidate = trim($value);
    if ($candidate === '') {
        return $fallback;
    }
    if ($candidate[0] === '/' && !str_starts_with($candidate, '//') && !str_contains($candidate, '\\')) {
        return $candidate;
    }
    if (preg_match('~^https://[^\s"\'<>]+$~i', $candidate)) {
        return $candidate;
    }
    return $fallback;
}

function nk_slugify(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? mb_substr($value, 0, 150, 'UTF-8') : 'item';
}

/**
 * Normalize a slug value coming from the admin form.
 */
function nk_normalize_slug(string $value): string
{
    $slug = nk_slugify($value);
    return $slug !== '' ? $slug : 'vehicle-' . substr(bin2hex(random_bytes(4)), 0, 6);
}
