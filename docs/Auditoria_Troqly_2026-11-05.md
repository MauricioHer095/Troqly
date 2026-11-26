# Auditoría de requisitos y calidad — Troqly

**Iteración 1 · 5 de noviembre de 2026 · Referencia: SRS v1.1 (actualizado a v1.2 con esta auditoría)** Alcance revisado: todo el código en `C:\xampp\htdocs\troqly` (8 archivos PHP, 2 CSS, 2 scripts SQL, ejemplos en `docs/`), comparado con los 20 RF y 11 RNF del SRS.

## Cómo se obtuvo la evidencia

| Tipo | Qué se hizo | Limitación |
| --- | --- | --- |
| Revisión estática | Lectura línea por línea de todos los PHP, JS embebido, CSS y SQL. | — |
| Pruebas dinámicas | Se levantó una copia del proyecto con el servidor integrado de PHP 8.3 y una base SQLite con el mismo esquema, y se ejecutaron 37 comprobaciones automáticas con Playwright (Chromium): 23 fallaron, 10 pasaron, 2 no fueron concluyentes por la diferencia de SQLite, 1 fue una medición y 1 una observación: registro, login, publicación, permisos, chat, CSRF, XSS y vista móvil. Resultados en `evidencias/qa_resultados.json` y capturas en `evidencias/`. | No hay MySQL en el entorno de prueba: las consultas se ejecutaron en SQLite. La consulta de contactos del chat se comporta distinto en SQLite, así que esas pruebas de XSS se repitieron llamando directamente a las funciones de `chat.php` con datos con la forma real de la API. No se probó en Firefox ni en Safari. |
| Lo que no se tocó | No se modificó ningún archivo del proyecto durante la auditoría. | — |

Clasificación usada: **No iniciado**, **Parcial**, **Implementado** (funciona y hay evidencia, pero no cumple los 10 puntos de completitud), **Implementado y validado** (cumple los 10), **Obsoleto**, **Inconsistente** (el código hace algo distinto de lo que dice el requisito).

## 1. Resumen ejecutivo

El proyecto **no está terminado ni listo para la demostración**. Funciona el núcleo de publicar, listar, editar y chatear, pero:

- **El ciclo del trueque no existe.** El botón "Proponer Trueque" solo envía un mensaje de chat predefinido; no hay tabla `intercambios`, no se elige un artículo propio y nadie puede aceptar ni rechazar. El criterio de éxito "5 trueques simulados" hoy es imposible de cumplir.
- **Hay XSS almacenado verificado en cuatro lugares** (foto del artículo, nombre de usuario y último mensaje en el chat, buscador de usuarios) y **ninguna protección CSRF** en todo el sistema.
- **El chat deja de mostrar mensajes nuevos al pasar de 50** en una conversación (verificado).
- **Ningún requisito cumple los 10 puntos de completitud.** 0 de 20 RF están "Implementado y validado".

**Cumplimiento estimado:** 24 % del SRS v1.1 completo, 35 % del núcleo v1.0 (RF01–RF13) y 38 % de los RF de prioridad Alta.

## 2. Cobertura del SRS

| Clasificación | RF | Cantidad | % de los 20 RF |
| --- | --- | --- | --- |
| Implementado y validado | — | 0 | 0 % |
| Implementado | RF04, RF06 | 2 | 10 % |
| Parcial | RF01, RF02, RF03, RF05, RF08, RF09, RF14 | 7 | 35 % |
| Inconsistente | RF10 | 1 | 5 % |
| No iniciado | RF07, RF11, RF12, RF13, RF15, RF16, RF17, RF18, RF19, RF20 | 10 | 50 % |
| Obsoleto | — | 0 | 0 % |

**Requisitos ambiguos:** RF10 y la regla de negocio 2 (no dice si "una sola propuesta pendiente" aplica al artículo ofrecido, al solicitado o a ambos); RF16 (no define qué pasa con varias pestañas abiertas).

