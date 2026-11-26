-- =====================================================================
-- Troqly v3 · Esquema completo de la base de datos
-- Compatible con MariaDB 10.4+ (la que trae XAMPP) y MySQL 8.
-- Todas las tablas en utf8mb4. ATENCIÓN: borra y vuelve a crear las tablas.
-- Uso: phpMyAdmin > Importar este archivo, o
--      mysql -u root -p < database/schema.sql
-- Después importar database/seed.sql para tener datos de prueba.
-- =====================================================================

SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS troqly_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE troqly_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS limites;
DROP TABLE IF EXISTS reportes;
DROP TABLE IF EXISTS escribiendo;
DROP TABLE IF EXISTS tokens_recuperacion;
DROP TABLE IF EXISTS mensajes_chat;
DROP TABLE IF EXISTS intercambios;
DROP TABLE IF EXISTS productos;
DROP TABLE IF EXISTS usuarios;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE usuarios (
  id                 INT          NOT NULL AUTO_INCREMENT,
  nombre             VARCHAR(100) NOT NULL,
  email              VARCHAR(100) NOT NULL,
  telefono           VARCHAR(20)  NOT NULL,
  password           VARCHAR(255) NOT NULL COMMENT 'hash bcrypt',
  rol                ENUM('usuario','admin') NOT NULL DEFAULT 'usuario',
  activo             TINYINT(1)   NOT NULL DEFAULT 1,
  fecha_registro     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  terminos_aceptados DATETIME     NULL,
  intentos_fallidos  INT          NOT NULL DEFAULT 0,
  bloqueado_hasta    DATETIME     NULL,
  secreto_2fa        VARCHAR(255) NULL COMMENT 'cifrado con APP_CLAVE',
  usa_2fa            TINYINT(1)   NOT NULL DEFAULT 0,
  ultimo_paso_2fa    BIGINT       NULL,
  notificaciones     TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE productos (
  id                INT          NOT NULL AUTO_INCREMENT,
  usuario_id        INT          NOT NULL,
  titulo            VARCHAR(150) NOT NULL,
  descripcion       TEXT         NULL,
  imagen_url        VARCHAR(500) NOT NULL,
  categoria         ENUM('Hogar','Electrónica','Libros','Herramientas','Otros') NOT NULL DEFAULT 'Otros',
  disponible        TINYINT(1)   NOT NULL DEFAULT 1,
  oculto            TINYINT(1)   NOT NULL DEFAULT 0,
  estado_publicacion ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente' COMMENT 'aprobación del administrador',
  aprobado_por_id   INT          NULL COMMENT 'administrador que aprobó',
  aprobado_por_nombre VARCHAR(100) NULL COMMENT 'nombre del administrador al momento de aprobar',
  fecha_aprobacion  DATETIME     NULL,
  rechazado_por_id  INT          NULL,
  fecha_rechazo     DATETIME     NULL,
  motivo_rechazo    VARCHAR(300) NULL,
  fecha_publicacion DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_productos_usuario (usuario_id),
  KEY idx_productos_listado (estado_publicacion, disponible, oculto, fecha_publicacion),
  KEY idx_productos_categoria (categoria),
  KEY idx_productos_titulo (titulo),
  CONSTRAINT fk_productos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_productos_aprobador FOREIGN KEY (aprobado_por_id) REFERENCES usuarios (id) ON DELETE SET NULL,
  CONSTRAINT fk_productos_rechazador FOREIGN KEY (rechazado_por_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE intercambios (
  id                     INT      NOT NULL AUTO_INCREMENT,
  producto_solicitado_id INT      NOT NULL,
  producto_ofrecido_id   INT      NOT NULL,
  proponente_id          INT      NOT NULL,
  receptor_id            INT      NOT NULL,
  estado                 ENUM('pendiente','aceptado','rechazado','cancelado') NOT NULL DEFAULT 'pendiente',
  fecha                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_respuesta        DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_intercambios_receptor (receptor_id, estado),
  KEY idx_intercambios_proponente (proponente_id, estado),
  KEY idx_intercambios_solicitado (producto_solicitado_id, estado),
  KEY idx_intercambios_ofrecido (producto_ofrecido_id, estado),
  CONSTRAINT fk_intercambios_solicitado FOREIGN KEY (producto_solicitado_id) REFERENCES productos (id),
  CONSTRAINT fk_intercambios_ofrecido   FOREIGN KEY (producto_ofrecido_id)   REFERENCES productos (id),
  CONSTRAINT fk_intercambios_proponente FOREIGN KEY (proponente_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_intercambios_receptor   FOREIGN KEY (receptor_id)   REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mensajes_chat (
  id                      INT           NOT NULL AUTO_INCREMENT,
  usuario_id_remitente    INT           NOT NULL,
  usuario_id_destinatario INT           NOT NULL,
  tipo                    ENUM('texto','imagen','propuesta','sistema') NOT NULL DEFAULT 'texto',
  contenido               TEXT          NOT NULL COMMENT 'texto escapado con htmlspecialchars antes de guardar',
  imagen_url              VARCHAR(500)  NULL,
  intercambio_id          INT           NULL,
  fecha_envio             DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  leido                   TINYINT(1)    NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_mensajes_conversacion (usuario_id_remitente, usuario_id_destinatario, id),
  KEY idx_mensajes_destinatario (usuario_id_destinatario, leido),
  CONSTRAINT fk_mensajes_remitente    FOREIGN KEY (usuario_id_remitente)    REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_mensajes_destinatario FOREIGN KEY (usuario_id_destinatario) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_mensajes_intercambio  FOREIGN KEY (intercambio_id) REFERENCES intercambios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE escribiendo (
  usuario_id      INT      NOT NULL,
  destinatario_id INT      NOT NULL,
  ultima_tecla    DATETIME NOT NULL,
  PRIMARY KEY (usuario_id, destinatario_id),
  CONSTRAINT fk_escribiendo_usuario      FOREIGN KEY (usuario_id)      REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_escribiendo_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tokens_recuperacion (
  id         INT        NOT NULL AUTO_INCREMENT,
  usuario_id INT        NOT NULL,
  token_hash CHAR(64)   NOT NULL COMMENT 'SHA-256 del token; el token en claro solo viaja en el correo',
  expira     DATETIME   NOT NULL,
  usado      TINYINT(1) NOT NULL DEFAULT 0,
  fecha      DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tokens_hash (token_hash),
  KEY idx_tokens_usuario (usuario_id),
  CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reportes (
  id            INT          NOT NULL AUTO_INCREMENT,
  producto_id   INT          NOT NULL,
  reportante_id INT          NOT NULL,
  motivo        VARCHAR(60)  NOT NULL,
  detalle       VARCHAR(500) NULL,
  estado        ENUM('pendiente','resuelto','descartado') NOT NULL DEFAULT 'pendiente',
  fecha         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reportes_producto_usuario (producto_id, reportante_id),
  KEY idx_reportes_estado (estado),
  CONSTRAINT fk_reportes_producto   FOREIGN KEY (producto_id)   REFERENCES productos (id) ON DELETE CASCADE,
  CONSTRAINT fk_reportes_reportante FOREIGN KEY (reportante_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE limites (
  id    BIGINT       NOT NULL AUTO_INCREMENT,
  clave VARCHAR(120) NOT NULL,
  fecha DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_limites_clave (clave, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
