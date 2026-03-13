SET NAMES utf8mb4;

-- Esquema destino (ajusta si aplica).
SET @target_schema = 'cbtisco9_cbtis242';
SET @sql_use_target = CONCAT('USE `', REPLACE(@target_schema, '`', '``'), '`');
PREPARE stmt_use_target FROM @sql_use_target;
EXECUTE stmt_use_target;
DEALLOCATE PREPARE stmt_use_target;

-- 009_vinculacion_plantel_periodos.sql
-- Agrega campos de periodo por tramite en vinc_plantel_config
-- y asegura filas GENERAL / SERVICIO_SOCIAL / PRACTICAS_PROFESIONALES.

-- Recuperacion: si la tabla fue eliminada por error, se vuelve a crear.
CREATE TABLE IF NOT EXISTS vinc_plantel_config (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave_plantel VARCHAR(40) NOT NULL DEFAULT 'CBTIS242',
    tipo_tramite ENUM('GENERAL', 'SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES') NOT NULL DEFAULT 'GENERAL',
    nombre VARCHAR(190) NOT NULL,
    siglas VARCHAR(60) NULL,
    clave_cct VARCHAR(40) NULL,
    profesion_director VARCHAR(60) NULL,
    director_nombre VARCHAR(190) NULL,
    calle VARCHAR(150) NULL,
    numero_exterior VARCHAR(20) NULL,
    colonia VARCHAR(120) NULL,
    municipio VARCHAR(120) NULL,
    codigo_postal VARCHAR(10) NULL,
    telefono VARCHAR(20) NULL,
    correo VARCHAR(190) NULL,
    periodo_inicio DATE NULL,
    periodo_fin DATE NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_plantel_tipo (clave_plantel, tipo_tramite),
    KEY idx_vinc_plantel_activa (activa)
) ENGINE=InnoDB;

SET @has_col_periodo_inicio = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vinc_plantel_config'
      AND COLUMN_NAME = 'periodo_inicio'
);

SET @sql_add_periodo_inicio = IF(
    @has_col_periodo_inicio = 0,
    'ALTER TABLE vinc_plantel_config ADD COLUMN periodo_inicio DATE NULL AFTER correo',
    'SELECT 1'
);
PREPARE stmt_add_periodo_inicio FROM @sql_add_periodo_inicio;
EXECUTE stmt_add_periodo_inicio;
DEALLOCATE PREPARE stmt_add_periodo_inicio;

SET @has_col_periodo_fin = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vinc_plantel_config'
      AND COLUMN_NAME = 'periodo_fin'
);

SET @sql_add_periodo_fin = IF(
    @has_col_periodo_fin = 0,
    'ALTER TABLE vinc_plantel_config ADD COLUMN periodo_fin DATE NULL AFTER periodo_inicio',
    'SELECT 1'
);
PREPARE stmt_add_periodo_fin FROM @sql_add_periodo_fin;
EXECUTE stmt_add_periodo_fin;
DEALLOCATE PREPARE stmt_add_periodo_fin;