**Requisitos en conflicto:** RF01 pide teléfono y la pantalla lo etiqueta como "WhatsApp", lo que invita a contactar fuera de la plataforma y contradice RNF02 y la regla 7; la página de inicio promete "califica tu experiencia", pero la reputación está fuera de alcance; RF14 (cargar los 50 más recientes y luego más) choca con el código actual, que refresca la conversación completa cada 2 s y fuerza el desplazamiento al final.

## 3. Matriz de trazabilidad (RF)

### 3.1 Cuentas y acceso

| ID | Componentes y archivos | BD | Interfaz | Estado | Evidencia | Brechas | % |
| --- | --- | --- | --- | --- | --- | --- | --- |
| RF01 Registro | `registro.php` | `usuarios` | Pantalla de registro | Parcial | La cuenta se crea con hash bcrypt (`registro.php:9`); un correo repetido muestra mensaje (prueba RF01-duplicado: PASA). | No hay casilla de términos (FALLA); acepta contraseña "a" y teléfono "abc" (FALLA); el `catch` muestra "correo ya registrado" ante **cualquier** error de BD; sin validación en servidor de correo, nombre ni longitudes; sin CSRF; la etiqueta "WhatsApp" contradice RNF02; sin `viewport`. | 40 |
| RF02 Login y logout | `login.php`, `logout.php` | `usuarios` | Login | Parcial | Credenciales correctas redirigen; incorrectas dan error genérico; logout destruye la sesión y `chat.php` vuelve a pedir login (PASA). | `session_regenerate_id` no existe: el identificador de sesión es el mismo antes y después de entrar (FALLA, fijación de sesión); cookie sin `HttpOnly` (FALLA); sin CSRF; logout por GET; el usuario 1 del volcado tiene la contraseña en texto plano y no puede entrar. | 55 |
| RF18 2FA | — | — | — | No iniciado | No hay código ni columnas. | Todo. | 0 |
| RF19 Bloqueo por intentos | — | — | — | No iniciado | 7 intentos fallidos seguidos sin bloqueo (FALLA). | Todo. | 0 |
| RF20 Recuperar contraseña | — | — | — | No iniciado | No hay enlace "¿Olvidaste tu contraseña?". | Todo. | 0 |

### 3.2 Publicaciones y búsqueda

| ID | Componentes y archivos | BD | Interfaz | Estado | Evidencia | Brechas | % |
| --- | --- | --- | --- | --- | --- | --- | --- |
| RF03 Publicar | `publicar.php`, widget de Cloudinary | `productos` | Publicar | Parcial | Se publica con título, categoría y foto; el artículo aparece en el listado. | El servidor acepta un POST sin foto y con categoría "Inventada" (FALLA); el campo oculto de la foto no es obligatorio ni en el navegador; no valida que la URL sea de Cloudinary; `imagen_url` sin escapar provoca XSS almacenado en `index.php:328` y `perfil.php:52` (FALLA verificada); un título de más de 150 caracteres provoca un error no controlado; sin CSRF. | 45 |
| RF04 Editar propia | `publicar.php` | `productos` | Editar | Implementado | Otro usuario que abre `publicar.php?id=…` es redirigido y un POST directo con `product_id` ajeno se rechaza (2 pruebas PASA). | Hereda las brechas de validación y XSS de RF03; sin CSRF. | 80 |
| RF05 Disponibilidad | `perfil.php:13-27` | `productos.disponible` | Perfil | Parcial | Solo el dueño puede cambiarla (PASA); un artículo no disponible sale del listado. | Se cambia por GET sin token: un enlace en otro sitio cambió la disponibilidad del artículo de la víctima (FALLA verificada; una etiqueta `<img>` no lo logró gracias a `SameSite=Lax` del navegador). | 60 |
| RF06 Listado | `index.php:6, 316-370` | `productos`, `usuarios` | Inicio | Implementado | Muestra foto, título, categoría, fecha y nombre del dueño, del más reciente al más antiguo; el HTML no contiene correo ni teléfono (PASA). | La consulta selecciona `u.telefono` sin usarlo (riesgo latente para RNF02); XSS por `imagen_url`; sin paginación. | 80 |
| RF07 Búsqueda y filtro | — | — | — | No iniciado | No hay campo de búsqueda; el enlace "Categorías" solo lleva a "Artículos recientes". | Todo. | 0 |
| RF08 Perfil | `perfil.php` | `productos` | Perfil | Parcial | Lista las publicaciones propias con botones de editar y disponibilidad. | No se pueden editar nombre ni teléfono; no existe la sección "Configuración"; sin `viewport`. | 30 |

