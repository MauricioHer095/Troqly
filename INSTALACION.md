# Troqly v3.1 · Guía de instalación paso a paso

Fecha: 21 de noviembre de 2026. Sigue los pasos **en orden** y sin saltarte ninguno. Cada paso dice cómo comprobar que salió bien antes de pasar al siguiente.

Elige **una** de las dos rutas:

| Tu situación | Ruta |
| --- | --- |
| Nunca has instalado Troqly en esta computadora, o no te importa perder los datos que tenías | **Ruta A · Instalación nueva** (sección 2) |
| Ya tenías Troqly v2 funcionando y quieres conservar usuarios, artículos y mensajes | **Ruta B · Actualizar desde la v2** (sección 3) |

Si no sabes cuál es tu caso, usa la Ruta B: si la base ya está actualizada, la migración lo detecta y no cambia nada.

---

## 1. Antes de empezar (las dos rutas)

### 1.1 Qué necesitas

- **XAMPP** con PHP 8.0 o superior (incluye MariaDB y phpMyAdmin). Descárgalo de https://www.apachefriends.org si no lo tienes.
- Navegador reciente: Chrome, Edge, Firefox o Safari.
- Internet para subir fotos. Para mandar correos reales, también una cuenta de Gmail del proyecto (sección 4).
- Este zip descomprimido. Dentro hay una carpeta llamada `troqly`.

### 1.2 Encender XAMPP

1. Abre el **XAMPP Control Panel**.
2. Haz clic en **Start** junto a **Apache** y junto a **MySQL**. Los dos nombres deben ponerse en **verde**.
3. **Comprueba:** abre `http://localhost/phpmyadmin` en el navegador. Debe aparecer phpMyAdmin.

Si Apache o MySQL no se ponen en verde, revisa la sección 6 (errores 1 y 2) antes de seguir.

---

## 2. Ruta A · Instalación nueva

> **Atención:** `database/schema.sql` **borra y vuelve a crear** las tablas de la base `troqly_db`. Si ahí tienes datos que quieres conservar, usa la Ruta B.

### Paso A1 · Copiar los archivos

1. Copia la carpeta `troqly` del zip dentro de `C:\xampp\htdocs\`.
2. **Comprueba:** debe existir el archivo `C:\xampp\htdocs\troqly\index.php`. No debe quedar una carpeta repetida como `C:\xampp\htdocs\troqly\troqly\index.php`.

### Paso A2 · Crear la base de datos

1. Abre `http://localhost/phpmyadmin`.
2. Haz clic en la pestaña **Importar**, arriba. **No hace falta seleccionar ninguna base**: el archivo crea `troqly_db`.
3. Haz clic en **Seleccionar archivo**, elige `C:\xampp\htdocs\troqly\database\schema.sql` y haz clic en **Importar**, abajo.
4. **Comprueba:** aparece un mensaje verde y, en la columna izquierda, la base **troqly_db** con 8 tablas: escribiendo, intercambios, limites, mensajes_chat, productos, reportes, tokens_recuperacion y usuarios.
5. Repite los pasos 2 y 3 con `database\seed.sql`, que carga los datos de prueba.
6. **Comprueba:** haz clic en `troqly_db` > tabla `usuarios`. Debe haber **11** cuentas.

Si `seed.sql` marca `#1062 Duplicate entry`, ya lo habías importado. Vuelve a importar `schema.sql` y luego `seed.sql`, una sola vez cada uno.

### Paso A3 · Crear el archivo de configuración `config/.env`

