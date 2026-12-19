<?php
declare(strict_types=1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});
$requestPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$configured=file_exists($root.'/.env') || is_link($root.'/.env');
$sealed=is_file($root.'/storage/installed.lock');
if (!$configured && $sealed) {
    http_response_code(503);
    header('Cache-Control: no-store');
    exit('El sitio ya fue instalado. Pide al administrador que restaure la configuración original.');
}
if ($requestPath==='/install') {
    if ($configured) { http_response_code(404); exit('Ruta no disponible.'); }
    (new App\Controllers\InstallController())->run($root);
    return;
}
if ($requestPath==='/' && !$configured) {
    header('Location: /install',true,302);
    return;
}
try {
    App\Core\Environment::load($root . '/.env');
} catch (RuntimeException $e) {
    http_response_code(500); error_log('[NETWORLD QR] ' . $e->getMessage()); exit('La aplicación no está configurada.');
}
$app = require $root . '/config/app.php';
date_default_timezone_set($app['timezone']);
ini_set('display_errors', $app['debug'] ? '1' : '0'); error_reporting(E_ALL);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
define('NW_CSP_NONCE',base64_encode(random_bytes(18)));
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-".NW_CSP_NONCE."'");
header('Cache-Control: no-store, max-age=0');
if (str_starts_with($app['url'], 'https://')) header('Strict-Transport-Security: max-age=31536000');
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    if (App\Controllers\PublicLinkController::dispatch($_SERVER['HTTP_HOST'] ?? '', $method, $uri, $app['url'])) return;
    if (preg_match('~^/p/(' . App\Services\PublicPages::CODE . ')$~D', $requestPath ?? '', $matches)) {
        App\Controllers\PageController::show($matches[1], $method, $app['version']);
        return;
    }
    App\Core\Security::startSession();
    $router = require $root . '/routes/web.php';
    $router->dispatch($method, $uri);
} catch (Throwable $e) {
    error_log('[NETWORLD QR] Unhandled: ' . $e->getMessage());
    http_response_code(500);
    echo $app['debug'] ? 'Error interno: ' . App\Core\Security::e($e->getMessage()) : 'Ha ocurrido un error interno. Inténtalo más tarde.';
}
