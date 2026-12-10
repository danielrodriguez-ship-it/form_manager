<?php
declare(strict_types=1);
namespace M17\Middleware;

use M17\Config;
use M17\Http\HttpError;

final class Session
{
    public function __construct(private Config $config)
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '28800');
        // Ubuntu ships gc_probability=0 and its cron only cleans the default path.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_name('M17SESSION');
        session_save_path($config->directory('sessions'));
        session_set_cookie_params(['lifetime' => 0, 'path' => $config->base ?: '/',
            'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        if (!session_start()) { throw new \RuntimeException('Cannot start private session.'); }
        if (isset($_SESSION['actor']) && (time() - ($_SESSION['last_seen'] ?? 0) > 7200
            || time() - ($_SESSION['authenticated_at'] ?? 0) > 28800)) { $this->reset(); }
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        $_SESSION['nonce'] ??= bin2hex(random_bytes(32));
        $_SESSION['last_seen'] = time();
    }
    public function csrf(): string { return $_SESSION['csrf']; }
    public function verifyCsrf(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($token) || !hash_equals($this->csrf(), $token)) { throw new HttpError(403, 'CSRF inválido.'); }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if ($origin !== null && $origin !== $this->config->origin) { throw new HttpError(403, 'Origen no permitido.'); }
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') { throw new HttpError(403, 'Origen no permitido.'); }
    }
    public function login(array $actor): void
    {
        $this->reset();
        $_SESSION['actor'] = $actor;
        $_SESSION['authenticated_at'] = time();
        $_SESSION['last_seen'] = time();
    }
    public function reset(): void
    {
        $_SESSION = ['csrf' => bin2hex(random_bytes(32)), 'nonce' => bin2hex(random_bytes(32))];
        session_regenerate_id(true);
    }
    public function actor(): ?array { return $_SESSION['actor'] ?? null; }
    public function lockHash(): string
    {
        $tab = $_SERVER['HTTP_X_EDIT_SESSION'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_-]{32,128}$/D', $tab)) { throw new HttpError(422, 'Se requiere X-Edit-Session por pestaña.'); }
        return hash_hmac('sha256', $_SESSION['nonce'] . ':' . $tab, $this->config->key);
    }
}
