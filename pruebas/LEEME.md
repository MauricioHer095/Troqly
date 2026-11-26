# Pruebas automáticas de Troqly

`e2e.js` prueba los 22 RF y los RNF de seguridad con Playwright y Chromium: 197 comprobaciones (v3.0: incluye aprobación de artículos, bloqueo con correo y cuenta regresiva, filtro XSS/SQLi y security.log).
Corre contra una copia del proyecto que usa SQLite (`preparar_bd.php` convierte `database/schema.sql` y carga `seed.sql`).

Requisitos: PHP 8 con pdo_sqlite, Node.js, `npm i playwright` y, para validar el QR, Python con OpenCV.

```bash
php pruebas/preparar_bd.php . /tmp/troqly_test.db
TROQLY_DB_DRIVER=sqlite TROQLY_DB_SQLITE_RUTA=/tmp/troqly_test.db TROQLY_APP_URL=http://127.0.0.1:8100 \
TROQLY_APP_CLAVE=$(php -r 'echo base64_encode(random_bytes(32));') php -S 127.0.0.1:8100 -t . &
node pruebas/e2e.js
```

Antes de correrlas, ajusta las rutas al inicio de `e2e.js` (`V2` y `DB`). Los resultados quedan en `evidencias/resultados.json`.
