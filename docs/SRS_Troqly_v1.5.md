# Especificación de Requisitos de Software (SRS) — Troqly

**Plataforma web de trueque de artículos · Versión escolar 1.5** Tecnológico Nacional de México, Campus Querétaro · Ingeniería en Sistemas Computacionales Equipo: Hernández Aguilar Mauricio, Martínez Pérez José Armando, Gómez Castañón Bryan Jesús, Castillo Cabrera Sebastián Docente: Laura Lucia Fernández Romero · Noviembre de 2026 · Basado en IEEE 830-1998

## Historial de versiones

| Versión | Fecha | Cambios |
| --- | --- | --- |
| 1.0 | Noviembre 2026 | Alcance escolar inicial: RF01 a RF13, RNF01 a RNF09. |
| 1.1 | 5 de noviembre de 2026 | Se incorporan las historias de usuario de las Épicas 1 (chat) y 2 (seguridad): RF14 a RF20, RNF10 y RNF11; se amplían RF01, RF02, RF09 y RNF01. Se actualiza el estado según la revisión del código y la reorganización de carpetas. Se agregan la sección 7 (trazabilidad) y el Apéndice C. |
| 1.2 | 5 de noviembre de 2026 | Ajustes por la auditoría de la iteración 1 (`docs/Auditoria_Troqly_2026-11-05.md`): RF10 pasa a Inconsistente, se precisan las brechas de RF08, RF09 y RF14, se agrega la clasificación de estados de la auditoría, nuevas pruebas en la sección 6 y las correcciones 10 a 17 del Apéndice B. |
| 1.5 | 26 de noviembre de 2026 | Código v3.1 (197 pruebas automáticas): nuevo **RF22** (eliminar la propia cuenta); RF20 agrega el aviso de límite de enlaces y la espera de 1 día tras recuperar; envío real de correos con copia en `logs/correo_salida.log` (tokens ocultos); repositorio Git del proyecto. |
| 1.4 | 19 de noviembre de 2026 | Requerimientos de seguridad del 19 de noviembre (código v3.0, 189 pruebas automáticas): nuevo **RF21** (aprobación de artículos por el administrador) y **RNF12** (filtro de entrada con registro dedicado `logs/security.log`); RF19 agrega el correo automático y el botón bloqueado con cuenta regresiva; RNF01 cambia a **escape de los mensajes del chat antes de guardarlos** (decisión del equipo, opción A) y 100 % de sentencias preparadas; reglas 12 a 14; modelo de datos con las columnas de aprobación; migración `database/migracion_v2_a_v3.sql`. |
| 1.3 | 5 de noviembre de 2026 | Implementación completa (código v2.0) y segunda auditoría (`docs/Auditoria_Troqly_iteracion2.md`, 156 pruebas automáticas). Se precisa la regla 2 y se agregan las reglas 8 a 11; se actualizan estados, criterios de RF05, RF13, RF16, RF18 y RF20, el modelo de datos, la sección 6 y el Apéndice B. |

## Resumen del proyecto

**Troqly** es una plataforma web donde personas intercambian artículos de segunda mano sin usar dinero. Un usuario publica lo que ya no usa, busca lo que le interesa, conversa con el dueño por un chat interno y propone un trueque. El dueño lo acepta o lo rechaza. La entrega física se acuerda entre las personas, fuera de la plataforma.

Este documento define un alcance **realista para un proyecto escolar de cuatro integrantes**: se conserva el núcleo (publicar, buscar, chatear, proponer y aceptar trueques, moderación básica), se refuerzan el chat y la seguridad de las cuentas, y se deja fuera todo lo que dependía de un negocio real (monetización, app móvil, reputación, verificación, alianzas). El alcance se apoya en lo que el código ya tiene (PHP + MySQL) y marca lo que falta construir.

**Objetivo del proyecto:** entregar una versión Beta funcional y demostrable de una plataforma web de trueque que permita completar el ciclo *publicar → buscar → negociar → acordar trueque*, con seguridad básica de cuentas y datos y documentación coherente con el código.

**Criterios de éxito (escolares):** *(v1.3: el ciclo completo ya funciona en las pruebas automáticas; falta repetirlas en XAMPP con MariaDB, ver Apéndice B)*

- El ciclo completo funciona de punta a punta en una demostración con al menos 10 cuentas de prueba y 5 trueques simulados.
- No quedan vulnerabilidades básicas conocidas (inyección SQL, XSS, contraseñas en texto plano, credenciales en el repositorio, fuerza bruta en el login).
- Todos los requisitos de prioridad Alta están implementados y verificados con las pruebas de la sección 6.
- La documentación describe lo que el sistema realmente hace.

## 1. Introducción

### 1.1 Propósito

Definir de forma clara y verificable los requisitos funcionales y no funcionales de Troqly para el equipo de desarrollo, el docente evaluador y quien reciba el proyecto después.

### 1.2 Alcance

**Dentro del alcance (Beta escolar):**

- Registro, inicio y cierre de sesión con correo y contraseña, con política de contraseña segura.
- Bloqueo temporal de cuentas tras intentos fallidos de inicio de sesión.
- Recuperación de contraseña mediante enlace de un solo uso enviado por correo.
- Autenticación de dos factores (2FA) opcional con aplicación de autenticación (TOTP).
- Publicación, edición y cambio de disponibilidad de artículos, con una foto por artículo.
- Listado de artículos con búsqueda por texto y filtro por categoría.
- Perfil con las publicaciones propias, edición de datos básicos y configuración de notificaciones y 2FA.
- Chat privado 1 a 1 con actualización automática por consultas periódicas (polling): historial con carga incremental, envío de fotografías, indicador de escritura y avisos del navegador.
- Propuesta formal de trueque, con aceptación o rechazo.
- Reporte de publicaciones y moderación básica por un administrador.
- Registro (log) de eventos de seguridad en el servidor.

