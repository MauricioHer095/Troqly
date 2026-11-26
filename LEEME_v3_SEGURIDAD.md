# Troqly v3.0 · Módulos de seguridad (19 de noviembre de 2026)

Este paquete contiene el proyecto completo de Troqly con los cuatro requerimientos de seguridad:

1. Aprobación de artículos por un administrador.
2. Intentos de inicio de sesión y bloqueo de cuenta.
3. Recuperación de contraseña.
4. Filtro de entrada contra XSS e inyección SQL.

Las instrucciones generales de instalación están en `README.md`. Los requisitos formales están en `docs/SRS_Troqly_v1.4.md` (RF19, RF20, RF21, RNF01 y RNF12).

Pruebas automáticas: 189 de 189 aprobadas (`pruebas/e2e.js`; resultados en `docs/evidencias/v3/`).

---

## 1. Instalación

### Opción A · Instalación nueva (sin datos que conservar)

1. Copia la carpeta `troqly` en `C:\xampp\htdocs\` y enciende **Apache** y **MySQL** en XAMPP.
2. En phpMyAdmin importa `database/schema.sql` y después `database/seed.sql`.
   - `schema.sql` crea la base `troqly_db` y **borra las tablas que ya existan**.
3. Copia `config/.env.example` como `config/.env` y llénalo (ver la sección 3).
4. Entra a `http://localhost/troqly`.

### Opción B · Ya tenías la v2 instalada (conservar datos)

1. Respalda la base: phpMyAdmin > tu base > **Exportar**.
2. Copia los archivos de este paquete encima de tu carpeta `troqly`. **No reemplaces tu `config/.env`**: este paquete no trae uno.
3. En phpMyAdmin selecciona la base que diga `DB_NOMBRE` en tu `.env` (`troqly_db` o `troqly_v2`), abre la pestaña **SQL**, pega el contenido de `database/migracion_v2_a_v3.sql` y da **Continuar**. Es segura de repetir: si la base ya está en v3, no cambia nada. Guía completa: `INSTALACION.md`.

La migración no borra nada. Hace tres cosas:

- Agrega las columnas de aprobación.
- Marca como aprobados, por el primer administrador, los artículos que ya existían.
- Escapa los mensajes del chat que ya existían.

Si no corres la migración, la página marcará error, porque el código nuevo busca la columna `estado_publicacion`.

### Cuentas de prueba

Todas las cuentas usan la contraseña **Troqly2026**.

- Administrador: `admin@troqly.test`
- Usuarios: `ana@troqly.test`, `beto@troqly.test`, `carla@troqly.test` y las demás de `README.md`.

---

## 2. Qué hace cada módulo y dónde está

### Módulo 1 · Aprobación de artículos (RF21)

- Los estados son `pendiente`, `aprobado` y `rechazado` (columna `productos.estado_publicacion`).
- Todo artículo nuevo o editado queda **pendiente** y no aparece en los artículos disponibles hasta que se aprueba.
- Al aprobar se guardan `aprobado_por_id`, `aprobado_por_nombre` y `fecha_aprobacion`. Al rechazar se guardan `rechazado_por_id`, `fecha_rechazo` y `motivo_rechazo` (el motivo es obligatorio).
- Solo un usuario con rol `admin` puede aprobar o rechazar. El servidor relee el rol desde la base en cada petición; un usuario normal recibe HTTP 403.
- El panel abre en la pestaña **Aprobaciones**, con los pendientes primero. Muestra quién aprobó o rechazó y cuándo, y el menú tiene un contador de pendientes.
- El dueño ve la insignia "En revisión", "Aprobado" o "Rechazado" (con el motivo) en **Mi perfil** y recibe un aviso por el chat.
- Si un artículo de una propuesta está en revisión, el chat entre esos dos usuarios muestra arriba **"Artículo «título» en revisión"**. El trueque no se puede aceptar hasta que el artículo se apruebe.

