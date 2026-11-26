# Auditoría de requisitos y calidad — Troqly

**Iteración 2 · 5 de noviembre de 2026 · Código v2.0 contra SRS v1.3**
Alcance: todo el código nuevo en `C:\xampp\htdocs\troqly`, que son 19 páginas y scripts PHP, 4 archivos JS, 3 CSS y 5 scripts SQL. Se revisaron los 20 RF y los 11 RNF.

## Cómo se obtuvo la evidencia

| Tipo | Qué se hizo | Limitación |
| --- | --- | --- |
| Pruebas de extremo a extremo | `pruebas/e2e.js` ejecuta 156 comprobaciones con Playwright y Chromium: escritorio y teléfono de 375 px, 4 a 6 usuarios en paralelo. Resultado: **156 de 156 aprobadas** (`docs/evidencias/iteracion2/resultados.json`). | El servidor de prueba es el integrado de PHP 8.3 con SQLite. El esquema se convierte desde `schema.sql`, pero **no se ejecutó en MariaDB/MySQL**. El servidor de PHP no lee `.htaccess`. |
| Pruebas unitarias | TOTP contra los 4 vectores oficiales del RFC 6238 (aprobados). Generador QR propio decodificado con OpenCV: 5 de 5 textos, versiones 1 a 10, con acentos y emoji. Cliente SMTP contra un servidor SMTP falso, sin TLS (aprobado). | No se probó STARTTLS con un servidor real como Gmail. |
| Dobles de prueba | El widget de Cloudinary y la API `Notification` del navegador se sustituyeron por versiones simuladas, porque el entorno de prueba no tiene internet ni puede mostrar notificaciones reales. | La subida real de fotos y el aviso real del sistema operativo quedan por comprobar en la demostración. |
| Revisión estática | Lectura completa del código nuevo y `php -l` de todos los archivos. | — |

Clasificación usada: **Validado** (cumple los 10 puntos de completitud y pasa sus pruebas), **Implementado** (cumple los 10 puntos, pero una dependencia externa se probó simulada), Parcial, Inconsistente, Obsoleto o Pendiente.

## 1. Resumen ejecutivo

En el entorno de prueba, el código cubre los 20 requisitos funcionales y los 11 no funcionales del SRS v1.3. El ciclo completo funciona de punta a punta: registro, publicación, búsqueda, chat, propuesta, aceptación y moderación. Ninguna prueba falló y no hubo errores internos ni advertencias de PHP.

Aun así, el proyecto **todavía no está listo para entregarse**. Falta lo siguiente:

- Importar el esquema en XAMPP y repetir las pruebas sobre MariaDB. Ninguna consulta se ha ejecutado en el motor real.
- Crear el usuario de BD sin privilegios de `root`.
- Comprobar en vivo Cloudinary, los avisos del navegador y el SMTP real.

## 2. Cobertura del SRS

| Clasificación | RF | Cantidad | % |
| --- | --- | --- | --- |
| Validado | RF01–RF14, RF17, RF18, RF19 | 17 | 85 % |
| Implementado (dependencia externa simulada) | RF15 (Cloudinary), RF16 (Notification), RF20 (SMTP real) | 3 | 15 % |
| Parcial, inconsistente o pendiente | — | 0 | 0 % |

**Cumplimiento estimado: 94 %.** Es el promedio de la matriz: 95 % por cada validado y 85 % por cada implementado. Llegar al 100 % depende de las verificaciones de la sección 8.

**Ambigüedades resueltas en el SRS v1.3:**

- La regla 2 ahora aplica al artículo *ofrecido*.
- Las reglas 8 a 11 definen qué pasa con las propuestas al aceptar, desactivar, ocultar o suspender.
- RF16 genera un solo aviso por mensaje aunque haya varias pestañas abiertas.
- RF13 solo elimina publicaciones que no forman parte de un trueque.

**Conflictos que quedaron eliminados:**

- La etiqueta "WhatsApp" ahora es "Teléfono" y se aclara que no se muestra a nadie.
- La página de inicio ya no promete calificaciones ni muestra estadísticas inventadas.
- El chat ya no muestra "En línea".

## 3. Matriz de trazabilidad (RF)

