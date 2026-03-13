SET NAMES utf8mb4;

-- Esquema destino (ERP nuevo) y origen (ERP legacy).
SET @target_schema = 'cbtisco9_cbtis242';
SET @legacy_schema = 'cbtisco9_sistema';

SET @sql_use_target = CONCAT('USE `', REPLACE(@target_schema, '`', '``'), '`');
PREPARE stmt_use_target FROM @sql_use_target;
EXECUTE stmt_use_target;
DEALLOCATE PREPARE stmt_use_target;

-- 011_migrar_alumnos_domicilios_legacy.sql
-- Migra datos base del alumno y su domicilio desde tablas legacy:
--   - <legacy_schema>.alumnos_nuevo
--   - <legacy_schema>.domicilios
--
-- Objetivo:
--   Enriquecer alumnos ya existentes en el ERP nuevo a partir de no_control.
--
-- Requisitos:
-- 1) Ya ejecutar 001_schema.sql
-- 2) El alumno ya debe existir en el ERP nuevo (tabla alumnos)
-- 3) El usuario MySQL debe poder leer el esquema legacy
-- 4) Ajustar @target_schema y @legacy_schema si aplica
--
-- Importante:
-- - Este script NO crea alumnos faltantes en el ERP nuevo.
-- - Este script NO migra tutores ni relaciones alumnos_tutores.
-- - El match principal se hace por alumnos.no_control.

SET @legacy_alumnos_table = 'alumnos_nuevo';
SET @legacy_domicilios_table = 'domicilios';

DROP TEMPORARY TABLE IF EXISTS tmp_migracion_alumnos_domicilio;
CREATE TEMPORARY TABLE tmp_migracion_alumnos_domicilio (
    row_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    legacy_id_alumno BIGINT UNSIGNED NOT NULL,
    no_control VARCHAR(60) NULL,
    no_control_norm VARCHAR(60) NULL,
    curp VARCHAR(18) NULL,
    curp_norm VARCHAR(18) NULL,
    nombre VARCHAR(120) NULL,
    apellido_paterno VARCHAR(120) NULL,
    apellido_materno VARCHAR(120) NULL,
    sexo_legacy VARCHAR(5) NULL,
    fecha_nacimiento DATE NULL,
    correo VARCHAR(190) NULL,
    telefono VARCHAR(20) NULL,
    legacy_id_domicilio BIGINT UNSIGNED NULL,
    dom_codigo_postal VARCHAR(10) NULL,
    dom_clave_estado VARCHAR(10) NULL,
    dom_estado VARCHAR(120) NULL,
    dom_clave_municipio VARCHAR(10) NULL,
    dom_municipio VARCHAR(120) NULL,
    dom_clave_localidad VARCHAR(10) NULL,
    dom_localidad VARCHAR(120) NULL,
    dom_colonia VARCHAR(150) NULL,
    dom_calle VARCHAR(150) NULL,
    dom_numero_exterior VARCHAR(20) NULL,
    dom_domicilio_libre VARCHAR(255) NULL,
    target_alumno_id BIGINT UNSIGNED NULL,
    target_persona_id BIGINT UNSIGNED NULL,
    current_domicilio_id BIGINT UNSIGNED NULL,
    processed TINYINT(1) NOT NULL DEFAULT 0,
    domicilio_action VARCHAR(30) NULL,
    domicilio_result_id BIGINT UNSIGNED NULL,
    result_message VARCHAR(255) NULL,
    KEY idx_tmp_alumno_no_control_norm (no_control_norm),
    KEY idx_tmp_alumno_curp_norm (curp_norm),
    KEY idx_tmp_alumno_target_alumno (target_alumno_id),
    KEY idx_tmp_alumno_target_persona (target_persona_id)
) ENGINE=InnoDB;

