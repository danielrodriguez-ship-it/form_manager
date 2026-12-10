<?php
declare(strict_types=1);
namespace M17\Http;

use M17\{Config, Support};
use M17\Controllers\ApplicationsController;
use M17\Database\Connection;
use M17\Middleware\{Auth, Session};

final class Kernel
{
    public static function run(): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        try {
            umask(0077);
            $localTest = PHP_SAPI === 'cli-server' && getenv('M17_TEST_SERVER') === '1'
                && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
            // Forwarded headers are honoured only from an explicitly configured proxy address.
            $proxy = Config::env('M17_TRUSTED_PROXY');
            $viaProxy = $proxy !== '' && ($_SERVER['REMOTE_ADDR'] ?? '') === $proxy;
            if ($viaProxy && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $client = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
                if (filter_var($client, FILTER_VALIDATE_IP)) { $_SERVER['REMOTE_ADDR'] = $client; }
            }
            $https = ($_SERVER['HTTPS'] ?? '') === 'on'
                || ($viaProxy && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            if (!$https && !$localTest) {
                throw new HttpError(400, 'Se requiere HTTPS.');
            }
            $config = new Config();
            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            // Set by deploy/install.sh around snapshot, migration and code swap: reads stay available, writes wait.
            if ($method !== 'GET' && is_file($config->storage . DIRECTORY_SEPARATOR . 'MAINTENANCE')) {
                header('Retry-After: 60');
                throw new HttpError(503, 'Maintenance in progress. Your changes were not sent; try again shortly.');
            }
            $db = Connection::open();
            $session = new Session($config);
            $auth = new Auth($db, $config, $session);
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $prefix = $config->base . '/api';
            if (!is_string($path) || !str_starts_with($path, $prefix . '/') || str_contains($path, '%')) { throw new HttpError(404, 'Ruta no encontrada.'); }
            $route = substr($path, strlen($prefix));
            // Front-controller form for servers without .htaccess (AllowOverride None):
            // /sandbox/m17/api/index.php?r=/applications/<id>/lock
            if ($route === '/index.php') {
                $route = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
                if (!preg_match('~^/[A-Za-z0-9/_-]{1,200}$~D', $route) || str_contains($route, '//')) { throw new HttpError(404, 'Ruta no encontrada.'); }
            }
            if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) { throw new HttpError(405, 'Método no permitido.'); }
            if ($method !== 'GET') { $session->verifyCsrf(); }
            if ($route === '/session' && $method === 'GET') {
                $actor = $auth->current(false);
                $result = ['actor' => $actor, 'csrf_token' => $session->csrf(), 'installation' => $config->installation];
            } elseif (in_array($route, ['/auth/login', '/auth/exchange'], true) && $method === 'POST') {
                $actor = $route === '/auth/login' ? $auth->login(Request::body()) : $auth->exchange(Request::body());
                $result = ['actor' => $actor, 'csrf_token' => $session->csrf()];
            } elseif ($route === '/auth/logout' && $method === 'POST') {
                $actor = $auth->current(false);
                if ($actor) { \M17\Security\Audit::event($db, 'LOGOUT', $actor); }
                $session->reset(); $result = ['actor' => null, 'csrf_token' => $session->csrf()];
            } else {
                $actor = $auth->current();
                $controller = new ApplicationsController($db, $config, $session);
                if ($route === '/users' && $method === 'GET') { $result = (new \M17\Controllers\UsersController($db))->list($actor); }
                elseif ($route === '/users' && $method === 'POST') { $result = (new \M17\Controllers\UsersController($db))->create($actor, Request::body()); http_response_code(201); }
                elseif (preg_match('~^/users/([1-9][0-9]*)$~D', $route, $user) && $method === 'PATCH') { $result = (new \M17\Controllers\UsersController($db))->update($actor, $user[1], Request::body()); }
                elseif ($route === '/profile/password' && $method === 'POST') {
                    $auth->passwordAttempt($actor);
                    (new \M17\Controllers\UsersController($db))->passwordChange($actor, Request::body());
                    $session->reset(); $result = ['actor'=>null, 'csrf_token'=>$session->csrf()];
                }
                elseif ($route === '/schema' && $method === 'GET') {
                    $id = $_GET['application_id'] ?? null;
                    if ($id !== null && !is_string($id)) { throw new HttpError(422, 'Identificador inválido.'); }
                    $result = $controller->schema($actor, $id);
                } elseif ($route === '/applications' && $method === 'GET') { $result = $controller->list($actor); }
                elseif ($route === '/applications' && $method === 'POST') { $result = $controller->create($actor, Request::body()); http_response_code(201); }
                elseif (preg_match('~^/applications/([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})(?:/(lock|ready|reopen|sign|link|audit|pdf|owner))?$~D', $route, $m)) {
                    $id = $m[1]; $action = $m[2] ?? '';
                    $result = match ($method . ':' . $action) {
                        'GET:' => $controller->get($actor, $id),
                        'PATCH:' => $controller->patch($actor, $id, Request::body()),
                        'POST:lock' => $controller->lock($actor, $id, false),
                        'DELETE:lock' => $controller->lock($actor, $id, true),
                        'POST:ready' => $controller->transition($actor, $id, Request::body(), true),
                        'POST:reopen' => $controller->transition($actor, $id, Request::body(), false),
                        'POST:sign' => $controller->sign($actor, $id, Request::body()),
                        'POST:owner' => $controller->assignOwner($actor, $id, Request::body()),
                        'POST:link' => $controller->link($actor, $id, Request::body()),
                        'GET:audit' => $controller->audit($actor, $id),
                        'GET:pdf' => $controller->download($actor, $id),
                        default => throw new HttpError(405, 'Método no permitido.')
                    };
                } else { throw new HttpError(404, 'Ruta no encontrada.'); }
            }
            session_write_close();
            echo Support::json($result);
        } catch (HttpError $error) {
            http_response_code($error->status);
            echo Support::json(['error' => $error->getMessage(), 'details' => (object) $error->details]);
        } catch (\Throwable $error) {
            $busy = $error instanceof \PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [5, 6], true);
            http_response_code($busy ? 503 : 500);
            if ($busy) { header('Retry-After: 2'); }
            // Do not log request bodies, bearer URLs, signature images, SQL data or credentials.
            $incident = bin2hex(random_bytes(8));
            error_log('M17 incident ' . $incident . ' ' . get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine());
            echo Support::json(['error' => $busy ? 'Base de datos ocupada. Reintenta.' : 'No se pudo completar la operación.', 'incident' => $incident]);
        }
        exit;
    }
}
