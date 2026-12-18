<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

final class LegalDocuments
{
    public const TERMS_KEY = 'legal_terms';
    public const PRIVACY_KEY = 'legal_privacy';

    public static function defaults(): array
    {
        return [
            'terms'=>['title'=>'Condiciones de uso','body'=>'Usa esta instalación solo para contenido y destinos autorizados. No compartas enlaces fraudulentos, dañinos o que vulneren derechos de terceros. El administrador puede limitar el uso, moderar contenido y suspender cuentas.'],
            'privacy'=>['title'=>'Privacidad','body'=>'Se guardan el nombre, el correo y el contenido necesario para gestionar tus códigos y enlaces. El administrador puede revisar los códigos. Las estadísticas pueden incluir fechas, dispositivo, fuente y un identificador diario derivado de la IP y el navegador. Los códigos Wi-Fi descargados revelan la clave a quien los lea. Solicita al administrador cualquier cambio o eliminación de datos.']
        ];
    }

    public static function all(): array
    {
        $docs = self::defaults();
        try {
            $stmt = Database::connection()->prepare('SELECT setting_key,setting_value FROM system_settings WHERE setting_key IN (?,?)');
            $stmt->execute([self::TERMS_KEY, self::PRIVACY_KEY]);
            foreach ($stmt->fetchAll() as $row) {
                $key = $row['setting_key'] === self::TERMS_KEY ? 'terms' : 'privacy';
                $decoded = json_decode((string)$row['setting_value'], true);
                if (is_array($decoded) && isset($decoded['title'], $decoded['body']) && trim((string)$decoded['body']) !== '') {
                    $docs[$key] = ['title'=>(string)$decoded['title'], 'body'=>(string)$decoded['body']];
                }
            }
        } catch (\Throwable $e) {
            error_log('[NETWORLD QR legal documents] '.$e->getMessage());
        }
        foreach ($docs as $key => $doc) $docs[$key]['version'] = self::version($doc['body'], $doc['title']);
        return $docs;
    }

    public static function version(string $body, string $title = ''): string
    {
        return substr(hash('sha256', trim($title)."\n".trim($body)), 0, 16);
    }

    public static function save(string $key, string $title, string $body): void
    {
        $setting = $key === 'terms' ? self::TERMS_KEY : self::PRIVACY_KEY;
        $value = json_encode(['title'=>$title, 'body'=>$body], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $stmt = Database::connection()->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $stmt->execute([$setting, $value]);
    }
}
