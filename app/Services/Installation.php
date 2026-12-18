<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;

final class Installation
{
    public static function checks(string $root): array
    {
        return [
            'PHP 8.1 o superior'=>PHP_VERSION_ID>=80100,
            'PDO MySQL'=>extension_loaded('pdo_mysql'),
            'Ctype'=>extension_loaded('ctype'),
            'OpenSSL'=>extension_loaded('openssl'),
            'Fileinfo'=>extension_loaded('fileinfo'),
            'mbstring'=>extension_loaded('mbstring'),
            'Escritura de configuración'=>is_writable($root) && is_writable($root.'/storage'),
        ];
    }

    public static function ownershipCode(string $root): string
    {
        $path=$root.'/storage/instalacion.txt';
        if (is_link($path) || is_file($root.'/.env') || is_file($root.'/storage/installed.lock')) return '';
        if (!file_exists($path)) {
            $code=bin2hex(random_bytes(16)).PHP_EOL;
            $mask=umask(0077);
            try { $file=@fopen($path,'xb'); }
            finally { umask($mask); }
            if ($file) {
                $ok=fwrite($file,$code)===strlen($code);
                fclose($file);
                if (!$ok) { @unlink($path); return ''; }
            }
        }
        $code=trim((string)@file_get_contents($path));
        return preg_match('/^[a-f0-9]{32}$/D',$code)?$code:'';
    }