**Fuera del alcance (se documenta como trabajo futuro):**

- Aplicación móvil nativa (se ofrece solo sitio web responsivo).
- Pagos, publicidad, servicios premium, comisiones y alianzas logísticas.
- Reputación, calificaciones, insignias y gamificación.
- Verificación de identidad o perfiles verificados.
- Chat con WebSockets, notificaciones push con la plataforma cerrada (service workers), notas de voz y videollamadas.
- 2FA por SMS y cualquier servicio de mensajería de pago.
- Correo automático distinto de la recuperación de contraseña (por ejemplo, avisos de bloqueo o de mensajes nuevos).
- Mapas, geolocalización y varias fotos por artículo.
- Inicio de sesión con redes sociales.
- Infraestructura en la nube de pago (AWS u otra) y metas de usuarios reales (80 usuarios, 15 trueques).

### 1.3 Personal involucrado

| Integrante | Rol en el proyecto | Responsabilidad principal |
| --- | --- | --- |
| Hernández Aguilar Mauricio | Líder de proyecto | Seguimiento, integración, revisión de calidad |
| Martínez Pérez José Armando | Desarrollador backend y BD | PHP, MySQL, seguridad del servidor |
| Gómez Castañón Bryan Jesús | Desarrollador frontend | Interfaces, validaciones del cliente |
| Castillo Cabrera Sebastián | Desarrollador frontend y documentación | Interfaces, pruebas, documentos y presentación |

Los roles replican la asignación del ERS original, con el marketing reducido a la presentación del proyecto. Cada integrante programa y todos participan en las pruebas. Para las Épicas 1 y 2 se sugiere dividir el trabajo en dos parejas: autenticación y bloqueos (backend) y chat (frontend y backend).

### 1.4 Definiciones

| Término | Significado |
| --- | --- |
| Artículo / publicación | Objeto que un usuario ofrece para intercambio |
| Trueque / intercambio | Acuerdo entre dos usuarios para cambiar un artículo por otro |
| Propuesta | Solicitud formal de trueque que hace un usuario sobre un artículo ajeno, ofreciendo uno propio |
| Polling | Consulta periódica al servidor para obtener mensajes nuevos |
| 2FA / TOTP | Autenticación de dos factores; TOTP es el código de 6 dígitos que genera una aplicación como Google Authenticator y que cambia cada 30 s |
| Token de recuperación | Cadena aleatoria de un solo uso, enviada por correo, que permite fijar una nueva contraseña |
| Hash | Transformación irreversible de un dato (por ejemplo, la contraseña con bcrypt); no es cifrado, porque no se puede revertir |
| Notificación del navegador | Aviso emergente del sistema operativo generado con la API `Notification`, mientras la pestaña de Troqly está abierta |
| HU | Historia de usuario |
| RF / RNF | Requisito funcional / no funcional |
| Beta | Versión funcional completa para evaluación |

### 1.5 Referencias

Project Charter de Troqly, Estudio de viabilidad, Plan de aseguramiento de calidad, diagrama de casos de uso (Arquitectura\_general.pdf), documento de historias de usuario (Troqly\_HU.docx) y estándar IEEE 830-1998.

## 2. Descripción general

### 2.1 Perspectiva del producto

Troqly es una aplicación web independiente con arquitectura de tres capas:

- **Cliente:** HTML, CSS (`assets/css/app.css` con los componentes, `assets/css/style.css` con las utilidades de Tailwind CSS ya compiladas y `assets/css/chat.css`) y JavaScript nativo, en navegador de escritorio o móvil.
- **Servidor:** PHP 8 con PDO; páginas PHP y un endpoint AJAX (`api/chat_handler.php`) que responde JSON.
- **Datos:** MySQL o MariaDB.
- **Servicios externos:** Cloudinary, para las fotos de los artículos y del chat; un servidor SMTP gratuito (por ejemplo, Gmail con PHPMailer), solo para la recuperación de contraseña.

### 2.2 Funciones principales

Registro e inicio de sesión seguro · recuperación de contraseña · 2FA opcional · publicar y editar artículos · buscar y filtrar · perfil · chat 1 a 1 con historial, fotos, indicador de escritura y avisos · proponer, aceptar y rechazar trueques · reportar contenido · moderar.

### 2.3 Tipos de usuario

| Usuario | Descripción | Permisos |
| --- | --- | --- |
| Visitante | Persona sin sesión | Ver el listado, registrarse, iniciar sesión y recuperar contraseña |
| Usuario | Persona registrada | Publicar, buscar, chatear, proponer y responder trueques, reportar, configurar notificaciones y 2FA |
| Administrador | Integrante del equipo | Todo lo anterior, más revisar reportes, ocultar publicaciones, suspender cuentas y consultar el registro de seguridad |

### 2.4 Restricciones

- **Tiempo:** entrega dentro del calendario escolar; las Épicas 1 y 2 se planean para un sprint de 3 semanas.
- **Personal:** solo los cuatro integrantes, sin apoyo externo.
- **Tecnología:** sitio web responsivo; PHP y MySQL; herramientas gratuitas o de bajo costo (por eso se usa TOTP en lugar de SMS y polling en lugar de WebSockets).
- **Despliegue:** local (XAMPP) o hosting gratuito o de bajo costo. *Decisión pendiente del equipo.*

### 2.5 Suposiciones y dependencias

- Los usuarios tienen conexión a internet y un navegador reciente (Chrome, Firefox o Safari).
- La cuenta de Cloudinary del proyecto sigue activa. Sin ella no se pueden subir fotos.
- Existe una cuenta de correo del proyecto con contraseña de aplicación para enviar los enlaces de recuperación. Sin ella, la recuperación no funciona, pero el resto del sistema sí.
- Las notificaciones del navegador dependen de que el usuario las permita y de que la pestaña de Troqly siga abierta.
- Los trueques se pactan y cumplen bajo responsabilidad de los usuarios; Troqly no actúa como intermediario legal ni logístico.
- Los datos de la demostración son de prueba, no personales reales.