| ID | Componentes y archivos | BD | Interfaz | Estado | Evidencia (pruebas) | Brechas restantes | % |
| --- | --- | --- | --- | --- | --- | --- | --- |
| RF01 Registro | `registro.php`, `assets/js/app.js`, `includes/bootstrap.php` (`error_password`, `email_valido`, `telefono_valido`) | `usuarios` | Registro, términos, privacidad | Validado | 12/12: casilla de términos; validación en vivo de contraseña y correo; 6 rechazos en servidor; ninguna cuenta inválida creada; hash bcrypt; fecha de aceptación de términos. | — | 95 |
| RF02 Login y logout | `login.php`, `logout.php`, `iniciar_sesion()` | `usuarios` | Login | Validado | 5/5 más 3 de RNF01: la sesión se regenera; cookie `HttpOnly` + `Lax`; logout solo por POST; error genérico; sin redirección abierta; mismo tiempo de respuesta exista o no la cuenta. | — | 95 |
| RF03 Publicar | `publicar.php`, `assets/js/publicar.js` | `productos` | Publicar | Validado | 12/12: el navegador impide publicar sin foto; 9 rechazos en servidor (dominio, otra cuenta de Cloudinary, comillas, GIF, categoría, longitudes); ningún artículo inválido guardado; título con HTML mostrado como texto. | Subida real a Cloudinary sin probar (ver RF15). | 95 |
| RF04 Editar | `publicar.php` | `productos` | Editar | Validado | 4/4: otro usuario no puede editar ni por GET ni por POST directo; el dueño edita; se conserva la foto si no cambia. | — | 95 |
| RF05 Disponibilidad | `perfil.php` (acción `disponibilidad`) | `productos`, `intercambios` | Perfil | Validado | 5/5 más 1 de RNF01: el GET antiguo se ignora; un formulario de otro sitio se rechaza; un artículo ajeno no se puede cambiar; sale y vuelve al listado; un artículo intercambiado no se reactiva. | — | 95 |
| RF06 Listado | `index.php` | `productos`, `usuarios` | Inicio | Validado | 5/5: tarjetas completas; sin correos ni teléfonos en el HTML; orden por fecha; paginación de 12; parámetros inválidos no rompen la página. | — | 95 |
| RF07 Búsqueda | `index.php` (`LIKE … ESCAPE '!'`) | índices `idx_productos_*` | Inicio | Validado | 6/6 más 1 de RNF01: busca en título y descripción; filtra por categoría; aviso sin resultados; `%` se trata como texto; categoría inválida se ignora; búsqueda con HTML escapada. | `LIKE '%…%'` no usa índices; basta para la demo. | 95 |
| RF08 Perfil | `perfil.php` | `usuarios` | Perfil y configuración | Validado | 3/3: edición de nombre y teléfono reflejada en el listado; datos inválidos rechazados; interruptores de avisos y 2FA. | — | 95 |
| RF09 Chat 1 a 1 | `chat.php`, `assets/js/chat.js`, `api/chat_handler.php`, `assets/css/chat.css` | `mensajes_chat` | Chat y API JSON | Validado | 10/10 más 2 de RNF01 y 2 de RNF02: entrega en 1479 ms; Enter envía; límite de 500 en navegador y servidor; rechaza mensajes vacíos, a sí mismo e inexistentes; sin red marca "Mensaje pendiente de envío" y "Reintentar" lo entrega; marca leídos; respuesta JSON; CSRF y método; sin XSS en ninguna vista; buscador cerrado al cargar. | — | 95 |
| RF10 Proponer | `proponer.php` | `intercambios`, `mensajes_chat` | Proponer trueque | Validado | 7/7: no se propone sobre lo propio; solo lista artículos propios disponibles; crea la propuesta pendiente y avisa por chat; no se repite; un artículo ofrecido no entra en dos propuestas pendientes; no se ofrece un artículo ajeno. | Dos propuestas enviadas en el mismo milisegundo podrían ofrecer el mismo artículo; la aceptación sí lo impide (ver R5). | 95 |
| RF11 Responder | `propuestas.php` | `intercambios`, `productos` | Propuestas recibidas y enviadas | Validado | 11/11: contador en la barra; solo el receptor acepta o rechaza; aceptar deja ambos artículos no disponibles, cancela las demás propuestas y avisa; no se acepta dos veces; rechazar; cancelar solo quien envió; no se acepta si un artículo ya no está disponible (la transacción se revierte). | — | 95 |
| RF12 Reportar | `reportar.php` | `reportes` (único por producto y usuario) | Reportar | Validado | 4/4: no se reporta lo propio; motivo guardado; sin duplicados; motivo inválido rechazado. | — | 95 |
| RF13 Moderación | `admin/index.php` | `reportes`, `productos.oculto`, `usuarios.activo` | Panel con 4 vistas | Validado | 10/10: sin acceso ni acciones para usuarios normales (403); ocultar resuelve el reporte; suspender expulsa la sesión abierta e impide entrar; las publicaciones del suspendido se ocultan; eliminar solo sin trueques; registro de seguridad visible. | — | 95 |
| RF14 Historial | `api/chat_handler.php` (`desde_id`, `antes_id`), `chat.js` | `mensajes_chat` (índice por conversación e id) | Chat | Validado | 5/5: con 121 mensajes en el mismo segundo carga h71–h120 en orden; al subir carga los anteriores dos veces sin perder posición; el mensaje de otro día muestra la fecha; los nuevos siguen llegando pasados 50; hora HH:MM. | — | 95 |
| RF15 Fotos en chat | `chat.js` (widget), `api/chat_handler.php` (`tipo=imagen`) | `mensajes_chat.imagen_url` | Chat | Implementado | 4/4: solo JPG/PNG de la cuenta del proyecto (GIF y otro dominio dan 400); vista previa antes de enviar; límites del widget (5 MB, jpg/png); la foto se abre en grande. | Widget de Cloudinary simulado. Falta configurar el preset en el panel de Cloudinary. | 85 |
| RF16 Avisos | `assets/js/app.js`, acción `estado`, `perfil.php` | `usuarios.notificaciones` | Notificación del navegador | Implementado | 4/4: aviso con remitente y 40 caracteres; el clic abre la conversación; el interruptor guarda la preferencia; silenciado no avisa. | API `Notification` simulada. En iPhone, Safari solo muestra avisos si la web se instala como app (limitación del navegador). | 85 |
| RF17 Escribiendo | `chat.js`, acción `escribiendo` | `escribiendo` | Chat | Validado | 3/3: aparece en 1401 ms; desaparece 3998 ms después de la última tecla (3 s más el polling); desaparece al enviar. | — | 95 |
| RF18 2FA | `seguridad_2fa.php`, `login_2fa.php`, `includes/totp.php`, `assets/js/qr.js` | `usuarios.secreto_2fa` (AES-256-GCM), `ultimo_paso_2fa` | Configuración y segundo paso del login | Validado | 10/10 más 1 de RNF03: QR decodificado igual a la URI; activación con código válido; login exige el código; sin código no hay sesión; rechaza incorrectos, reutilizados y vencidos; desactivar exige contraseña; secreto cifrado. | Falta escanearlo con una app real en la demo (los cálculos siguen el RFC 6238). | 95 |
| RF19 Bloqueo | `login.php`, `login_2fa.php` | `usuarios.intentos_fallidos`, `bloqueado_hasta` | Login | Validado | 4/4 más 1 de RNF10: el contador se reinicia; bloqueo de 15 min al quinto fallo; contraseña correcta rechazada durante el bloqueo; acceso al vencer; evento registrado. | Cualquiera puede bloquear una cuenta ajena escribiendo 5 contraseñas malas (efecto conocido de esta historia; ver R4). | 95 |
| RF20 Recuperación | `recuperar.php`, `restablecer.php`, `includes/correo.php` | `tokens_recuperacion` (hash SHA-256) | Recuperar y nueva contraseña | Implementado | 8/8 más 1 de RNF10: mismo mensaje exista o no el correo; token de 64 hex guardado como hash; vigencia de 15 min; política de contraseña; cambio y login; el enlace usado y el vencido no sirven; el token no aparece en el log. | Probado en modo demostración y con un SMTP falso sin TLS. Falta probarlo con Gmail (STARTTLS). | 85 |