| Archivo | Cambio |
| --- | --- |
| `database/schema.sql`, `database/migracion_v2_a_v3.sql` | Columnas de aprobación, llaves foráneas e índice |
| `publicar.php` | Insertar y editar dejan el artículo en `pendiente` |
| `admin/index.php` | Pestaña Aprobaciones, acciones aprobar y rechazar, datos del aprobador |
| `index.php`, `proponer.php`, `propuestas.php` | Solo se muestran, ofrecen y aceptan artículos aprobados |
| `perfil.php` | Insignias de estado y motivo de rechazo |
| `includes/bootstrap.php` | `articulos_en_revision_entre()` y contador de aprobaciones |
| `api/chat_handler.php`, `assets/js/chat.js`, `chat.php` | Leyenda "en revisión" en el chat |

### Módulo 2 · Intentos de inicio de sesión y bloqueo (RF19)

- Cada fallo suma 1 a `usuarios.intentos_fallidos`. Un login correcto lo pone en 0 y quita el bloqueo.
- En el 5.º fallo la cuenta se bloquea **exactamente 15 minutos** (`bloqueado_hasta`), y se envía **un correo automático** con la hora de desbloqueo, la IP y un enlace para cambiar la contraseña. Lo mismo pasa con 5 códigos 2FA incorrectos.
- Durante el bloqueo el servidor rechaza incluso la contraseña correcta.
- El botón **Entrar** aparece deshabilitado con una cuenta regresiva `mm:ss`. Los segundos que faltan los calcula el servidor desde la base en cada carga, así que **recargar la página no salta el bloqueo**.

| Archivo | Cambio |
| --- | --- |
| `login.php`, `login_2fa.php` | Correo al bloquear, segundos restantes calculados en el servidor |
| `includes/correo.php` | `avisar_bloqueo_por_correo()` |
| `assets/js/login.js` (nuevo) | Botón deshabilitado y cuenta regresiva |

### Módulo 3 · Recuperación de contraseña (RF20)

Ya estaba completo desde la v2 y no se modificó:

- Enlace "¿Olvidaste tu contraseña?".
- Token aleatorio de 64 caracteres. En la base solo se guarda su SHA-256.
- El token vence en 15 minutos, es de un solo uso y se invalida al usarse o al pedir otro.
- La regla de contraseña (8 caracteres o más, una mayúscula y un número) se valida en tiempo real en el navegador y otra vez en el servidor.

Archivos: `recuperar.php`, `restablecer.php`, `includes/correo.php`, `assets/js/app.js`.

### Módulo 4 · Sanitización y filtro de entrada (RNF01, RNF12)

- **Middleware** `includes/seguridad_entrada.php`: se carga en `includes/bootstrap.php` antes de tocar la base y revisa todos los valores y nombres de campo de GET y POST.
  - Primero normaliza el texto: URL-encoding repetido, entidades HTML, caracteres de ancho completo y bytes nulos.
  - Detecta:
    - etiquetas peligrosas (`<script>`, `<iframe>`, `<svg>`, `<object>`…);
    - atributos `on…=`;
    - `javascript:`;
    - patrones de inyección SQL (`UNION SELECT`, `' OR '1'='1`, `'--`, `SLEEP()`, `information_schema`, `DROP TABLE`…).
- Al detectar un ataque, **detiene la ejecución** y responde HTTP 400 con un mensaje genérico (JSON en la API). Además escribe una línea en **`logs/security.log`**:

  ```
  [2026-11-19 17:33:02.559 -06:00] IP=127.0.0.1 | GET /index.php | Motivo: XSS/HTML - etiqueta HTML peligrosa | Campo: q | Usuario: 2 | Fragmento: "<script>…"
  ```

  El administrador también ve esas líneas en **Administración > Registros de seguridad**.
- **Chat** (opción A):
  - Se rechazan los mensajes con etiquetas peligrosas.
  - Los demás se guardan **ya escapados** con `htmlspecialchars` (por ejemplo, `<` se guarda como `&lt;`).
  - El navegador los decodifica y los muestra con `textContent`, sin interpretar HTML.
  - El límite de 500 caracteres se mide sobre el texto original.
