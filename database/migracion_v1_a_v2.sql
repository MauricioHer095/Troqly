-- =====================================================================
-- Troqly · Migración de la base v1 (troqly_db.sql original) a la v2.
-- Úsala SOLO si quieres conservar los datos actuales. Para la demostración
-- se recomienda instalar desde cero con schema.sql + seed.sql.
-- Probado en sintaxis MariaDB 10.4+ (XAMPP). HAZ UN RESPALDO ANTES (phpMyAdmin > Exportar).
-- =====================================================================
SET NAMES utf8mb4;
USE troqly_db;

-- 1. Codificación utf8mb4 en todas las tablas (Apéndice B #7)
ALTER DATABASE troqly_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE usuarios      CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE productos     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE mensajes_chat CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Usuarios: rol, estado, seguridad y preferencias
ALTER TABLE usuarios
  ADD COLUMN rol ENUM('usuario','admin') NOT NULL DEFAULT 'usuario',
  ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN terminos_aceptados DATETIME NULL,
  ADD COLUMN intentos_fallidos INT NOT NULL DEFAULT 0,
  ADD COLUMN bloqueado_hasta DATETIME NULL,
  ADD COLUMN secreto_2fa VARCHAR(255) NULL,
  ADD COLUMN usa_2fa TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN ultimo_paso_2fa BIGINT NULL,
  ADD COLUMN notificaciones TINYINT(1) NOT NULL DEFAULT 1,
  ADD KEY idx_usuarios_nombre (nombre);

-- Contraseñas guardadas en texto plano en la v1: se invalidan (deben usar "¿Olvidaste tu contraseña?").
UPDATE usuarios SET password = '!invalida' WHERE password NOT LIKE '$2y$%';

-- 3. Productos: dueño obligatorio, foto obligatoria, categoría del catálogo, ocultos por moderación
DELETE FROM productos WHERE usuario_id IS NULL;
UPDATE productos SET imagen_url = '' WHERE imagen_url IS NULL;
UPDATE productos SET categoria = 'Otros' WHERE categoria IS NULL OR categoria NOT IN ('Hogar','Electrónica','Libros','Herramientas','Otros');
ALTER TABLE productos DROP FOREIGN KEY productos_ibfk_1;
ALTER TABLE productos
  MODIFY usuario_id INT NOT NULL,
  MODIFY imagen_url VARCHAR(500) NOT NULL,
  MODIFY categoria ENUM('Hogar','Electrónica','Libros','Herramientas','Otros') NOT NULL DEFAULT 'Otros',
  MODIFY disponible TINYINT(1) NOT NULL DEFAULT 1,
  MODIFY fecha_publicacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN oculto TINYINT(1) NOT NULL DEFAULT 0,
  ADD KEY idx_productos_listado (disponible, oculto, fecha_publicacion),
  ADD KEY idx_productos_categoria (categoria),
  ADD KEY idx_productos_titulo (titulo),
  ADD CONSTRAINT fk_productos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE;

-- 4. Intercambios (RF10, RF11)
CREATE TABLE intercambios (
  id INT NOT NULL AUTO_INCREMENT,
  producto_solicitado_id INT NOT NULL,
  producto_ofrecido_id INT NOT NULL,
  proponente_id INT NOT NULL,
  receptor_id INT NOT NULL,
  estado ENUM('pendiente','aceptado','rechazado','cancelado') NOT NULL DEFAULT 'pendiente',
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_respuesta DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_intercambios_receptor (receptor_id, estado),
  KEY idx_intercambios_proponente (proponente_id, estado),
  KEY idx_intercambios_solicitado (producto_solicitado_id, estado),
  KEY idx_intercambios_ofrecido (producto_ofrecido_id, estado),
  CONSTRAINT fk_intercambios_solicitado FOREIGN KEY (producto_solicitado_id) REFERENCES productos (id),
  CONSTRAINT fk_intercambios_ofrecido FOREIGN KEY (producto_ofrecido_id) REFERENCES productos (id),
  CONSTRAINT fk_intercambios_proponente FOREIGN KEY (proponente_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_intercambios_receptor FOREIGN KEY (receptor_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Mensajes: tipo, foto y enlace con la propuesta (RF10, RF15)
UPDATE mensajes_chat SET contenido = LEFT(contenido, 1000);
ALTER TABLE mensajes_chat
  MODIFY contenido VARCHAR(1000) NOT NULL DEFAULT '',
  MODIFY fecha_envio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY leido TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN tipo ENUM('texto','imagen','propuesta','sistema') NOT NULL DEFAULT 'texto' AFTER usuario_id_destinatario,
  ADD COLUMN imagen_url VARCHAR(500) NULL AFTER contenido,
  ADD COLUMN intercambio_id INT NULL AFTER imagen_url,
  ADD KEY idx_mensajes_conversacion (usuario_id_remitente, usuario_id_destinatario, id),
  ADD KEY idx_mensajes_destinatario (usuario_id_destinatario, leido),
  ADD CONSTRAINT fk_mensajes_intercambio FOREIGN KEY (intercambio_id) REFERENCES intercambios (id) ON DELETE SET NULL;

-- 6. Tablas nuevas
CREATE TABLE escribiendo (
  usuario_id INT NOT NULL,
  destinatario_id INT NOT NULL,
  ultima_tecla DATETIME NOT NULL,
  PRIMARY KEY (usuario_id, destinatario_id),
  CONSTRAINT fk_escribiendo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_escribiendo_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tokens_recuperacion (
  id INT NOT NULL AUTO_INCREMENT,
  usuario_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira DATETIME NOT NULL,
  usado TINYINT(1) NOT NULL DEFAULT 0,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tokens_hash (token_hash),
  KEY idx_tokens_usuario (usuario_id),
  CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reportes (
  id INT NOT NULL AUTO_INCREMENT,
  producto_id INT NOT NULL,
  reportante_id INT NOT NULL,
  motivo VARCHAR(60) NOT NULL,
  detalle VARCHAR(500) NULL,
  estado ENUM('pendiente','resuelto','descartado') NOT NULL DEFAULT 'pendiente',
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reportes_producto_usuario (producto_id, reportante_id),
  KEY idx_reportes_estado (estado),
  CONSTRAINT fk_reportes_producto FOREIGN KEY (producto_id) REFERENCES productos (id) ON DELETE CASCADE,
  CONSTRAINT fk_reportes_reportante FOREIGN KEY (reportante_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE limites (
  id BIGINT NOT NULL AUTO_INCREMENT,
  clave VARCHAR(120) NOT NULL,
  fecha DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_limites_clave (clave, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Nombra un administrador (cambia el correo por el de un integrante del equipo):
-- UPDATE usuarios SET rol = 'admin' WHERE email = 'correo.del.admin@ejemplo.com';
