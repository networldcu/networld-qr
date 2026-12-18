<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\LinkAccess;
use App\Services\LinkChannels;
use App\Services\LinkFilters;
use App\Services\PlatformDomains;
use App\Services\PublicPages;
use App\Services\ShortLinks;
use DomainException;

final class LinkController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $rights = LinkAccess::forUser($db, $user);
        $campaigns = LinkFilters::campaigns($db, (int)$user['id']);
        $query = $db->prepare('SELECT COUNT(*) FROM short_links WHERE user_id=? AND deleted_at IS NULL');
        $query->execute([$user['id']]);
        $used = (int)$query->fetchColumn();
        $filters = LinkFilters::input($_GET);
        [$condition, $params] = LinkFilters::where((int)$user['id'], $filters);
        $query = $db->prepare("SELECT COUNT(*) FROM short_links l WHERE $condition");
        $query->execute($params);
        $pages = max(1, (int)ceil((int)$query->fetchColumn() / 20));
        $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
        $offset = ($page - 1) * 20;
        $query = $db->prepare("SELECT l.*,g.hostname,g.is_active domain_active,c.name campaign_name,COALESCE(l.expires_at<=UTC_TIMESTAMP(),0) expired
            FROM short_links l
            " . PlatformDomains::LINK_JOIN . "
            LEFT JOIN qr_campaigns c ON c.id=l.campaign_id
            WHERE $condition ORDER BY l.id DESC LIMIT 20 OFFSET $offset");
        $query->execute($params);
        $links = $query->fetchAll();
        $pageCode = $_GET['pagina'] ?? '';
        $destinationPage = null;
        if (is_string($pageCode) && preg_match('~^' . PublicPages::CODE . '$~D', $pageCode)) {
            $ownerPage = PublicPages::owned($db, (int)$user['id'], $pageCode);
            if (!empty($ownerPage['published_at'])) {
                $app = require dirname(__DIR__, 2) . '/config/app.php';
                $published = PublicPages::published($db, $pageCode);
                $destinationPage = [
                    'destination'=>PublicPages::url($pageCode, $app['url']),
                    'title'=>$published['title'] ?? $ownerPage['title'],
                ];
            }
        }
        $this->render('links/index', [
            'title' => 'Mis enlaces', 'links' => $links, 'features' => $rights,
            'campaigns' => $campaigns, 'used' => $used,
            'platformSettings'=>PlatformDomains::settings($db),'platformDomains'=>LinkFilters::platformDomains($db,(int)$user['id']),
            'filters' => $filters, 'page' => $page, 'pages' => $pages, 'destinationPage'=>$destinationPage,
        ]);
    }

    public function edit(string $code): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $link = ShortLinks::owned($db, (int)$user['id'], $code);
        if (!$link) $this->notFound();
        $this->render('links/edit', [
            'title' => 'Editar enlace', 'link' => $link,
            'features' => LinkAccess::forUser($db, $user),
            'campaigns' => LinkFilters::campaigns($db, (int)$user['id']),
        ]);
    }

    public function save(): void
    {
        Security::verifyCsrf();
        $user = $this->requireAuth();
        $db = Database::connection();
        $userId = (int)$user['id'];
        $code = $this->post('code');
        $back = preg_match('~^' . ShortLinks::CODE . '$~D', $code) ? '/enlaces/' . $code : '/enlaces';
        try {
            $destination = ShortLinks::destination(LinkChannels::fromForm($this->post('destination'),$_POST));
            $title = mb_substr($this->post('title'), 0, 120);
            $campaignId = (int)($_POST['campaign_id'] ?? 0);
            $db->beginTransaction();
            $features = LinkAccess::forUser($db, $user, true);
            if ($campaignId > 0) {
                $query = $db->prepare('SELECT id FROM qr_campaigns WHERE id=? AND user_id=? FOR UPDATE');
                $query->execute([$campaignId, $userId]);
                if (!$query->fetchColumn()) throw new DomainException('Elige una campaña de tu cuenta.');
            }
            $campaignId = $campaignId > 0 ? $campaignId : null;
            $expires = $features['link_expiry'] ? ShortLinks::expiry($this->post('expires_at')) : null;
            if ($code !== '') {
                $link = ShortLinks::owned($db, $userId, $code);
                if (!$link) throw new DomainException('El enlace ya no está disponible.');
                $site = require dirname(__DIR__,2) . '/config/app.php';
                $target = parse_url($destination);
                $public = parse_url(ShortLinks::url($link, $site['url']));
                $qrPath = '/' . ShortLinks::QR_PREFIX . $link['code'];
                if (strcasecmp($target['host'], $public['host']) === 0 &&
                    ($target['port'] ?? ($target['scheme'] === 'https' ? 443 : 80)) ===
                        ($public['port'] ?? ($public['scheme'] === 'https' ? 443 : 80)) &&
                    in_array($target['path'] ?? '', [$public['path'], $qrPath], true)) {
                    throw new DomainException('Introduce un destino distinto de la URL corta o de la dirección del QR de este enlace.');
                }
                $db->prepare('UPDATE short_links SET title=?,destination=?,campaign_id=?,expires_at=?
                    WHERE id=? AND user_id=? AND deleted_at IS NULL')
                    ->execute([$title,$destination,$campaignId,$features['link_expiry'] ? $expires : $link['expires_at'],$link['id'],$userId]);
                ShortLinks::audit($db,$userId,'link.updated','short_link',(int)$link['id']);
            } else {
                $query = $db->prepare('SELECT COUNT(*) FROM short_links WHERE user_id=? AND deleted_at IS NULL');
                $query->execute([$userId]);
                if ($features['max_links'] !== null && (int)$query->fetchColumn() >= (int)$features['max_links']) {
                    throw new DomainException('Has alcanzado la cuota de enlaces de tu cuenta.');
                }
                $origin = PlatformDomains::defaultOrigin($db);
                $created = ShortLinks::create($db,$userId,$campaignId,$origin,$title,$destination,$expires);
                $code = $created['code'];
                ShortLinks::audit($db,$userId,'link.created','short_link',$created['id']);
            }
            $db->commit();
        } catch (DomainException $error) {
            if ($db->inTransaction()) $db->rollBack();
            $this->flash('warning', $error->getMessage());
            $this->redirect($back);
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->flash('success', $back === '/enlaces' ? 'Enlace creado.' : 'Cambios guardados.');
        $this->redirect('/enlaces/' . $code);
    }

    public function change(string $code): void
    {
        Security::verifyCsrf();
        $user = $this->requireAuth();
        $db = Database::connection();
        $operation = $this->post('operation');
        $changes = ['pause' => "status='paused'", 'activate' => "status='active'", 'delete' => 'deleted_at=UTC_TIMESTAMP()'];
        if (!isset($changes[$operation])) $this->notFound();
        $db->beginTransaction();
        try {
            $link = ShortLinks::owned($db, (int)$user['id'], $code);
            if (!$link) {
                $db->rollBack();
                $this->notFound();
            }
            $query = $db->prepare("UPDATE short_links SET {$changes[$operation]} WHERE id=? AND user_id=? AND deleted_at IS NULL");
            $query->execute([$link['id'],$user['id']]);
            if ($query->rowCount()) ShortLinks::audit($db,(int)$user['id'],'link.' . $operation,'short_link',(int)$link['id']);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->flash('success', $operation === 'delete' ? 'Enlace eliminado.' : 'Estado actualizado.');
        $this->redirect($operation === 'delete' ? '/enlaces' : '/enlaces/' . $code);
    }

    private function notFound(): never
    {
        http_response_code(404);
        exit('Enlace no encontrado.');
    }
}