## 3. Requisitos funcionales

Estado según la segunda auditoría (5 de noviembre de 2026), actualizado con las pruebas del 19 de noviembre de 2026 (v3.0): **Validado** (cumple los 10 puntos de completitud y pasa sus pruebas automáticas), **Implementado** (funciona y tiene pruebas, pero depende de un servicio externo que se simuló en las pruebas), **Parcial**, **Inconsistente** o **Pendiente**. Las pruebas automáticas se ejecutaron con SQLite y Chromium; antes de la entrega deben repetirse en XAMPP con MariaDB (Apéndice B). Prioridad: Alta, Media o Baja. La columna HU indica la historia de usuario de origen (ver sección 7).

### 3.1 Cuentas y seguridad de acceso

| ID | Requisito | Prior. | Estado | HU | Criterio de aceptación |
| --- | --- | --- | --- | --- | --- |
| RF01 | **Registro.** El visitante crea una cuenta con nombre, correo, teléfono y contraseña, y acepta los términos y condiciones. | Alta | Validado | 2.3 | Rechaza correos inválidos o repetidos con un mensaje claro; la contraseña exige mínimo 8 caracteres, una mayúscula y un número, validado en tiempo real en el navegador y otra vez en el servidor; se guarda como hash bcrypt; no se crea la cuenta sin aceptar términos. |
| RF02 | **Inicio y cierre de sesión** con correo y contraseña. | Alta | Validado | — | Credenciales correctas abren sesión; incorrectas muestran un error genérico; cerrar sesión destruye la sesión; el identificador de sesión se regenera al entrar; si la cuenta tiene 2FA activo, se pide el código antes de abrir sesión (RF18). |
| RF18 | **Autenticación de dos factores (2FA) con aplicación.** En "Configuración de perfil", un interruptor activa o desactiva el 2FA. | Baja | Validado | 2.1 | Al activarlo se muestra un código QR para registrar la cuenta en una aplicación de autenticación y se pide un código de 6 dígitos para confirmar; con 2FA activo, el login pide el código y solo acepta el vigente (ventana de 30 s, con tolerancia de un periodo); desactivarlo exige la contraseña actual; un código ya usado no se acepta otra vez; 5 códigos incorrectos bloquean la cuenta 15 minutos; el secreto se guarda cifrado. |
| RF19 | **Bloqueo por intentos fallidos.** | Alta | Validado | 2.2 | Cada intento fallido suma 1 al contador de la cuenta; un inicio de sesión correcto lo reinicia a cero y borra cualquier bloqueo. Al 5.º intento fallido seguido (o al 5.º código 2FA incorrecto) la cuenta queda bloqueada **exactamente 15 minutos** (`bloqueado_hasta`) y se envía **automáticamente un correo** al usuario con la hora de desbloqueo, la IP y un enlace para cambiar la contraseña. Durante el bloqueo el servidor rechaza incluso la contraseña correcta, y el botón "Entrar" aparece **deshabilitado con una cuenta regresiva mm:ss**; los segundos restantes los calcula el servidor desde la base en cada carga, así que recargar la página no salta el bloqueo; si se escribe otro correo, el botón se habilita. Cada bloqueo queda en el registro de seguridad (RNF10). |
| RF20 | **Recuperación de contraseña.** Desde el login, el usuario pide un enlace de recuperación con su correo. | Media | Implementado (envío real por SMTP pendiente de probar; validado en modo demostración) | 2.3 | El mensaje en pantalla es el mismo exista o no el correo; el enlace contiene un token aleatorio que caduca 15 minutos después de generarse y sirve una sola vez; la nueva contraseña cumple la política de RF01; al cambiarla se invalidan los demás tokens del usuario; sin servidor SMTP configurado (modo demostración) el correo se guarda en `logs/correo_salida.log`. |

### 3.2 Publicaciones y búsqueda