    public static function checkDatabase(array $settings,bool $create): void
    {
        try {
            $db=self::connect($settings);
        } catch (\PDOException $e) {
            if (!$create || (int)($e->errorInfo[1]??0)!==1049) throw $e;
            $name=$settings['database'];
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$name)) throw new DomainException('Nombre de base no válido.');
            $server=self::connect($settings,false);
            $tick=chr(96);
            $server->exec("CREATE DATABASE ".$tick.$name.$tick." CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $db=self::connect($settings);
        }
        self::requireBlank($db);
    }

    public static function connect(array $settings,bool $select=true): PDO
    {
        return new PDO('mysql:host='.$settings['host'].';port='.$settings['port'].($select?';dbname='.$settings['database']:'').';charset=utf8mb4',
            $settings['username'],$settings['password'], [
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS=>true,
            ]);
    }

    public static function requireBlank(PDO $db): void
    {
        if ($db->query('SHOW FULL TABLES')->fetch()) throw new DomainException('Selecciona una base de datos vacía. Para actualizar una instalación, utiliza las migraciones de su versión.');
    }

    public static function complete(string $root,array $settings,array $site,array $admin): void
    {
        $lock=fopen($root.'/storage/.install.lock','c');
        if (!$lock) throw new DomainException('El servidor no puede preparar la instalación.');
        $file=null;$db=null;$databaseLock=false;$schemaStarted=false;$knownTables=[];
        $lockName=hash('sha256','networld-qr-install:'.$settings['database']);
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) throw new DomainException('Ya hay una instalación en curso.');
            clearstatcache();
            if (file_exists($root.'/.env') || is_link($root.'/.env') || is_file($root.'/storage/installed.lock')) throw new DomainException('La instalación ya está configurada.');
            $db=self::connect($settings);
            $query=$db->prepare('SELECT GET_LOCK(?,0)');
            $query->execute([$lockName]);
            $databaseLock=(int)$query->fetchColumn()===1;
            if (!$databaseLock) throw new DomainException('Ya hay una instalación usando esa base.');
            self::requireBlank($db);

            $migrations=glob($root.'/database/migrations/*.sql')?:[];
            sort($migrations,SORT_STRING);
            if (!$migrations) throw new DomainException('Faltan los archivos de base de datos del paquete.');
            $scripts=[];
            foreach($migrations as $migration) {
                $sql=file_get_contents($migration);
                if ($sql===false) throw new DomainException('No se pudo leer una migración del paquete.');
                preg_match_all('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-z0-9_]+)`?/i',$sql,$matches);
                $knownTables=array_merge($knownTables,$matches[1]);
                $scripts[basename($migration)]=$sql;
            }
            $file=tempnam($root,'.nwqr-install-');
            if (!$file || !chmod($file,0600)) throw new DomainException('El servidor no puede preparar el archivo de configuración.');
            $env=[
                'APP_NAME'=>$site['name'],'APP_ENV'=>'production','APP_DEBUG'=>'false','APP_URL'=>$site['url'],
                'APP_KEY'=>bin2hex(random_bytes(32)),'APP_TIMEZONE'=>$site['timezone'],
                'DB_HOST'=>$settings['host'],'DB_PORT'=>$settings['port'],'DB_DATABASE'=>$settings['database'],
                'DB_USERNAME'=>$settings['username'],'DB_PASSWORD'=>$settings['password'],
                'MAIL_FROM_ADDRESS'=>$admin['email'],'MAIL_FROM_NAME'=>$site['name'],
            ];
            $contents='';
            foreach($env as $key=>$value)$contents.=$key.'="'.addcslashes((string)$value,"\\\"\r\n\t").'"'.PHP_EOL;
            if (file_put_contents($file,$contents)!==strlen($contents)) throw new DomainException('No se pudo guardar la configuración.');

            $schemaStarted=true;
            // The driver sends each trusted migration as a sequence, rather than preparing a multi-statement query.
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,true);
            foreach($scripts as $filename=>$sql) {
                try {
                    $query=$db->query($sql);
                    while ($query->nextRowset()) { /* Consume results and surface errors in later statements. */ }
                    $query->closeCursor();
                } catch (\PDOException $error) {
                    error_log('[NETWORLD QR instalador] '.$filename.' · '.$error->getCode());
                    throw $error;
                }
            }
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
            $db->beginTransaction();
            $db->prepare("INSERT INTO users (email,password_hash,full_name,role,status,email_verified_at)
                VALUES (?,?,?,'admin','active',UTC_TIMESTAMP())")->execute([
                    $admin['email'],password_hash($admin['password'],PASSWORD_DEFAULT),$admin['name'],
                ]);
            $id=(int)$db->lastInsertId();
            $db->prepare('INSERT INTO user_profiles (user_id,display_name) VALUES (?,?)')->execute([$id,$admin['name']]);
            Branding::save($db,['name'=>$site['name']]);
            $db->commit();
            clearstatcache();
            if (file_exists($root.'/.env') || is_link($root.'/.env') || !rename($file,$root.'/.env')) {
                throw new DomainException('No se pudo publicar el archivo de configuración.');
            }
            $file=null;
            if (@file_put_contents($root.'/storage/installed.lock',gmdate('c'),LOCK_EX)===false) {
                error_log('[Personal] No se pudo escribir el bloqueo adicional del instalador.');
            }
            @unlink($root.'/storage/instalacion.txt');
            @unlink($root.'/storage/install.key');
        } catch (\Throwable $error) {
            if ($db && $db->inTransaction()) $db->rollBack();
            if ($schemaStarted && $db && !is_file($root.'/.env')) {
                try {
                    $db->exec('SET FOREIGN_KEY_CHECKS=0');
                    foreach(array_unique($knownTables) as $table)$db->exec('DROP TABLE IF EXISTS `'.$table.'`');
                } catch (\Throwable $cleanup) {
                    error_log('[NETWORLD QR instalador] Limpieza: '.$cleanup->getCode());
                } finally {
                    $db->exec('SET FOREIGN_KEY_CHECKS=1');
                }
            }
            throw $error;
        } finally {
            if (is_string($file) && is_file($file)) @unlink($file);
            if ($databaseLock && $db) {
                $query=$db->prepare('SELECT RELEASE_LOCK(?)');
                $query->execute([$lockName]);
            }
            fclose($lock);
        }
    }
}