1. Entra a `C:\xampp\htdocs\troqly\config\`.
2. Copia el archivo `.env.example` y pega la copia en la misma carpeta con el nombre **`.env`**: punto, `env`, sin `.txt` y sin `.example`.
   - En el Explorador de Windows activa **Vista > Mostrar > Extensiones de nombre de archivo** para asegurarte de que no se llame `.env.txt`.
3. Ábrelo con el Bloc de notas o VS Code y deja estas líneas así (XAMPP trae el usuario `root` sin contraseña):

   ```
   APP_URL=http://localhost/troqly
   DB_HOST=localhost
   DB_PUERTO=3306
   DB_NOMBRE=troqly_db
   DB_USUARIO=root
   DB_PASS=
   ```

4. Genera `APP_CLAVE`, la llave que cifra la verificación en dos pasos:
   1. Abre **Símbolo del sistema** (tecla Windows, escribe `cmd` y presiona Enter).
   2. Pega este comando y presiona Enter:

      ```
      C:\xampp\php\php.exe -r "echo base64_encode(random_bytes(32));"
      ```

   3. Copia el texto que aparece (44 caracteres que terminan en `=`) y pégalo después de `APP_CLAVE=`, sin espacios ni comillas.
5. Deja `SMTP_HOST=` vacío por ahora. Así los correos se guardan en `logs/correo_salida.log` en lugar de enviarse. Para correos reales, ve a la sección 4.
6. Guarda el archivo.

**Importante:** cada persona del equipo crea su propio `.env`. **Nunca** lo compartas ni lo subas a GitHub: lleva contraseñas.

### Paso A4 · Comprobar que funciona

Sigue la lista de la **sección 5**.

---

## 3. Ruta B · Actualizar desde la v2 (conservando los datos)

Esta es la parte que causó el error «Algo salió mal» en la laptop de Bryan. El código nuevo usa columnas que la base v2 no tiene. **Si copias los archivos y no corres la migración, todas las páginas que listan artículos fallan.**

### Paso B1 · Respaldar la carpeta actual

1. Copia la carpeta `C:\xampp\htdocs\troqly` completa a otro lugar, por ejemplo `C:\respaldo_troqly_v2`.
2. Guarda aparte tu archivo `C:\xampp\htdocs\troqly\config\.env`. **Lo vas a necesitar.**

### Paso B2 · Respaldar la base de datos

1. Abre `http://localhost/phpmyadmin` y haz clic en tu base en la columna izquierda. Es la que dice `DB_NOMBRE=` en tu `.env`: normalmente `troqly_db`, o `troqly_v2` en la laptop de Bryan.
2. Pestaña **Exportar** > método **Rápido** > formato **SQL** > **Exportar**. Guarda el archivo `.sql` que se descarga.

### Paso B3 · Copiar los archivos nuevos

1. Copia el contenido de la carpeta `troqly` del zip encima de `C:\xampp\htdocs\troqly`. Cuando Windows pregunte, elige **Reemplazar los archivos**.
2. Vuelve a poner tu `config\.env` del paso B1 si se perdió. El zip **no** trae `.env`, así que no lo sobrescribe.
3. Abre tu `.env` y comprueba que tenga `APP_CLAVE` con valor. Si está vacío, genéralo como en el paso A3, punto 4. Si ya tenías cuentas con verificación en dos pasos, **no lo cambies**: esas cuentas dejarían de poder entrar.

### Paso B4 · Correr la migración en la base

1. En phpMyAdmin, haz clic en **tu base** en la columna izquierda, la misma del paso B2. **Debe quedar resaltada.** Si no seleccionas la base, sale el error `#1046 No database selected`.
2. Pestaña **Importar** > **Seleccionar archivo** > `C:\xampp\htdocs\troqly\database\migracion_v2_a_v3.sql` > **Importar**.
3. **Comprueba:** al final aparece una tabla con la columna `resultado`:
   - «**Migración v3 aplicada correctamente**», junto con cuántos artículos quedaron aprobados, o
   - «**La base ya estaba en v3: no se cambió nada**», si ya estaba actualizada. También está bien.

