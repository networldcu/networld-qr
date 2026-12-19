<?php
declare(strict_types=1);
/** NETWORLD QR production preflight. Run: php bin/health-check.php */
$root = dirname(__DIR__);
require $root . '/app/Core/Environment.php';
require $root . '/app/Services/ShortLinks.php';
use App\Core\Environment;
$failures = 0;
$check = static function(string $label, bool $ok, string $detail = '') use (&$failures): void {
    echo ($ok ? '[OK] ' : '[ERROR] ') . $label . ($detail !== '' ? ' — '.$detail : '') . PHP_EOL;
    if (!$ok) $failures++;
};
$check('PHP 8.1 o superior', PHP_VERSION_ID >= 80100, PHP_VERSION);
$check('Extensión PDO', extension_loaded('pdo'));
$check('Controlador PDO MySQL', extension_loaded('pdo_mysql'));
$check('Extensión OpenSSL', extension_loaded('openssl'));
$check('Extensión mbstring', extension_loaded('mbstring'));
$check('Extensión Fileinfo', extension_loaded('fileinfo'));
$check('Archivo .env', is_file($root.'/.env') && is_readable($root.'/.env'));
if (is_file($root.'/.env')) {
    try {
        Environment::load($root.'/.env');
        $key = (string)($_ENV['APP_KEY'] ?? '');
        $check('APP_KEY configurada', strlen($key) >= 32, strlen($key) >= 32 ? 'longitud suficiente' : 'usa una clave aleatoria de al menos 32 caracteres');
        try {
            $app=require $root.'/config/app.php';
            App\Services\ShortLinks::primaryAuthority($app['url']);
            $check('APP_URL configurada',true);
        } catch (InvalidArgumentException $error) {
            $check('APP_URL configurada',false,$error->getMessage());
        }
        if (extension_loaded('pdo_mysql')) {
            try {
                $db = require $root . '/config/database.php';
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'], $db['database'], $db['charset']);
                $pdo = new PDO($dsn, $db['username'], $db['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
                $check('Conexión MariaDB/MySQL', true);
                $required = ['signup_requests','email_changes','scan_usage','bot_daily','activity_limits','auth_windows', 'platform_link_domains', 'platform_link_settings', 'system_settings', 'users', 'audit_logs', 'email_verification_tokens', 'link_batches', 'password_reset_tokens', 'public_pages', 'qr_campaigns', 'qr_codes', 'daily_statistics', 'qr_daily_visitors', 'qr_destinations', 'qr_scans', 'short_links', 'link_batch_items', 'link_daily_channels', 'link_daily_clicks', 'link_qr_routes', 'link_daily_qr_scans', 'platform_link_assignments', 'user_profiles'];
                $missing = [];
                $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
                foreach ($required as $table) {
                    $q->execute([$table]);
                    if (!(int)$q->fetchColumn()) $missing[] = $table;
                }
                $check('Esquema de base de datos', !$missing, $missing ? 'faltan tablas: '.implode(', ',$missing) : 'tablas principales presentes');
                $requiredColumns = ['terms_accepted_at','terms_version','privacy_accepted_at','privacy_version','session_version','max_static_qr','can_design','can_analytics','max_links'];
                $missingColumns = [];
                $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name=?");
                foreach ($requiredColumns as $column) { $columnCheck->execute([$column]); if (!(int)$columnCheck->fetchColumn()) $missingColumns[] = $column; }
                $check('Documentos legales y sesiones', !$missingColumns, $missingColumns ? 'faltan columnas en users: '.implode(', ',$missingColumns).' — comprueba las migraciones 010 y 024' : 'campos de aceptación y sesión presentes');
            } catch (Throwable $e) {
                $check('Conexión MariaDB/MySQL', false, $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        $check('Lectura de .env', false, $e->getMessage());
    }
}
echo PHP_EOL . ($failures ? 'Resultado: '.$failures.' comprobación(es) requieren atención.' : 'Resultado: comprobaciones superadas.') . PHP_EOL;
exit($failures ? 1 : 0);