## 4. Matriz de requisitos no funcionales

| ID | Estado | Evidencia y brechas |
| --- | --- | --- |
| RNF01 Seguridad | Validado | 9 pruebas propias y las de cada RF: bcrypt, sentencias preparadas en todas las consultas, `e()` y `textContent`, CSRF en todos los POST y en la API, cambios solo por POST, regeneración de sesión, cookies seguras, validación en servidor, cabeceras `X-Frame-Options`, `nosniff` y `Referrer-Policy`, y errores genéricos. |
| RNF02 Privacidad | Validado | Ni el listado ni la API devuelven correos o teléfonos; no se puede buscar por correo. |
| RNF03 Secretos | Parcial | Logrado: credenciales en `config/.env` (fuera de Git), secreto 2FA cifrado, volcado con datos reales retirado. Falta: `DB_USUARIO` sigue en `root` hasta ejecutar `database/usuario_bd.sql`, y los `.htaccess` no se han probado en Apache. |
| RNF04 Rendimiento | Validado (local) | El inicio carga en 26 ms en local. El chat pide solo lo nuevo (`desde_id`) cada 2 s y la lista cada 5 s. |
| RNF05 Usabilidad | Validado (Chromium) | 11 de 11 páginas con `viewport` y sin desplazamiento horizontal a 375 px; menú móvil; chat en una columna; reglas de contraseña en vivo; contraste AA en los mensajes enviados. |
| RNF06 Compatibilidad | Pendiente | Solo se probó en Chromium. Las fechas ya llegan formateadas desde el servidor, así que desaparece el riesgo de "Invalid Date" en Safari. |
| RNF07 Disponibilidad | No aplica | Depende de la demostración. |
| RNF08 Mantenibilidad | Parcial | Logrado: README de instalación, `schema.sql` único, `seed.sql`, carpetas por capa, JS fuera de los PHP, cabecera y pie compartidos, pruebas automatizadas. Falta: `git init`. |
| RNF09 Integridad | Validado en esquema | Claves foráneas, `utf8mb4`, `ENUM` para estados y categorías, `NOT NULL` y 14 índices. No se ha ejecutado en MariaDB. |
| RNF10 Registro de seguridad | Validado | Se registran 10 tipos de evento y ninguna contraseña ni token; el log se consulta desde el panel. |
| RNF11 Límites | Validado | El mensaje 22 en un minuto recibe HTTP 429; también hay límites en login (por IP), registro y recuperación. |

