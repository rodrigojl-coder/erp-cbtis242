SET NAMES utf8mb4;

-- Staging de calificaciones provenientes de SISEMSS.
-- Esta tabla NO reemplaza a dev.calificaciones (canonica del ERP).
CREATE TABLE IF NOT EXISTS sisemss_calificaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    periodo VARCHAR(50) NOT NULL,
    carrera_sisemss VARCHAR(190) NOT NULL,
    semestre_sisemss VARCHAR(20) NOT NULL,
    grupo_sisemss VARCHAR(20) NOT NULL,
    no_control VARCHAR(30) NULL,
    curp VARCHAR(18) NULL,
    nombre VARCHAR(120) NOT NULL,
    apellido_paterno VARCHAR(120) NULL,
    apellido_materno VARCHAR(120) NULL,
    nombre_asignatura VARCHAR(190) NOT NULL,
    parcial1 DECIMAL(4,2) NULL,
    parcial2 DECIMAL(4,2) NULL,
    parcial3 DECIMAL(4,2) NULL,
    calificacion_final DECIMAL(4,2) NULL,
    docente_sisemss VARCHAR(190) NULL,
    rfc_docente_sisemss VARCHAR(40) NULL,
    lote VARCHAR(40) NULL,
    raw_json JSON NULL,
    imported_by_usuario_id BIGINT UNSIGNED NULL,
    imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sisemss_row (
        periodo,
        carrera_sisemss,
        semestre_sisemss,
        grupo_sisemss,
        no_control,
        nombre_asignatura
    ),
    KEY idx_sisemss_periodo (periodo),
    KEY idx_sisemss_grupo (carrera_sisemss, semestre_sisemss, grupo_sisemss),
    KEY idx_sisemss_asignatura (nombre_asignatura),
    CONSTRAINT fk_sisemss_import_usuario
        FOREIGN KEY (imported_by_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- Equivalencia de grupos SISEMSS -> grupo local ERP (solo una equivalencia por tripleta).
CREATE TABLE IF NOT EXISTS sisemss_grupos_equivalencia (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    carrera_sisemss VARCHAR(190) NOT NULL,
    semestre_sisemss VARCHAR(20) NOT NULL,
    grupo_sisemss VARCHAR(20) NOT NULL,
    grupo_id_local BIGINT UNSIGNED NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    observaciones VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sisemss_grupo_equivalencia (carrera_sisemss, semestre_sisemss, grupo_sisemss),
    KEY idx_sisemss_equiv_grupo_local (grupo_id_local),
    CONSTRAINT fk_sisemss_equiv_grupo_local
        FOREIGN KEY (grupo_id_local) REFERENCES grupos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Equivalencia opcional de nombre de asignatura SISEMSS -> materia local.
CREATE TABLE IF NOT EXISTS sisemss_materias_equivalencia (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_asignatura_sisemss VARCHAR(190) NOT NULL,
    materia_id_local BIGINT UNSIGNED NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sisemss_materia_equivalencia (nombre_asignatura_sisemss),
    KEY idx_sisemss_equiv_materia_local (materia_id_local),
    CONSTRAINT fk_sisemss_equiv_materia_local
        FOREIGN KEY (materia_id_local) REFERENCES materias(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

DROP VIEW IF EXISTS vw_sisemss_calificaciones_resueltas;

-- Vista de trabajo para analisis con informacion local real (grupo, carrera, materia y docente).
CREATE VIEW vw_sisemss_calificaciones_resueltas AS
SELECT
    sc.id AS sisemss_id,
    sc.periodo,
    sc.carrera_sisemss,
    sc.semestre_sisemss,
    sc.grupo_sisemss,
    sc.no_control,
    sc.curp,
    TRIM(CONCAT_WS(' ', sc.nombre, sc.apellido_paterno, sc.apellido_materno)) AS alumno_nombre,
    sc.nombre_asignatura AS asignatura_sisemss,
    sc.parcial1,
    sc.parcial2,
    sc.parcial3,
    sc.calificacion_final,
    sc.docente_sisemss,
    sc.rfc_docente_sisemss,

    ge.id AS equivalencia_id,
    ge.grupo_id_local,

    g.semestre AS semestre_local,
    g.grupo AS letra_local,
    CONCAT(g.semestre, g.grupo) AS grupo_local,
    g.turno AS turno_local,

    c.id AS carrera_id_local,
    c.clave AS carrera_clave_local,
    c.nombre AS carrera_nombre_local,

    COALESCE(m_eq.id, m_name.id) AS materia_id_local,
    COALESCE(m_eq.clave, m_name.clave) AS materia_clave_local,
    COALESCE(m_eq.nombre, m_name.nombre) AS materia_nombre_local,

    cd.id AS carga_docente_id_local,
    d.id AS docente_id_local,
    TRIM(CONCAT_WS(' ', p_doc.nombre, p_doc.apellido_paterno, p_doc.apellido_materno)) AS docente_nombre_local,

    CASE WHEN ge.id IS NULL THEN 0 ELSE 1 END AS tiene_equivalencia_grupo,
    CASE WHEN COALESCE(m_eq.id, m_name.id) IS NULL THEN 0 ELSE 1 END AS tiene_materia_local,
    CASE WHEN d.id IS NULL THEN 0 ELSE 1 END AS tiene_docente_local
FROM sisemss_calificaciones sc
LEFT JOIN sisemss_grupos_equivalencia ge
    ON UPPER(TRIM(ge.carrera_sisemss)) = UPPER(TRIM(sc.carrera_sisemss))
   AND UPPER(TRIM(ge.semestre_sisemss)) = UPPER(TRIM(sc.semestre_sisemss))
   AND UPPER(TRIM(ge.grupo_sisemss)) = UPPER(TRIM(sc.grupo_sisemss))
   AND ge.activo = 1
LEFT JOIN grupos g
    ON g.id = ge.grupo_id_local
LEFT JOIN carreras c
    ON c.id = g.carrera_id
LEFT JOIN sisemss_materias_equivalencia sme
    ON UPPER(TRIM(sme.nombre_asignatura_sisemss)) = UPPER(TRIM(sc.nombre_asignatura))
   AND sme.activa = 1
LEFT JOIN materias m_eq
    ON m_eq.id = sme.materia_id_local
LEFT JOIN materias m_name
    ON UPPER(TRIM(m_name.nombre)) = UPPER(TRIM(sc.nombre_asignatura))
LEFT JOIN (
    SELECT cd1.id, cd1.docente_id, cd1.grupo_id, cd1.materia_id
    FROM cargas_docentes cd1
    INNER JOIN (
        SELECT grupo_id, materia_id, MAX(id) AS max_id
        FROM cargas_docentes
        WHERE estatus = 'ACTIVA'
        GROUP BY grupo_id, materia_id
    ) latest
        ON latest.max_id = cd1.id
) cd
    ON cd.grupo_id = ge.grupo_id_local
   AND cd.materia_id = COALESCE(m_eq.id, m_name.id)
LEFT JOIN docentes d
    ON d.id = cd.docente_id
LEFT JOIN personas p_doc
    ON p_doc.id = d.persona_id;
