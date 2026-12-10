<?php
declare(strict_types=1);
require __DIR__ . '/../app/vendor/autoload.php';

use M17\Config;
use M17\Form\Contract;
use M17\Middleware\Auth;
use M17\Security\{Password, Audit};

$checks = 0;
function ensure(bool $condition, string $name): void {
    global $checks;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $name); }
    $checks++; echo "PASS: $name\n";
}
// Case access is decided by Security\Identity (the legacy Auth::application helper was removed).
$account = static fn (string $role): array => ['type' => 'OFFICER', 'id' => '1', 'user_id' => '1', 'organization_id' => 1, 'role' => $role];
foreach ([[], ['type' => 'NEW_ROLE', 'id' => '1'], $account('NEW_ROLE'), $account('PROVIDER'), ['type' => 'APPLICANT', 'application_id' => 'other']] as $actor) {
    $denied = false;
    try { M17\Security\Identity::cases($actor); } catch (M17\Http\HttpError $e) { $denied = $e->status === 403; }
    ensure($denied, 'unknown, provider or link actor has no general case scope');
}
foreach ([$account('PROVIDER'), $account('OFFERER'), ['type' => 'APPLICANT', 'id' => '1']] as $actor) {
    $denied = false;
    try { Auth::officer($actor); } catch (M17\Http\HttpError $e) { $denied = $e->status === 403; }
    ensure($denied, 'only ADMIN performs officer actions');
}
M17\Security\Identity::cases($account('ADMIN')); M17\Security\Identity::cases($account('OFFERER'));
M17\Security\Identity::manager($account('PROVIDER')); Auth::officer($account('ADMIN'));
ensure(true, 'existing roles retain their authorized scope');
$password = bin2hex(random_bytes(24));
$hash = Password::hash($password);
ensure(password_verify($password, $hash), 'password hashing accepts correct password');
ensure(!password_verify($password, Password::dummyHash()), 'dummy password never authenticates an unknown account');
ensure(password_get_info($hash)['options'] === password_get_info(Password::dummyHash())['options'], 'dummy verification uses the same cost');
$changes = Audit::changes(['q19' => ['before' => 'private text', 'after' => str_repeat('private', 500)],
    'q2' => ['before' => ['rows' => 1], 'after' => ['rows' => 2]]]);
ensure(!str_contains(json_encode($changes), 'private'), 'new audit changes contain no answer text');
ensure($changes['q2']['after']['rows'] === 2, 'audit preserves table structural changes');
$contract = new Contract();
ensure(count($contract->schema()['properties']) === 24, 'published M17 still has 24 questions');
ensure($contract->schema() === json_decode(file_get_contents(__DIR__ . '/../app/schema/m17.schema.json'), true), 'published schema preserves the existing answers contract');
$failed = false;
try { new Contract('../outside'); } catch (RuntimeException) { $failed = true; }
ensure($failed, 'form registry rejects file paths');
$failed = false;
try { new Contract('m17-v1', str_repeat('0', 64)); } catch (RuntimeException) { $failed = true; }
ensure($failed, 'case contract hash must match the release');

$keys = ['CCA_STORAGE', 'APP_AUTH_KEY', 'APP_URL', 'APP_NAME', 'APP_LOCALE', 'APP_TIMEZONE'];
$previous = array_combine($keys, array_map('getenv', $keys));
$storage = sys_get_temp_dir() . '/m17-foundations-' . bin2hex(random_bytes(8)); mkdir($storage, 0700);
try {
    putenv('CCA_STORAGE=' . $storage); putenv('APP_AUTH_KEY=' . bin2hex(random_bytes(32)));
    putenv('APP_URL=https://example.test/portal/client'); putenv('APP_NAME=Client Forms');
    putenv('APP_LOCALE=en-US'); putenv('APP_TIMEZONE=America/Bogota');
    $config = new Config();
    ensure($config->base === '/portal/client' && $config->origin === 'https://example.test', 'installation derives its base from the canonical URL');
    ensure($config->installation['name'] === 'Client Forms' && $config->installation['timezone'] === 'America/Bogota', 'installation presentation configured');
    ensure(!str_contains(json_encode($config->installation), $config->key) && !str_contains(json_encode($config->installation), $storage), 'public configuration excludes secrets and storage');
    foreach (['http://example.test/x', 'https://example.test/a/../b', 'https://example.test/%2e', 'https://example.test/x?foo=1'] as $url) {
        putenv('APP_URL=' . $url); $failed = false;
        try { new Config(); } catch (RuntimeException) { $failed = true; }
        ensure($failed, 'invalid canonical URL rejected');
    }
} finally {
    foreach ($previous as $name => $value) { putenv($value === false ? $name : $name . '=' . $value); }
    rmdir($storage);
}
echo "$checks foundation checks passed.\n";