La migración:
- guarda copias de seguridad dentro de la misma base, en las tablas `respaldo_v2_productos` y `respaldo_v2_mensajes_chat`;
- agrega a `productos` las columnas de aprobación (`estado_publicacion`, `aprobado_por_id`, `aprobado_por_nombre`, `fecha_aprobacion`, `rechazado_por_id`, `fecha_rechazo`, `motivo_rechazo`);
- marca los artículos que ya existían como **aprobados** por el primer administrador, para que sigan apareciendo;
- convierte `mensajes_chat.contenido` a TEXT y escapa los mensajes que ya existían;
- **es segura de repetir**: si se corre dos veces, la segunda no cambia nada;
- **no borra** ninguna tabla ni dato.

**Comprobación extra** (opcional): en la pestaña **SQL** de tu base ejecuta

```sql
SHOW COLUMNS FROM productos LIKE 'estado_publicacion';
```

Debe salir **una fila**. Si sale vacío, la migración no se aplicó a esta base: revisa que seleccionaste la correcta.

### Paso B5 · Comprobar que funciona

Sigue la lista de la **sección 5**. Cuando todo funcione, puedes borrar las tablas `respaldo_v2_*` desde phpMyAdmin si quieres.

---

## 4. Correos reales con Gmail (opcional)

Sin esto, Troqly funciona igual, pero los correos de recuperación de contraseña y de bloqueo de cuenta se guardan en `logs/correo_salida.log` en lugar de enviarse.

### 4.1 Preparar la cuenta de Gmail del proyecto

1. Entra a la cuenta de Gmail del proyecto. Mejor no uses una personal.
2. Activa la **verificación en dos pasos**: https://myaccount.google.com/signinoptions/two-step-verification
3. Entra a https://myaccount.google.com/apppasswords, escribe «Troqly» y haz clic en **Crear**.
4. Google muestra una contraseña de **16 letras** en 4 grupos (por ejemplo `abcd efgh ijkl mnop`). Cópiala. No se vuelve a mostrar.

Es normal que Google te mande correos de «alerta de seguridad» por activar la verificación en dos pasos o crear la contraseña de aplicación. No son errores.

### 4.2 Configurar `config/.env`

```
SMTP_HOST=smtp.gmail.com
SMTP_PUERTO=587
SMTP_SEGURIDAD=tls
SMTP_USUARIO=cuenta.del.proyecto@gmail.com
SMTP_PASS=abcdefghijklmnop
SMTP_REMITENTE=cuenta.del.proyecto@gmail.com
SMTP_NOMBRE=Troqly
SMTP_CAFILE=
```

- `SMTP_PASS` lleva **las 16 letras juntas, sin espacios**. No es la contraseña normal de Gmail: esa la rechaza con el error 535.
- `SMTP_USUARIO` y `SMTP_REMITENTE` deben ser **el mismo correo**.
- Deja `SMTP_CAFILE` vacío. Troqly encuentra solo los certificados de XAMPP. Solo se llena si aparece un error de certificado (sección 6, error 9).

### 4.3 Probar el envío

1. El correo de prueba se manda al email del administrador, y `admin@troqly.test` no existe de verdad. Primero ponle al administrador un correo real: en phpMyAdmin, pestaña **SQL** de tu base, ejecuta

   ```sql
   UPDATE usuarios SET email = 'tu.correo.real@gmail.com' WHERE id = 1;
   ```

   Usa un correo que no esté registrado en otra cuenta de Troqly.
2. Inicia sesión en Troqly con ese correo y la contraseña `Troqly2026`.
3. Ve a **Administración > Registros de seguridad** y haz clic en **Enviarme un correo de prueba**.
4. **Comprueba:** aparece el mensaje verde «Correo de prueba enviado…» y el correo llega a tu bandeja. Revisa también Spam.

Si sale un mensaje rojo, ese mensaje explica la causa. Búscala en la sección 6.

### 4.4 Cómo funciona la recuperación (para explicarlo en la demo)

- El correo de recuperación llega a la dirección **de la cuenta de Troqly que pidió el enlace**, no a la cuenta de Gmail del proyecto.
- El enlace dura **15 minutos** y sirve **una sola vez**.
- Máximo **3 enlaces por correo cada 15 minutos**. Si se pasa, la pantalla dice cuántos minutos esperar.
- Después de cambiar la contraseña con un enlace, la recuperación se bloquea **1 día** para esa cuenta. El dueño recibe un correo que dice desde cuándo podrá volver a usarla.

