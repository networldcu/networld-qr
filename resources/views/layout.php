<?php
use App\Core\Security;
use App\Core\View;
use App\Services\Branding;
$app=require dirname(__DIR__,2).'/config/app.php';
$brand=Branding::current();
$title=$title??$brand['name'];
$requestPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
$isAdminArea=str_starts_with($requestPath,'/admin');
$adminSection=$adminSection??'dashboard';
$activeAdmin=match(true){
    str_starts_with($requestPath,'/admin/qr')=>'qr',
    str_starts_with($requestPath,'/admin/enlaces')=>'links',
    $requestPath==='/admin/identidad'=>'branding',
    default=>$adminSection
};
$adminNav=[
 ['dashboard','/admin','Inicio','dashboard'],
 ['qr','/admin/qr','Todos los QR','qr'],
 ['links','/admin/enlaces','Enlaces','link'],
 ['users','/admin?section=users','Usuarios y permisos','users'],
 ['branding','/admin/identidad','Identidad y portada','spark'],
 ['mail','/admin?section=mail','Correo','mail'],
 ['security','/admin?section=security','Seguridad','shield'],
 ['updates','/admin?section=updates','Actualizaciones','settings'],
 ['audit','/admin?section=audit','Auditoría','list'],
 ['legal','/admin?section=legal','Documentos legales','shield'],
];
$adminHelp = [
    'dashboard'=>'Consulta el resumen de la plataforma, las cuentas y los QR registrados.',
    'qr'=>'Busca, revisa y modera los QR de todos los usuarios.',
    'links'=>'Busca enlaces cortos, bloquea redirecciones y administra los dominios compartidos.',
    'users'=>'Gestiona las cuentas, sus estados, roles y límites individuales.',
    'branding'=>'Cambia el nombre, los colores, el logo y los textos de la portada.',
    'mail'=>'Configura el envío de correos y comprueba que funcione.',
    'security'=>'Configura las sesiones y los límites de actividad de esta instalación.',
    'updates'=>'Consulta las versiones publicadas en GitHub. La instalación es manual.',
    'audit'=>'Consulta el registro de acciones administrativas y cambios relevantes de la plataforma.',
    'legal'=>'Edita las condiciones y la política de privacidad que aceptan los usuarios.',
];
?>
<!doctype html><html lang="es" style="--brand-accent:<?= $brand['accent'] ?>;--brand-ink:<?= $brand['ink'] ?>;--brand-on-accent:<?= $brand['on_accent'] ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="<?= $brand['accent'] ?>"><meta name="color-scheme" content="light"><link rel="icon" href="<?= Security::e($brand['logo']?:'/favicon.svg') ?>"><title><?= Security::e($title) ?> · <?= Security::e($brand['name']) ?></title><link rel="stylesheet" href="/assets/app.css?v=1.0.0-beta.4"></head><body>
<header class="topbar">
    <a class="brand" href="/">
        <?php if ($brand['logo']): ?><img class="brand-logo" src="<?= Security::e($brand['logo']) ?>" alt="">
        <?php else: ?><span class="brand-icon"><?= Security::e(mb_substr($brand['name'],0,1)) ?></span><?php endif; ?>
        <span class="brand-name"><?= Security::e($brand['name']) ?></span>
    </a>
    <button class="mobile-menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" aria-label="Abrir menú"><span></span><span></span><span></span></button>
    <nav id="primary-navigation" aria-label="Navegación principal">
        <?php if ($currentUser): ?>
        <div class="workspace-navigation">
            <?php foreach ([
                '/dashboard'=>['Panel','dashboard'], '/qr'=>['Mis QR','qr'], '/enlaces'=>['Enlaces','link'],
                '/paginas'=>['Páginas','page'], '/campaigns'=>['Campañas','campaign'], '/analytics'=>['Estadísticas','chart'],
            ] as $path=>[$label,$icon]):
                if (isset($workspaceAccess[$path]) && !$workspaceAccess[$path] && $requestPath !== $path) continue;
                $active = $requestPath === $path || str_starts_with($requestPath,$path . '/');
            ?>
            <a href="<?= $path ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= View::icon($icon) ?> <?= $label ?></a>
            <?php endforeach; ?>
        </div>
        <details class="account-menu">
            <summary><?= View::icon('user') ?> Mi cuenta</summary>
            <div class="account-menu-links">
                <a href="/profile" <?= str_starts_with($requestPath,'/profile') ? 'aria-current="page"' : '' ?>><?= View::icon('user') ?> Mi perfil</a>
                <?php if (($currentUser['role'] ?? '') === 'admin'): ?><a href="/admin" <?= $isAdminArea ? 'aria-current="page"' : '' ?>><?= View::icon('settings') ?> Administración</a><?php endif; ?>
                <form method="post" action="/logout">
                    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                    <button class="nav-button" type="submit"><?= View::icon('exit') ?> Salir</button>
                </form>
            </div>
        </details>
        <?php else: ?>
        <a href="/login"><?= View::icon('login') ?> Iniciar sesión</a>
        <?php if ($canRegister ?? false): ?><a class="nav-cta" href="/register"><?= View::icon('plus') ?> Crear cuenta</a><?php endif; ?>
        <?php endif; ?>
    </nav>
