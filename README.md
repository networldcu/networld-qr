<img src="public/favicon.svg" width="58" alt="NETWORLD">

# NETWORLD QR Personal

[English guide](docs/EN.md) · [Descargas](https://github.com/networldcu/networld-qr/releases) · [Seguridad](SECURITY.md) · [Apache 2.0](LICENSE)

**Tus códigos QR, en tu propio servidor.** Crea códigos QR y enlaces cortos con tu dominio. Comparte la plataforma con tu familia o tu equipo y decide qué puede hacer cada persona.

¿Ya imprimiste los carteles de un curso y se agotaron las plazas? Con un QR dinámico puedes cambiar el destino del formulario de inscripción a una lista de espera sin volver a imprimir los carteles.

## Qué puedes hacer

- Diseñar códigos estáticos y dinámicos con colores, plantillas y logotipos. Descárgalos en PNG, SVG o PDF.
- Crear enlaces cortos y páginas públicas, agruparlos en campañas y consultar escaneos y clics.
- Abrir o cerrar el registro, crear cuentas y definir permisos, cuotas y límites de actividad.
- Usar el panel desde el navegador o instalar la aplicación web en el móvil.

![Administración de cuentas y permisos](docs/users.png)

[Ver el formulario móvil](docs/mobile.png)

## Antes de empezar

**Beta 1.0.0-beta.4** · Prueba la plataforma en un sitio independiente antes de utilizarla con enlaces críticos. El software es gratuito. El alojamiento y el dominio corren por tu cuenta.

Descarga el ZIP de Personal y el archivo SHA-256 de la misma [publicación](https://github.com/networldcu/networld-qr/releases). Verifica la descarga. El asistente prepara automáticamente las tablas y crea la cuenta administradora. El registro público empieza cerrado.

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
5. En el administrador de archivos del hosting, abre storage/instalacion.txt dentro del proyecto. Copia el código generado automáticamente y pégalo en el asistente. El contenido es privado. No lo compartas ni intentes abrirlo por URL.
6. Introduce los datos de una base vacía. Si no existe y el usuario tiene permiso, puedes marcar Crear la base si no existe. En HestiaCP se recomienda crearla en el panel. Completa la identidad del sitio y la cuenta administradora. El asistente crea las tablas, guarda .env, elimina el código y cierra la instalación. Conserva la APP_KEY y una copia privada de .env.
7. Entra en la web y acepta los documentos. En Administración configura identidad, textos legales y correo. Prueba el envío antes de abrir el registro o cambiar tu correo. No se necesitan comandos para instalar.
8. Al terminar, retira los permisos de escritura de PHP en la raíz y en el código. Mantén la escritura en `storage/` y `public/uploads/brand/`. Consulta las [recomendaciones del servidor](SECURITY.md).

## Prueba tu primer QR dinámico

1. Abre **Mis QR → Crear código QR**. Selecciona una dirección web y el modo dinámico.
2. Introduce una URL y personaliza el diseño. La vista previa es un ejemplo. Guarda el código y descarga el archivo final.
3. Escanéalo, edita el destino y vuelve a escanear la misma imagen. Conserva el dominio y la ruta para que el código siga funcionando.

## Crear cuentas para tu familia o equipo

En **Administración → Usuarios y permisos → Crear usuario**, escribe nombre, correo y contraseña. Elige rol y estado. Entrega las credenciales por un canal privado. El usuario puede cambiarlas desde Mi perfil. El primer inicio en web permite aceptar los documentos antes de usar /app/.

En **Configurar registro**, activa o cierra las altas públicas. Los valores guardados se utilizan al registrarse y como punto de partida para las altas manuales. Las cuentas existentes conservan sus valores. El registro está cerrado inicialmente. La solicitud caduca en 24 horas. La cuenta se activa cuando el destinatario elige su contraseña y acepta los documentos desde el enlace recibido. Solo se crean usuarios sin privilegios administrativos.

- Un campo de cuota vacío permite uso ilimitado. Cero bloquea nuevas altas o detiene el registro mensual de escaneos. Al reducir la cuota se conservan los recursos existentes.
- Se pueden limitar QR estáticos, dinámicos, enlaces, páginas publicadas, escaneos y días de historial de QR.
- Los permisos controlan diseño avanzado, lotes, estadísticas, CSV de estadísticas, historial y caducidad de enlaces, generación desde enlaces y análisis avanzado. Los permisos de análisis y CSV dependen del acceso a estadísticas.
- Los administradores pueden moderar los recursos. La interfaz oculta el contenido de los códigos Wi-Fi de otras personas. El rol se debe otorgar solo a personas de confianza. La propia cuenta no se puede suspender ni degradar desde la gestión de usuarios.
- Suspender a un usuario impide acceder al panel. Se suspenden sus QR dinámicos, enlaces y páginas públicas. Los QR estáticos ya impresos son independientes.

## Mantenimiento

- Programa diariamente como usuario del sitio el comando php cron/purge-analytics.php con rutas absolutas. Conserva al menos el mes en curso para calcular consumo. La limpieza cubre los escaneos de QR y sus agregados, no las estadísticas de enlaces.
- Conserva juntos en el plan de recuperación la base, el código, las cargas y el archivo .env. Protege las copias y guarda la clave también en un lugar seguro. Perderla impide recuperar los datos Wi-Fi cifrados y las credenciales SMTP.
- Para recuperar un administrador desde una terminal privada del servidor ejecuta php bin/reset-admin.php correo@example.org. Cambia la contraseña generada al entrar. La herramienta revoca sesiones y no reactiva administradores suspendidos.
- Para volver a una copia anterior, pausa escrituras y tareas, guarda el estado actual y restaura el conjunto de archivos, configuración y base del mismo momento. Comprueba acceso, creación, enlaces públicos y la PWA antes de reanudar el servicio.
- Para desinstalar, archiva primero la base y la configuración, retira la tarea programada y desactiva el sitio. Los QR dinámicos y enlaces cortos dependen de conservar su dominio y rutas.

## Desarrollo

La gestión de accesos está en app/Services/Access.php. El esquema se instala en orden desde database/migrations/. Pruebas locales con php tests/access.php, php tests/releases.php y php tests/security.php. Consulta las [pruebas de laboratorio](docs/VALIDACION.md) y la [ficha del proyecto](CHANGELOG.md).

Los componentes QR de terceros incluyen los avisos originales, el texto MIT de Kazuhiko Arase y el archivo de licencia de qrcode-terminal en public/assets/vendor/. El código propio se distribuye bajo [Apache 2.0](LICENSE). Consulta [NOTICE](NOTICE).