---

## 5. Lista de comprobación final

Marca cada punto. Si uno falla, busca el error en la sección 6.

- [ ] `http://localhost/troqly` muestra la página de inicio con artículos, **no** «Algo salió mal».
- [ ] Inicias sesión con `admin@troqly.test` y `Troqly2026` (o con el correo que pusiste en el paso 4.3).
- [ ] El menú muestra **Administración**, y el panel abre en la pestaña **Aprobaciones** sin error.
- [ ] Inicias sesión como `ana@troqly.test`, publicas un artículo de prueba y en **Mi perfil** aparece como **En revisión**.
- [ ] Como administrador apruebas ese artículo y aparece primero en **Explorar**.
- [ ] En **¿Olvidaste tu contraseña?** pides un enlace para `carla@troqly.test`. El correo aparece en `logs/correo_salida.log`, o llega a tu bandeja si configuraste Gmail y la cuenta tiene correo real.
- [ ] Al buscar `<script>` en Explorar sale «No pudimos procesar tu solicitud». Esto es correcto: es el filtro de seguridad.

---

## 6. Errores comunes y cómo resolverlos

**Primero revisa el archivo `C:\xampp\htdocs\troqly\logs\errores.log`:** cada «Algo salió mal» deja ahí una línea con la causa exacta.

| # | Lo que ves | Causa | Solución |
| --- | --- | --- | --- |
| 1 | MySQL no se pone en verde; el log de XAMPP dice que el puerto 3306 está en uso | Otro MySQL u otro programa usa el puerto | Cierra el otro MySQL (por ejemplo, MySQL Workbench Server o otro XAMPP) o reinicia la computadora y vuelve a hacer clic en Start |
| 2 | Apache no se pone en verde (puerto 80 o 443 en uso) | Skype, IIS u otro programa usa el puerto | Cierra ese programa, o en XAMPP > Config > `httpd.conf` cambia `Listen 80` por `Listen 8080` y usa `http://localhost:8080/troqly` (y en `.env` pon `APP_URL=http://localhost:8080/troqly`) |
| 3 | «Algo salió mal» y en `errores.log`: `Unknown column 'p.estado_publicacion'` | Copiaste el código v3 pero no corriste la migración | Ruta B, paso B4 |
| 4 | `errores.log`: `Unknown database 'troqly_db'` | No existe la base que dice `DB_NOMBRE` | Importa `schema.sql` (Ruta A) o corrige `DB_NOMBRE` con el nombre real de tu base |
| 5 | `errores.log`: `Access denied for user` | Usuario o contraseña de la base incorrectos en `.env` | En XAMPP: `DB_USUARIO=root` y `DB_PASS=` vacío |
| 6 | `errores.log`: `Base table or view not found ... limites` (u otra tabla) | La base está incompleta | Importa `schema.sql` y `seed.sql` (Ruta A), o revisa que `DB_NOMBRE` apunte a la base correcta |
| 7 | Al activar la verificación en dos pasos: `APP_CLAVE no está configurada` | `APP_CLAVE` está vacío en `.env` | Paso A3, punto 4 |
| 8 | Correo de prueba: `535 ... Username and Password not accepted` | `SMTP_PASS` no es una contraseña de aplicación válida | Crea otra (paso 4.1) y pega las 16 letras juntas, sin espacios. Confirma que `SMTP_USUARIO` sea el mismo Gmail |
| 9 | Correo de prueba: `no se pudo activar TLS (verificación del certificado)` | PHP no encuentra los certificados raíz | En `.env` pon `SMTP_CAFILE=C:/xampp/apache/bin/curl-ca-bundle.crt` (con diagonales `/`) |
| 10 | Correo de prueba: `no se pudo conectar a smtp.gmail.com:587` | Sin internet, o un antivirus o firewall bloquea el puerto 587 | Revisa tu conexión, prueba otra red o permite PHP en el firewall |
| 11 | «Si el correo está registrado, te enviamos un enlace…» pero no llega nada | El correo de la cuenta no es real (`@troqly.test`), cayó en Spam, `SMTP_HOST` está vacío, o la cuenta cambió su contraseña hace menos de 1 día | Revisa `logs/correo_salida.log` (modo demostración), Spam, y la sección 4.4 |
| 12 | «Ya pediste varios enlaces de recuperación. Espera N minutos…» | Se pidieron más de 3 enlaces en 15 minutos | Espera los minutos indicados |
| 13 | Importar `migracion_v2_a_v3.sql` da `#1046 No database selected` | No seleccionaste la base antes de importar | Haz clic en tu base en la columna izquierda y vuelve a importar |
| 14 | Importar `migracion_v2_a_v3.sql` da `#1146 Table '...productos' doesn't exist` | Seleccionaste una base que no es la de Troqly | Selecciona la base que dice `DB_NOMBRE` en tu `.env` |
| 15 | `seed.sql` da `#1062 Duplicate entry` | Ya se habían cargado los datos de prueba | Vuelve a importar `schema.sql` y luego `seed.sql` |
| 16 | Las fotos no suben («No se pudo cargar el servicio de fotos») | Sin internet, o se bloqueó Cloudinary | Revisa tu conexión y recarga la página |
| 17 | «No pudimos procesar tu solicitud» al escribir algo | El filtro de seguridad detectó texto parecido a código (`<script>`, `' OR '1'='1`…) | Quita ese texto. Cada intento queda en `logs/security.log` |
| 18 | Los estilos se ven rotos o la página sale sin formato | Se abrió como archivo (`file:///...`) o con otra ruta | Entra siempre por `http://localhost/troqly`, y revisa `APP_URL` en `.env` |

