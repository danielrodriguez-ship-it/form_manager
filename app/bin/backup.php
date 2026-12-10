<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';

// Consistent online snapshot of the private SQLite database (WAL-safe).
// Usage: php bin/backup.php /absolute/path/new-file.sqlite
try {
    umask(0077);
    $destination = $argv[1] ?? '';
    if ($destination === '' || file_exists($destination) || !is_dir(dirname($destination))) {
        throw new RuntimeException('Destination must be a new file inside an existing directory.');
    }
    $parent = realpath(dirname($destination));
    $public = realpath(__DIR__ . '/../public');
    $normalize = static fn (string $path): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace('\\', '/', $path)) : $path;
    if ($normalize($parent) === $normalize($public) || str_starts_with($normalize($parent), $normalize($public) . '/')) {
        throw new RuntimeException('Backup destination must be private.');
    }
    $db = \M17\Database\Connection::open();
    $db->prepare('VACUUM INTO ?')->execute([$destination]);
    $check = new PDO('sqlite:' . $destination, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($check->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('Backup integrity check failed.');
    }
    echo 'Backup: ', $destination, PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Backup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