- **100 % sentencias preparadas**: no queda ningún `query()` ni `exec()` con datos, y `LIMIT`/`OFFSET` y la zona horaria se enlazan como parámetros. Una prueba automática lo revisa en el código.
- Texto normal como "O'Reilly", "Rock & roll" o "50% de descuento" **no** se bloquea.

| Archivo | Cambio |
| --- | --- |
| `includes/seguridad_entrada.php` (nuevo) | Middleware, registro en `security.log` y respuesta genérica |
| `includes/bootstrap.php` | Carga el middleware; `escapar_mensaje()` y `desescapar_mensaje()` |
| `api/chat_handler.php` | Escapa antes del INSERT y enlaza `LIMIT` |
| `assets/js/app.js`, `assets/js/chat.js` | `Troqly.decodificar()` y aviso antes de enviar `<script>` |
| `config/db.php`, `index.php`, `admin/index.php` | Consultas restantes convertidas a sentencias preparadas |

---

## 3. Variables de entorno (`config/.env`)

**No hay variables nuevas.** Las que importan para estos módulos:

| Variable | Para qué | Ejemplo |
| --- | --- | --- |
| `DB_HOST`, `DB_PUERTO`, `DB_NOMBRE`, `DB_USUARIO`, `DB_PASS` | Conexión a MariaDB | `localhost`, `3306`, `troqly_db`, `root`, *(vacío)* |
| `APP_URL` | Enlaces de los correos (recuperación y aviso de bloqueo) | `http://localhost/troqly` |
| `APP_ZONA` | Zona horaria de las fechas, del bloqueo y del `security.log` | `America/Mexico_City` |
| `APP_CLAVE` | Cifrado del secreto 2FA | `php -r "echo base64_encode(random_bytes(32));"` |
| `SMTP_HOST` | Servidor de correo. **Vacío = modo demostración**: los correos se guardan en `logs/correo_salida.log` | `smtp.gmail.com` |
| `SMTP_PUERTO`, `SMTP_SEGURIDAD` | Puerto y cifrado | `587`, `tls` |
| `SMTP_USUARIO`, `SMTP_PASS` | Cuenta y contraseña de aplicación de Gmail | |
| `SMTP_REMITENTE`, `SMTP_NOMBRE` | Remitente que verá el usuario | `Troqly` |

Todas también se pueden definir como variables de entorno del sistema con el prefijo `TROQLY_` (por ejemplo, `TROQLY_SMTP_HOST`).

**Nunca subas ni compartas `config/.env`**; por eso este paquete no lo incluye.

---

## 4. Cómo probarlo a mano (guion para la demo)

1. **Aprobación**:
   1. Entra como `ana@troqly.test` y publica un artículo: no aparece en Explorar y en Mi perfil dice "En revisión".
   2. Entra como `admin@troqly.test`, ve a Administración > Aprobaciones y apruébalo: ahora aparece primero en Explorar y la fila muestra quién aprobó y la fecha.
2. **Leyenda en el chat**:
   1. Haz una propuesta entre dos usuarios.
   2. Edita uno de los artículos de la propuesta.
   3. Abre el chat entre esos usuarios: aparece "Artículo «…» en revisión".
3. **Bloqueo**:
   1. Equivócate 5 veces de contraseña con `beto@troqly.test`: el botón se bloquea con la cuenta regresiva.
   2. Recarga la página: el bloqueo sigue.
   3. Abre `logs/correo_salida.log`: ahí está el correo.
4. **Filtro**:
   - Busca `<script>alert(1)</script>` en Explorar: sale el error genérico y se agrega una línea en `logs/security.log`.
   - Escribe `' OR '1'='1` en el correo del login: pasa lo mismo.
5. **Chat**: envía `<b>hola</b> & "comillas"`. Se ve igual que lo escribiste, y en la base queda escapado.

## 5. Pruebas automáticas

Instrucciones en `pruebas/LEEME.md`. Requieren PHP 8 con pdo_sqlite, Node.js y Playwright. Corren contra una copia del proyecto en SQLite, así que no tocan tu base de MariaDB.
