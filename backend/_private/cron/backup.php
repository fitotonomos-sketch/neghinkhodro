<?php
declare(strict_types=1);

/**
 * Cron entry point for scheduled backups.
 *
 * Shared hosting options:
 *  1) Cron command:  /usr/local/bin/php /home/USER/public_html/_private/cron/backup.php
 *  2) Cron URL:      https://YOUR-DOMAIN/api/cron/backup?token=YOUR_CRON_TOKEN
 *                    (token is stored in _private/config.php under security.cron_token)
 */

if (PHP_SAPI !== 'cli' && !isset($_GET['token'])) {
    http_response_code(403);
    exit('Forbidden');
}

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/uploads.php';
require __DIR__ . '/../lib/backup.php';

try {
    $pdo = nk_db();
    $result = nk_create_backup($pdo);
    if (PHP_SAPI === 'cli') {
        echo 'Backup created: ' . $result['name'] . ' (' . $result['size'] . " bytes, {$result['files']} files)\n";
    } else {
        nk_json(['ok' => true, 'backup' => $result], 201, ['Cache-Control' => 'no-store']);
    }
} catch (Throwable $e) {
    nk_log('Cron backup failed', ['error' => $e->getMessage()]);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
    nk_error('ایجاد بکاپ ناموفق بود.', 500);
}
