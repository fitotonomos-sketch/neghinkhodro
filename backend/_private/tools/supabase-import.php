<?php
declare(strict_types=1);

/**
 * Command-line Supabase importer (for local development machines with PHP CLI).
 * On shared hosting without SSH use install.php (import step) or POST /api/admin/tools/supabase-import.
 *
 * Usage:
 *   php _private/tools/supabase-import.php --url=https://PROJECT.supabase.co --key=KEY [--media] [--private]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/uploads.php';
require __DIR__ . '/../lib/supabase-import.php';

$options = ['url' => '', 'key' => '', 'download_media' => false, 'include_private' => false];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--url=')) {
        $options['url'] = substr($arg, 6);
    } elseif (str_starts_with($arg, '--key=')) {
        $options['key'] = substr($arg, 6);
    } elseif ($arg === '--media') {
        $options['download_media'] = true;
    } elseif ($arg === '--private') {
        $options['include_private'] = true;
    }
}

if ($options['url'] === '' || $options['key'] === '') {
    fwrite(STDERR, "Usage: php supabase-import.php --url=https://PROJECT.supabase.co --key=KEY [--media] [--private]\n");
    exit(1);
}

try {
    $result = nk_import_from_supabase(nk_db(), $options);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . "\n");
    exit(1);
}
