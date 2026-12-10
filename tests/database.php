<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/vendor/autoload.php';

$checks = 0;
function check(bool $result, string $label): void
{
    global $checks;
    if (!$result) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $checks++;
    echo 'PASS: ', $label, PHP_EOL;
}

function rejects(callable $operation, string $label, int $sqliteCode = 19): void
{
    try {
        $operation();
    } catch (PDOException $error) {
        check((int) ($error->errorInfo[1] ?? 0) === $sqliteCode,
            $label . ' (SQLite ' . ($error->errorInfo[1] ?? 'unknown') . ')');
        return;
    }
    check(false, $label);
}

function migrate(): string
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/../app/bin/migrate.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot launch migration.');
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException($err);
    }
    return $out;
}

$oldStorage = getenv('CCA_STORAGE');
$storage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'm17-test-' . bin2hex(random_bytes(8));
mkdir($storage, 0700);
$db = $second = null;
try {
    putenv('CCA_STORAGE=' . $storage);
    check(str_contains(migrate(), 'Applied: 001_init.sql'), 'fresh migration runs through PHP CLI');
    check(str_contains(migrate(), 'Already applied:'), 'repeat migration is idempotent');
    $db = \M17\Database\Connection::open();
    check($db->query('PRAGMA journal_mode')->fetchColumn() === 'wal', 'WAL enabled');
    check((int) $db->query('PRAGMA foreign_keys')->fetchColumn() === 1, 'foreign keys enabled');
    check((int) $db->query('PRAGMA busy_timeout')->fetchColumn() === 5000, 'busy timeout 5000 ms');
    check((int) $db->query('PRAGMA recursive_triggers')->fetchColumn() === 1, 'REPLACE delete triggers enabled');

    $id = '11111111-1111-4111-8111-111111111111';
    $db->prepare('INSERT INTO applications(id, reference_code) VALUES (?, ?)')->execute([$id, 'M17-TEST']);
    check($db->query('SELECT status FROM applications')->fetchColumn() === 'IN_PROGRESS', 'initial state is draft');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'OTHER'"), 'unknown status rejected');
    rejects(fn() => $db->exec("UPDATE applications SET form_data = 'invalid'"), 'invalid JSON rejected');
    rejects(fn() => $db->exec("UPDATE applications SET form_data = '[]'"), 'JSON must be an object');
    rejects(fn() => $db->exec('UPDATE applications SET completion_pct = 101'), 'invalid completion rejected');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'READY_TO_SIGN'"), 'incomplete preparation cannot be ready');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'COMPLETED'"), 'draft cannot skip directly to completed');
    rejects(fn() => $db->exec("UPDATE applications SET locked_by = 'APPLICANT'"), 'partial lock rejected');
    $hash = str_repeat('a', 64);
    $db->prepare("UPDATE applications SET locked_by = 'OFFICER:1', locked_at = ?, lock_owner_hash = ?")
        ->execute(['2026-12-07T15:00:00.000Z', $hash]);
    rejects(fn() => $db->exec("UPDATE applications SET locked_by = 'OFFICER:1invalid'"), 'malformed lock actor rejected');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'READY_TO_SIGN', completion_pct = 100"), 'ready state cannot retain an editing lock');

    $second = \M17\Database\Connection::open();
    $second->exec('PRAGMA busy_timeout=50');
    $db->exec('BEGIN IMMEDIATE');
    rejects(fn() => $second->exec('BEGIN IMMEDIATE'), 'concurrent writer cannot enter immediate transaction', 5);
    check((int) $second->query('SELECT count(*) FROM applications')->fetchColumn() === 1, 'WAL reader remains available during write transaction');
    $db->exec('ROLLBACK');
    $second->exec('BEGIN IMMEDIATE');
    $second->exec('ROLLBACK');
    check(true, 'writer succeeds after lock release');

    $db->exec("UPDATE applications SET form_data = '{\"q8\":false}', completion_pct = 100,
        locked_by = NULL, locked_at = NULL, lock_owner_hash = NULL, status = 'READY_TO_SIGN'");
    rejects(fn() => $db->exec("UPDATE applications SET form_data = '{}'"), 'ready answers frozen');
    rejects(fn() => $db->exec("UPDATE applications SET applicant_email = 'other@example.test'"), 'ready identity data frozen');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'IN_PROGRESS', form_data = '{}'"), 'reopening and editing must be separate operations');
    $db->exec("UPDATE applications SET status = 'IN_PROGRESS'");
    $db->exec("UPDATE applications SET form_data = '{\"q8\":true}'");
    check(true, 'ready application can reopen and then edit');
    rejects(fn() => $db->exec("UPDATE applications SET reference_code = 'M17-REPLACED'"), 'reference identity immutable');
    $db->exec("UPDATE applications SET status = 'READY_TO_SIGN'");
    rejects(fn() => $db->exec("UPDATE applications SET status = 'COMPLETED'"), 'completion requires signature and PDF metadata');
    $meta = json_encode(['accepted' => true, 'name' => 'Test Applicant',
        'signature_png_base64' => 'test-only', 'signed_at' => '2026-12-07T15:01:00.000Z',
        'actor_id' => '1', 'ip' => '127.0.0.1', 'user_agent' => 'Database test'], JSON_THROW_ON_ERROR);
    $finishSql = "UPDATE applications SET status = 'COMPLETED', signature_meta = ?, final_pdf_path = ?, final_pdf_sha256 = ?";
    rejects(fn() => $db->prepare($finishSql)->execute([$meta, 'signed/../public/test.pdf', $hash]), 'traversal in PDF storage reference rejected');
    $db->prepare($finishSql)->execute([$meta, 'signed/test.pdf', $hash]);
    check($db->query('SELECT status FROM applications')->fetchColumn() === 'COMPLETED', 'ready to completed transition works');
    rejects(fn() => $db->exec("UPDATE applications SET status = 'IN_PROGRESS'"), 'completed cannot reopen');
    rejects(fn() => $db->exec("UPDATE applications SET updated_at = 'changed'"), 'completed metadata immutable');
    rejects(fn() => $db->exec('DELETE FROM applications'), 'completed cannot be deleted');
    rejects(fn() => $db->prepare('INSERT OR REPLACE INTO applications(id, reference_code) VALUES (?, ?)')
        ->execute([$id, 'M17-TEST']), 'completed cannot be overwritten with REPLACE');
    rejects(fn() => $db->prepare('INSERT INTO access_tokens(application_id, token_hash, expires_at) VALUES (?, ?, ?)')
        ->execute(['missing', $hash, '2027-01-01T00:00:00.000Z']), 'tokens enforce application foreign key');
    $db->prepare('INSERT INTO access_tokens(application_id, token_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$id, $hash, '2027-01-01T00:00:00.000Z']);
    rejects(fn() => $db->prepare('INSERT INTO access_tokens(application_id, token_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$id, $hash, '2027-01-01T00:00:00.000Z']), 'duplicate token hash rejected');
    $db->prepare("INSERT INTO audit_logs(application_id, actor_type, actor_id, action) VALUES (?, 'APPLICANT', '1', 'SIGNED')")
        ->execute([$id]);
    rejects(fn() => $db->exec("UPDATE audit_logs SET diff_json = '{\"tampered\":true}'"), 'audit entries cannot be edited');
    rejects(fn() => $db->exec('DELETE FROM audit_logs'), 'audit entries cannot be deleted');
    check($db->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'database integrity');
    check($db->query('PRAGMA foreign_key_check')->fetchAll() === [], 'foreign key integrity');

    putenv('CCA_STORAGE=' . realpath(__DIR__ . '/../app/public'));
    $storageError = '';
    try {
        \M17\Database\Connection::open();
    } catch (RuntimeException $error) {
        $storageError = $error->getMessage();
    }
    check(str_contains($storageError, 'inside app/public'), 'public storage rejected: ' . $storageError);
    putenv('CCA_STORAGE');
    $storageError = '';
    try {
        \M17\Database\Connection::open();
    } catch (RuntimeException $error) {
        $storageError = $error->getMessage();
    }
    check(str_contains($storageError, 'CCA_STORAGE'), 'missing storage rejected');
    echo "\n$checks database checks passed.\n";
} finally {
    $finish = $db = $second = null;
    if ($oldStorage === false) {
        putenv('CCA_STORAGE');
    } else {
        putenv('CCA_STORAGE=' . $oldStorage);
    }
    // Only known generated files in this test's unique temporary directory.
    foreach (['applications.sqlite', 'applications.sqlite-wal', 'applications.sqlite-shm'] as $name) {
        $file = $storage . DIRECTORY_SEPARATOR . $name;
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($storage);
}
