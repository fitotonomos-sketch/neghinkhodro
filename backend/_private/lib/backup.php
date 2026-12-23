<?php
declare(strict_types=1);

/**
 * Pure PHP backup system for shared hosting (no mysqldump / shell required).
 * Creates a ZIP archive containing:
 *   - database.sql : full schema + data dump
 *   - uploads/...  : all files from public_html/uploads
 * Backups are stored in _private/backups (blocked from HTTP) and rotated.
 */

function nk_backup_dir(): string
{
    $dir = rtrim((string) nk_config()['backup']['dir'], '/');
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function nk_sql_value(PDO $pdo, $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    return $pdo->quote((string) $value);
}

/**
 * Dump the complete database as SQL text.
 */
function nk_dump_database(PDO $pdo): string
{
    $out = "-- Negin Khodro database backup\n";
    $out .= '-- Generated: ' . gmdate('Y-m-d H:i:s') . " UTC\n";
    $out .= "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $tableName = (string) $table;
        if (!preg_match('/^[A-Za-z0-9_]+$/', $tableName)) {
            continue;
        }
        $createStmt = $pdo->query('SHOW CREATE TABLE `' . $tableName . '`')->fetch(PDO::FETCH_NUM);
        $createSql = (string) ($createStmt[1] ?? '');
        $out .= "DROP TABLE IF EXISTS `{$tableName}`;\n";
        $out .= $createSql . ";\n\n";

        $rows = $pdo->query('SELECT * FROM `' . $tableName . '`');
        $columns = null;
        $batch = [];
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if ($columns === null) {
                $columns = array_map(static fn($c) => '`' . $c . '`', array_keys($row));
            }
            $values = [];
            foreach ($row as $value) {
                $values[] = nk_sql_value($pdo, $value);
            }
            $batch[] = '(' . implode(',', $values) . ')';
            if (count($batch) >= 100) {
                $out .= "INSERT INTO `{$tableName}` (" . implode(',', $columns) . ") VALUES\n" . implode(",\n", $batch) . ";\n";
                $batch = [];
            }
        }
        if ($batch) {
            $out .= "INSERT INTO `{$tableName}` (" . implode(',', $columns) . ") VALUES\n" . implode(",\n", $batch) . ";\n";
        }
        $out .= "\n";
    }

    $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $out;
}

/**
 * Create one backup archive and return metadata about it.
 */
function nk_create_backup(PDO $pdo): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('افزونه PHP ZipArchive روی سرور فعال نیست؛ بکاپ فایل‌ها ممکن نیست.');
    }

    $dir = nk_backup_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new RuntimeException('پوشه بکاپ قابل نوشتن نیست: _private/backups');
    }

    $stamp = gmdate('Ymd-His');
    $name = 'backup-' . $stamp . '-' . bin2hex(random_bytes(3)) . '.zip';
    $path = $dir . '/' . $name;

    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('ایجاد فایل ZIP بکاپ ناموفق بود.');
    }

    $sql = nk_dump_database($pdo);
    $zip->addFromString('database.sql', $sql);
    $zip->addFromString('manifest.json', (string) json_encode([
        'created_at' => gmdate('c'),
        'site_url' => nk_site_url(),
        'database' => (string) nk_config()['db']['name'],
        'type' => 'negin-khodro-full-backup',
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    $uploadsDir = nk_uploads_dir();
    $fileCount = 0;
    if (is_dir($uploadsDir)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $filename = $item->getFilename();
            if ($filename === '.htaccess' || $filename === '.gitkeep') {
                continue;
            }
            $real = $item->getRealPath();
            $relative = ltrim(str_replace('\\', '/', substr((string) $real, strlen(realpath($uploadsDir) ?: $uploadsDir))), '/');
            $zip->addFile((string) $real, 'uploads/' . $relative);
            $fileCount++;
        }
    }

    $zip->close();
    @chmod($path, 0640);

    nk_rotate_backups($dir);

    return [
        'name' => $name,
        'size' => (int) filesize($path),
        'created_at' => nk_iso_date(gmdate('Y-m-d H:i:s')),
        'files' => $fileCount,
        'has_database' => true,
    ];
}

function nk_rotate_backups(string $dir): void
{
    $keep = max(1, (int) nk_config()['backup']['keep']);
    $files = glob($dir . '/backup-*.zip') ?: [];
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, $keep) as $old) {
        @unlink($old);
    }
}

function nk_list_backups(): array
{
    $dir = nk_backup_dir();
    $files = glob($dir . '/backup-*.zip') ?: [];
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    $result = [];
    foreach ($files as $file) {
        $result[] = [
            'name' => basename($file),
            'size' => (int) filesize($file),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) filemtime($file)),
        ];
    }
    return $result;
}

function nk_backup_path(string $name): ?string
{
    if (!preg_match('/^backup-[A-Za-z0-9\-]+\.zip$/', $name)) {
        return null;
    }
    $path = nk_backup_dir() . '/' . $name;
    return is_file($path) ? $path : null;
}