SET @sql_load_legacy = CONCAT(
    'INSERT INTO tmp_migracion_alumnos_domicilio (',
    ' legacy_id_alumno, no_control, no_control_norm, curp, curp_norm, ',
    ' nombre, apellido_paterno, apellido_materno, sexo_legacy, fecha_nacimiento, correo, telefono, ',
    ' legacy_id_domicilio, dom_codigo_postal, dom_clave_estado, dom_estado, dom_clave_municipio, dom_municipio, ',
    ' dom_clave_localidad, dom_localidad, dom_colonia, dom_calle, dom_numero_exterior, dom_domicilio_libre',
    ') ',
    'SELECT ',
    ' a.id_alumno, ',
    ' NULLIF(TRIM(CONVERT(a.no_control USING utf8mb4)), ''''), ',
    ' NULLIF(UPPER(TRIM(CONVERT(a.no_control USING utf8mb4))), ''''), ',
    ' NULLIF(UPPER(TRIM(CONVERT(a.curp USING utf8mb4))), ''''), ',
    ' NULLIF(UPPER(TRIM(CONVERT(a.curp USING utf8mb4))), ''''), ',
    ' NULLIF(TRIM(CONVERT(a.nombre USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(a.apaterno USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(a.amaterno USING utf8mb4)), ''''), ',
    ' NULLIF(UPPER(TRIM(CONVERT(a.sexo USING utf8mb4))), ''''), ',
    ' a.fecha_nacimiento, ',
    ' NULLIF(LOWER(TRIM(CONVERT(a.correo_electronico USING utf8mb4))), ''''), ',
    ' NULLIF(TRIM(CONVERT(a.celular USING utf8mb4)), ''''), ',
    ' a.id_domicilio, ',
    ' NULLIF(TRIM(CONVERT(d.codigo_postal USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.clave_estado USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.estado USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.clave_municipio USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.municipio USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.clave_localidad USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.localidad USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.colonia USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.calle USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.num_casa USING utf8mb4)), ''''), ',
    ' NULLIF(TRIM(CONVERT(d.extension_territorio USING utf8mb4)), '''') ',
    'FROM `', @legacy_schema, '`.`', @legacy_alumnos_table, '` a ',
    'LEFT JOIN `', @legacy_schema, '`.`', @legacy_domicilios_table, '` d ',
    '  ON d.id_domicilio = a.id_domicilio'
);

PREPARE stmt_load_legacy FROM @sql_load_legacy;
EXECUTE stmt_load_legacy;
DEALLOCATE PREPARE stmt_load_legacy;

UPDATE tmp_migracion_alumnos_domicilio t
LEFT JOIN alumnos a
    ON UPPER(TRIM(a.no_control)) = t.no_control_norm
LEFT JOIN personas p
    ON p.id = a.persona_id
