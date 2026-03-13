SET NAMES utf8mb4;

-- Esquema destino (ERP nuevo) y origen (ERP legacy).
SET @target_schema = 'cbtisco9_cbtis242';
SET @legacy_schema = 'cbtisco9_sistema';

SET @sql_use_target = CONCAT('USE `', REPLACE(@target_schema, '`', '``'), '`');
PREPARE stmt_use_target FROM @sql_use_target;
EXECUTE stmt_use_target;
DEALLOCATE PREPARE stmt_use_target;

-- 008_vinculacion_migrar_dependencias_legacy.sql
-- Migra dependencias y encargados desde tablas legacy:
--   - <legacy_schema>.dependencias
--   - <legacy_schema>.encargadosxdependencia
--
-- Requisitos:
-- 1) Ya ejecutar 007_vinculacion_phase1.sql
-- 2) El usuario MySQL debe poder leer el esquema legacy
-- 3) Ajustar @target_schema y @legacy_schema si aplica

SET @legacy_dependencias_table = 'dependencias';
SET @legacy_encargados_table = 'encargadosxdependencia';
SET @plantel_clave = 'CBTIS242';

-- =========================================================
-- 1) Cargar staging temporal desde tablas legacy
-- =========================================================

SET @sql_dep = CONCAT(
    'CREATE TEMPORARY TABLE tmp_legacy_dependencias AS ',
    'SELECT ',
    ' d.id_dependencia, ',
    ' TRIM(CONVERT(d.dependencia USING utf8mb4)) AS dependencia, ',
    ' TRIM(CONVERT(d.municipiodep USING utf8mb4)) AS municipio, ',
    ' TRIM(CONVERT(d.calledep USING utf8mb4)) AS calle, ',
    ' TRIM(CONVERT(d.numerodep USING utf8mb4)) AS numero_exterior, ',
    ' TRIM(CONVERT(d.coloniadep USING utf8mb4)) AS colonia, ',
    ' TRIM(CONVERT(d.cp_dependencia USING utf8mb4)) AS codigo_postal, ',
    ' TRIM(CONVERT(d.encargado USING utf8mb4)) AS encargado, ',
    ' TRIM(CONVERT(d.cargo USING utf8mb4)) AS cargo, ',
    ' TRIM(CONVERT(d.profesiondep USING utf8mb4)) AS profesion, ',
    ' TRIM(CONVERT(d.emailDep USING utf8mb4)) AS correo, ',
    ' TRIM(CONVERT(d.telefonoDep USING utf8mb4)) AS telefono, ',
    ' TRIM(CONVERT(d.escuela USING utf8mb4)) AS escuela, ',
    ' UPPER(TRIM(REPLACE(REPLACE(REPLACE(CONVERT(d.dependencia USING utf8mb4), ''\\r'', '' ''), ''\\n'', '' ''), ''\\t'', '' ''))) AS dep_nombre_norm, ',
    ' UPPER(TRIM(REPLACE(REPLACE(REPLACE(CONVERT(d.escuela USING utf8mb4), ''\\r'', '' ''), ''\\n'', '' ''), ''\\t'', '' ''))) AS escuela_norm ',
    'FROM `', @legacy_schema, '`.`', @legacy_dependencias_table, '` d'
);

PREPARE stmt_dep FROM @sql_dep;
EXECUTE stmt_dep;
DEALLOCATE PREPARE stmt_dep;

ALTER TABLE tmp_legacy_dependencias
    ADD INDEX idx_tmp_legacy_dep_norm (dep_nombre_norm),
    ADD INDEX idx_tmp_legacy_dep_escuela (escuela_norm),
    ADD INDEX idx_tmp_legacy_dep_id (id_dependencia);