| ID | Requisito | Prior. | Estado | HU | Criterio de aceptación |
| --- | --- | --- | --- | --- | --- |
| RF03 | **Publicar artículo** con título, descripción, categoría y una foto obligatoria. | Alta | Validado | — | No se publica sin título, categoría ni foto; la URL de la foto debe pertenecer a la cuenta de Cloudinary del proyecto; el artículo se guarda en estado *pendiente* y aparece en el listado cuando un administrador lo aprueba (RF21). |
| RF04 | **Editar publicación propia.** | Alta | Validado | — | Solo el dueño puede editar; otro usuario es redirigido. Toda edición con cambios regresa el artículo a *pendiente*, borra los datos de la aprobación anterior y lo saca del listado hasta que se apruebe de nuevo (RF21). |
| RF21 | **Aprobación de artículos.** Cada artículo nuevo o editado pasa por la revisión de un administrador antes de mostrarse. | Alta | Validado | — | Estados `pendiente`, `aprobado` y `rechazado` (`productos.estado_publicacion`). Solo los aprobados aparecen en el listado, se pueden solicitar u ofrecer en una propuesta y se pueden aceptar en un trueque. Al aprobar se guardan el **ID y el nombre del administrador** y la **fecha**; al rechazar se guardan el administrador, la fecha y un motivo obligatorio. La acción solo la ejecuta un usuario con rol `admin`, validado en el servidor en cada petición (un usuario normal recibe HTTP 403). El panel de administración abre en la pestaña "Aprobaciones" con los pendientes primero, muestra quién aprobó o rechazó y cuándo, y el menú muestra un contador de pendientes. El dueño ve la insignia "En revisión", "Aprobado" o "Rechazado" (con el motivo) en su perfil y recibe un aviso en el chat. Si un artículo de una propuesta está pendiente, el chat entre los dos usuarios muestra arriba la leyenda **"Artículo «título» en revisión"**, que desaparece sola al aprobarse. |
| RF05 | **Activar o desactivar disponibilidad** de un artículo propio. | Alta | Validado | — | Un artículo no disponible no aparece en el listado público. El cambio se hace con una petición POST protegida con token CSRF; al desactivarlo se cancelan sus propuestas pendientes y un artículo ya intercambiado no se puede reactivar. |
| RF06 | **Listado de artículos disponibles**, del más reciente al más antiguo. | Alta | Validado | — | Solo muestra artículos aprobados (RF21), disponibles, visibles y de cuentas activas; muestra foto, título, categoría, fecha y nombre del dueño; sin correo ni teléfono. |
| RF07 | **Búsqueda y filtro por categoría.** | Alta | Validado | — | Buscar por texto en título o descripción y filtrar por categoría devuelve solo coincidencias; sin resultados muestra un aviso. |
| RF08 | **Perfil.** El usuario ve sus publicaciones y edita nombre y teléfono. | Media | Validado | 1.4, 2.1 | Los cambios se guardan y se reflejan en el listado; el perfil incluye la sección "Configuración" con los interruptores de notificaciones (RF16) y 2FA (RF18). |
| RF22 | **Eliminar la propia cuenta.** El usuario borra su cuenta y todos sus datos desde Mi perfil. | Media | Validado | — | Pide la contraseña actual y una casilla de confirmación; 5 contraseñas incorrectas en 15 minutos bloquean el intento 15 minutos. Se borran en una transacción la cuenta, sus artículos, mensajes, propuestas (también aceptadas), reportes y tokens; las conversaciones y propuestas compartidas desaparecen también para la otra persona. La sesión se cierra y el correo ya no puede entrar. Una cuenta de administrador no se puede eliminar desde la web (se pide a troqlytroqly@gmail.com). Queda el evento `cuenta_eliminada` en el registro de seguridad. |

### 3.3 Chat

| ID | Requisito | Prior. | Estado | HU | Criterio de aceptación |
| --- | --- | --- | --- | --- | --- |
| RF09 | **Chat 1 a 1 con actualización automática.** Dos usuarios intercambian mensajes de texto y ven una lista de conversaciones con mensajes sin leer. | Alta | Validado | 1.1 | Los mensajes tienen máximo 500 caracteres, validado en el navegador (`maxlength`) y en el servidor; no se envían mensajes vacíos; un mensaje enviado aparece en la pantalla del destinatario en menos de 2 s con conexión estable (polling cada 2 s mientras la conversación está abierta); si el envío falla, el mensaje queda marcado en rojo como "Mensaje pendiente de envío" con opción de reintentar; el contenido, el nombre del contacto y el último mensaje se escapan al mostrarse en todas las vistas del chat; el buscador de usuarios permanece cerrado hasta que el usuario lo abre; no se muestra un estado "En línea" sin dato real; la búsqueda de usuarios no muestra ni busca por correo; no se pueden enviar mensajes a uno mismo ni a usuarios inexistentes. |
| RF14 | **Historial de conversaciones.** | Alta | Validado | 1.3 | Al abrir una conversación se cargan los **50 mensajes más recientes** en orden cronológico, ordenados por `id` (corregido en v2.0); al desplazarse hacia arriba se cargan los 50 anteriores sin perder la posición; cada mensaje muestra la hora en formato HH:MM y, si no es de hoy, también la fecha. |
| RF15 | **Fotografías en el chat.** El usuario adjunta una foto para mostrar el estado real del artículo. | Media | Implementado (subida a Cloudinary simulada en pruebas) | 1.2 | Solo acepta JPG y PNG de máximo 5 MB, restringido en el `uploadPreset` de Cloudinary y validado en el servidor; muestra una miniatura de vista previa antes de confirmar el envío; la imagen se muestra en la conversación y se abre en grande al hacer clic; una foto por mensaje. |
| RF16 | **Avisos de mensajes nuevos en el navegador.** | Media | Implementado (avisos del navegador simulados en pruebas) | 1.4 | Si el usuario dio permiso y la pestaña de Troqly está abierta pero no visible, cada mensaje nuevo genera una notificación del navegador con el nombre del remitente y los primeros 40 caracteres; al hacer clic se abre la conversación con ese usuario; un interruptor en el perfil silencia los avisos; cada mensaje genera un solo aviso aunque haya varias pestañas abiertas; sin permiso o con la pestaña cerrada no hay aviso (el contador de no leídos sigue funcionando). |
| RF17 | **Indicador "escribiendo…".** | Baja | Validado | 1.5 | El indicador aparece en la conversación del receptor en un máximo de 2 s después de que el emisor empieza a escribir; desaparece si el emisor deja de teclear durante 3 s o envía el mensaje; el estado se transmite con el mismo polling del chat, sin WebSockets. |

### 3.4 Trueques y moderación

| ID | Requisito | Prior. | Estado | HU | Criterio de aceptación |
| --- | --- | --- | --- | --- | --- |
| RF10 | **Proponer trueque.** Desde un artículo ajeno disponible, el usuario elige uno de sus artículos disponibles y envía la propuesta; se avisa al dueño por el chat. | Alta | Validado | — | Se crea una propuesta en estado *pendiente*; no se puede proponer sobre un artículo propio ni repetir una propuesta pendiente. |
| RF11 | **Responder propuesta.** El dueño ve sus propuestas recibidas y las acepta o rechaza. | Alta | Validado | — | Al aceptar, ambos artículos pasan a no disponibles y la propuesta queda *aceptada*; al rechazar, queda *rechazada*; el proponente puede ver el resultado. |
| RF12 | **Reportar publicación** con un motivo. | Media | Validado | — | Un usuario registrado crea un reporte; no puede reportar la misma publicación dos veces. |
| RF13 | **Moderación básica.** El administrador aprueba o rechaza artículos (RF21), ve los reportes, oculta o elimina publicaciones, suspende cuentas y consulta el registro de seguridad y los intentos maliciosos bloqueados (`logs/security.log`). | Media | Validado | 2.4 | Solo el administrador accede y ejecuta acciones; una cuenta suspendida pierde su sesión abierta, no inicia sesión y sus publicaciones no aparecen; una publicación oculta no aparece en el listado; solo se eliminan publicaciones que no forman parte de propuestas (las demás se ocultan). |