## 5. Autorevisión

### Revisión 1. ¿Qué sigue incompleto?

- La ejecución en MariaDB.
- `git init`.
- El usuario `troqly_app`.
- La configuración del preset de Cloudinary.
- El SMTP real.
- Las pruebas en Firefox, Safari y un teléfono real.

No queda ningún RF sin código.

### Revisión 2. ¿Hay contradicciones?

Se corrigieron dos en el SRS v1.3:

- La regla 2 era ambigua.
- RF05 no decía qué pasa con las propuestas al desactivar un artículo.

La tabla de Jira sigue con PT-14 "chat en tiempo real" y PT-19 a PT-21 sin requisito. Conviene renombrar PT-14 como "chat con actualización automática" y cerrar o justificar PT-19 a PT-21.

### Revisión 3. ¿Qué fallaría en producción hoy?

- Errores de SQL que SQLite toleró y MariaDB no (riesgo R1).
- Abuso del preset de Cloudinary sin restricciones.
- Logs que crecen sin rotación.
- Carga del polling con muchos usuarios: cada pestaña abierta hace una consulta cada 2 a 5 s.
- Sin HTTPS, las cookies no llevan `Secure`. Se activa sola al usar HTTPS.

### Revisión 4. ¿Qué haría un arquitecto senior?

- Separar la lógica de las vistas en clases o servicios: hoy cada página mezcla validación, SQL y HTML.
- Pruebas automáticas contra MariaDB en un contenedor.
- WebSockets o Server-Sent Events si el chat crece.
- Una CSP estricta: el JS ya no usa `onclick` en línea, así que es viable una vez probado el widget de Cloudinary.
- Rotación de logs.
- Restricción única en BD para la regla 2.

### Revisión 5. Errores que encontré en mi propio trabajo durante esta iteración y ya corregí