### 3.3 Chat

| ID | Componentes y archivos | BD | Interfaz | Estado | Evidencia | Brechas | % |
| --- | --- | --- | --- | --- | --- | --- | --- |
| RF09 Chat 1 a 1 | `chat.php`, `api/chat_handler.php`, `assets/css/chat.css` | `mensajes_chat` | Chat y API JSON | Parcial | Envío y recepción funcionan; un mensaje llegó al receptor en 1.2 s (meta < 2 s); hay lista de conversaciones con contador de no leídos; la API responde 401 sin sesión (PASA). | Acepta mensajes de 10 000 caracteres (FALLA), a sí mismo (FALLA) y a un usuario inexistente con error 500 (FALLA); XSS en la lista de contactos (nombre y último mensaje), en el encabezado y en el buscador (`chat.php:181-214, 273`; verificado); al abrir el chat aparece el buscador encima porque su estilo tiene `display:none` y luego `display:flex` (FALLA, ver captura); "En línea" es texto fijo; un error de envío solo muestra `alert`; solo envía con Ctrl+Enter; sin CSRF; la API responde `text/html` en vez de `application/json`. | 50 |
| RF14 Historial | `api/chat_handler.php:113-127`, `chat.php:326-362` | `mensajes_chat` | Chat | Parcial | Los mensajes se guardan y muestran la hora HH:MM. | `ORDER BY fecha_envio ASC LIMIT 50` hace que, pasados 50 mensajes, **los nuevos dejen de aparecer** (FALLA verificada con 58 mensajes); ordenar por una fecha con resolución de segundos desordena mensajes enviados en el mismo segundo (el "último mensaje" de la lista salió como "msg 1" en lugar de "msg 55"); no carga mensajes anteriores; cada consulta trae toda la conversación y fuerza el desplazamiento al final; `new Date('AAAA-MM-DD HH:MM:SS')` puede dar "Invalid Date" en Safari (no verificado). | 30 |
| RF15 Fotos en chat | — | — | — | No iniciado | — | Todo. | 0 |
| RF16 Avisos del navegador | — | — | — | No iniciado | — | Todo. | 0 |
| RF17 "Escribiendo…" | — | — | — | No iniciado | — | Todo. | 0 |

### 3.4 Trueques y moderación

| ID | Componentes y archivos | BD | Interfaz | Estado | Evidencia | Brechas | % |
| --- | --- | --- | --- | --- | --- | --- | --- |
| RF10 Proponer trueque | `index.php:354, 463-487`, `api/chat_handler.php:48-99` | `mensajes_chat` (no existe `intercambios`) | Botón en el listado | Inconsistente | El botón envía un mensaje fijo "te propongo un trueque por…" y abre el chat. | No se elige un artículo propio; no se crea una propuesta *pendiente*; cada clic repite el mensaje; no revisa que el artículo siga disponible; el nombre del producto se mete en el mensaje sin pasar por validación. | 20 |
| RF11 Responder propuesta | — | — | — | No iniciado | — | Todo; bloquea el criterio de éxito de los 5 trueques. | 0 |
| RF12 Reportar | — | — | — | No iniciado | — | Todo. | 0 |
| RF13 Moderación | `admin/` vacío | Falta `rol`, `activo`, `oculto` | — | No iniciado | — | Todo. | 0 |

