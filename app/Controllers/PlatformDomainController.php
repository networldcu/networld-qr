<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\PlatformDomains;
use App\Services\ShortLinks;
use DomainException;
use PDOException;

final class PlatformDomainController extends Controller
{
    private const PAGE = '/admin/enlaces/dominio-predeterminado';

    public function index(): void
    {
        $this->requireAdmin();
        $db = Database::connection();
        $domains = $db->query('SELECT g.id,g.hostname,g.challenge,g.is_active,g.is_available,
            (SELECT COUNT(*) FROM platform_link_assignments a JOIN short_links l ON l.id=a.link_id
             WHERE a.domain_id=g.id AND l.deleted_at IS NULL) link_count
            FROM platform_link_domains g ORDER BY g.hostname')->fetchAll();
        $this->render('links/platform-domains', [
            'title'=>'Dominio predeterminado','platformSettings'=>PlatformDomains::settings($db),'platformDomains'=>$domains,
        ]);
    }

    public function save(): void
    {
        $admin = $this->requireAdmin();
        Security::verifyCsrf();
        $db = Database::connection();
        $operation = $this->post('operation');
        $id = filter_var($_POST['domain_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        try {
            if ($operation !== 'add' && $id === false) {
                throw new DomainException('Elige un dominio válido.');
            }
            if ($operation === 'activate') {
                $domain = PlatformDomains::find($db,$id);
                if (!$domain || !isset($_POST['https_confirmed']) ||
                    !ShortLinks::hasDomainProof($domain['hostname'],$domain['challenge'])) {
                    throw new DomainException('Comprueba el TXT y confirma la prueba HTTPS antes de activar el dominio.');
                }
            }
            $db->beginTransaction();
            PlatformDomains::lockSettings($db);
            if ($operation === 'add') {
                $hostname = ShortLinks::hostname($this->post('hostname'));
                $app = require dirname(__DIR__,2) . '/config/app.php';
                if ($hostname === strtolower((string)parse_url($app['url'],PHP_URL_HOST))) {
                    throw new DomainException('Este es el dominio principal del panel. Introduce otro dominio.');
                }
                $db->prepare('INSERT INTO platform_link_domains (hostname,challenge) VALUES (?,?)')
                    ->execute([$hostname,bin2hex(random_bytes(16))]);
                $id = (int)$db->lastInsertId();
            } elseif ($operation === 'activate') {
                $db->prepare('UPDATE platform_link_domains SET is_active=1,is_available=1 WHERE id=? AND is_active=0')->execute([$id]);
            } elseif ($operation === 'configure') {
                if ($id === PlatformDomains::PRIMARY) {
                    $settings = PlatformDomains::settings($db);
                    if ($settings['primary_state'] === 'disabled') {
                        throw new DomainException('Activa la disponibilidad del dominio principal antes de seleccionarlo.');
                    }
                    $db->exec("UPDATE platform_link_settings SET default_domain_id=NULL,primary_state='default' WHERE id=1");
                } else {
                    $domain = PlatformDomains::find($db,$id);
                    if (!$domain || !$domain['is_active'] || !$domain['is_available']) {
                        throw new DomainException('Elige un dominio verificado y disponible.');
                    }
                    $db->prepare("UPDATE platform_link_settings SET default_domain_id=?,
                        primary_state=CASE WHEN primary_state='default' THEN 'available' ELSE primary_state END WHERE id=1")
                        ->execute([$id]);
                }
            } elseif (in_array($operation,['enable','disable'],true)) {
                $this->setAvailability($db,$id,$operation === 'enable');
            } else {
                throw new DomainException('Operación no válida.');
            }
            ShortLinks::audit($db,(int)$admin['id'],'admin.platform_link_domain.'.$operation,'platform_link_domain',$id);
            $db->commit();
            $this->flash('success', match ($operation) {
                'add'=>'Dominio registrado. Publica el TXT y configura HTTPS.',
                'activate'=>'Dominio activo. Ya puedes elegirlo como predeterminado.',
                'configure'=>'Dominio predeterminado guardado.',
                'enable'=>'Dominio disponible para nuevas altas cuando lo elijas como predeterminado.',
                default=>'Dominio fuera de las nuevas altas. Las direcciones publicadas siguen asociadas a este dominio.',
            });
        } catch (DomainException $error) {
            if ($db->inTransaction()) $db->rollBack();
            $this->flash('warning',$error->getMessage());
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ((int)($error->errorInfo[1] ?? 0) !== 1062) throw $error;
            $this->flash('warning','Ese dominio ya está registrado.');
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->redirect(self::PAGE);
    }

    private function setAvailability(\PDO $db, int $id, bool $available): void
    {
        if ($id === PlatformDomains::PRIMARY) {
            if ($available) {
                $db->exec("UPDATE platform_link_settings SET primary_state='available' WHERE id=1 AND primary_state='disabled'");
            } else {
                $db->exec("UPDATE platform_link_settings SET primary_state='disabled' WHERE id=1");
            }
            return;
        }
        $domain = PlatformDomains::find($db,$id);
        if (!$domain || !$domain['is_active']) {
            throw new DomainException('Verifica el dominio antes de cambiar su disponibilidad.');
        }
        $db->prepare('UPDATE platform_link_domains SET is_available=? WHERE id=?')->execute([(int)$available,$id]);
        if (!$available) {
            $db->prepare('UPDATE platform_link_settings SET default_domain_id=NULL WHERE id=1 AND default_domain_id=?')->execute([$id]);
        }
    }
}
