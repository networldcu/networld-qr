<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\PlatformDomains;
use App\Core\Security;
use App\Services\InlineLogo;
use App\Services\LinkAccess;
use App\Services\PageContent;
use App\Services\PageAccess;
use App\Services\PublicPages;
use App\Services\QrRecords;
use DomainException;
use PDO;

final class PageController extends Controller
{
    private const PATH = '/paginas';
    private const PAGE_SIZE = 20;

    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (int)$user['id'];
        $db = Database::connection();
        $query = $db->prepare('SELECT COUNT(*) FROM public_pages WHERE user_id=? AND deleted_at IS NULL');
        $query->execute([$userId]);
        $pages = max(1, (int)ceil((int)$query->fetchColumn() / self::PAGE_SIZE));
        $current = min($pages, max(1, (int)($_GET['page'] ?? 1)));
        $offset = ($current - 1) * self::PAGE_SIZE;
        $query = $db->prepare('SELECT public_id,title,revision,published_revision,published_at FROM public_pages
            WHERE user_id=? AND deleted_at IS NULL ORDER BY id DESC LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . $offset);
        $query->execute([$userId]);
        $this->render('pages/index', [
            'title'=>'Mis páginas', 'records'=>$query->fetchAll(), 'current'=>$current, 'pages'=>$pages,
            'limit'=>PageAccess::limit($db, $userId), 'published'=>PublicPages::publishedCount($db, $userId),
        ]);
    }

    public function createForm(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        if (PageAccess::limit($db, (int)$user['id']) === 0) $this->disabled();
        $this->editor($db, $user, null, PageContent::fromInput([]));
    }

    public function edit(string $code): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $page = PublicPages::owned($db, (int)$user['id'], $code) ?? self::notFound();
        $this->editor($db, $user, $page, json_decode($page['draft_json'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function save(): void
    {
        $user = $this->requireAuth();
        Security::verifyCsrf();
        $userId = (int)$user['id'];
        $db = Database::connection();
        $code = $this->post('code');
        $operation = $this->post('operation');
        if (($code !== '' && !preg_match('~^' . PublicPages::CODE . '$~D', $code)) ||
            !in_array($operation, ['draft', 'preview', 'publish'], true)) {
            http_response_code(400);
            exit('Solicitud de página no válida.');
        }
        $page = null;
        $content = PageContent::fromInput([]);
        $status = 422;
        try {
            $db->beginTransaction();
            QrRecords::lockOwner($db, $userId);
            $limit = PageAccess::limit($db, $userId);
            if ($limit === 0) {
                $db->rollBack();
                $this->disabled();
            }
            if ($code !== '') {
                $page = PublicPages::owned($db, $userId, $code);
                if ($page === null) {
                    $db->rollBack();
                    self::notFound();
                }
                $content = json_decode($page['draft_json'], true, 512, JSON_THROW_ON_ERROR);
            }
            $content = PageContent::fromInput($_POST, $content['logo']);
            if ($page !== null && (string)$page['revision'] !== $this->post('revision')) {
                $status = 409;
                throw new DomainException('El borrador cambió desde que abriste el editor. Revisa los cambios antes de volver a guardar.');
            }
            PageContent::validate($content);
            $publish = $operation === 'publish';
            if ($publish && empty($page['published_at']) && $limit !== null && PublicPages::publishedCount($db, $userId) >= $limit) {
                throw new DomainException('Alcanzaste el límite de páginas publicadas. Guarda el borrador o retira otra página antes de publicar.');
            }
            $logo = InlineLogo::read($_FILES['logo'] ?? []);
            $content['logo'] = $logo ?? (isset($_POST['remove_logo']) ? null : $content['logo']);
            $code = PublicPages::save($db, $userId, $page, $content, $publish);
            $db->commit();
        } catch (DomainException $error) {
            if ($db->inTransaction()) $db->rollBack();
            http_response_code($status);
            $this->editor($db, $user, $page, $content, $error->getMessage());
            return;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }

        $this->flash('success', $operation === 'publish' ? 'Página publicada.' : 'Borrador guardado.');
        $this->redirect(self::PATH . '/' . $code . ($operation === 'preview' ? '/vista-previa' : ''));
    }

    public function change(string $code): void
    {
        $user = $this->requireAuth();
        Security::verifyCsrf();
        $operation = $this->post('operation');
        if (!in_array($operation, ['unpublish', 'delete'], true)) {
            http_response_code(400);
            exit('Acción no válida.');
        }
        $db = Database::connection();
        $userId = (int)$user['id'];
        $db->beginTransaction();
        try {
            QrRecords::lockOwner($db, $userId);
            $page = PublicPages::owned($db, $userId, $code);
            if ($page === null) {
                $db->rollBack();
                self::notFound();
            }
            $delete = $operation === 'delete';
            $changes = $delete ? ",deleted_at=UTC_TIMESTAMP(),title='',draft_json='{}'" : '';
            $db->prepare('UPDATE public_pages SET published_json=NULL,published_revision=NULL,published_at=NULL,
                revision=revision+1,updated_at=UTC_TIMESTAMP()' . $changes . ' WHERE id=?')->execute([$page['id']]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->flash('success', $delete ? 'Página eliminada.' : 'Página despublicada. El borrador se conserva.');
        $this->redirect($delete ? self::PATH : self::PATH . '/' . $code);
    }

    public function preview(string $code): void
    {
        $user = $this->requireAuth();
        $page = PublicPages::owned(Database::connection(), (int)$user['id'], $code) ?? self::notFound();
        $content = json_decode($page['draft_json'], true, 512, JSON_THROW_ON_ERROR);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        $version = $this->app()['version'];
        $previewPath = self::PATH . '/' . $code;
        require dirname(__DIR__, 2) . '/resources/views/pages/document.php';
    }

    public static function show(string $code, string $method, string $version): void
    {
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            return;
        }
        $content = PublicPages::published(Database::connection(), $code) ?? self::notFound($method === 'HEAD');
        header('Content-Type: text/html; charset=UTF-8');
        if ($method === 'HEAD') return;
        $previewPath = null;
        require dirname(__DIR__, 2) . '/resources/views/pages/document.php';
    }

    private function editor(PDO $db, array $user, ?array $page, array $content, ?string $warning = null): void
    {
        $userId = (int)$user['id'];
        $url = !empty($page['published_at']) ? PublicPages::url($page['public_id'], $this->app()['url']) : null;
        $links = [];
        $features = [];
        if ($url !== null) {
            $query = $db->prepare("SELECT l.code,l.title,g.hostname,
                (l.status='active' AND l.blocked=0 AND (l.expires_at IS NULL OR l.expires_at>UTC_TIMESTAMP())
                AND (a.link_id IS NULL OR g.is_active=1)) can_make_qr
                FROM short_links l" . PlatformDomains::LINK_JOIN . "
                WHERE l.user_id=? AND l.deleted_at IS NULL
                AND (l.destination=? OR (LEFT(l.destination,CHAR_LENGTH(?))=?
                AND SUBSTRING(l.destination,CHAR_LENGTH(?)+1,1) IN ('?', '#')))
                ORDER BY l.id DESC LIMIT 20");
            $query->execute([$userId, $url, $url, $url, $url]);
            $links = $query->fetchAll();
            $features = LinkAccess::forUser($db, $user);
        }
        $this->render('pages/editor', [
            'title'=>$page ? 'Editar página' : 'Nueva página', 'page'=>$page, 'content'=>$content,
            'limit'=>PageAccess::limit($db, $userId), 'published'=>PublicPages::publishedCount($db, $userId),
            'url'=>$url, 'links'=>$links, 'features'=>$features, 'warning'=>$warning,
        ]);
    }

    private function app(): array
    {
        return require dirname(__DIR__, 2) . '/config/app.php';
    }

    private function disabled(): never
    {
        $this->flash('warning', 'La edición y publicación de páginas no están habilitadas en tu cuenta.');
        $this->redirect(self::PATH);
    }

    private static function notFound(bool $head = false): never
    {
        http_response_code(404);
        if (!$head) echo 'Página no disponible.';
        exit;
    }
}