## 4. Matriz de requisitos no funcionales

| ID | Estado | Evidencia y brechas |
| --- | --- | --- |
| RNF01 Seguridad | Parcial (35 %) | Cumple: bcrypt y sentencias preparadas en todas las consultas. Falla: XSS en 4 lugares, cero tokens CSRF en todo el proyecto, cambio de estado por GET, sin `session_regenerate_id`, cookie sin `HttpOnly`, casi sin validación en servidor. |
| RNF02 Privacidad | Parcial (50 %) | El listado no muestra datos de contacto. Pero `buscar_usuarios` devuelve correos y permite encontrar a alguien escribiendo su correo (FALLA), y el registro pide "WhatsApp". |
| RNF03 Secretos | No cumple (0 %) | `root` sin contraseña en `config/db.php`; no hay `.env`; el volcado tiene correos con dominios reales (gmail.com, queretaro.tecnm.mx) y una contraseña en texto plano; `database/` y `docs/` están dentro de `htdocs` sin `.htaccess`, así que Apache los puede servir (por ejemplo, `/troqly/database/troqly_db.sql`; probable, no probado en XAMPP). |
| RNF04 Rendimiento | Parcial (60 %) | El polling es de 2 s y 5 s como pide el SRS y la entrega fue de 1.2 s. Pero cada consulta trae la conversación completa y no solo lo nuevo; no se midieron tiempos de carga en XAMPP. |
| RNF05 Usabilidad | No cumple (30 %) | `login`, `registro`, `perfil` y `publicar` no tienen `<meta viewport>`, así que en el celular se ven como en escritorio. En el inicio, el menú móvil siempre está abierto y el botón no hace nada (no hay JS ni CSS para `.mobile-menu`); el logo y el ícono del menú son invisibles porque `.gradient-emerald` e `.icon-svg` no están definidos en ningún CSS. Además, el buscador del chat aparece al cargar. |
| RNF06 Compatibilidad | Sin verificar | Solo se probó Chromium. Hay riesgo de "Invalid Date" en Safari (RF14). |
| RNF07 Disponibilidad | No aplica todavía | Despliegue sin decidir. |
| RNF08 Mantenibilidad | Parcial (40 %) | Las carpetas ya están organizadas. Falta Git, falta README, hay dos scripts SQL en lugar de uno, el JavaScript sigue embebido en los PHP y no existen `header` y `footer` compartidos. |
| RNF09 Integridad | Parcial (35 %) | Hay claves foráneas en `productos` y `mensajes_chat`. Pero `usuarios` y `productos` siguen en `utf8`; `productos.usuario_id` e `imagen_url` aceptan NULL; `categoria` es texto libre; no hay índices de búsqueda. |
| RNF10 Registro de seguridad | No iniciado | — |
| RNF11 Limitación de abuso | No iniciado | — |

## 5. Autorevisión

### Revisión 1. ¿Qué sigue incompleto respecto al SRS?

10 RF sin iniciar (sección 2), las 7 correcciones pendientes del Apéndice B y 8 hallazgos nuevos que no estaban en el SRS: XSS en el chat, el chat congelado al pasar de 50 mensajes, la fijación de sesión, el buscador que se abre solo, las 4 páginas sin `viewport`, el menú móvil, las carpetas expuestas y el usuario con contraseña en texto plano.

### Revisión 2. ¿Hay contradicciones?

