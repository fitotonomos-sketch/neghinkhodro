<?php
/**
 * Negin Khodro - private configuration sample.
 *
 * install.php creates _private/config.php automatically.
 * If you prefer manual setup: copy this file to _private/config.php and fill the values.
 * This file lives outside the web root (blocked by .htaccess) and must never be committed with real secrets.
 */
return [
    // Production site address without trailing slash (used for canonical URLs and sitemap).
    'site_url' => 'https://YOUR-DOMAIN.COM',

    // MySQL 8 database created in your hosting control panel (cPanel / DirectAdmin / Plesk).
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'YOUR_DB_NAME',
        'user' => 'YOUR_DB_USER',
        'pass' => 'YOUR_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    'security' => [
        'session_name' => 'nk_admin_session',
        // Admin session expires after this many seconds of inactivity (12 hours).
        'session_idle_seconds' => 43200,
        // Secret token for the web cron backup URL: /api/cron/backup?token=...
        // Generate a long random value, for example 64 hex characters.
        'cron_token' => 'CHANGE_ME_TO_A_LONG_RANDOM_TOKEN',
        // Set to true only when the site runs behind a trusted reverse proxy that sets X-Forwarded-Proto.
        'trust_proxy' => false,
    ],

    'uploads' => [
        // Maximum upload size in bytes (5 MB, also check PHP upload_max_filesize / post_max_size).
        'max_bytes' => 5242880,
        'url_prefix' => '/uploads',
        'dir' => __DIR__ . '/../uploads',
    ],

    'backup' => [
        // Number of backup ZIP archives to keep in _private/backups.
        'keep' => 10,
        'dir' => __DIR__ . '/backups',
    ],
];
