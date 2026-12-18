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
    // Se conserva el período de analítica del plan y, como mínimo, el mes actual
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