### 3.5 Reglas de negocio

1. Un usuario solo edita o desactiva sus propias publicaciones.
2. Un artículo **ofrecido** participa en una sola propuesta pendiente a la vez; un artículo **solicitado** puede recibir varias propuestas. Un usuario no puede tener dos propuestas pendientes por el mismo artículo.
3. Aceptar una propuesta desactiva ambos artículos; el acuerdo de entrega se hace por el chat.
4. Se prohíben artículos ilícitos, peligrosos o restringidos por la ley; el administrador puede ocultarlos.
5. Troqly no maneja dinero ni garantiza la entrega física.
6. Las fotos del chat siguen las mismas prohibiciones que las publicaciones y solo las ven los dos participantes de la conversación.
7. El correo y el teléfono de un usuario nunca se comparten con otros; toda negociación ocurre en el chat.
8. Al aceptar una propuesta se cancelan automáticamente las demás propuestas pendientes que incluyan cualquiera de los dos artículos, y se avisa por el chat.
9. Si el dueño marca un artículo como no disponible, o el administrador lo oculta, sus propuestas pendientes se cancelan.
10. Un artículo que ya se intercambió no puede volver a estar disponible.
11. Al suspender una cuenta se cancelan sus propuestas pendientes y sus publicaciones dejan de mostrarse.
12. Un artículo solo se muestra, se ofrece o se intercambia si está aprobado por un administrador; editarlo lo regresa a revisión.
13. Una propuesta que incluye un artículo en revisión sigue pendiente, pero no se puede aceptar hasta que se apruebe; si el artículo se rechaza, sus propuestas pendientes se cancelan.
14. Un mensaje del chat con etiquetas HTML peligrosas (por ejemplo `<script>`) se rechaza y no se guarda.

## 4. Requisitos no funcionales

| ID | Categoría | Requisito |
| --- | --- | --- |
| RNF01 | Seguridad | Contraseñas con hash bcrypt. **El 100 % de las consultas usa sentencias preparadas** de PDO (sin emulación), incluidos `LIMIT`/`OFFSET` y la zona horaria de la conexión; ningún dato del usuario se concatena en SQL (lo comprueba una revisión automática del código). Toda salida **se escapa al mostrarse** con `htmlspecialchars` (PHP) o `textContent` (JavaScript). Además, por decisión del equipo (opción A), los **mensajes del chat se escapan antes de guardarse** (`< > & " '` pasan a entidades HTML con `htmlspecialchars`, ENT_QUOTES); el límite de 500 caracteres se mide sobre el texto original, y el navegador los decodifica y los muestra con `textContent`, sin interpretarlos como HTML. Las etiquetas peligrosas se rechazan con el filtro de entrada (RNF12). Las URL de imágenes se validan contra la cuenta de Cloudinary del proyecto. Tokens CSRF en formularios y en las peticiones AJAX que cambian datos; cambios de estado solo por POST. `session_regenerate_id` al iniciar sesión. Validación de entradas en el servidor, no solo en el navegador. Ante una entrada inválida se muestra un mensaje genérico. |
| RNF02 | Privacidad | Ninguna pantalla ni respuesta JSON muestra a otros usuarios el correo, el teléfono ni la contraseña. La comunicación es solo por el chat. |
| RNF03 | Gestión de secretos | Credenciales de la BD, de Cloudinary y del correo SMTP fuera del repositorio (archivo `.env` en `config/`, ignorado por Git). Usuario de BD con permisos mínimos, no `root`. El repositorio no contiene volcados con datos personales ni archivos crudos de MySQL. Los tokens de recuperación y los secretos de 2FA no se guardan en texto plano legible desde la interfaz. |
| RNF04 | Rendimiento | Las páginas cargan en menos de 3 s en la demostración. El chat consulta cada 2 s con la conversación abierta y cada 5 s la lista de conversaciones, solo mientras la pestaña está abierta; cada consulta pide solo los mensajes nuevos desde el último recibido. |
| RNF05 | Usabilidad | Diseño responsivo (móvil y escritorio). Mensajes de error claros. Los formularios indican qué campos son obligatorios y la política de contraseña se muestra mientras se escribe. |
| RNF06 | Compatibilidad | Versiones recientes de Chrome, Firefox y Safari. |
| RNF07 | Disponibilidad | Sin compromiso de porcentaje: el sistema debe estar disponible durante la demostración y la evaluación. |
| RNF08 | Mantenibilidad | Repositorio Git con README, instrucciones de instalación y un script SQL único. Código organizado en carpetas: `config/` (conexión), `api/` (endpoints JSON), `assets/css`, `assets/js`, `assets/img`, `includes/` (partes compartidas), `admin/` (panel), `database/` (scripts SQL) y `docs/`. Una convención de nombres. Si se agregan clases nuevas de Tailwind, se regenera `style.css` (ver `assets/css/LEEME_estilos.md`). |
| RNF09 | Integridad de datos | Claves foráneas en todas las relaciones, codificación `utf8mb4` en todas las tablas e índices en las columnas de búsqueda. |
| RNF10 | Registro de seguridad | El servidor guarda en un archivo de log (fuera de la carpeta pública o protegido) la fecha, la IP, el usuario y el tipo de evento para: intentos fallidos de login, bloqueos, solicitudes de recuperación, cambios de contraseña, activación o desactivación de 2FA y entradas rechazadas por validación. El log nunca guarda contraseñas ni tokens. Los intentos de XSS o inyección SQL van aparte, en `logs/security.log` (RNF12). Ambos archivos están protegidos por `logs/.htaccess`. |
| RNF12 | Filtro de entrada (middleware) | Antes de tocar la base de datos, `includes/seguridad_entrada.php` revisa todos los valores y nombres de campo de GET y POST (también arreglos anidados; se excluyen contraseña, token CSRF, código 2FA y token de recuperación). Normaliza el valor (URL-decoding repetido, entidades HTML, caracteres de ancho completo, bytes nulos) y busca: etiquetas peligrosas y sus variantes (`<script>`, `<iframe>`, `<svg>`, `<object>`, `<style>`, `<form>`…), atributos de evento (`onerror=`, `onload=`…), `javascript:`, `data:text/html`; e inyección SQL (`UNION SELECT`, `' OR '1'='1`, comilla seguida de comentario o de otra sentencia, `SLEEP()`/`BENCHMARK()`, `information_schema`, `DROP TABLE`…). Si detecta un ataque, **detiene la ejecución** y responde HTTP 400 con un mensaje genérico sin detalles técnicos (JSON en la API) y escribe una línea en el archivo dedicado **`logs/security.log`** con la fecha y hora exacta (milisegundos y zona horaria), la IP del cliente, el método y la ruta afectada, el motivo, el campo, el usuario (si hay sesión) y un fragmento del valor. Texto normal como "O'Reilly", "Rock & roll" o "50 %" no se bloquea. |
| RNF11 | Limitación de abuso | Además del bloqueo por cuenta (RF19), se limita la frecuencia de envío de mensajes del chat y de solicitudes de recuperación por usuario e IP. |

