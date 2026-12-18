<?php
declare(strict_types=1);
namespace App\Core;

abstract class Controller
{
    private bool $authenticated = false;

    protected function render(string $view, array $data = []): void
    {
        $data['flash'] = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        $data['currentUser'] = $_SESSION['user'] ?? null;
        $data['csrf'] = Security::csrfToken();
        $user = $data['currentUser'];
        if ($this->authenticated) {
            $db = Database::connection();
            $id = (int)$user['id'];
            $links = $data['linkPlan'] ?? \App\Services\LinkAccess::forUser($db, $user);
            $usage = $data['usage'] ?? null;
            $maxPages = is_array($usage) && array_key_exists('max_pages',$usage)
                ? $usage['max_pages'] : \App\Services\PageAccess::limit($db, $id);
            $data['workspaceAccess'] = \App\Services\LinkAccess::workspaceAccess($db, $id, $links, $maxPages);
        }
        $data['canRegister']=!$user && \App\Services\Access::open(Database::connection());
        if($user && isset($user['can_analytics'])) $data['workspaceAccess']['/analytics']=$user['role']==='admin'||$user['can_analytics'];
        View::render($view, $data);
    }
    protected function redirect(string $path): never
    {
        $app = require dirname(__DIR__, 2) . '/config/app.php';
        header('Location: ' . $app['url'] . $path, true, 302); exit;
    }
    protected function flash(string $type, string $message): void { $_SESSION['_flash'] = ['type'=>$type, 'message'=>$message]; }
    protected function post(string $key): string { return trim((string)($_POST[$key] ?? '')); }
    protected function requireAuth(): array
    {
        if (empty($_SESSION['user']['id'])) { $this->flash('warning', 'Inicia sesión para continuar.'); $this->redirect('/login'); }
        $q=Database::connection()->prepare('SELECT u.session_version,u.id,u.email,u.full_name,u.role,u.status,u.email_verified_at,u.terms_accepted_at,u.terms_version,u.privacy_accepted_at,u.privacy_version,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=? LIMIT 1');
        $q->execute([$_SESSION['user']['id']]);$fresh=$q->fetch();
        if(!$fresh||!\App\Services\AccountSecurity::valid($fresh)||$fresh['status']!=='active'||empty($fresh['email_verified_at'])){unset($_SESSION['user']);$this->flash('warning','Tu sesión ha finalizado o tu cuenta ya no está habilitada.');$this->redirect('/login');}
        $_SESSION['user']=$fresh;
        $requestPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
        if(!\App\Services\Access::allowed($fresh,$requestPath)){http_response_code(403);exit('Tu cuenta no tiene permiso para esta función.');}
        if($requestPath!=='/legal/accept'){
            $legal=\App\Services\LegalDocuments::all();
            if(($fresh['terms_version']??'')!==$legal['terms']['version']||($fresh['privacy_version']??'')!==$legal['privacy']['version']){
                $this->flash('warning','Debes revisar y aceptar la versión vigente de los documentos legales para continuar.');
                $this->redirect('/legal/accept');
            }
        }
        $this->authenticated = true;
        return $fresh;
    }
    protected function requireAdmin(): array
    {
        $user = $this->requireAuth();
        if (($user['role'] ?? '') !== 'admin') { http_response_code(403); exit('No tienes permisos para acceder a esta sección.'); }
        return $user;
    }
}