---

## 7. Qué NO hacer

- **No** importes `schema.sql` en una base con datos que quieras conservar: borra las tablas.
- **No** compartas `config/.env` ni lo subas a GitHub o a un zip: tiene la clave de la app y la del correo.
- **No** cambies `APP_CLAVE` si ya hay cuentas con verificación en dos pasos.
- **No** edites archivos dentro de carpetas `_respaldo_*`: son copias de seguridad, no las usa el sistema.
- **No** corras `migracion_v1_a_v2.sql` sobre una base v2 o v3. Solo sirve para la versión 1.

---

## 8. Qué cambió en esta versión (v3.1)

| Cambio | Archivos | ¿Requiere tocar la base? |
| --- | --- | --- |
| Aprobación de artículos por un administrador | `publicar.php`, `admin/index.php`, `index.php`, `proponer.php`, `propuestas.php`, `perfil.php`, `chat.php` | **Sí:** `migracion_v2_a_v3.sql` |
| Bloqueo de 15 min con correo y cuenta regresiva | `login.php`, `login_2fa.php`, `assets/js/login.js`, `includes/correo.php` | No |
| Filtro XSS/SQLi y `logs/security.log` | `includes/seguridad_entrada.php`, `includes/bootstrap.php` | No |
| Chat guardado ya escapado | `api/chat_handler.php`, `assets/js/chat.js`, `assets/js/app.js` | **Sí:** la misma migración |
| Envío real con Gmail y botón de correo de prueba | `includes/correo.php`, `config/config.php`, `admin/index.php` | No |
| Aviso de límite de enlaces y espera de 1 día tras recuperar | `recuperar.php`, `restablecer.php`, `includes/bootstrap.php` | No (usa la tabla `limites`) |
| Migración segura de repetir, con respaldo automático | `database/migracion_v2_a_v3.sql` | Es la migración |

Más detalle: `LEEME_v3_SEGURIDAD.md`, `docs/SRS_Troqly_v1.4.md` y `docs/Manual_de_usuario_Troqly.docx`. Pruebas automáticas: `pruebas/LEEME.md` (192 de 192 aprobadas).