## 5. Interfaces y datos

### 5.1 Pantallas

Inicio y listado · registro · login · código 2FA · recuperar contraseña y nueva contraseña · publicar y editar · perfil y configuración (notificaciones, 2FA) · chat · propuestas (recibidas y enviadas) · panel de administrador.

### 5.2 Interfaces externas

- **Cloudinary Upload Widget**, usado desde el navegador. Se usan dos `uploadPreset`: uno para artículos y otro para el chat; ambos restringen el tipo (JPG, PNG) y el tamaño (5 MB).
- **Servidor SMTP** con un cliente propio (`includes/correo.php`, sin dependencias), para el enlace de recuperación (RF20) y el aviso de bloqueo de cuenta (RF19). Sin `SMTP_HOST` (modo demostración) los correos se guardan en `logs/correo_salida.log`.
- **API `Notification` del navegador**, para los avisos de mensajes nuevos.
- **Aplicación de autenticación** (Google Authenticator, Microsoft Authenticator u otra compatible con TOTP) del lado del usuario; el servidor genera el QR y valida el código.

### 5.3 Modelo de datos propuesto

| Tabla | Campos principales | Estado |
| --- | --- | --- |
| `usuarios` | id, nombre, email (único), telefono, password, rol (usuario o admin), activo, fecha\_registro, terminos\_aceptados, intentos\_fallidos, bloqueado\_hasta, secreto\_2fa (cifrado), usa\_2fa, ultimo\_paso\_2fa, notificaciones | Creada en `database/schema.sql` |
| `productos` | id, usuario\_id (obligatorio), titulo, descripcion, imagen\_url (obligatoria), categoria (catálogo), disponible, oculto, **estado\_publicacion** (pendiente, aprobado o rechazado), **aprobado\_por\_id**, **aprobado\_por\_nombre**, **fecha\_aprobacion**, **rechazado\_por\_id**, **fecha\_rechazo**, **motivo\_rechazo**, fecha\_publicacion | Creada; columnas de aprobación agregadas en v3.0 (`migracion_v2_a_v3.sql`) |
| `mensajes_chat` | id, usuario\_id\_remitente, usuario\_id\_destinatario, tipo (texto, imagen, propuesta o sistema), contenido (TEXT, **escapado antes de guardar**; máx. 500 caracteres del texto original), imagen\_url, intercambio\_id, fecha\_envio, leido | Creada; `contenido` pasa a TEXT en v3.0 |
| `escribiendo` | usuario\_id, destinatario\_id, ultima\_tecla | Creada |
| `tokens_recuperacion` | id, usuario\_id, token\_hash, expira, usado, fecha | Creada |
| `intercambios` | id, producto\_solicitado\_id, producto\_ofrecido\_id, proponente\_id, receptor\_id, estado (pendiente, aceptado, rechazado o cancelado), fecha, fecha\_respuesta | Creada |
| `reportes` | id, producto\_id, reportante\_id, motivo, detalle, estado (pendiente, resuelto o descartado), fecha; único por (producto, reportante) | Creada |
| `limites` | id, clave, fecha (para limitar la frecuencia de login, registro, recuperación y chat) | Creada |

Categorías iniciales: Hogar, Electrónica, Libros, Herramientas, Otros.

## 6. Verificación

Todas las pruebas de esta sección están automatizadas en `pruebas/e2e.js` (197 comprobaciones, todas aprobadas el 26 de noviembre de 2026 con el código v3.1; resultados en `docs/evidencias/v3/resultados.json`; la versión anterior tenía 156). Faltan repetirlas en XAMPP con MariaDB y en Firefox y Safari.

