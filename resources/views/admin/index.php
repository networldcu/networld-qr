<?php
$adminSections = [
 'dashboard' => ['Inicio','Resumen de la plataforma'],
 'users' => ['Usuarios y permisos','Cuentas y accesos'],
 'mail' => ['Correo','PHP mail y SMTP'],
 'security' => ['Seguridad','Sesiones y límites de actividad'],
 'updates' => ['Actualizaciones','NETWORLD QR Personal'],
 'audit' => ['Auditoría','Registro de actividad'],
 'legal' => ['Documentos legales','Términos y condiciones y privacidad'],
];
$section = isset($adminSections[$adminSection]) ? $adminSection : 'dashboard';
$sectionTitles = $adminSections[$section] ?? $adminSections['dashboard'];
?>
<section class="admin-section-head"><div><div class="eyebrow">CENTRO DE CONTROL NETWORLD QR</div><div class="icon-label"><h1><?= App\Core\Security::e($sectionTitles[0]) ?></h1><?= App\Core\View::help($adminHelp[$section], 'Ayuda de ' . $sectionTitles[0]) ?></div><p class="muted"><?= App\Core\Security::e($sectionTitles[1]) ?></p></div><span class="plan-pill admin-pill">ADMINISTRADOR</span></section>
<?php require __DIR__.'/sections/'.$section.'.php'; ?>