</header>
<?php if($isAdminArea&&($currentUser['role']??'')==='admin'): ?>
<div class="admin-layout"><aside class="admin-sidebar"><div class="admin-sidebar-title"><span class="admin-sidebar-mark">N</span><div><b>Administración</b><small>Centro de control</small></div></div><button class="admin-menu-toggle" type="button" aria-expanded="false" aria-controls="admin-navigation">☰ Menú de administración</button><nav id="admin-navigation" aria-label="Menú de administración">
<?php foreach ($adminNav as [$key,$url,$label,$icon]): ?>
    <a class="admin-nav-link <?= $activeAdmin===$key?'active':'' ?>" href="<?= Security::e($url) ?>"><span><?= View::icon($icon) ?></span><?= Security::e($label) ?></a>
<?php endforeach; ?>
</nav><div class="admin-sidebar-foot"><?= Security::e($brand['name']) ?> <span>v<?= Security::e($app['version']) ?></span></div></aside>
<main class="admin-main"><?php if($flash): ?><div class="alert alert-<?= Security::e($flash['type']) ?>"><?= Security::e($flash['message']) ?></div><?php endif; ?><?php require dirname(__DIR__).'/views/'.$view.'.php'; ?></main></div>
<?php else: ?><main class="container"><?php if($flash): ?><div class="alert alert-<?= Security::e($flash['type']) ?>"><?= Security::e($flash['message']) ?></div><?php endif; ?><?php require dirname(__DIR__).'/views/'.$view.'.php'; ?></main><?php endif; ?>
<footer class="site-footer">
    <span><?= Security::e($brand['name']) ?> · Versión <?= Security::e($app['version']) ?></span>
    <a href="/legal/terms"><?= View::icon('page') ?> Términos y condiciones</a>
    <a href="/legal/privacy"><?= View::icon('shield') ?> Política de privacidad</a>
    <a href="/app/"><?= View::icon('phone') ?> App Android</a>
</footer>
<?php if ($isAdminArea): ?><script src="/assets/admin-help.js?v=<?= Security::e($app['version']) ?>" defer></script><?php endif; ?>
<script nonce="<?= NW_CSP_NONCE ?>">
(function () {
    document.addEventListener('submit', event => {
        const message=event.target.dataset.nwSubmit;
        if (message && !window.confirm(message)) event.preventDefault();
    });
    document.addEventListener('click', event => {
        const button=event.target.closest('[data-nw-click]');
        if (button && !window.confirm(button.dataset.nwClick)) event.preventDefault();
    });
    const account = document.querySelector('.account-menu');
    const accountSummary = account?.querySelector('summary');
    function setup(buttonSelector, navSelector) {
        const button = document.querySelector(buttonSelector);
        const nav = document.querySelector(navSelector);
        if (!button || !nav) return;
        const close = () => {
            button.setAttribute('aria-expanded','false');
            nav.classList.remove('mobile-open');
            if (account && nav.contains(account)) account.open = false;
        };
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-expanded') === 'true') {
                close();
            } else {
                button.setAttribute('aria-expanded','true');
                nav.classList.add('mobile-open');
            }
        });
        nav.addEventListener('click', event => {
            if (event.target.closest('a')) close();
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.defaultPrevented && button.getAttribute('aria-expanded') === 'true') {
                close();
                button.focus();
            }
        });
        document.addEventListener('click', event => {
            if (!nav.contains(event.target) && !button.contains(event.target)) close();
        });
        window.addEventListener('resize', () => {
            if (nav.classList.contains('mobile-open') && !button.offsetWidth) close();
        });
    }
    if (account) {
        document.addEventListener('click', event => {
            if (!account.contains(event.target)) account.open = false;
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && account.open) {
                event.preventDefault();
                account.open = false;
                accountSummary.focus();
            }
        });
    }
    setup('.mobile-menu-toggle','#primary-navigation');
    setup('.admin-menu-toggle','#admin-navigation');
})();
</script></body></html>