| Prueba | Requisitos que cubre |
| --- | --- |
| Recorrido completo con dos cuentas: publicar, buscar, chatear, proponer, aceptar | RF03, RF06, RF07, RF09 a RF11 |
| Registro con contraseñas que no cumplen la política y con correo repetido | RF01 |
| Cinco intentos de login fallidos, correo de aviso, botón bloqueado con cuenta regresiva que sobrevive a la recarga, espera de 15 minutos y login correcto | RF02, RF19, RNF10 |
| Publicar: el artículo queda pendiente y fuera del listado; un usuario normal intenta aprobar (403); el administrador aprueba (se guardan ID, nombre y fecha) y rechaza con motivo; editar regresa a pendiente; leyenda "en revisión" en el chat y trueque bloqueado | RF03, RF04, RF06, RF21 |
| Inyección SQL y XSS (incluye variantes codificadas, mayúsculas, ancho completo y byte nulo) en búsqueda, login, recuperación, registro, publicar y chat: HTTP 400 genérico, nada se guarda y cada intento queda en `logs/security.log` con fecha, IP, ruta y motivo; texto normal no se bloquea | RNF01, RNF12 |
| Mensaje con `"`, `'`, `&` y `<b>`: en la base queda escapado y en la pantalla se ve igual que se escribió | RNF01, RF09 |
| Revisión automática del código: sin `query()`/`exec()` con datos ni `LIMIT` concatenado | RNF01 |
| Recuperación: pedir enlace, usarlo, intentar reusarlo y usar uno de más de 15 minutos | RF20, RNF10 |
| Activar 2FA, iniciar sesión con código correcto, con código vencido y con uno incorrecto | RF18 |
| Intentos de acceso indebido: editar la publicación de otro, entrar al panel de administrador sin serlo | RF04, RF05, RF13 |
| Entradas maliciosas (HTML o scripts en título, foto y mensajes; comillas en campos): se guardan como texto y se muestran escapadas | RNF01 |
| Revisión del repositorio: sin contraseñas, sin volcados ni credenciales | RNF03 |
| Conversación de más de 50 mensajes: se ven los más recientes y al subir cargan los anteriores | RF14 |
| Mensaje de 501 caracteres; envío con la red desconectada | RF09 |
| Enviar una foto JPG, una PNG, un archivo de otro tipo y uno de más de 5 MB | RF15 |
| Pestaña en segundo plano: llega un mensaje, aparece el aviso y el clic abre la conversación; con el interruptor apagado no aparece | RF16 |
| Escribir sin enviar y dejar de teclear 3 s | RF17 |
| Revisión en teléfono y en computadora: todas las páginas con `viewport`, menú móvil que abre y cierra, logo visible | RNF05, RNF06 |
| Enlace en otro sitio hacia una acción que cambia datos: no debe tener efecto | RNF01, RF05 |
| El identificador de sesión cambia al iniciar sesión y la cookie tiene `HttpOnly` | RF02, RNF01 |
| Intentar descargar `database/troqly_db.sql`, `config/` y `docs/` desde el navegador | RNF03 |
| Nombre de usuario y mensaje con HTML en el chat, el buscador y la lista de contactos (`<img src=x onerror=…>` se rechaza; `<b>` se muestra como texto) | RNF01, RNF12, RF09 |

## 7. Trazabilidad de historias de usuario

| HU | Historia | Requisitos | Ajuste respecto a la HU original |
| --- | --- | --- | --- |
| 1.1 | Chat en tiempo real | RF09, RNF04 | "Tiempo real" se cumple con polling cada 2 s, no con WebSockets. |
| 1.2 | Adjuntar fotografías | RF15 | Sin cambios; se usa Cloudinary igual que en las publicaciones. |
| 1.3 | Historial de conversaciones | RF14 | Se agrega la fecha a los mensajes que no son de hoy. |
| 1.4 | Notificaciones push | RF16, RF08 | Se usan avisos del navegador mientras la pestaña está abierta; el push con la plataforma cerrada queda como trabajo futuro. |
| 1.5 | Indicador de escritura | RF17 | Se transmite por polling; el retraso máximo es de 2 s en lugar de 1 s. |
| 2.1 | Autenticación de dos factores | RF18, RF02, RF08 | Código TOTP con aplicación en lugar de SMS (gratuito); el código dura 30 s en lugar de 5 minutos. |
| 2.2 | Bloqueo por intentos fallidos | RF19, RNF10 | v1.4: además del aviso en pantalla y el log, se envía el correo automático y el botón queda bloqueado con cuenta regresiva. |
| 2.3 | Recuperación de contraseña | RF20, RF01 | Sin cambios; la política de contraseña también se aplica en el registro. |
| 2.4 | Sanitización de datos de entrada | RNF01, RNF10, RNF11, RNF12 | v1.4: se cumple como la pide la HU: filtro que rechaza etiquetas peligrosas, mensajes del chat codificados al guardar, 100 % sentencias preparadas y registro dedicado de intentos maliciosos. Se conserva además el escape al mostrar. |
| — | Requerimiento de seguridad del 19 de noviembre: aprobación de artículos | RF21, RF03, RF04, RF06, RF13 | Nuevo en v1.4. |

## Apéndice A. Qué se quitó o cambió del alcance original

