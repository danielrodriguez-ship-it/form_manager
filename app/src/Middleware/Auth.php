<?php
declare(strict_types=1);
namespace M17\Middleware;

use M17\{Config, Support};
use M17\Http\{HttpError, Request};
use M17\Security\Audit;
use M17\Security\Identity;

final class Auth
{
    public function __construct(private \PDO $db, private Config $config, private Session $session) {}
    public function current(bool $required = true): ?array
    {
        $actor = $this->session->actor();
        if ($actor && (!empty($actor['user_id']) || $actor['type'] === 'OFFICER')) {
            $fresh = Identity::actor($this->db, (string)($actor['user_id'] ?? $actor['id']));
            $actor = $fresh && $fresh['auth_version'] === $actor['auth_version'] ? $fresh : null;
        } elseif ($actor && $actor['type'] === 'APPLICANT') {
            $q = $this->db->prepare('SELECT id FROM access_tokens WHERE id = ? AND application_id = ? AND revoked_at IS NULL AND expires_at > ?');
            $q->execute([$actor['id'], $actor['application_id'], Support::now()]);
            if (!$q->fetchColumn()) { $actor = null; }
        } else {
            $actor = null;
        }
        if (!$actor) {
            if ($this->session->actor()) {
                Audit::event($this->db, 'SESSION_INVALIDATED', $this->session->actor());
                $this->session->reset();
            }
            if ($required) { throw new HttpError(401, 'Sesión requerida o vencida.'); }
        }
        return $actor;
    }
    public static function officer(array $actor): void
    { if (($actor['type'] ?? '') !== 'OFFICER' || (isset($actor['role']) && $actor['role'] !== 'ADMIN')) { throw new HttpError(403, 'Acción exclusiva del Oficial.'); } }
    // Case access is decided only by Security\Identity::application (owner, role, organization, link).
    public function passwordAttempt(array $actor): void
    { $this->throttle('password-change', (string)($actor['user_id'] ?? $actor['id'])); }
    private function throttle(string $scope, string $identity): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $blocked = Support::transaction($this->db, function () use ($scope, $identity, $ip): bool {
            $this->db->prepare('DELETE FROM auth_throttles WHERE window_started < ?')->execute([time() - 900]);
            $blocked = false;
            foreach ([$scope . ':ip:' . $ip => 60, $scope . ':identity:' . $identity => 10] as $value => $limit) {
                $key = hash_hmac('sha256', $value, $this->config->key);
                $q = $this->db->prepare('INSERT INTO auth_throttles(bucket_hash, attempts, window_started) VALUES (?, 1, ?)
                    ON CONFLICT(bucket_hash) DO UPDATE SET attempts = attempts + 1 RETURNING attempts');
                $q->execute([$key, time()]);
                $blocked = (int) $q->fetchColumn() > $limit || $blocked;
                $q->closeCursor();
            }
            return $blocked;
        });
        if ($blocked) {
            Audit::event($this->db, 'AUTH_THROTTLED', null, hash_hmac('sha256', $scope . ':' . $identity, $this->config->key));
            header('Retry-After: 900'); throw new HttpError(429, 'Demasiados intentos. Inténtalo más tarde.');
        }
    }
    public function login(\stdClass $body): array
    {
        Request::keys($body, ['email', 'password']);
        $email = Request::email($body->email ?? null);
        $password = $body->password ?? null;
        if (!is_string($password) || strlen($password) > 1024) { throw new HttpError(422, 'Credenciales inválidas.'); }
        $this->throttle('login', strtolower($email));
        $q = $this->db->prepare('SELECT id, password_hash, auth_version FROM admins WHERE email = ? COLLATE NOCASE');
        $q->execute([$email]);
        $admin = $q->fetch();
        // Comparable cost for an unknown address: same algorithm as stored officer hashes.
        $hash = $admin ? $admin['password_hash'] : \M17\Security\Password::dummyHash();
        $valid = password_verify($password, $hash);
        $actor = $admin ? Identity::actor($this->db, (string)$admin['id']) : null;
        if (!$valid || !$actor) {
            Audit::event($this->db, 'LOGIN_FAILED', null, hash_hmac('sha256', 'login:' . strtolower($email), $this->config->key));
            throw new HttpError(401, 'Credenciales inválidas.');
        }
        $this->session->login($actor);
        Audit::event($this->db, 'LOGIN_SUCCEEDED', $actor);
        return $actor;
    }
    public function exchange(\stdClass $body): array
    {
        Request::keys($body, ['token']);
        $raw = $body->token ?? null;
        if (!is_string($raw) || !preg_match('/^[a-f0-9]{64}$/D', $raw)) { throw new HttpError(401, 'Enlace inválido o vencido.'); }
        $hash = hash_hmac('sha256', $raw, $this->config->key);
        $this->throttle('exchange', $hash);
        $q = $this->db->prepare('SELECT id, application_id FROM access_tokens WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > ?');
        $q->execute([$hash, Support::now()]);
        $token = $q->fetch();
        if (!$token) { Audit::event($this->db, 'LINK_REJECTED'); throw new HttpError(401, 'Enlace inválido o vencido.'); }
        $actor = ['type' => 'APPLICANT', 'id' => (string) $token['id'], 'application_id' => $token['application_id']];
        $this->session->login($actor);
        Audit::event($this->db, 'LINK_EXCHANGED', $actor);
        return $actor;
    }
}