SET
    t.target_alumno_id = a.id,
    t.target_persona_id = p.id,
    t.current_domicilio_id = p.domicilio_id,
    t.result_message = CASE
        WHEN a.id IS NULL THEN 'SIN_MATCH_NO_CONTROL'
        WHEN p.id IS NULL THEN 'ALUMNO_SIN_PERSONA'
        ELSE 'PENDIENTE'
    END;

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_migrar_alumnos_domicilios_legacy $$
CREATE PROCEDURE sp_migrar_alumnos_domicilios_legacy()
BEGIN
    DECLARE done INT DEFAULT 0;

    DECLARE v_row_id BIGINT UNSIGNED;
    DECLARE v_target_alumno_id BIGINT UNSIGNED;
    DECLARE v_target_persona_id BIGINT UNSIGNED;
    DECLARE v_current_domicilio_id BIGINT UNSIGNED;

    DECLARE v_curp VARCHAR(18);
    DECLARE v_nombre VARCHAR(120);
    DECLARE v_apellido_paterno VARCHAR(120);
    DECLARE v_apellido_materno VARCHAR(120);
    DECLARE v_sexo_legacy VARCHAR(5);
    DECLARE v_fecha_nacimiento DATE;
    DECLARE v_correo VARCHAR(190);
    DECLARE v_telefono VARCHAR(20);

    DECLARE v_dom_codigo_postal VARCHAR(10);
    DECLARE v_dom_clave_estado VARCHAR(10);
    DECLARE v_dom_estado VARCHAR(120);
    DECLARE v_dom_clave_municipio VARCHAR(10);
    DECLARE v_dom_municipio VARCHAR(120);
    DECLARE v_dom_clave_localidad VARCHAR(10);
    DECLARE v_dom_localidad VARCHAR(120);
    DECLARE v_dom_colonia VARCHAR(150);
    DECLARE v_dom_calle VARCHAR(150);
    DECLARE v_dom_numero_exterior VARCHAR(20);
    DECLARE v_dom_domicilio_libre VARCHAR(255);

    DECLARE v_curp_owner BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_correo_owner BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_new_domicilio_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_has_domicilio TINYINT(1) DEFAULT 0;
    DECLARE v_full_name VARCHAR(255);
    DECLARE v_result_message VARCHAR(255);
    DECLARE v_domicilio_action VARCHAR(30);

    DECLARE cur CURSOR FOR
        SELECT
            row_id,
            target_alumno_id,
            target_persona_id,
            current_domicilio_id,
            curp,
            nombre,
            apellido_paterno,
            apellido_materno,
            sexo_legacy,
            fecha_nacimiento,
            correo,
            telefono,
            dom_codigo_postal,
            dom_clave_estado,
            dom_estado,
            dom_clave_municipio,
            dom_municipio,
            dom_clave_localidad,
            dom_localidad,
            dom_colonia,
            dom_calle,
            dom_numero_exterior,
            dom_domicilio_libre
        FROM tmp_migracion_alumnos_domicilio
        ORDER BY row_id;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    OPEN cur;

    read_loop: LOOP
        FETCH cur INTO
            v_row_id,
            v_target_alumno_id,
            v_target_persona_id,
            v_current_domicilio_id,
            v_curp,
            v_nombre,
            v_apellido_paterno,
            v_apellido_materno,
            v_sexo_legacy,
            v_fecha_nacimiento,
            v_correo,
            v_telefono,
            v_dom_codigo_postal,
            v_dom_clave_estado,
            v_dom_estado,
            v_dom_clave_municipio,
            v_dom_municipio,
            v_dom_clave_localidad,
            v_dom_localidad,
            v_dom_colonia,
            v_dom_calle,
            v_dom_numero_exterior,
            v_dom_domicilio_libre;

        IF done = 1 THEN
            LEAVE read_loop;
        END IF;

        SET v_result_message = 'OK';
        SET v_domicilio_action = 'SIN_CAMBIO';
        SET v_new_domicilio_id = NULL;

        IF v_target_alumno_id IS NULL OR v_target_persona_id IS NULL THEN
            UPDATE tmp_migracion_alumnos_domicilio
            SET processed = 0
            WHERE row_id = v_row_id;
        ELSE
            SET v_curp_owner = NULL;
            IF v_curp IS NOT NULL THEN
                SELECT MAX(id)
                INTO v_curp_owner
                FROM personas
                WHERE curp = v_curp
                  AND id <> v_target_persona_id;
            END IF;

            SET v_correo_owner = NULL;
            IF v_correo IS NOT NULL THEN
                SELECT MAX(id)
                INTO v_correo_owner
                FROM personas
                WHERE correo = v_correo
                  AND id <> v_target_persona_id;
            END IF;

            SET v_full_name = NULLIF(
                TRIM(CONCAT_WS(' ', v_nombre, v_apellido_paterno, v_apellido_materno)),
                ''
            );

            UPDATE personas
            SET
                curp = CASE
                    WHEN v_curp IS NOT NULL AND v_curp_owner IS NULL THEN v_curp
                    ELSE curp
                END,
                nombre = COALESCE(v_nombre, nombre),
                apellido_paterno = COALESCE(v_apellido_paterno, apellido_paterno),
                apellido_materno = COALESCE(v_apellido_materno, apellido_materno),
                nombre_completo_capturado = COALESCE(v_full_name, nombre_completo_capturado),
                correo = CASE
                    WHEN v_correo IS NOT NULL AND v_correo_owner IS NULL THEN v_correo
                    ELSE correo
                END,
                telefono = COALESCE(v_telefono, telefono),
                fecha_nacimiento = COALESCE(v_fecha_nacimiento, fecha_nacimiento),
                sexo = CASE
                    WHEN v_sexo_legacy = 'H' THEN 'MASCULINO'
                    WHEN v_sexo_legacy = 'M' THEN 'FEMENINO'
                    ELSE sexo
                END
            WHERE id = v_target_persona_id;

            SET v_has_domicilio = CASE
                WHEN v_dom_codigo_postal IS NOT NULL THEN 1
                WHEN v_dom_clave_estado IS NOT NULL THEN 1
                WHEN v_dom_estado IS NOT NULL THEN 1
                WHEN v_dom_clave_municipio IS NOT NULL THEN 1
                WHEN v_dom_municipio IS NOT NULL THEN 1
                WHEN v_dom_clave_localidad IS NOT NULL THEN 1
                WHEN v_dom_localidad IS NOT NULL THEN 1
                WHEN v_dom_colonia IS NOT NULL THEN 1
                WHEN v_dom_calle IS NOT NULL THEN 1
                WHEN v_dom_numero_exterior IS NOT NULL THEN 1
                WHEN v_dom_domicilio_libre IS NOT NULL THEN 1
                ELSE 0
            END;

            IF v_has_domicilio = 1 THEN
                IF v_current_domicilio_id IS NOT NULL AND v_current_domicilio_id > 0 THEN
                    UPDATE domicilios
                    SET
                        codigo_postal = COALESCE(v_dom_codigo_postal, codigo_postal),
                        clave_estado = COALESCE(v_dom_clave_estado, clave_estado),
                        estado = COALESCE(v_dom_estado, estado),
                        clave_municipio = COALESCE(v_dom_clave_municipio, clave_municipio),
                        municipio = COALESCE(v_dom_municipio, municipio),
                        clave_localidad = COALESCE(v_dom_clave_localidad, clave_localidad),
                        localidad = COALESCE(v_dom_localidad, localidad),
                        colonia = COALESCE(v_dom_colonia, colonia),
                        calle = COALESCE(v_dom_calle, calle),
                        numero_exterior = COALESCE(v_dom_numero_exterior, numero_exterior),
                        domicilio_libre = COALESCE(v_dom_domicilio_libre, domicilio_libre)
                    WHERE id = v_current_domicilio_id;

                    SET v_new_domicilio_id = v_current_domicilio_id;
                    SET v_domicilio_action = 'ACTUALIZADO';
                ELSE
                    INSERT INTO domicilios (
                        codigo_postal,
                        clave_estado,
                        clave_municipio,
                        clave_localidad,
                        estado,
                        municipio,
                        localidad,
                        colonia,
                        calle,
                        domicilio_libre,
                        numero_exterior,
                        numero_interior,
                        referencias
                    ) VALUES (
                        v_dom_codigo_postal,
                        v_dom_clave_estado,
                        v_dom_clave_municipio,
                        v_dom_clave_localidad,
                        v_dom_estado,
                        v_dom_municipio,
                        v_dom_localidad,
                        v_dom_colonia,
                        v_dom_calle,
                        v_dom_domicilio_libre,
                        v_dom_numero_exterior,
                        NULL,
                        NULL
                    );

                    SET v_new_domicilio_id = LAST_INSERT_ID();

                    UPDATE personas
                    SET domicilio_id = v_new_domicilio_id
                    WHERE id = v_target_persona_id;

                    SET v_domicilio_action = 'INSERTADO';
                END IF;
            ELSE
                SET v_result_message = 'OK_SIN_DOMICILIO_LEGACY';
            END IF;

            IF v_curp IS NOT NULL AND v_curp_owner IS NOT NULL THEN
                SET v_result_message = CONCAT(v_result_message, '|CURP_EN_USO');
            END IF;

            IF v_correo IS NOT NULL AND v_correo_owner IS NOT NULL THEN
                SET v_result_message = CONCAT(v_result_message, '|CORREO_EN_USO');
            END IF;

            UPDATE tmp_migracion_alumnos_domicilio
            SET
                processed = 1,
                domicilio_action = v_domicilio_action,
                domicilio_result_id = v_new_domicilio_id,
                current_domicilio_id = COALESCE(v_new_domicilio_id, current_domicilio_id),
                result_message = v_result_message
            WHERE row_id = v_row_id;
        END IF;
    END LOOP;

    CLOSE cur;
    COMMIT;
