# NETWORLD QR Personal 1.0.0-beta.4

Esta guía cubre la actualización de Personal beta.3 y las instalaciones nuevas. Utiliza una base, carpeta y dominio independientes para Personal. La edición comercial 2.x tiene un esquema distinto.

## Antes de actualizar

- Mantén cerrado el registro hasta probar el correo. Si lo cierras en Administración se conservará ese ajuste.
- Revisa en Administración → Usuarios y permisos las cuentas pendientes de la beta.3 y las cuentas activas sin verificar. Las invitaciones de verificación anteriores dejan de funcionar. Quienes tengan un alta pendiente pueden volver a solicitarla cuando abras el registro. Para recuperar una cuenta sin correo verificado mediante administración, comprueba la identidad por un canal independiente, corrige el correo si hace falta, asigna una contraseña nueva y marca la confirmación de identidad. Si el único administrador ya perdió acceso, recupera la cuenta antes de actualizar con ayuda del operador del servidor.
- La actualización mantiene contraseñas y usuarios actuales. Si abriste el registro anteriormente, revisa las activaciones desconocidas. Una actualización por sí sola no permite identificar quién eligió una contraseña en el pasado.
- Descarga el ZIP y el archivo .sha256 de la misma entrega. Comprueba el hash con Get-FileHash o sha256sum. La copia empaquetada después por GitHub puede tener otro hash.
- Extrae el ZIP en una carpeta temporal fuera de la raíz pública. El contenido debe empezar por app/, bin/, config/, database/, public/ y demás carpetas del proyecto. Conserva los archivos ocultos.

## Actualizar desde beta.3 sin SSH

1. En el panel del hosting pausa el tráfico al sitio y detén la tarea de mantenimiento. Guarda una copia privada del directorio completo, incluyendo .env, storage/, public/uploads/ y los archivos ocultos. Exporta la base de Personal desde phpMyAdmin. Verifica que puedes restaurar ambos respaldos. Guarda APP_KEY sin modificarla, pues protege las claves Wi-Fi y SMTP.
2. Abre en phpMyAdmin la base de Personal beta.3. En Importar selecciona únicamente **database/migrations/002_security.sql** del ZIP nuevo. Ejecuta el archivo completo una vez. No importes 001_personal.sql ni vuelvas a ejecutar el asistente.
3. Comprueba que existen signup_requests, email_changes, scan_usage, bot_daily y activity_limits. La migración añade estas cinco tablas y calcula el consumo inicial del mes con los escaneos humanos de QR que no estaban en papelera. Si falla la importación, conserva el mantenimiento hasta resolverla o restaurar.
4. Sustituye los archivos de la aplicación por los de la beta.4 en la raíz del proyecto. Mantén intactos .env, storage/ y public/uploads/. Si usas un directorio nuevo, copia esos tres elementos desde tu respaldo antes de activar el sitio. La raíz visible del dominio debe seguir apuntando únicamente a public/. Revisa el propietario y los permisos. Si tu proveedor conserva código PHP anterior en memoria, recarga PHP-FPM desde el panel.
5. Prueba el sitio en una ventana privada con acceso restringido al administrador. Las sesiones de la beta.3 deberán iniciar sesión otra vez. Si aparece el asistente, detente y comprueba la raíz, el archivo .env y el bloqueo. No crees otra instalación.
6. Abre Administración → Seguridad. Comprueba los límites antes de reabrir el sitio. En Todos los QR revisa las entradas marcadas «Revisar destino». Los destinos incompatibles quedan almacenados y se bloquean hasta corregirlos. Con acceso a consola puedes listar los identificadores afectados sin imprimir las direcciones mediante php bin/check-destinations.php. Devuelve 2 si hay destinos que revisar. Puede ejecutarse antes del cambio copiando la configuración en una copia privada de beta.4 conectada a la base de beta.3.
7. Comprueba un enlace corto y un QR dinámico existente. Suspende una cuenta de prueba, confirma el bloqueo de sus recursos y reactívala. Comprueba el inicio de sesión desde la aplicación web instalable. Prueba el envío desde Administración → Correo y la recepción real antes de abrir el registro.
8. Reactiva el sitio y programa una vez al día cron/purge-analytics.php con el usuario del sitio. Si la tarea ya existe conserva una sola copia. Puedes utilizar Cron en HestiaCP. Por ejemplo, si PHP 8.3 es el de tu dominio, adapta la ruta siguiente al usuario y dominio de Personal.

