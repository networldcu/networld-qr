<?php
declare(strict_types=1);

// Ejecutar únicamente desde CLI, preferiblemente una vez al día.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});

try {
    App\Core\Environment::load($root . '/.env');
    $pdo = App\Core\Database::connection();
    foreach (['signup_requests','email_changes','email_verification_tokens','password_reset_tokens','activity_limits','auth_windows'] as $table){
        $pdo->exec("DELETE FROM $table WHERE expires_at<=UTC_TIMESTAMP()");
    }
    $pdo->exec("DELETE FROM scan_usage WHERE month_start<DATE_FORMAT(UTC_DATE(),'%Y-%m-01')");
    $pdo->exec('DELETE b FROM bot_daily b JOIN qr_codes q ON q.id=b.qr_id JOIN users u ON u.id=q.user_id WHERE b.day_utc<DATE_SUB(UTC_DATE(),INTERVAL u.history_days DAY)');
    // Se conserva el período de analítica de la cuenta y, como mínimo, el mes actual
    // para que la cuota mensual siga calculándose correctamente.
    $sqlScans = "DELETE s FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id JOIN users u ON u.id=q.user_id WHERE s.scanned_at < LEAST(DATE_SUB(UTC_TIMESTAMP(), INTERVAL u.history_days DAY), STR_TO_DATE(DATE_FORMAT(UTC_DATE(),'%Y-%m-01'),'%Y-%m-%d'))";
    $deletedScans = $pdo->exec($sqlScans);
    $sqlDaily = "DELETE d FROM daily_statistics d JOIN qr_codes q ON q.id=d.qr_id JOIN users u ON u.id=q.user_id WHERE d.stat_date < LEAST(DATE_SUB(UTC_DATE(), INTERVAL u.history_days DAY), STR_TO_DATE(DATE_FORMAT(UTC_DATE(),'%Y-%m-01'),'%Y-%m-%d'))";
    $deletedDaily = $pdo->exec($sqlDaily);
    $sqlVisitors = "DELETE v FROM qr_daily_visitors v JOIN qr_codes q ON q.id=v.qr_id JOIN users u ON u.id=q.user_id WHERE v.visit_date < LEAST(DATE_SUB(UTC_DATE(), INTERVAL u.history_days DAY), STR_TO_DATE(DATE_FORMAT(UTC_DATE(),'%Y-%m-01'),'%Y-%m-%d'))";
    $deletedVisitors = $pdo->exec($sqlVisitors);
    echo 'NETWORLD QR: limpieza completada. Escaneos eliminados: ' . (int)$deletedScans . '; estadísticas diarias eliminadas: ' . (int)$deletedDaily . '; visitantes aproximados eliminados: ' . (int)$deletedVisitors . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'NETWORLD QR: error en limpieza: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