SET @sql_enc = CONCAT(
    'CREATE TEMPORARY TABLE tmp_legacy_encargados AS ',
    'SELECT ',
    ' e.id_encargado, ',
    ' TRIM(CONVERT(e.escuela USING utf8mb4)) AS escuela, ',
    ' TRIM(CONVERT(e.dependencia USING utf8mb4)) AS dependencia, ',
    ' TRIM(CONVERT(e.profesion USING utf8mb4)) AS profesion, ',
    ' TRIM(CONVERT(e.nombre USING utf8mb4)) AS nombre, ',
    ' TRIM(CONVERT(e.cargo USING utf8mb4)) AS cargo, ',
    ' UPPER(TRIM(REPLACE(REPLACE(REPLACE(CONVERT(e.dependencia USING utf8mb4), ''\\r'', '' ''), ''\\n'', '' ''), ''\\t'', '' ''))) AS dep_nombre_norm, ',
    ' UPPER(TRIM(REPLACE(REPLACE(REPLACE(CONVERT(e.escuela USING utf8mb4), ''\\r'', '' ''), ''\\n'', '' ''), ''\\t'', '' ''))) AS escuela_norm ',
    'FROM `', @legacy_schema, '`.`', @legacy_encargados_table, '` e'
);

PREPARE stmt_enc FROM @sql_enc;
EXECUTE stmt_enc;
DEALLOCATE PREPARE stmt_enc;

ALTER TABLE tmp_legacy_encargados
    ADD INDEX idx_tmp_legacy_enc_norm (dep_nombre_norm),
    ADD INDEX idx_tmp_legacy_enc_escuela (escuela_norm),
    ADD INDEX idx_tmp_legacy_enc_id (id_encargado);

-- =========================================================
-- 2) Migrar dependencias a nuevo catalogo
-- =========================================================

INSERT INTO vinc_dependencias (
    plantel_clave,
    clave_legacy,
    nombre,
    municipio,
    calle,
    numero_exterior,
    colonia,
    codigo_postal,
    correo,
    telefono,
    activa
)
SELECT
    @plantel_clave,
    CAST(ld.id_dependencia AS CHAR(60)),
    COALESCE(NULLIF(ld.dependencia, ''), CONCAT('DEPENDENCIA_LEGACY_', ld.id_dependencia)),
    NULLIF(ld.municipio, ''),
    NULLIF(ld.calle, ''),
    NULLIF(ld.numero_exterior, ''),
    NULLIF(ld.colonia, ''),
    NULLIF(ld.codigo_postal, ''),
    NULLIF(ld.correo, ''),
    NULLIF(ld.telefono, ''),
    1
FROM tmp_legacy_dependencias ld
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    municipio = VALUES(municipio),
    calle = VALUES(calle),
    numero_exterior = VALUES(numero_exterior),
    colonia = VALUES(colonia),
    codigo_postal = VALUES(codigo_postal),
    correo = VALUES(correo),
    telefono = VALUES(telefono),
    activa = 1;

-- =========================================================
-- 3) Encargado principal desde tabla legacy dependencias
-- =========================================================

INSERT INTO vinc_encargados_dependencia (
    dependencia_id,
    profesion_siglas,
    nombre,
    cargo,
    correo,
    telefono,
    es_principal,
    es_firmante,
    activo
)
SELECT
    vd.id,
    NULLIF(ld.profesion, ''),
    COALESCE(NULLIF(ld.encargado, ''), CONCAT('ENCARGADO_LEGACY_', ld.id_dependencia)),
    COALESCE(NULLIF(ld.cargo, ''), 'SIN_CARGO'),
    NULLIF(ld.correo, ''),
    NULLIF(ld.telefono, ''),
    1,
    1,
    1
FROM tmp_legacy_dependencias ld
INNER JOIN vinc_dependencias vd
    ON vd.plantel_clave = @plantel_clave
   AND vd.clave_legacy = CAST(ld.id_dependencia AS CHAR(60))
WHERE NULLIF(ld.encargado, '') IS NOT NULL
ON DUPLICATE KEY UPDATE
    profesion_siglas = COALESCE(VALUES(profesion_siglas), vinc_encargados_dependencia.profesion_siglas),
    correo = COALESCE(VALUES(correo), vinc_encargados_dependencia.correo),
    telefono = COALESCE(VALUES(telefono), vinc_encargados_dependencia.telefono),
    es_firmante = 1,
    activo = 1,
    es_principal = 1;

-- =========================================================
-- 4) Relacionar encargadosxdependencia -> dependencia legacy
--    Match principal:
--      a) nombre dependencia + escuela
--      b) fallback por nombre dependencia si es unico
-- =========================================================