~~~sh
/usr/bin/php8.3 /home/USUARIO/web/DOMINIO/public_html/cron/purge-analytics.php
~~~

La caducidad de los tokens se comprueba incluso sin cron. La tarea elimina registros caducados y conserva las cuentas de usuario. Si tienes mucho tráfico, revisa el crecimiento de activity_limits y la frecuencia del mantenimiento.

## Instalación nueva

Prepara un dominio HTTPS con raíz en public/, una base vacía y un usuario con permisos sobre ella. Abre la web y copia desde el administrador de archivos el código privado de storage/instalacion.txt. Sigue los pasos del asistente, que ejecuta automáticamente 001_personal.sql y 002_security.sql. Después de instalar, retira al proceso PHP la escritura en el código y en la raíz. Conserva escritura solo en storage/ y public/uploads/brand/. Comprueba las recomendaciones de SECURITY.md.

## Funcionamiento de la beta

- El registro público queda cerrado por defecto en instalaciones nuevas. Si se abre, cada dirección recibe un enlace válido 24 horas. Solo sirve el último. El usuario elige una contraseña y acepta los documentos al completar el formulario. Abrir el enlace por sí solo no activa la cuenta. Un formulario de alta exige al menos dos segundos y caduca en una hora.
- Los cambios de correo solicitados desde Mi perfil mantienen el anterior hasta confirmar el nuevo con la contraseña vigente. Si cambiaste la contraseña a la vez, introduce la nueva. Se revocan todas las sesiones y se intenta avisar a la dirección anterior. Las modificaciones administrativas de cuentas siguen siendo operaciones de confianza.
- Las contraseñas nuevas requieren 12 caracteres como mínimo y 72 bytes como máximo, sin NUL. Se rechazan repeticiones y una lista local básica de claves comunes. Los caracteres con acentos y los emojis pueden ocupar varios bytes.
- Suspender una cuenta bloquea los destinos dinámicos, enlaces cortos y páginas publicadas. No cambia el estado individual de los recursos ni modifica QR estáticos ya distribuidos.
- Los QR Wi-Fi ajenos muestran metadatos y controles de moderación. Ni el contenido ni la imagen se entregan en la vista administrativa. Quien controla el servidor y APP_KEY mantiene capacidad técnica de descifrado. El administrador también puede restablecer credenciales. Otorga ese rol solo a personas de confianza.
- Administración → Seguridad configura los topes del sistema. Por defecto se permiten 500 QR, 500 enlaces y 20 campañas por cuenta en una hora. Cada elemento de un lote cuenta. Hay un máximo de 100 campañas para usuarios. Las cuotas individuales siguen aplicándose. Reducir el límite no elimina contenido.
- Por defecto se contabilizan hasta 60 accesos por recurso e IP por minuto. La redirección sigue operativa cuando se supera el límite o falla la analítica. Si varios visitantes comparten una salida a Internet se puede producir subregistro. Los bots reconocidos de QR dinámicos se agregan por día en bot_daily y quedan fuera de la cuota humana. Borrar un QR ya no recupera el consumo del mes en curso.
- Las sesiones tienen por defecto 1 h de inactividad y 12 h de duración máxima para administradores, 24 h y 7 días para usuarios. El servidor o navegador puede cerrarlas antes. Las sesiones se comprueban en las solicitudes autenticadas.

## Volver atrás

Pausa web y cron. Guarda una copia del estado actual por separado. Restaura el código, las cargas, la configuración y la base del mismo respaldo de beta.3. Restaura la base en un esquema vacío o desde una instantánea completa. Verifica el dominio y APP_KEY, inicia sesión, prueba redirecciones y reactiva cron. Las escrituras posteriores al respaldo no aparecen en la copia restaurada. Mientras uses la versión anterior mantén cerrado el registro público.
