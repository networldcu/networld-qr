<img src="public/favicon.svg" width="58" alt="NETWORLD">

# NETWORLD QR Personal

[English guide](docs/EN.md) · [Descargas](https://github.com/networldcu/networld-qr/releases) · [Cambios](CHANGELOG.md) · [Seguridad](SECURITY.md)

**1.0.0-beta.3** · Aplicación multiusuario para alojar en tu propio servidor.

Organiza códigos QR, enlaces cortos, páginas y campañas desde el navegador o la aplicación web instalable. Cada persona dispone de un espacio propio. El administrador gestiona cuentas, límites, permisos, identidad visual y dominios. El servidor funciona sin Composer y los recursos del generador se incluyen en el proyecto.

![Administración de cuentas y permisos](docs/users.png)

[Ver el formulario móvil](docs/mobile.png)

## Antes de empezar

Descarga el ZIP de Personal y su archivo SHA-256 de la misma publicación. Esta versión es de prueba. Para una instalación nueva usa un dominio y una base de datos independientes. El registro público empieza cerrado.

## Instalación en HestiaCP

1. Crea un sitio nuevo con HTTPS y una base MariaDB vacía con su propio usuario. Asigna a ese usuario permisos para crear tablas e índices dentro de esa base. Usa un dominio distinto al de cualquier otra instalación. No compartas directorio, base ni configuración.
2. Selecciona PHP 8.4 para reproducir el entorno probado. El instalador comprueba PHP 8.1 o superior, PDO MySQL, OpenSSL, Fileinfo, Ctype y mbstring. Si programas tareas, comprueba también las extensiones del PHP que las ejecuta.
3. Extrae el contenido del ZIP en una carpeta privada del sitio. Con HestiaCP puedes elegir public_html como carpeta del proyecto y configurar la raíz web personalizada en public_html/public antes de subir los archivos. Solo public/ debe ser accesible por HTTP. Confirma que la raíz efectiva de Nginx y Apache coincide. En Apache habilita reescritura y las directivas de .htaccess. En Nginx configura el enrutamiento al controlador frontal y el procesamiento PHP-FPM según tu servidor.

Ejemplo de enrutamiento en un bloque de sitio Nginx ya configurado para PHP.

~~~nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
~~~

4. Asegúrate de que PHP pueda escribir en la carpeta del proyecto durante la instalación y en storage/ y public/uploads/brand/. Abre el dominio en el navegador. Una instalación nueva te lleva automáticamente a /install.
5. En el administrador de archivos del hosting, abre storage/instalacion.txt dentro del proyecto. Copia el código generado automáticamente y pégalo en el asistente. Si el asistente detecta una clave anterior válida, indicará storage/install.key. El contenido es privado. No lo compartas ni intentes abrirlo por URL.
6. Introduce los datos de una base vacía. Si no existe y el usuario tiene permiso, puedes marcar Crear la base si no existe. En HestiaCP se recomienda crearla en el panel. Completa la identidad del sitio y la cuenta administradora. El asistente crea las tablas, guarda .env, elimina el código y cierra la instalación. Conserva la APP_KEY y una copia privada de .env.
7. Entra en la web y acepta los documentos. En Administración configura identidad, textos legales y correo. Prueba el envío antes de abrir el registro o cambiar tu correo. No se necesitan comandos para instalar.

## Actualizar desde Personal beta.1 o beta.2

Si estás a mitad de la instalación, sube la beta.3 en la misma carpeta de Personal, conserva storage/ y su clave. Retira el antiguo script de preparación de la carpeta bin mediante el gestor de archivos. Abre /install y utiliza el archivo que indica la pantalla. Si existe pero PHP no puede leerlo, comprueba el propietario del archivo con el proveedor de hosting.

Si Personal ya funciona, respalda la instalación y sustituye el código conservando .env, storage/ y public/uploads/. No hay migraciones SQL. No vuelvas a ejecutar el instalador. El marcador adicional storage/installed.lock se crea al completar una instalación nueva desde la beta.2.

Usa siempre una instalación separada de la edición privada. Si aparece el asistente en un sitio configurado, comprueba la raíz web y los permisos antes de continuar. No elimines .env ni los archivos de bloqueo para intentar recuperar un sitio.

### Comprobar versiones

Abre **Administración → Actualizaciones → Comprobar en GitHub**. La consulta manual requiere HTTPS saliente, certificados de confianza y allow_url_fopen. Usa la API pública de networldcu/networld-qr sin credenciales. GitHub recibe la IP del servidor. Se revisan hasta 100 publicaciones, sin borradores. Las betas admiten versiones estables y betas. Las estables solo buscan estables. Con el repositorio privado o sin conexión puedes seguir usando el resto del panel.

Lee las notas de la versión y compara el hash del ZIP con su archivo .sha256 usando Get-FileHash en PowerShell o sha256sum en Linux. Detén las escrituras, guarda una copia de archivos y base, sustituye el código y conserva los datos indicados arriba. Comprueba la versión en el pie del panel y prueba un QR dinámico y un enlace antes de reabrir el servicio.

## Crear cuentas para tu familia o equipo

En **Administración → Usuarios y permisos → Crear usuario**, escribe nombre, correo y contraseña. Elige rol y estado. Entrega las credenciales por un canal privado. El usuario puede cambiarlas desde Mi perfil. El primer inicio en web permite aceptar los documentos antes de usar /app/.

En **Configurar registro**, activa o cierra las altas públicas. Los valores guardados se utilizan al registrarse y como punto de partida para las altas manuales. Las cuentas existentes conservan sus valores. El registro está cerrado inicialmente. Las altas públicas se crean como usuarios pendientes, nunca como administradores. Pueden activarse mediante el enlace enviado por correo o desde la edición de la cuenta después de comprobar la identidad.

- Un campo de cuota vacío permite uso ilimitado. Cero bloquea nuevas altas o detiene el registro mensual de escaneos. Al reducir la cuota se conservan los recursos existentes.
- Se pueden limitar QR estáticos, dinámicos, enlaces, páginas publicadas, escaneos y días de historial de QR.
- Los permisos controlan diseño avanzado, lotes, estadísticas, CSV de estadísticas, historial y caducidad de enlaces, generación desde enlaces y análisis avanzado. Los permisos de análisis y CSV dependen del acceso a estadísticas.
- Los administradores tienen acceso global, incluido el contenido de códigos de otras cuentas. El rol se debe otorgar solo a personas de confianza. La propia cuenta no se puede suspender ni degradar desde la gestión de usuarios.
- Suspender a un usuario impide acceder al panel. Comprueba por separado las redirecciones que deban quedar fuera de servicio.

## Mantenimiento

- Programa diariamente como usuario del sitio el comando php cron/purge-analytics.php con rutas absolutas. Conserva al menos el mes en curso para calcular consumo. La limpieza cubre los escaneos de QR y sus agregados, no las estadísticas de enlaces.
- Conserva juntos en el plan de recuperación la base, el código, las cargas y el archivo .env. Protege las copias y guarda la clave también en un lugar seguro. Perderla impide recuperar los datos Wi-Fi cifrados y las credenciales SMTP.
- Para recuperar un administrador desde una terminal privada del servidor ejecuta php bin/reset-admin.php correo@example.org. Cambia la contraseña generada al entrar. La herramienta revoca sesiones y no reactiva administradores suspendidos.
- Para volver a una copia anterior, pausa escrituras y tareas, guarda el estado actual y restaura el conjunto de archivos, configuración y base del mismo momento. Comprueba acceso, creación, enlaces públicos y la PWA antes de reanudar el servicio.
- Para desinstalar, archiva primero la base y la configuración, retira la tarea programada y desactiva el sitio. Los QR dinámicos y enlaces cortos dependen de conservar su dominio y rutas.

## Desarrollo

La gestión de accesos está en app/Services/Access.php. El esquema está en database/migrations/001_personal.sql. Las pruebas básicas se ejecutan con php tests/access.php. Consulta docs/VALIDACION.md para las comprobaciones de esta beta.

Los componentes QR de terceros incluyen los avisos originales, el texto MIT de Kazuhiko Arase y el archivo de licencia de qrcode-terminal en public/assets/vendor/. El código propio se distribuye bajo [Apache 2.0](LICENSE). Consulta [NOTICE](NOTICE).
