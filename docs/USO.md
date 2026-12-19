# Uso y administración de NETWORLD QR Personal

[Instalación](../README.md#instalación-en-hestiacp) · [Seguridad del servidor](../SECURITY.md)

## Funcionamiento de la beta

- El registro público queda cerrado por defecto en instalaciones nuevas. Si se abre, cada dirección recibe un enlace válido 24 horas. Solo sirve el último. El usuario elige una contraseña y acepta los documentos al completar el formulario. Abrir el enlace por sí solo no activa la cuenta. Un formulario de alta exige al menos dos segundos y caduca en una hora.
- Los cambios de correo solicitados desde Mi perfil mantienen el anterior hasta confirmar el nuevo con la contraseña vigente. Si cambiaste la contraseña a la vez, introduce la nueva. Se revocan todas las sesiones y se intenta avisar a la dirección anterior. Las modificaciones administrativas de cuentas siguen siendo operaciones de confianza.
- Las contraseñas nuevas requieren 12 caracteres como mínimo y 72 bytes como máximo, sin NUL. Se rechazan repeticiones y una lista local básica de claves comunes. Los caracteres con acentos y los emojis pueden ocupar varios bytes.
- Suspender una cuenta bloquea los destinos dinámicos, enlaces cortos y páginas publicadas. No cambia el estado individual de los recursos ni modifica QR estáticos ya distribuidos.
- Los QR Wi-Fi ajenos muestran metadatos y controles de moderación. Ni el contenido ni la imagen se entregan en la vista administrativa. Quien controla el servidor y APP_KEY mantiene capacidad técnica de descifrado. El administrador también puede restablecer credenciales. Otorga ese rol solo a personas de confianza.
- Administración → Seguridad configura los topes del sistema. Por defecto se permiten 500 QR, 500 enlaces y 20 campañas por cuenta en una hora. Cada elemento de un lote cuenta. Hay un máximo de 100 campañas para usuarios. Las cuotas individuales siguen aplicándose. Reducir el límite no elimina contenido.
- Por defecto se contabilizan hasta 60 accesos por recurso e IP por minuto. La redirección sigue operativa cuando se supera el límite o falla la analítica. Si varios visitantes comparten una salida a Internet se puede producir subregistro. Los bots reconocidos de QR dinámicos se agregan por día en bot_daily y quedan fuera de la cuota humana. Borrar un QR ya no recupera el consumo del mes en curso.
- Las sesiones tienen por defecto 1 h de inactividad y 12 h de duración máxima para administradores, 24 h y 7 días para usuarios. El servidor o navegador puede cerrarlas antes. Las sesiones se comprueban en las solicitudes autenticadas.