END $$

DELIMITER ;

CALL sp_migrar_alumnos_domicilios_legacy();
DROP PROCEDURE IF EXISTS sp_migrar_alumnos_domicilios_legacy;

-- =========================================================
-- Resumen de ejecucion
-- =========================================================

SELECT 'legacy_total' AS metrica, COUNT(*) AS total
FROM tmp_migracion_alumnos_domicilio

UNION ALL

SELECT 'match_no_control', COUNT(*)
FROM tmp_migracion_alumnos_domicilio
WHERE target_alumno_id IS NOT NULL

UNION ALL

SELECT 'sin_match_no_control', COUNT(*)
FROM tmp_migracion_alumnos_domicilio
WHERE target_alumno_id IS NULL

UNION ALL

SELECT 'procesados', COUNT(*)
FROM tmp_migracion_alumnos_domicilio
WHERE processed = 1

UNION ALL

SELECT 'domicilios_insertados', COUNT(*)
FROM tmp_migracion_alumnos_domicilio
WHERE domicilio_action = 'INSERTADO'

UNION ALL

SELECT 'domicilios_actualizados', COUNT(*)
FROM tmp_migracion_alumnos_domicilio
WHERE domicilio_action = 'ACTUALIZADO';

SELECT
    legacy_id_alumno,
    no_control,
    target_alumno_id,
    target_persona_id,
    domicilio_action,
    domicilio_result_id,
    result_message
FROM tmp_migracion_alumnos_domicilio
ORDER BY row_id;