| Hallazgo | Cómo se detectó | Corrección |
| --- | --- | --- |
| Un formulario enviado desde otro sitio no cambiaba datos, pero creaba una sesión nueva que **cerraba la sesión de la víctima**. | Prueba CSRF de RF05 | Un POST sin cookie de sesión ya no crea sesión (`bootstrap.php`). |
| El campo de búsqueda del inicio quedaba aplastado porque `app.css` anulaba `md:w-56`. | Revisión de capturas | Orden de carga: componentes primero, utilidades después. |
| "Selecciona una conversación" seguía visible con un chat abierto. | Revisión de capturas | Regla `.chat-empty.hidden`. |
| El login tardaba menos con correos inexistentes, lo que permitía adivinar cuentas. | Autorevisión | `password_verify` contra un hash ficticio cuando la cuenta no existe. |
| El aviso de un mensaje que se leía en la conversación abierta podía perderse. | Autorevisión | `estado` avisa por id nuevo, no por "no leído"; la línea base se guarda por pestaña. |
| El texto blanco sobre verde `#10b981` tenía un contraste de 2.5:1. | Autorevisión | Cambio a `#047857` (5.5:1). |
| Dos pruebas propias estaban mal escritas (faltaba abrir una página y esperar la navegación del aviso). | Fallas de la suite | Se corrigieron las pruebas, no el código. |

## 6. Riesgos priorizados

| # | Riesgo | Impacto | Mitigación |
| --- | --- | --- | --- |
| R1 | El esquema y las consultas no se han ejecutado en MariaDB. | Errores en la demo. | Importar `schema.sql` y `seed.sql` y hacer el recorrido de la sección 6 del SRS. Las consultas usan SQL estándar a propósito. |
| R2 | El preset de Cloudinary es *unsigned*. | Cualquiera puede subir archivos a la cuenta. | Restringir formatos, tamaño y carpeta en el panel de Cloudinary. El servidor ya rechaza URLs ajenas. |
| R3 | La BD sigue con `root` sin contraseña. | Acceso total si se expone el equipo. | `database/usuario_bd.sql` y cambiar `config/.env`. |
| R4 | Bloqueo de cuentas ajenas con 5 contraseñas malas. | Molestia, no robo. | Aceptado por la HU 2.2; el límite por IP lo frena. |
| R5 | Carrera en la regla 2 si dos propuestas llegan al mismo tiempo. | Dos propuestas pendientes con el mismo artículo ofrecido. | La aceptación es atómica y nunca se intercambia dos veces. |
| R6 | `.htaccess` sin probar en Apache. | Archivos internos descargables. | Abrir `http://localhost/troqly/config/.env` y `/database/schema.sql`: deben dar 403. |
| R7 | Avisos en iPhone. | RF16 no funciona en Safari iOS sin instalar la web como app. | Documentado. |
| R8 | Logs sin rotación. | Crecen con el uso. | Aceptable para la demo. |

## 7. Brechas para un proyecto profesional

- HTTPS.
- CSP.
- Pruebas en MariaDB y en varios navegadores.
- Integración continua.
- Rotación de logs.
- WebSockets.
- Separar la lógica en capas.
- Respaldo automático de la BD.
- Política de retención de datos.
- Accesibilidad auditada con lector de pantalla.

## 8. Checklist de preparación

| Dimensión | Estado | Qué falta |
| --- | --- | --- |
| Entrega académica | Casi lista | Repetir las pruebas en XAMPP; `git init`; actualizar Jira. |
| Presentación técnica | Lista | Se puede mostrar la matriz, las pruebas automáticas y las decisiones de seguridad. |
| Demostración funcional | Casi lista | Importar la BD; configurar el preset de Cloudinary; tener a la mano `logs/correo_salida.log` para la recuperación; probar los avisos con permiso real. |
| Producción | No lista | R2, R3, HTTPS y hosting. |
| Escalabilidad futura | Baja o media | Polling, sin capa de servicios, sin caché. |

## 9. Pasos para cerrar al 100 %

1. phpMyAdmin: importar `database/schema.sql` y después `database/seed.sql`.
2. Abrir `http://localhost/troqly`, entrar con `ana@troqly.test` / `Troqly2026` y hacer el recorrido de la sección 6 del SRS con dos navegadores.
3. Comprobar los 403 de R6.
4. Ejecutar `database/usuario_bd.sql` y cambiar `DB_USUARIO` y `DB_PASS` en `config/.env`.
5. Configurar el preset de Cloudinary y subir una foto real en publicar y en el chat.
6. Opcional: SMTP de Gmail en `config/.env`.
7. `git init` y el primer commit.
