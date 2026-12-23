<?php
declare(strict_types=1);

/**
 * Negin Khodro one-time web installer (no SSH / Composer required).
 * Creates _private/config.php, imports database.sql, creates the first super admin,
 * and optionally imports existing data from Supabase. Delete this file after installation.
 */

require __DIR__ . '/_private/lib/bootstrap.php';

nk_security_headers();

$configPath = NK_PRIVATE . '/config.php';
$lockPath = NK_PRIVATE . '/installed.lock';
$sqlPath = NK_PRIVATE . '/database.sql';

if (is_file($lockPath)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نصب انجام شده است</title><body style="font-family:Tahoma,sans-serif;padding:40px;line-height:1.9"><h1>نصب قبلاً انجام شده است</h1><p>فایل <code>install.php</code> را از هاست حذف کنید. برای نصب مجدد، فایل‌های <code>_private/installed.lock</code> و <code>_private/config.php</code> را حذف کنید.</p></body></html>';
    exit;
}

session_name('nk_install_session');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => nk_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
ini_set('session.use_strict_mode', '1');
session_start();
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

/**
 * Split an SQL script into statements, respecting quoted strings and comments.
 */
function nk_split_sql(string $sql): array
{
    $statements = [];
    $current = '';
    $inString = false;
    $inLineComment = false;
    $length = strlen($sql);
    $quote = '';
    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';
        if ($inLineComment) {
            if ($char === "\n") {
                $inLineComment = false;
                $current .= $char;
            }
            continue;
        }
        if (!$inString && $char === '-' && $next === '-') {
            $inLineComment = true;
            $i++;
            continue;
        }
        if ($inString) {
            $current .= $char;
            if ($char === '\\') {
                $current .= $next;
                $i++;
                continue;
            }
            if ($char === $quote) {
                if ($next === $quote) {
                    $current .= $next;
                    $i++;
                    continue;
                }
                $inString = false;
            }
            continue;
        }
        if ($char === "'" || $char === '"') {
            $inString = true;
            $quote = $char;
            $current .= $char;
            continue;
        }
        if ($char === ';') {
            $trimmed = trim($current);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $current = '';
            continue;
        }
        $current .= $char;
    }
    $trimmed = trim($current);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }
    return $statements;
}

