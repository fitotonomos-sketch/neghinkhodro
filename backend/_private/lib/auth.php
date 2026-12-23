<?php
declare(strict_types=1);

/**
 * Admin authentication, sessions, roles and login throttling.
 *
 * Roles:
 *  - super_admin: full access, including admin accounts and tools.
 *  - admin: vehicles, taxonomy, inquiries, settings, uploads, backups.
 *  - editor: vehicles, taxonomy, uploads, inquiry follow-up (no delete/settings/backups).
 */

const NK_ROLES = ['super_admin', 'admin', 'editor'];

function nk_admin(): ?array
{
    nk_session_start();
    $adminId = $_SESSION['admin_id'] ?? null;
    if (!$adminId) {
        return null;
    }

    $idleLimit = (int) (nk_config()['security']['session_idle_seconds'] ?? 43200);
    $last = (int) ($_SESSION['last_activity'] ?? 0);
    if ($idleLimit > 0 && $last > 0 && (time() - $last) > $idleLimit) {
        nk_destroy_session();
        return null;
    }

    try {
        $stmt = nk_db()->prepare('SELECT id, email, name, role, is_active, last_login_at, created_at FROM admins WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $adminId]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        nk_log('Admin session lookup failed', ['error' => $e->getMessage()]);
        return null;
    }

    if (!$row || (int) $row['is_active'] !== 1) {
        nk_destroy_session();
        return null;
    }

    $_SESSION['last_activity'] = time();
    $_SESSION['admin_role'] = $row['role'];

    return [
        'id' => (int) $row['id'],
        'email' => (string) $row['email'],
        'name' => (string) $row['name'],
        'role' => (string) $row['role'],
        'last_login_at' => nk_iso_date($row['last_login_at'] ?? null),
        'created_at' => nk_iso_date($row['created_at'] ?? null),
    ];
}

function nk_require_admin(array $roles = []): array
{
    $admin = nk_admin();
    if (!$admin) {
        nk_error('برای دسترسی به این بخش باید وارد شوید.', 401);
    }
    if ($roles && !in_array($admin['role'], $roles, true)) {
        nk_error('سطح دسترسی شما برای این عملیات کافی نیست.', 403);
    }
    return $admin;
}

function nk_destroy_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        nk_session_start();
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?: '',
            'secure' => (bool) $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

/**
 * Count failed login attempts for the IP/email in the last 15 minutes.
 */
function nk_login_locked(PDO $pdo, string $ip, string $email): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE success = 0 AND attempted_at > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)
           AND (ip = :ip OR email = :email)'
    );
    $stmt->execute([':ip' => $ip, ':email' => $email]);
    return (int) $stmt->fetchColumn() >= 8;
}

function nk_record_login_attempt(PDO $pdo, string $ip, string $email, bool $success): void
{
    $stmt = $pdo->prepare('INSERT INTO login_attempts (ip, email, success, attempted_at) VALUES (:ip, :email, :success, UTC_TIMESTAMP())');
    $stmt->execute([':ip' => $ip, ':email' => $email, ':success' => $success ? 1 : 0]);
    if (random_int(1, 20) === 1) {
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (UTC_TIMESTAMP() - INTERVAL 7 DAY)');
    }
}

function nk_login(PDO $pdo, string $email, string $password, string $ip): array
{
    $email = mb_strtolower(trim($email), 'UTF-8');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        nk_error('ایمیل یا رمز عبور نامعتبر است.', 422);
    }
    if (nk_login_locked($pdo, $ip, $email)) {
        nk_error('تعداد تلاش‌های ناموفق زیاد است. لطفاً چند دقیقه بعد دوباره تلاش کنید.', 429);
    }

    $stmt = $pdo->prepare('SELECT * FROM admins WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $admin = $stmt->fetch();

    $hash = $admin ? (string) $admin['password_hash'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $valid = password_verify($password, $hash);
    if (!$admin || !$valid || (int) $admin['is_active'] !== 1) {
        nk_record_login_attempt($pdo, $ip, $email, false);
        nk_error('ایمیل یا رمز عبور نادرست است، یا حساب غیرفعال است.', 401);
    }

    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $rehash = $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
        $rehash->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => (int) $admin['id']]);
    }

    nk_record_login_attempt($pdo, $ip, $email, true);

    nk_session_start();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_role'] = (string) $admin['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $pdo->prepare('UPDATE admins SET last_login_at = UTC_TIMESTAMP() WHERE id = :id')->execute([':id' => (int) $admin['id']]);

    return [
        'id' => (int) $admin['id'],
        'email' => (string) $admin['email'],
        'name' => (string) $admin['name'],
        'role' => (string) $admin['role'],
        'csrf_token' => $_SESSION['csrf_token'],
    ];
}

function nk_change_password(PDO $pdo, array $admin, string $current, string $new): void
{
    if ($current === '') {
        nk_error('رمز فعلی را وارد کنید.', 422);
    }
    if (mb_strlen($new, 'UTF-8') < 8) {
        nk_error('رمز جدید باید حداقل ۸ نویسه باشد.', 422);
    }
    $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $admin['id']]);
    $hash = (string) $stmt->fetchColumn();
    if ($hash === '' || !password_verify($current, $hash)) {
        nk_error('رمز فعلی نادرست است.', 422);
    }
    $update = $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
    $update->execute([':hash' => password_hash($new, PASSWORD_DEFAULT), ':id' => (int) $admin['id']]);
}
