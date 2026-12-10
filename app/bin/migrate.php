<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';

try {
    new \M17\Form\Contract(); // Refuse a release with damaged versioned artifacts before changing the DB.
    $db = \M17\Database\Connection::open();
    // Serializes migration checks and execution across concurrent deploy commands.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version TEXT PRIMARY KEY NOT NULL,
            checksum TEXT NOT NULL,
            applied_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
        ) STRICT');
        $paths = glob(__DIR__ . '/../schema/[0-9][0-9][0-9]_*.sql');
        if ($paths === false || $paths === []) {
            throw new RuntimeException('No migration files found.');
        }
        sort($paths, SORT_STRING);
        $messages = [];
        foreach ($paths as $path) {
            $version = basename($path);
            $sql = file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException('Unable to read migration: ' . $version);
            }
            // Stable across Windows checkout and Linux deployment line endings.
            $checksum = hash('sha256', str_replace("\r\n", "\n", $sql));
            $query = $db->prepare('SELECT checksum FROM schema_migrations WHERE version = ?');
            $query->execute([$version]);
            $existing = $query->fetchColumn();
            if ($existing !== false) {
                if (!hash_equals($existing, $checksum)) {
                    throw new RuntimeException('Applied migration was modified: ' . $version);
                }
                $messages[] = 'Already applied: ' . $version;
                continue;
            }
            $db->exec($sql);
            $db->prepare('INSERT INTO schema_migrations(version, checksum) VALUES (?, ?)')
                ->execute([$version, $checksum]);
            $messages[] = 'Applied: ' . $version;
        }
        $db->exec('COMMIT');
        echo implode(PHP_EOL, $messages), PHP_EOL;
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