CREATE TEMPORARY TABLE tmp_legacy_encargados_match AS
SELECT
    le.id_encargado,
    le.escuela,
    le.dependencia,
    le.profesion,
    le.nombre,
    le.cargo,
    COALESCE(
        (
            SELECT MIN(ld.id_dependencia)
            FROM tmp_legacy_dependencias ld
            WHERE ld.dep_nombre_norm = le.dep_nombre_norm
              AND (
                    le.escuela_norm = ''
                 OR ld.escuela_norm = ''
                 OR ld.escuela_norm = le.escuela_norm
              )
        ),
        (
            SELECT CASE WHEN COUNT(*) = 1 THEN MIN(ld2.id_dependencia) ELSE NULL END
            FROM tmp_legacy_dependencias ld2
            WHERE ld2.dep_nombre_norm = le.dep_nombre_norm
        )
    ) AS id_dependencia_match
FROM tmp_legacy_encargados le;

ALTER TABLE tmp_legacy_encargados_match
    ADD INDEX idx_tmp_match_iddep (id_dependencia_match),
    ADD INDEX idx_tmp_match_idenc (id_encargado);

INSERT INTO vinc_encargados_dependencia (
    dependencia_id,
    profesion_siglas,
    nombre,
    cargo,
    correo,
    telefono,
    es_principal,
    es_firmante,
    activo
)
SELECT
    vd.id,
    NULLIF(lem.profesion, ''),
    COALESCE(NULLIF(lem.nombre, ''), CONCAT('ENCARGADO_X_DEP_', lem.id_encargado)),
    COALESCE(NULLIF(lem.cargo, ''), 'SIN_CARGO'),
    NULL,
    NULL,
    0,
    1,
    1
FROM tmp_legacy_encargados_match lem
INNER JOIN vinc_dependencias vd
    ON vd.plantel_clave = @plantel_clave
   AND vd.clave_legacy = CAST(lem.id_dependencia_match AS CHAR(60))
WHERE lem.id_dependencia_match IS NOT NULL
  AND NULLIF(lem.nombre, '') IS NOT NULL
ON DUPLICATE KEY UPDATE
    profesion_siglas = COALESCE(VALUES(profesion_siglas), vinc_encargados_dependencia.profesion_siglas),
    es_firmante = 1,
    activo = 1;

-- Si alguna dependencia quedo sin principal, marcar el primer encargado activo.
UPDATE vinc_encargados_dependencia e
INNER JOIN (
    SELECT dependencia_id, MIN(id) AS id_principal
    FROM vinc_encargados_dependencia
    WHERE activo = 1
    GROUP BY dependencia_id
    HAVING SUM(es_principal = 1) = 0
) t
    ON t.dependencia_id = e.dependencia_id
   AND t.id_principal = e.id
SET e.es_principal = 1;

-- =========================================================
-- 5) Reporte rapido de resultados
-- =========================================================

SELECT 'dependencias_legacy' AS metrica, COUNT(*) AS total
FROM tmp_legacy_dependencias
UNION ALL
SELECT 'dependencias_migradas_destino', COUNT(*)
FROM vinc_dependencias vd
WHERE vd.plantel_clave = @plantel_clave
  AND vd.clave_legacy REGEXP '^[0-9]+$'
UNION ALL
SELECT 'encargados_legacy_tabla_dependencias', COUNT(*)
FROM tmp_legacy_dependencias
WHERE NULLIF(encargado, '') IS NOT NULL
UNION ALL
SELECT 'encargados_legacy_tabla_encargadosxdependencia', COUNT(*)
FROM tmp_legacy_encargados
UNION ALL
SELECT 'encargados_legacy_sin_match_dependencia', COUNT(*)
FROM tmp_legacy_encargados_match
WHERE id_dependencia_match IS NULL;

-- Muestra primeros registros de encargados sin match para revision manual.
SELECT
    id_encargado,
    escuela,
    dependencia,
    profesion,
    nombre,
    cargo
FROM tmp_legacy_encargados_match
WHERE id_dependencia_match IS NULL
ORDER BY dependencia, escuela, id_encargado
LIMIT 150;
