<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';

// Supply JSON through stdin; never put a password in command-line arguments.
// Creation requires an explicit role: {"email","password","role":"ADMIN|PROVIDER|OFFERER","name"?}.
// --reset-password only needs {"email","password"} and preserves role and status.
try {
    $reset = ($argv[1] ?? '') === '--reset-password';
    $input = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
    $email = $input['email'] ?? '';
    $password = $input['password'] ?? '';
    if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($password)
        || strlen($password) < 12 || strlen($password) > 72) { throw new RuntimeException('Valid email and a 12–72 byte password required.'); }
    $role = $input['role'] ?? null;
    if (!$reset && !in_array($role, ['ADMIN', 'PROVIDER', 'OFFERER'], true)) { throw new RuntimeException('An explicit role is required.'); }
    $name = $input['name'] ?? '';
    if (!is_string($name) || mb_strlen($name) > 150 || preg_match('/[\x00-\x1f\x7f]/u', $name)) { throw new RuntimeException('Invalid name.'); }
    $hash = \M17\Security\Password::hash($password);
    $db = \M17\Database\Connection::open();
    \M17\Support::transaction($db, function () use ($db, $hash, $email, $reset, $role, $name): void {
        if ($reset) {
            $q = $db->prepare('UPDATE admins SET password_hash = ?, auth_version = auth_version + 1 WHERE email = ? COLLATE NOCASE');
            $q->execute([$hash, $email]);
            if ($q->rowCount() !== 1) { throw new RuntimeException('Account not found.'); }
        } else {
            $db->prepare('INSERT INTO admins(email, password_hash) VALUES (?, ?)')->execute([$email, $hash]);
            $id = (string) $db->lastInsertId();
            $db->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([trim($name), $id]);
            $q = $db->prepare("UPDATE memberships SET role = ?, status = 'ACTIVE' WHERE user_id = ? AND organization_id = 1");
            $q->execute([$role, $id]);
            if ($q->rowCount() !== 1) { throw new RuntimeException('Membership not created.'); }
            // Server-side operation: no web actor.
            \M17\Security\Identity::event($db, [], 'USER_CREATED', $id);
        }
        $q = $db->prepare('SELECT id FROM admins WHERE email = ? COLLATE NOCASE'); $q->execute([$email]);
        \M17\Security\Audit::event($db, $reset ? 'PASSWORD_CHANGED' : 'ACCOUNT_CREATED', null, null, (string) $q->fetchColumn());
    });
    echo $reset ? "Password updated.\n" : "Account saved.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Unable to save account. Check input (explicit role required) and private database configuration.\n"); exit(1);
}
