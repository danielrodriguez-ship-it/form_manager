<?php
declare(strict_types=1);
// Local test harness only, outside the deployable public tree. No auth bypass.
if (PHP_SAPI !== 'cli-server' || getenv('M17_TEST_SERVER') !== '1') { http_response_code(404); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = parse_url(getenv('APP_URL'), PHP_URL_PATH) ?: '';
if (str_starts_with($path, $base . '/api/')) { require __DIR__ . '/../app/public/api/index.php'; }
else { http_response_code(404); }