- **Código contra SRS:** RF10 se llama "propuesta", pero solo es un mensaje (Inconsistente).
- **Interfaz contra alcance:** la página de inicio muestra "50K+" y "200K+", promete calificaciones y enlaza a "Carreras", "Blog", "Términos" y "Privacidad", que llevan a `#`. Un evaluador lo leerá como datos inventados.
- **Datos contra SRS:** en `productos`, el SRS pide `usuario_id` obligatorio; la BD lo acepta nulo.
- **Diagrama contra código:** no se pudo comparar con `Arquitectura_general.pdf` porque no se proporcionó.
- **Jira contra SRS:** PT-14 "chat en tiempo real" y PT-19 a PT-21 (monitoreo y BD de respaldo) siguen sin requisito que los respalde.

### Revisión 3. ¿Qué fallaría si se desplegara hoy?

Robo de sesión por XSS almacenado; cambio de datos ajenos por CSRF; volcado de la base descargable desde el navegador; acceso total a la BD con `root` sin contraseña; mensajes de error de PDO con rutas internas; conversaciones que se congelan; ataque de fuerza bruta al login sin límite.

### Revisión 4. ¿Qué haría un arquitecto senior?

1. Un archivo `includes/bootstrap.php` que todas las páginas carguen primero: sesión con cookies seguras, conexión, funciones `e()` para escapar, `csrf_token()` y `csrf_check()`, y verificación de sesión y de cuenta activa.
2. Un `header.php` y un `footer.php` compartidos con `viewport` y navegación.
3. Sacar el JavaScript a `assets/js/` y renderizar el chat con `textContent` en lugar de `innerHTML`.
4. Que la API pida mensajes con `?desde_id=` y ordene por `id`.
5. Un único `database/schema.sql` en `utf8mb4` con datos de prueba ficticios (`seed.sql`).
6. Un `.htaccess` con `Require all denied` en `config/`, `database/` y `docs/`.
7. Git desde hoy.

### Revisión 5. Auditoría de mi propio trabajo anterior

Hallazgos sobre lo que entregué antes en esta conversación, ya corregidos en el SRS v1.2:

| Trabajo previo | Error encontrado | Corrección |
| --- | --- | --- |
| SRS v1.1, RF10 "Parcial" | Lo existente no es una propuesta: es Inconsistente. | Estado cambiado y descripción de la brecha. |
| SRS v1.1, RF08 "Parcial" | No dejaba claro que la edición de nombre y teléfono no existe. | Aclarado. |
| SRS v1.1, RF07 "Pendiente" y criterio de éxito | El documento no avisaba que el criterio de los 5 trueques es inalcanzable hasta terminar RF10 y RF11. | Nota en el resumen y riesgo R1. |
| SRS v1.1, Apéndice B #8 "Hecho" | `style.css` se generó con un script propio y solo se verificó visualmente en Chromium, sin compararlo píxel a píxel con el CDN. Además, las clases `gradient-emerald`, `icon-svg` y `mobile-menu` nunca tuvieron estilo (tampoco con el CDN). | Se marca "Hecho, verificación visual parcial" y se agrega la corrección de esas clases. |
| Reorganización de carpetas | Mover `database/` y `docs/` no los protegió: siguen dentro de `htdocs` y se pueden descargar. La auditoría y el SRS que dejé en `docs/` también quedan públicos. | Corrección #12 (`.htaccess`). |
| Apéndice B del SRS | Faltaban los hallazgos nuevos de esta auditoría. | Se agregan las correcciones 10 a 17. |

## 6. Riesgos críticos (prioridad)

