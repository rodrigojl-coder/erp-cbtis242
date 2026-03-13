SET NAMES utf8mb4;

-- Esquema destino (ajusta si aplica).
SET @target_schema = 'cbtisco9_cbtis242';
SET @sql_use_target = CONCAT('USE `', REPLACE(@target_schema, '`', '``'), '`');
PREPARE stmt_use_target FROM @sql_use_target;
EXECUTE stmt_use_target;
DEALLOCATE PREPARE stmt_use_target;

-- 010_vinculacion_firmantes.sql
-- Agrega bandera de firmante en encargados de dependencia
-- para distinguir encargado principal vs encargados de firma.

SET @has_table_encargados = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vinc_encargados_dependencia'
);

SET @has_col_es_firmante = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vinc_encargados_dependencia'
      AND COLUMN_NAME = 'es_firmante'
);

SET @sql_add_col_es_firmante = IF(
    @has_table_encargados = 1 AND @has_col_es_firmante = 0,
    'ALTER TABLE vinc_encargados_dependencia ADD COLUMN es_firmante TINYINT(1) NOT NULL DEFAULT 1 AFTER es_principal',
    'DO 1'
);
PREPARE stmt_add_col_es_firmante FROM @sql_add_col_es_firmante;
EXECUTE stmt_add_col_es_firmante;
DEALLOCATE PREPARE stmt_add_col_es_firmante;

SET @has_idx_firmante = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vinc_encargados_dependencia'
      AND INDEX_NAME = 'idx_vinc_encargado_dependencia_firma'
);

SET @sql_add_idx_firmante = IF(
    @has_table_encargados = 1 AND @has_idx_firmante = 0,
    'ALTER TABLE vinc_encargados_dependencia ADD KEY idx_vinc_encargado_dependencia_firma (dependencia_id, es_firmante, activo)',
    'DO 1'
);
PREPARE stmt_add_idx_firmante FROM @sql_add_idx_firmante;
EXECUTE stmt_add_idx_firmante;
DEALLOCATE PREPARE stmt_add_idx_firmante;

SET @sql_normalize_firmantes = IF(
    @has_table_encargados = 1,
    'UPDATE vinc_encargados_dependencia SET es_firmante = 1 WHERE es_firmante IS NULL',
    'DO 1'
);
PREPARE stmt_normalize_firmantes FROM @sql_normalize_firmantes;
EXECUTE stmt_normalize_firmantes;
DEALLOCATE PREPARE stmt_normalize_firmantes;

CREATE TEMPORARY TABLE IF NOT EXISTS tmp_vinc_firmantes_summary (
    metrica VARCHAR(80) NOT NULL,
    total BIGINT NOT NULL
) ENGINE=MEMORY;

TRUNCATE TABLE tmp_vinc_firmantes_summary;

SET @sql_fill_summary_firmantes = IF(
    @has_table_encargados = 1,
    'INSERT INTO tmp_vinc_firmantes_summary (metrica, total)
     SELECT ''vinc_encargados_total'' AS metrica, COUNT(*) AS total
     FROM vinc_encargados_dependencia
     UNION ALL
     SELECT ''vinc_encargados_firmantes'', COUNT(*)
     FROM vinc_encargados_dependencia
     WHERE es_firmante = 1
     UNION ALL
     SELECT ''vinc_encargados_principales'', COUNT(*)
     FROM vinc_encargados_dependencia
     WHERE es_principal = 1
     UNION ALL
     SELECT ''vinc_encargados_principal_y_firmante'', COUNT(*)
     FROM vinc_encargados_dependencia
     WHERE es_principal = 1
       AND es_firmante = 1',
    'INSERT INTO tmp_vinc_firmantes_summary (metrica, total)
     SELECT ''vinc_encargados_total'' AS metrica, 0 AS total
     UNION ALL
     SELECT ''vinc_encargados_firmantes'', 0
     UNION ALL
     SELECT ''vinc_encargados_principales'', 0
     UNION ALL
     SELECT ''vinc_encargados_principal_y_firmante'', 0'
);
PREPARE stmt_fill_summary_firmantes FROM @sql_fill_summary_firmantes;
EXECUTE stmt_fill_summary_firmantes;
DEALLOCATE PREPARE stmt_fill_summary_firmantes;

SELECT metrica, total
FROM tmp_vinc_firmantes_summary
ORDER BY FIELD(
    metrica,
    'vinc_encargados_total',
    'vinc_encargados_firmantes',
    'vinc_encargados_principales',
    'vinc_encargados_principal_y_firmante'
);

DROP TEMPORARY TABLE IF EXISTS tmp_vinc_firmantes_summary;
