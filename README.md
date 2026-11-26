# Troqly · Plataforma web de trueque de artículos

Proyecto escolar del TecNM Campus Querétaro (Ingeniería en Sistemas Computacionales).
Versión 3.1 · 26 de noviembre de 2026 · requisitos en `docs/SRS_Troqly_v1.5.md`.

> **Para instalar o actualizar, sigue [`INSTALACION.md`](INSTALACION.md) paso a paso.** Si ya tenías la v2, tienes que correr `database/migracion_v2_a_v3.sql` o la página mostrará «Algo salió mal».
Novedades de seguridad de la v3.0 (aprobación de artículos, bloqueo con correo, filtro XSS/SQLi, `logs/security.log`): ver **`LEEME_v3_SEGURIDAD.md`**.

Troqly permite publicar artículos de segunda mano, buscarlos, conversar con el dueño por un chat interno y acordar un trueque sin dinero.

## Requisitos

- XAMPP con PHP 8.0 o superior y MariaDB 10.4+ (o MySQL 8).
- Navegador reciente (Chrome, Firefox o Safari).
- Internet solo para subir fotos (Cloudinary) y, si se configura, para enviar correos.

## Instalación en XAMPP

1. Copia la carpeta en `C:\xampp\htdocs\troqly` y enciende **Apache** y **MySQL** en el panel de XAMPP.
2. Abre **phpMyAdmin** (`http://localhost/phpmyadmin`) e importa, en este orden:
   - `database/schema.sql`: crea la base `troqly_db` con todas las tablas. **Borra las tablas que ya existan.**
   - `database/seed.sql`: 11 cuentas y 15 artículos de prueba ficticios.
   - Opcional, recomendado: `database/usuario_bd.sql` crea el usuario `troqly_app` con permisos mínimos. Cambia la contraseña antes de ejecutarlo.
3. Copia `config/.env.example` como `config/.env` y llena:
   - `DB_USUARIO` y `DB_PASS`: en XAMPP local puedes usar `root` sin contraseña; en un servidor usa `troqly_app` (ver `database/usuario_bd.sql`).
   - `APP_CLAVE`: genérala con `php -r "echo base64_encode(random_bytes(32));"` (en XAMPP: `C:\xampp\php\php.exe`).
   - `SMTP_*`: opcional, ver más abajo.
4. Entra a `http://localhost/troqly`.

**¿Ya tenías instalada la v2?** No vuelvas a importar `schema.sql`: respalda la base (phpMyAdmin > Exportar) y ejecuta `database/migracion_v2_a_v3.sql` sobre la base de `DB_NOMBRE` (es segura de repetir y respalda las tablas que modifica). Agrega las columnas de aprobación (los artículos existentes quedan aprobados por el primer administrador) y escapa los mensajes del chat que ya existían.

¿Quieres conservar los datos de la versión 1? En lugar del paso 2, respalda la base y ejecuta `database/migracion_v1_a_v2.sql`. Las cuentas que tenían la contraseña en texto plano tendrán que usar "¿Olvidaste tu contraseña?".

## Cuentas de prueba

Todas usan la contraseña **Troqly2026**.

| Rol | Correo |
| --- | --- |
| Administrador | `admin@troqly.test` |
| Usuarios | `ana@troqly.test`, `beto@troqly.test`, `carla@troqly.test`, `diego@troqly.test`, `elena@troqly.test`, `fernando@troqly.test`, `gaby@troqly.test`, `hugo@troqly.test`, `iris@troqly.test`, `jorge@troqly.test` |

Para regenerar los datos de prueba: `php database/generar_seed.php > database/seed.sql`.

## Correos (recuperación de contraseña y aviso de bloqueo)

Si `SMTP_HOST` queda vacío, el sistema trabaja en **modo demostración**: los correos (enlace de recuperación y aviso de cuenta bloqueada) se guardan en `logs/correo_salida.log`, donde el equipo puede copiarlo durante la demo.

Para enviar correos reales con Gmail:

1. Activa la verificación en dos pasos de la cuenta del proyecto.
2. Crea una "contraseña de aplicación".
3. Configura `SMTP_HOST=smtp.gmail.com`, `SMTP_PUERTO=587`, `SMTP_SEGURIDAD=tls`, `SMTP_USUARIO` y `SMTP_REMITENTE` con el correo, y `SMTP_PASS` con la contraseña de aplicación.

## Cloudinary

En el panel de Cloudinary, edita el *upload preset* `troqly_preset` (modo *unsigned*). Restringe los formatos a `jpg, png`, el tamaño máximo a 5 MB y usa una carpeta `troqly`.

Si quieres separar las fotos del chat, crea otro preset y ponlo en `CLOUDINARY_PRESET_CHAT`. El servidor solo acepta URLs JPG o PNG de la cuenta `CLOUDINARY_CLOUD`.

## Estructura

```
troqly/
├── *.php                  páginas (inicio, registro, login, perfil, publicar, chat, propuestas…)
├── admin/index.php        panel: aprobaciones (RF21) y moderación (RF13)
├── api/chat_handler.php   API JSON del chat
├── assets/css             style.css (utilidades Tailwind compiladas), app.css (componentes), chat.css
├── assets/js              app.js (común), chat.js, publicar.js, login.js (cuenta regresiva del bloqueo), qr.js (QR para 2FA)
├── assets/img             logo e ilustraciones de los datos de prueba
├── config/                config.php, db.php y .env (secretos; bloqueado por .htaccess)
├── includes/              bootstrap.php (seguridad común), seguridad_entrada.php (filtro XSS/SQLi),
│                          header/footer, totp.php, correo.php
├── database/              schema.sql, seed.sql, migración y usuario con permisos mínimos
├── docs/                  SRS, auditorías y evidencias de pruebas (bloqueado por .htaccess)
└── logs/                  seguridad.log, security.log (intentos maliciosos), errores.log,
                           correo_salida.log (bloqueado por .htaccess)
```

## Seguridad implementada

- Contraseñas con hash bcrypt y política de 8 caracteres, una mayúscula y un número.
- Bloqueo de 15 minutos tras 5 intentos fallidos, con correo automático y botón bloqueado con cuenta regresiva.
- Aprobación de cada artículo nuevo o editado por un administrador (se guarda quién y cuándo).
- Verificación en dos pasos opcional con aplicación (TOTP).
- Recuperación de contraseña con un token de un solo uso que vence en 15 minutos.
- Sentencias preparadas en el 100 % de las consultas (también `LIMIT`).
- Filtro de entrada que detiene XSS e inyección SQL con un error genérico y registra cada intento en `logs/security.log` (fecha y hora, IP, ruta y motivo).
- Mensajes del chat escapados antes de guardarse.
- Escape de todas las salidas: `htmlspecialchars` en PHP y `textContent` en JavaScript.
- Token CSRF en todos los formularios y en la API.
- Cambios de estado solo por POST.
- Sesión con cookie `HttpOnly` y `SameSite=Lax`, que se regenera al iniciar sesión.
- Validación en el servidor de todos los campos.
- Registro de eventos de seguridad.
- Límite de frecuencia en login, registro, recuperación y chat.
- Carpetas internas bloqueadas con `.htaccess`.

## Control de versiones

```bash
git init
git add .
git commit -m "Troqly v2"
```

`.gitignore` ya excluye `config/.env`, los logs, los respaldos y los volcados con datos reales.

## Estilos

Ver `assets/css/LEEME_estilos.md` si agregan clases nuevas de Tailwind.

## Repositorio Git

El proyecto es un repositorio Git (rama `main`). `.gitignore` deja fuera `config/.env`, los logs, los respaldos `_respaldo*`, `_entregas`, la base de pruebas y las carpetas del editor. Apache bloquea `/.git` desde el navegador.

```bash
git status                       # qué cambió
git add -A && git commit -m "Describe el cambio"
git log --oneline                # historial
```

Para subirlo a GitHub: crea un repositorio **privado** vacío (sin README) y ejecuta

```bash
git remote add origin https://github.com/<USUARIO>/troqly.git
git push -u origin main
```

Antes de cada commit corre las pruebas (`pruebas/LEEME.md`) y nunca agregues `config/.env`.
