<?php
declare(strict_types=1);
namespace M17\Repositories;

use M17\{Config, Support};
use M17\Http\HttpError;

final class Applications
{
    public function __construct(public readonly \PDO $db, private Config $config) {}
    public function get(string $id): array
    {
        $q = $this->db->prepare('SELECT a.*, f.form_version_id, v.contract_sha256, o.owner_user_id, o.version AS ownership_version FROM applications a
            JOIN case_ownership o ON o.application_id = a.id
            JOIN application_forms f ON f.application_id = a.id
            JOIN form_versions v ON v.id = f.form_version_id WHERE a.id = ?');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row) { throw new HttpError(404, 'Solicitud no encontrada.'); }
        return $row;
    }
    public function audit(string $id, array $actor, string $action, array $diff = []): void
    {
        if (in_array($action, ['CREATED', 'UPDATED'], true)) { $diff = \M17\Security\Audit::changes($diff); }
        $this->db->prepare('INSERT INTO audit_logs(application_id, actor_type, actor_id, action, diff_json) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $actor['type'], $actor['id'], $action, Support::json((object) $diff)]);
    }
    public function link(string $id, array $actor, bool $rotate = false): array
    {
        $q = $this->db->prepare('SELECT token_ciphertext, expires_at FROM access_tokens WHERE application_id = ? AND revoked_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1');
        $q->execute([$id, Support::now()]);
        $existing = $q->fetch();
        $key = hash_hkdf('sha256', $this->config->key, 32, 'm17-link-encryption');
        if ($existing && !$rotate && $existing['token_ciphertext']) {
            $bytes = base64_decode($existing['token_ciphertext'], true);
            $raw = $bytes === false ? false : openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $key,
                OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $id);
            if ($raw === false) { throw new \RuntimeException('Cannot decrypt access link.'); }
            return ['url' => $this->config->url . '/#/apply/' . $raw, 'expires_at' => $existing['expires_at']];
        }
        $revoked = $this->db->prepare('UPDATE access_tokens SET revoked_at = ? WHERE application_id = ? AND revoked_at IS NULL');
        $revoked->execute([Support::now(), $id]);
        if ($revoked->rowCount() > 0) { $this->audit($id, $actor, 'TOKEN_REVOKED'); }
        $raw = bin2hex(random_bytes(32));
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt($raw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $id);
        if ($ciphertext === false) { throw new \RuntimeException('Cannot encrypt access link.'); }
        $expires = gmdate('Y-m-d\TH:i:s', time() + 30 * 86400) . '.000Z';
        $this->db->prepare('INSERT INTO access_tokens(application_id, token_hash, token_ciphertext, expires_at) VALUES (?, ?, ?, ?)')
            ->execute([$id, hash_hmac('sha256', $raw, $this->config->key), base64_encode($iv . $tag . $ciphertext), $expires]);
        $this->audit($id, $actor, 'TOKEN_ISSUED', ['expires_at' => $expires]);
        return ['url' => $this->config->url . '/#/apply/' . $raw, 'expires_at' => $expires];
    }
    public static function diff(mixed $old, mixed $new, string $path = ''): array
    {
        // Structural changes (declaring "no records", adding or removing a blank record) are real
        // answers: record the row count so they are saved and audited even with no leaf change.
        $rows = static fn (mixed $v): ?array => is_array($v) ? ['rows' => count($v)] : null;
        $structure = (is_array($old) || is_array($new)) && $rows($old) !== $rows($new)
            ? [$path => ['before' => $rows($old), 'after' => $rows($new)]] : [];
        if (is_array($old) || is_array($new)) {
            $old = is_array($old) ? $old : []; $new = is_array($new) ? $new : [];
            $result = $structure;
            for ($i = 0; $i < max(count($old), count($new)); $i++) {
                $result = array_merge($result, self::diff($old[$i] ?? new \stdClass(), $new[$i] ?? new \stdClass(), $path . '.' . $i));
            }
            return $result;
        }
        if ($old === null && $new instanceof \stdClass) { $old = new \stdClass(); }
        if ($new === null && $old instanceof \stdClass) { $new = new \stdClass(); }
        if ($old instanceof \stdClass && $new instanceof \stdClass) {
            $result = [];
            foreach (array_unique([...array_keys(get_object_vars($old)), ...array_keys(get_object_vars($new))]) as $key) {
                $result = array_merge($result, self::diff($old->$key ?? null, $new->$key ?? null, ltrim($path . '.' . $key, '.')));
            }
            return $result;
        }
        if (Support::json($old) === Support::json($new)) { return []; }
        // Append-only log written on every autosave: long texts are summarised, not copied.
        $compact = static fn (mixed $v): mixed => is_string($v) && mb_strlen($v) > 500
            ? ['length' => mb_strlen($v), 'sha256' => hash('sha256', $v), 'preview' => mb_substr($v, 0, 200)] : $v;
        return [$path => ['before' => $compact($old), 'after' => $compact($new)]];
    }
}