| # | Riesgo | Impacto | Evidencia | Requisitos |
| --- | --- | --- | --- | --- |
| R1 | El ciclo del trueque no existe | La demostración no puede cumplir el criterio de éxito principal | RF10 Inconsistente, RF11 No iniciado | RF10, RF11 |
| R2 | XSS almacenado en el listado, el perfil y el chat | Robo de sesión y desfiguración; incumple el criterio "sin vulnerabilidades básicas" | 4 pruebas FALLA | RNF01, RF03, RF09 |
| R3 | Sin CSRF en todo el sistema y cambio de estado por GET | Acciones en nombre del usuario | Prueba RF05-CSRF por enlace: FALLA | RNF01, RF05 |
| R4 | Secretos y datos personales expuestos | `root` sin contraseña; volcado descargable con una contraseña en texto plano | Revisión de `config/db.php` y `database/` | RNF03 |
| R5 | El chat se congela tras 50 mensajes | Las conversaciones largas dejan de funcionar durante la demo | Prueba RF14: FALLA | RF14, RF09 |
| R6 | Fijación de sesión, cookie sin `HttpOnly` y sin bloqueo de fuerza bruta | Secuestro de cuenta | Pruebas RF02 y RF19: FALLA | RF02, RF19 |
| R7 | Interfaz móvil rota y buscador del chat abierto al cargar | Mala impresión en la demostración en celular | Capturas `index_movil.png` y `chat_carga.png` | RNF05 |
| R8 | Errores no controlados de PDO | Muestran rutas y usuario de BD; páginas en blanco | `config/db.php:18`, sin `try` en publicar y registro | RNF01 |
| R9 | Sin control de versiones | Pérdida de trabajo y conflictos entre 4 personas; incumple RNF08 | No existe `.git` | RNF08 |
| R10 | Afirmaciones falsas en la interfaz | "50K+", "En línea", enlaces muertos a Términos y Privacidad | `index.php`, `chat.php` | Coherencia documental |

## 7. Brechas para un proyecto profesional

- **Funcionales:** RF07, RF10 a RF13 y RF15 a RF20; edición de perfil; páginas de términos y aviso de privacidad (la LFPDPPP lo pide si se recaban datos personales).
- **Seguridad:** escape de todas las salidas, CSRF, POST para cambios de estado, sesión segura, `.env`, usuario de BD dedicado, `.htaccess`, validación en servidor, log de seguridad y límite de frecuencia.
- **Datos:** esquema único `utf8mb4`, `NOT NULL` donde el SRS lo exige, catálogo de categorías, índices, datos de prueba ficticios.
- **Calidad:** plan de pruebas formal con casos y resultados esperados, pruebas en Firefox y Safari, README con instalación, Git.
- **Interfaz:** `viewport` en todas las páginas, menú móvil, logo, quitar estadísticas y enlaces inventados, enviar con Enter.

## 8. Checklist de preparación

| Dimensión | Estado | Justificación |
| --- | --- | --- |
| Entrega académica (documentación) | Parcial | El SRS v1.2, las HU y la trazabilidad son sólidos, pero el código no cumple todavía lo que el SRS describe. |
| Presentación técnica | Parcial | La arquitectura se puede explicar; los hallazgos de seguridad tienen que corregirse antes de mostrar el código. |
| Demostración funcional | No lista | No hay trueque aceptable, búsqueda ni moderación; el chat falla con más de 50 mensajes y se ve mal en el celular. |
| Producción | No lista | R2, R3, R4, R6 y R8 impiden publicarlo. |
| Escalabilidad futura | Baja | El polling trae conversaciones completas, no hay paginación, el orden de mensajes no es determinista y el JS está acoplado a los PHP. |

## 9. Siguiente iteración recomendada

Ordenada para levantar primero la demostración y el criterio "sin vulnerabilidades básicas":

1. Correcciones de seguridad transversales: `bootstrap.php` con escape, CSRF y sesión segura; `.htaccess`; `.env`.
2. Chat: ordenar por `id`, traer los 50 más recientes, pedir solo los nuevos, escapar con `textContent`, arreglar el buscador modal y el límite de 500 caracteres.
3. Trueque: tabla `intercambios`, RF10 real y RF11.
4. RF07 búsqueda y filtro.
5. Interfaz: `viewport`, menú móvil, logo y quitar contenido inventado.
6. RF19 y la política de contraseña de RF01.
7. RF12, RF13 y el resto de la Épica 1.

Cada punto debe cerrarse con la prueba correspondiente de la sección 6 del SRS y volver a ejecutar esta matriz.