| Elemento original | Decisión | Motivo |
| --- | --- | --- |
| App móvil (Charter §2) | Fuera de alcance | El propio Charter §8 la excluye; es contradictorio |
| 80 usuarios y 15 intercambios en 2 meses | Sustituido por demostración con 10 cuentas y 5 trueques | Depende de una difusión real que excede un proyecto escolar |
| Monetización (destacados, publicidad, premium) | Fuera de alcance | Un trueque sin dinero y sin negocio real no la requiere |
| Presupuesto de $1,382,049.50 MXN y AWS | Retirado del SRS | Los desgloses de Charter y viabilidad no coinciden; en una versión escolar se usan recursos gratuitos |
| 85 % de disponibilidad | Cambiado por disponibilidad en la demostración | No hay forma de medirla sin despliegue y monitoreo |
| Chat con WebSockets (incluye HU 1.1 y 1.5) | Cambiado por polling | Es lo que ya funciona y basta para la demostración |
| Notificaciones push (HU 1.4) | Cambiadas por avisos del navegador | El push con la plataforma cerrada requiere service workers y claves de servidor |
| 2FA por SMS (HU 2.1) | Cambiado por 2FA con aplicación (TOTP) | Enviar SMS tiene costo; TOTP es gratuito y más seguro |
| Correo de aviso de bloqueo (HU 2.2) | **Reincorporado en v1.4** (además del aviso en pantalla y el log) | Lo pidió el requerimiento de seguridad del 19 de noviembre; si el correo falla, el bloqueo funciona igual |
| Recuperación de contraseña y correo automático | **Recuperación dentro del alcance** (v1.1); otros correos siguen como trabajo futuro | La HU 2.3 la pide y se resuelve con SMTP gratuito |
| Reputación, insignias, verificación | Trabajo futuro | Complejidad alta y poco valor para la evaluación |
| Varias fotos por artículo | Una foto obligatoria | Coincide con el código y simplifica (las fotos del chat son aparte, RF15) |
| Mapas y geolocalización | Trabajo futuro | Dependen de APIs externas |
| Notas de voz y videollamadas | Trabajo futuro | La propia Épica 1 las deja para sprints futuros |
| Archivo "Modelo de Negocio: Accesorios tecnológicos" y el ERS duplicado | Retirados del paquete | No pertenecen a Troqly o están repetidos |

## Apéndice B. Correcciones obligatorias antes de la entrega

Surgieron de la primera auditoría y se resolvieron en el código v2.0 (segunda auditoría, 5 de noviembre de 2026):

| # | Corrección | Estado |
| --- | --- | --- |
| 1 | Escapar la URL de la imagen y validar que sea de Cloudinary. | **Hecho y probado**: `url_cloudinary_valida()` y `e()` en todas las salidas |
| 2 | Quitar el volcado SQL con contraseña en texto plano y datos personales. | **Hecho**: movido a `_respaldo_*/_retirados/` (bloqueado por `.htaccess` y excluido por `.gitignore`); los datos de prueba ahora son ficticios (`seed.sql`) |
| 3 | Dejar de usar `root` y mover credenciales a `.env`. | **Parcial**: credenciales en `config/.env`; falta crear el usuario `troqly_app` con `database/usuario_bd.sql` y cambiar `DB_USUARIO` |
| 4 | No devolver correos en la búsqueda del chat. | **Hecho y probado** |
| 5 | Mostrar los 50 mensajes más recientes. | **Hecho y probado** (con carga de anteriores) |
| 6 | `toggle_status` por POST con CSRF. | **Hecho y probado** |
| 7 | `utf8mb4` en todas las tablas. | **Hecho** en `schema.sql` y `migracion_v1_a_v2.sql` (falta ejecutarlo en MariaDB) |
| 8 | Hoja de estilos local en lugar del CDN de Tailwind. | **Hecho**: `style.css` + `app.css` + `chat.css` |
| 9 | Organizar el proyecto en carpetas. | **Hecho** |
| 10 | Escapar el contenido del chat con `textContent`. | **Hecho y probado** (4 puntos de XSS) |
| 11 | Regenerar sesión y cookies `HttpOnly`/`SameSite`. | **Hecho y probado** |
| 12 | Bloquear `config/`, `database/`, `docs/`, `logs/` y respaldos con `.htaccess`. | **Hecho**; falta comprobarlo en Apache (las pruebas usan el servidor de PHP, que no lee `.htaccess`) |
| 13 | Buscador del chat que aparecía al cargar. | **Hecho y probado** |
| 14 | `viewport`, menú móvil y logo. | **Hecho y probado** a 375 px |
| 15 | Ordenar mensajes por `id`. | **Hecho y probado** |
| 16 | Quitar estadísticas inventadas, "En línea" y enlaces muertos. | **Hecho** |
| 17 | Validar `publicar.php` en el servidor y controlar errores de PDO. | **Hecho y probado**; los errores se guardan en `logs/errores.log` y el usuario ve un mensaje genérico |

| 18 | Aprobación de artículos, correo y cuenta regresiva del bloqueo, filtro de entrada con `logs/security.log`, escape del chat al guardar y 100 % sentencias preparadas (v3.0). | **Hecho y probado** (189 pruebas); en MariaDB se aplica con `database/migracion_v2_a_v3.sql` |

**Pendiente antes de la entrega:** importar `schema.sql` y `seed.sql` en XAMPP y repetir el recorrido de la sección 6; crear el usuario `troqly_app`; configurar el preset de Cloudinary (JPG/PNG, 5 MB); configurar SMTP si se quiere enviar correos reales; `git init`; revisar en Firefox, Safari y un teléfono real.

## Apéndice C. Orden sugerido para el sprint de 3 semanas

*Este orden se completó en el código v2.0; se conserva como referencia del plan.*

Prioriza lo que reutiliza el código existente y lo que cierra correcciones del Apéndice B:

1. RF09 (límite de 500 caracteres y error de envío) y RF14 (historial), que cierran las correcciones 4 y 5.
2. RNF01 y RNF10 (escape de salidas, validación y log), que cierran la corrección 1.
3. RF19 (bloqueo por intentos fallidos) y la política de contraseña de RF01.
4. RF15 (fotos en el chat).
5. RF16 (avisos del navegador).
6. RF17 (indicador de escritura).
7. RF20 (recuperación de contraseña).
8. RF18 (2FA).

Si el tiempo no alcanza, RF17 y RF18 (prioridad Baja) pasan al siguiente sprint sin afectar los criterios de éxito.
