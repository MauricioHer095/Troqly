-- =====================================================================
-- Troqly · Migración de la base v2 a la v3 (versión 3.1, 21 de noviembre de 2026)
--   1. Aprobación de artículos por un administrador (columnas nuevas en productos).
--   2. Mensajes del chat guardados ya escapados (htmlspecialchars).
--
-- CÓMO USARLA (phpMyAdmin):
--   1. En la columna izquierda haz clic en TU base (la que dice DB_NOMBRE en config/.env,
--      por ejemplo troqly_db o troqly_v2). Debe quedar resaltada.
--   2. Pestaña "Importar" > "Seleccionar archivo" > este archivo > botón "Importar"
--      (o pestaña "SQL", pega todo el archivo y "Continuar").
--
-- ES SEGURA DE REPETIR: si la base ya está en v3, no cambia nada y al final
-- muestra "La base ya estaba en v3". No borra tablas ni datos.
-- Antes de migrar guarda copias: respaldo_v2_productos y respaldo_v2_mensajes_chat.
-- Funciona en MariaDB 10.4+ (XAMPP) y MySQL 8.
-- =====================================================================
SET NAMES utf8mb4;

-- 0. ¿Hace falta migrar? (1 = sí, 0 = la base ya tiene la columna estado_publicacion)
SET @aplicar := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'estado_publicacion');

-- 1. Respaldos dentro de la misma base (solo si se va a migrar) -------------
SET @sql := IF(@aplicar = 1, 'CREATE TABLE IF NOT EXISTS respaldo_v2_productos AS SELECT * FROM productos', 'SELECT 1');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;
SET @sql := IF(@aplicar = 1, 'CREATE TABLE IF NOT EXISTS respaldo_v2_mensajes_chat AS SELECT * FROM mensajes_chat', 'SELECT 1');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

-- 2. Columnas de aprobación de artículos -----------------------------------
SET @sql := IF(@aplicar = 1,
  'ALTER TABLE productos
     ADD COLUMN estado_publicacion ENUM(''pendiente'',''aprobado'',''rechazado'') NOT NULL DEFAULT ''pendiente'' AFTER oculto,
     ADD COLUMN aprobado_por_id INT NULL AFTER estado_publicacion,
     ADD COLUMN aprobado_por_nombre VARCHAR(100) NULL AFTER aprobado_por_id,
     ADD COLUMN fecha_aprobacion DATETIME NULL AFTER aprobado_por_nombre,
     ADD COLUMN rechazado_por_id INT NULL AFTER fecha_aprobacion,
     ADD COLUMN fecha_rechazo DATETIME NULL AFTER rechazado_por_id,
     ADD COLUMN motivo_rechazo VARCHAR(300) NULL AFTER fecha_rechazo,
     ADD CONSTRAINT fk_productos_aprobador FOREIGN KEY (aprobado_por_id) REFERENCES usuarios (id) ON DELETE SET NULL,
     ADD CONSTRAINT fk_productos_rechazador FOREIGN KEY (rechazado_por_id) REFERENCES usuarios (id) ON DELETE SET NULL,
     ADD KEY idx_productos_publicados (estado_publicacion, disponible, oculto, fecha_publicacion)',
  'SELECT 1');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

-- Los artículos que ya existían quedan aprobados por el primer administrador.
UPDATE productos p
  JOIN (SELECT id, nombre FROM usuarios WHERE rol = 'admin' ORDER BY id LIMIT 1) a
  SET p.estado_publicacion = 'aprobado', p.aprobado_por_id = a.id, p.aprobado_por_nombre = a.nombre, p.fecha_aprobacion = NOW()
  WHERE p.estado_publicacion = 'pendiente' AND @aplicar = 1;

-- 3. Chat: contenido escapado al guardar -----------------------------------
-- El texto escapado ocupa más que el original (un apóstrofo pasa a ser &#039;), por eso pasa a TEXT.
ALTER TABLE mensajes_chat MODIFY contenido TEXT NOT NULL;

-- Escapa los mensajes que ya existían (igual que htmlspecialchars con ENT_QUOTES).
-- El & va primero para no escapar dos veces. Solo corre la primera vez.
UPDATE mensajes_chat
  SET contenido = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(contenido, '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '"', '&quot;'), '''', '&#039;')
  WHERE @aplicar = 1;

-- 4. Resultado ----------------------------------------------------------------
SELECT IF(@aplicar = 1, 'Migración v3 aplicada correctamente', 'La base ya estaba en v3: no se cambió nada') AS resultado,
       (SELECT COUNT(*) FROM productos WHERE estado_publicacion = 'aprobado') AS articulos_aprobados,
       (SELECT COUNT(*) FROM productos WHERE estado_publicacion = 'pendiente') AS articulos_pendientes;
