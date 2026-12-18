<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\PlatformDomains;
use App\Core\Security;
use App\Services\ShortLinks;

final class LinkAdminController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $db = Database::connection();
        $search=mb_substr(trim((string)($_GET['q']??'')),0,120);
        $like = '%' . $search . '%';
        $page = max(1,min(1000000,(int)($_GET['page'] ?? 1)));
        $offset = ($page - 1) * 25;
        $query = $db->prepare("SELECT l.*,g.hostname,u.email FROM short_links l" . PlatformDomains::LINK_JOIN . "
            JOIN users u ON u.id=l.user_id WHERE l.deleted_at IS NULL AND
            (l.code LIKE ? OR l.title LIKE ? OR l.destination LIKE ? OR u.email LIKE ? OR g.hostname LIKE ?)
            ORDER BY l.id DESC LIMIT 26 OFFSET $offset");
        $query->execute([$like,$like,$like,$like,$like]);
        $rows = $query->fetchAll();
        $this->render('links/admin', [
            'title'=>'Administración de enlaces','search'=>$search,
            'rows'=>array_slice($rows,0,25),'page'=>$page,'hasNext'=>count($rows)>25,
        ]);
    }

    public function moderate(): void
    {
        Security::verifyCsrf();
        $admin = $this->requireAdmin();
        $operation = $this->post('operation');
        if (!in_array($operation,['block','unblock'],true)) {
            http_response_code(404);
            exit('Acción no disponible.');
        }
        $id = (int)($_POST['link_id'] ?? 0);
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('UPDATE short_links SET blocked=? WHERE id=? AND deleted_at IS NULL');
            $query->execute([$operation === 'block' ? 1 : 0,$id]);
            if ($query->rowCount()) ShortLinks::audit($db,(int)$admin['id'],'admin.link.' . $operation,'short_link',$id);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        $this->flash('success','Moderación guardada.');
        $this->redirect('/admin/enlaces');
    }
}
