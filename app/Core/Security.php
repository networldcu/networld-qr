<?php
declare(strict_types=1);
namespace App\Core;

final class Security
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $app = require dirname(__DIR__, 2) . '/config/app.php';
        $secure = str_starts_with($app['url'], 'https://');
        session_name('NWPERSONALSESSID');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure,
            'httponly' => true, 'samesite' => 'Lax'
        ]);
        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verifyCsrf(): void
    {
        self::startSession();
        $sent = $_POST['_csrf'] ?? '';
        if (!is_string($sent) || !isset($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $sent)) {
            http_response_code(419);
            exit('Solicitud no válida. Recarga la página e inténtalo nuevamente.');
        }
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
