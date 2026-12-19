<?php use App\Core\Security; ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="stylesheet" href="/assets/app.css?v=1.0.0-beta.4">
    <title>Instalación de NETWORLD QR Personal</title>
</head>
<body class="setup-body">
<main class="setup-main">
<section class="panel setup-panel" aria-labelledby="install-title">
    <div class="eyebrow">NETWORLD QR PERSONAL · PASO <?= $step ?> DE 4</div>
    <h1 id="install-title"><?= [1=>'Preparar la instalación',2=>'Base de datos',3=>'Identidad y administrador',4=>'Instalación lista'][$step] ?></h1>
    <div class="setup-progress" aria-hidden="true"><?php for($i=1;$i<=4;$i++): ?><span class="<?= $i<=$step?'filled':'' ?>"></span><?php endfor; ?></div>
    <?php if($error): ?><p class="alert alert-danger" role="alert"><?= Security::e($error) ?></p><?php endif; ?>
    <?php if($done): ?>
    <p>Ya puedes entrar con la cuenta administradora que creaste.</p><a class="button primary" href="/login">Iniciar sesión</a>
    <?php elseif(!$ready || !$available || !$authorized): ?>
    <details class="setup-checks" <?= !$available?'open':'' ?>><summary><?= $available?'Todos los requisitos están disponibles':'Revisa los requisitos del servidor' ?></summary>
    <ul><?php foreach($checks as $label=>$ok): ?><li><?= Security::e($label) ?> · <?= $ok?'Disponible':'Pendiente' ?></li><?php endforeach; ?></ul></details>
    <?php if($notice): ?><p role="status"><?= Security::e($notice) ?></p><?php endif; ?>
    <?php if(!$available): ?><p>Activa los requisitos pendientes desde tu hosting y vuelve a comprobarlos.</p>
    <?php elseif(!$ready): ?><p>PHP no pudo crear o leer el código de verificación. Revisa el propietario y los permisos de la carpeta <code>storage</code> y del archivo <code>instalacion.txt</code> en el panel del hosting.</p>
    <?php else: ?>
    <h2>Confirma que administras este sitio</h2>
    <?php if($codePath==='storage/install.key'): ?><p>Encontramos la clave que ya creaste. Puedes usarla para continuar.</p><?php else: ?>
    <p>El asistente generó un código privado para tu sitio. Abre el administrador de archivos de tu hosting y copia el contenido de este archivo.</p>
    <?php endif; ?>
    <p class="setup-file"><code><?= Security::e($codePath) ?></code></p>
    <p class="muted">La carpeta storage está junto a public, fuera de la raíz web. Mantén el código en privado.</p>
    <form method="post" class="form" action="/install">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="authorize">
        <label>Código de verificación<input type="password" name="install_key" required autocomplete="off"></label>
        <button class="button primary" type="submit">Continuar</button>
    </form>
    <?php endif; ?>
    <?php if(!$ready): ?><a href="/install" class="button secondary">Volver a comprobar</a><?php endif; ?>
    <?php elseif(!$credentials): ?>

    <p class="muted">Introduce los datos de una base MariaDB o MySQL vacía.</p>
    <form method="post" class="form" action="/install">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="database">
        <label>Servidor<input name="db_host" value="127.0.0.1" required></label>
        <label>Puerto<input type="number" name="db_port" value="3306" min="1" max="65535" required></label>
        <label>Base de datos<input name="db_name" required></label>
        <label>Usuario de base de datos<input name="db_user" required></label>
        <label>Contraseña de base de datos<input type="password" name="db_password" autocomplete="off"></label>
        <label class="personal-check"><input type="checkbox" name="create_database" value="1"> Crear la base si no existe</label>
        <small>Requiere permiso de creación. Si usas HestiaCP, puedes crearla en su panel y dejar esta opción desmarcada.</small>
        <button class="button primary" type="submit">Comprobar conexión</button>
    </form>
    <?php else: ?>
    <form action="/install" method="post"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="back"><button class="button secondary">Cambiar base de datos</button></form>
    <form method="post" class="form" action="/install">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="install">
        <label>Nombre de la plataforma<input name="site_name" value="NETWORLD QR Personal" maxlength="80" required></label>
        <label>URL principal<input type="url" name="site_url" value="<?= Security::e($defaultUrl) ?>" required></label>
        <label>Zona horaria<input name="timezone" value="UTC" required></label>
        <label>Nombre del administrador<input name="admin_name" maxlength="120" required></label>
        <label>Correo del administrador<input name="admin_email" type="email" maxlength="190" required></label>
        <label>Contraseña del administrador (mínimo 12 caracteres, máximo 72 bytes, evita claves comunes)<input type="password" name="admin_password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        <label>Repite la contraseña<input type="password" name="admin_confirmation" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        <button class="button primary" type="submit">Instalar</button>
    </form>
    <?php endif; ?>
</section>
</main>
</body>
</html>