INSERT INTO vinc_plantel_config (
    clave_plantel,
    tipo_tramite,
    nombre,
    siglas,
    clave_cct,
    profesion_director,
    director_nombre,
    calle,
    numero_exterior,
    colonia,
    municipio,
    codigo_postal,
    telefono,
    correo,
    periodo_inicio,
    periodo_fin,
    activa
)
VALUES (
    'CBTIS242',
    'GENERAL',
    'CENTRO DE BACHILLERATO TECNOLOGICO INDUSTRIAL Y DE SERVICIOS NO. 242',
    'CBTis No. 242',
    '21DCT0242R',
    'MTRA.',
    'MARIA DEL CARMEN LOPEZ ROMERO',
    'CARRETERA CUETZALAN - ZACAPOAXTLA',
    'KM. 2.5',
    'PAHPATAPAN',
    'CUETZALAN DEL PROGRESO, PUE.',
    '73560',
    '2333310581',
    'cbtis242_dir@dgeti.edu.mx',
    NULL,
    NULL,
    1
)
ON DUPLICATE KEY UPDATE
    nombre = COALESCE(NULLIF(vinc_plantel_config.nombre, ''), VALUES(nombre)),
    siglas = COALESCE(NULLIF(vinc_plantel_config.siglas, ''), VALUES(siglas)),
    clave_cct = COALESCE(NULLIF(vinc_plantel_config.clave_cct, ''), VALUES(clave_cct)),
    profesion_director = COALESCE(NULLIF(vinc_plantel_config.profesion_director, ''), VALUES(profesion_director)),
    director_nombre = COALESCE(NULLIF(vinc_plantel_config.director_nombre, ''), VALUES(director_nombre)),
    calle = COALESCE(NULLIF(vinc_plantel_config.calle, ''), VALUES(calle)),
    numero_exterior = COALESCE(NULLIF(vinc_plantel_config.numero_exterior, ''), VALUES(numero_exterior)),
    colonia = COALESCE(NULLIF(vinc_plantel_config.colonia, ''), VALUES(colonia)),
    municipio = COALESCE(NULLIF(vinc_plantel_config.municipio, ''), VALUES(municipio)),
    codigo_postal = COALESCE(NULLIF(vinc_plantel_config.codigo_postal, ''), VALUES(codigo_postal)),
    telefono = COALESCE(NULLIF(vinc_plantel_config.telefono, ''), VALUES(telefono)),
    correo = COALESCE(NULLIF(vinc_plantel_config.correo, ''), VALUES(correo)),
    activa = 1;

INSERT INTO vinc_plantel_config (
    clave_plantel,
    tipo_tramite,
    nombre,
    siglas,
    clave_cct,
    profesion_director,
    director_nombre,
    calle,
    numero_exterior,
    colonia,
    municipio,
    codigo_postal,
    telefono,
    correo,
    periodo_inicio,
    periodo_fin,
    activa
)
SELECT
    g.clave_plantel,
    'SERVICIO_SOCIAL',
    g.nombre,
    g.siglas,
    g.clave_cct,
    g.profesion_director,
    g.director_nombre,
    g.calle,
    g.numero_exterior,
    g.colonia,
    g.municipio,
    g.codigo_postal,
    g.telefono,
    g.correo,
    NULL,
    NULL,
    1
FROM vinc_plantel_config g
WHERE g.tipo_tramite = 'GENERAL'
ON DUPLICATE KEY UPDATE
    updated_at = CURRENT_TIMESTAMP;

INSERT INTO vinc_plantel_config (
    clave_plantel,
    tipo_tramite,
    nombre,
    siglas,
    clave_cct,
    profesion_director,
    director_nombre,
    calle,
    numero_exterior,
    colonia,
    municipio,
    codigo_postal,
    telefono,
    correo,
    periodo_inicio,
    periodo_fin,
    activa
)
SELECT
    g.clave_plantel,
    'PRACTICAS_PROFESIONALES',
    g.nombre,
    g.siglas,
    g.clave_cct,
    g.profesion_director,
    g.director_nombre,
    g.calle,
    g.numero_exterior,
    g.colonia,
    g.municipio,
    g.codigo_postal,
    g.telefono,
    g.correo,
    NULL,
    NULL,
    1
FROM vinc_plantel_config g
WHERE g.tipo_tramite = 'GENERAL'
ON DUPLICATE KEY UPDATE
    updated_at = CURRENT_TIMESTAMP;

SELECT 'vinc_plantel_config_total' AS metrica, COUNT(*) AS total
FROM vinc_plantel_config
UNION ALL
SELECT 'vinc_plantel_general', COUNT(*)
FROM vinc_plantel_config
WHERE tipo_tramite = 'GENERAL'
UNION ALL
SELECT 'vinc_plantel_servicio_social', COUNT(*)
FROM vinc_plantel_config
WHERE tipo_tramite = 'SERVICIO_SOCIAL'
UNION ALL
SELECT 'vinc_plantel_practicas_profesionales', COUNT(*)
FROM vinc_plantel_config
WHERE tipo_tramite = 'PRACTICAS_PROFESIONALES';
