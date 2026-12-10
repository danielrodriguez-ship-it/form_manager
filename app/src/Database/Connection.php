<?php
declare(strict_types=1);

namespace M17\Database;

use PDO;
use RuntimeException;

final class Connection
{
    public static function open(): PDO
    {
        $configured = \M17\Config::env('CCA_STORAGE');
        $storage = $configured === '' ? false : realpath($configured);
        $public = realpath(__DIR__ . '/../../public');
        if ($storage === false || !is_dir($storage) || $public === false) {
            throw new RuntimeException('CCA_STORAGE must be an existing private directory.');
        }
        if (self::inside($storage, $public)) {
            throw new RuntimeException('CCA_STORAGE cannot be inside app/public.');
        }
        if (!is_writable($storage)) {
            throw new RuntimeException('CCA_STORAGE must be writable by the current process.');
        }
        $database = $storage . DIRECTORY_SEPARATOR . 'applications.sqlite';
        if (is_link($database) || (file_exists($database) && !is_file($database))) {
            throw new RuntimeException('The database must be a regular private file, not a symbolic link.');
        }
        // CLI (developer) and PHP-FPM may run as different users: fail clearly, not as a generic 500.
        foreach (['', '-wal', '-shm'] as $suffix) {
            if (file_exists($database . $suffix) && !is_writable($database . $suffix)) {
                throw new RuntimeException('applications.sqlite' . $suffix . ' is not writable by this process; check the PHP-FPM user and ACLs.');
            }
        }
        // Set storage directory ownership/ACL for both CLI and PHP-FPM during deployment.
        $oldMask = umask(0077);
        try {
            $pdo = new PDO('sqlite:' . $database, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
            $pdo->exec('PRAGMA recursive_triggers=ON;');
            return $pdo;
        } finally {
            umask($oldMask);
        }
    }

    private static function inside(string $path, string $root): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (PHP_OS_FAMILY === 'Windows') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        return $path === $root || str_starts_with($path, $root . '/');
    }
}

