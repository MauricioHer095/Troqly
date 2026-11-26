-- =====================================================================
-- Troqly · Usuario de base de datos con permisos mínimos (RNF03).
-- Ejecútalo una vez como root (phpMyAdmin > SQL). Cambia la contraseña
-- y escríbela después en config/.env (DB_USUARIO y DB_PASS).
-- =====================================================================
CREATE USER IF NOT EXISTS 'troqly_app'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';
GRANT SELECT, INSERT, UPDATE, DELETE ON troqly_db.* TO 'troqly_app'@'localhost';
FLUSH PRIVILEGES;