$errors = [];
$success = null;
$old = [
    'site_url' => rtrim((string) ($_SERVER['HTTP_HOST'] ?? 'example.com'), '/'),
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'admin_name' => '',
    'admin_email' => '',
    'sb_url' => '',
];

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!hash_equals((string) $_SESSION['install_csrf'], (string) ($_POST['_csrf'] ?? ''))) {
        $errors[] = 'توکن امنیتی نامعتبر است. صفحه را دوباره بارگذاری کنید.';
    }

    $siteUrl = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
    $dbHost = trim((string) ($_POST['db_host'] ?? 'localhost'));
    $dbPort = (int) ($_POST['db_port'] ?? 3306);
    $dbName = trim((string) ($_POST['db_name'] ?? ''));
    $dbUser = trim((string) ($_POST['db_user'] ?? ''));
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $adminName = trim((string) ($_POST['admin_name'] ?? ''));
    $adminEmail = mb_strtolower(trim((string) ($_POST['admin_email'] ?? '')), 'UTF-8');
    $adminPassword = (string) ($_POST['admin_password'] ?? '');
    $adminPassword2 = (string) ($_POST['admin_password2'] ?? '');
    $sbUrl = rtrim(trim((string) ($_POST['sb_url'] ?? '')), '/');
    $sbKey = trim((string) ($_POST['sb_key'] ?? ''));
    $sbDownload = !empty($_POST['sb_download_media']);
    $sbPrivate = !empty($_POST['sb_include_private']);

    $old = [
        'site_url' => $siteUrl, 'db_host' => $dbHost, 'db_port' => (string) $dbPort,
        'db_name' => $dbName, 'db_user' => $dbUser, 'admin_name' => $adminName,
        'admin_email' => $adminEmail, 'sb_url' => $sbUrl,
    ];

    if (!filter_var($siteUrl, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^/]+$~', $siteUrl)) {
        $errors[] = 'آدرس سایت باید یک آدرس کامل مانند https://example.com باشد.';
    }
    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $errors[] = 'اطلاعات اتصال پایگاه داده (میزبان، نام دیتابیس، نام کاربری) الزامی است.';
    }
    if ($dbPort < 1 || $dbPort > 65535) {
        $errors[] = 'پورت پایگاه داده نامعتبر است.';
    }
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'ایمیل مدیر ارشد معتبر نیست.';
    }
    if (mb_strlen($adminPassword, 'UTF-8') < 8) {
        $errors[] = 'رمز عبور مدیر باید حداقل ۸ نویسه باشد.';
    }
    if ($adminPassword !== $adminPassword2) {
        $errors[] = 'تکرار رمز عبور با رمز عبور یکسان نیست.';
    }
    if (is_file($configPath)) {
        $errors[] = 'فایل _private/config.php از قبل وجود دارد. برای نصب مجدد آن را حذف کنید.';
    }
    if (!is_file($sqlPath)) {
        $errors[] = 'فایل _private/database.sql پیدا نشد.';
    }

    if (!$errors) {
        try {
            $pdoOptions = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '+00:00'",
            ];
            try {
                $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName), $dbUser, $dbPass, $pdoOptions);
            } catch (PDOException $connectError) {
                if ((int) $connectError->getCode() !== 1049) {
                    throw $connectError;
                }
                // Database does not exist yet: try to create it (some hosts allow this).
                $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbHost, $dbPort), $dbUser, $dbPass, $pdoOptions);
                $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName), $dbUser, $dbPass, $pdoOptions);
            }

            $sql = file_get_contents($sqlPath);
            if ($sql === false) {
                throw new RuntimeException('خواندن فایل SQL ممکن نشد.');
            }
            foreach (nk_split_sql($sql) as $index => $statement) {
                try {
                    $pdo->exec($statement);
                } catch (PDOException $statementError) {
                    throw new RuntimeException('خطا در اجرای دستور SQL شماره ' . ($index + 1) . ': ' . $statementError->getMessage());
                }
            }

            $adminStmt = $pdo->prepare(
                "INSERT INTO admins (email, password_hash, name, role, is_active)
                 VALUES (:email, :hash, :name, 'super_admin', 1)
                 ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), name = VALUES(name), role = 'super_admin', is_active = 1"
            );
            $adminStmt->execute([
                ':email' => $adminEmail,
                ':hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
                ':name' => mb_substr($adminName !== '' ? $adminName : 'مدیر ارشد', 0, 120, 'UTF-8'),
            ]);

            foreach ([NK_PRIVATE . '/backups', NK_PRIVATE . '/logs', NK_ROOT . '/uploads'] as $dir) {
                if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                    throw new RuntimeException('ایجاد پوشه ناموفق بود: ' . $dir);
                }
            }

            $config = [
                'site_url' => $siteUrl,
                'db' => [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'name' => $dbName,
                    'user' => $dbUser,
                    'pass' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'security' => [
                    'session_name' => 'nk_admin_session',
                    'session_idle_seconds' => 43200,
                    'cron_token' => bin2hex(random_bytes(32)),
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
            ];

            $configContent = "<?php\n// Generated by install.php on " . gmdate('Y-m-d H:i:s') . " UTC. Keep this file private.\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($configPath, $configContent, LOCK_EX) === false) {
                throw new RuntimeException('نوشتن فایل _private/config.php ناموفق بود. دسترسی نوشتن پوشه _private را بررسی کنید.');
            }
            @chmod($configPath, 0640);

            $importResult = null;
            if ($sbUrl !== '' && $sbKey !== '') {
                try {
                    require_once NK_PRIVATE . '/lib/supabase-import.php';
                    require_once NK_PRIVATE . '/lib/uploads.php';
                    $importResult = nk_import_from_supabase(nk_db(), [
                        'url' => $sbUrl,
                        'key' => $sbKey,
                        'download_media' => $sbDownload,
                        'include_private' => $sbPrivate,
                    ]);
                } catch (Throwable $importError) {
                    $importResult = ['error' => $importError->getMessage()];
                }
            }

            @file_put_contents($lockPath, "installed_at=" . gmdate('c') . "\nadmin=" . $adminEmail . "\n", LOCK_EX);

            $success = [
                'site_url' => $siteUrl,
                'admin_email' => $adminEmail,
                'cron_token' => $config['security']['cron_token'],
                'import' => $importResult,
            ];
        } catch (Throwable $e) {
            $errors[] = 'نصب ناموفق بود: ' . $e->getMessage();
        }
    }
}

$esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>نصب نگین خودرو</title>
  <style>
    body{font-family:Tahoma,"Segoe UI",sans-serif;background:#f4f1ec;color:#1b1b1b;margin:0;padding:24px;line-height:1.9}
    .box{max-width:820px;margin:0 auto;background:#fff;border:1px solid #e2dcd2;border-radius:14px;padding:28px}
    h1{margin-top:0;font-size:22px} h2{font-size:17px;margin:26px 0 10px;border-bottom:1px solid #eee;padding-bottom:6px}
    label{display:block;margin:12px 0 4px;font-weight:600;font-size:13px}
    input[type=text],input[type=url],input[type=email],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cfc8bc;border-radius:8px;font:inherit}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .checks label{font-weight:400;display:flex;gap:8px;align-items:center;margin:8px 0}
    .checks input{width:auto}
    button{margin-top:22px;background:#1c1c1c;color:#fff;border:0;border-radius:9px;padding:12px 26px;font:inherit;font-weight:700;cursor:pointer}
    .error{background:#fdecec;border:1px solid #f2b8b5;color:#8a1f1f;padding:12px 16px;border-radius:9px;margin-bottom:14px}
    .ok{background:#eaf7ee;border:1px solid #b8e0c4;color:#1d5b31;padding:12px 16px;border-radius:9px;margin-bottom:14px}
    code{background:#f2efe9;padding:2px 6px;border-radius:5px;direction:ltr;display:inline-block}
    .muted{color:#666;font-size:13px}
    ul{padding-right:20px}
  </style>
</head>
<body>
<div class="box">
<?php if ($success): ?>
  <h1>نصب با موفقیت انجام شد</h1>
  <div class="ok">پایگاه داده ساخته شد، تنظیمات خصوصی نوشته شد و حساب مدیر ارشد ایجاد شد.</div>
  <ul>
    <li>آدرس سایت: <code><?= $esc($success['site_url']) ?></code></li>
    <li>ایمیل مدیر ارشد: <code><?= $esc($success['admin_email']) ?></code></li>
    <li>نشانی پنل مدیریت: <code><?= $esc($success['site_url']) ?>/modiriyat/</code></li>
    <li>توکن بکاپ کرون: <code><?= $esc($success['cron_token']) ?></code></li>
  </ul>
  <?php if (is_array($success['import'])): ?>
    <?php if (isset($success['import']['error'])): ?>
      <div class="error">ورود داده‌های Supabase انجام نشد: <?= $esc($success['import']['error']) ?></div>
    <?php else: ?>
      <div class="ok">ورود داده‌های Supabase: برندها <?= (int) ($success['import']['brands'] ?? 0) ?>، دسته‌ها <?= (int) ($success['import']['categories'] ?? 0) ?>، خودروها <?= (int) ($success['import']['vehicles'] ?? 0) ?>، تنظیمات <?= (int) ($success['import']['settings'] ?? 0) ?>، درخواست‌ها <?= (int) ($success['import']['inquiries'] ?? 0) ?>، رسانه‌های منتقل‌شده <?= (int) ($success['import']['media'] ?? 0) ?>.</div>
    <?php endif; ?>
  <?php endif; ?>
  <h2>گام‌های پایانی (الزامی)</h2>
  <ol>
    <li>فایل <code>install.php</code> را از روی هاست <strong>حذف کنید</strong>.</li>
    <li>در پنل مدیریت وارد شوید و رمز عبور را در بخش «حساب مدیر» بررسی کنید.</li>
    <li>کرون‌جاب پشتیبان‌گیری را طبق راهنما تنظیم کنید:
      <div class="muted">دستور: <code>php <?= $esc(NK_PRIVATE) ?>/cron/backup.php</code> یا آدرس <code><?= $esc($success['site_url']) ?>/api/cron/backup?token=<?= $esc($success['cron_token']) ?></code></div>
    </li>
    <li>یک آزمون کامل از سایت و پنل مدیریت بگیرید.</li>
  </ol>
  <p><a href="/">رفتن به سایت</a> · <a href="/modiriyat/">ورود به پنل مدیریت</a></p>
<?php else: ?>
  <h1>نصب نگین خودرو (PHP 8.4 + MySQL 8)</h1>
  <p class="muted">این نصب‌کننده بدون SSH، بدون Composer و بدون Node.js کار می‌کند. اطلاعات دیتابیس را از کنترل‌پنل هاست بسازید و اینجا وارد کنید. هیچ اطلاعاتی در فایل عمومی ذخیره نمی‌شود.</p>
  <?php foreach ($errors as $error): ?>
    <div class="error"><?= $esc($error) ?></div>
  <?php endforeach; ?>

  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= $esc($_SESSION['install_csrf']) ?>">

    <h2>اطلاعات سایت و پایگاه داده</h2>
    <label for="site_url">آدرس کامل سایت</label>
    <input id="site_url" name="site_url" type="url" required value="<?= $esc($old['site_url']) ?>" placeholder="https://example.com">

    <div class="row">
      <div>
        <label for="db_host">میزبان دیتابیس</label>
        <input id="db_host" name="db_host" type="text" required value="<?= $esc($old['db_host']) ?>">
      </div>
      <div>
        <label for="db_port">پورت</label>
        <input id="db_port" name="db_port" type="number" required value="<?= $esc($old['db_port']) ?>">
      </div>
    </div>
    <label for="db_name">نام دیتابیس</label>
    <input id="db_name" name="db_name" type="text" required value="<?= $esc($old['db_name']) ?>">
    <div class="row">
      <div>
        <label for="db_user">نام کاربری دیتابیس</label>
        <input id="db_user" name="db_user" type="text" required value="<?= $esc($old['db_user']) ?>">
      </div>
      <div>
        <label for="db_pass">رمز عبور دیتابیس</label>
        <input id="db_pass" name="db_pass" type="password" autocomplete="new-password">
      </div>
    </div>

    <h2>حساب مدیر ارشد</h2>
    <label for="admin_name">نام</label>
    <input id="admin_name" name="admin_name" type="text" value="<?= $esc($old['admin_name']) ?>" placeholder="مدیر ارشد">
    <label for="admin_email">ایمیل (نام کاربری ورود)</label>
    <input id="admin_email" name="admin_email" type="email" required value="<?= $esc($old['admin_email']) ?>" placeholder="admin@example.com">
    <div class="row">
      <div>
        <label for="admin_password">رمز عبور (حداقل ۸ نویسه)</label>
        <input id="admin_password" name="admin_password" type="password" minlength="8" required autocomplete="new-password">
      </div>
      <div>
        <label for="admin_password2">تکرار رمز عبور</label>
        <input id="admin_password2" name="admin_password2" type="password" minlength="8" required autocomplete="new-password">
      </div>
    </div>

    <h2>انتقال داده از Supabase (اختیاری)</h2>
    <p class="muted">اگر سایت قبلی روی Supabase داده دارد، آدرس پروژه و کلید را وارد کنید. کلید فقط در همین درخواست استفاده می‌شود و ذخیره نمی‌شود. برای خواندن جدول درخواست‌ها به کلید <code>service_role</code> نیاز است؛ در غیر این صورت فقط داده‌های عمومی (خودروها، برندها، دسته‌ها، تنظیمات) منتقل می‌شوند.</p>
    <label for="sb_url">آدرس پروژه Supabase</label>
    <input id="sb_url" name="sb_url" type="url" value="<?= $esc($old['sb_url']) ?>" placeholder="https://PROJECT_REF.supabase.co">
    <label for="sb_key">کلید Supabase (anon یا service_role)</label>
    <input id="sb_key" name="sb_key" type="password" autocomplete="off">
    <div class="checks">
      <label><input type="checkbox" name="sb_download_media" value="1" checked> دانلود تصاویر Supabase Storage به پوشه uploads هاست</label>
      <label><input type="checkbox" name="sb_include_private" value="1"> انتقال درخواست‌های مشاوره (نیازمند کلید service_role)</label>
    </div>

    <button type="submit">شروع نصب</button>
  </form>
<?php endif; ?>
</div>
</body>
</html>
