SET NAMES utf8mb4;

-- Esquema destino (ajusta si aplica).
SET @target_schema = 'cbtisco9_cbtis242';
SET @sql_use_target = CONCAT('USE `', REPLACE(@target_schema, '`', '``'), '`');
PREPARE stmt_use_target FROM @sql_use_target;
EXECUTE stmt_use_target;
DEALLOCATE PREPARE stmt_use_target;

-- Dominio base de Vinculacion para Servicio Social y Practicas Profesionales.
-- Fase 1: estructura, reglas de documentos y control documental.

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
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_plantel_tipo (clave_plantel, tipo_tramite),
    KEY idx_vinc_plantel_activa (activa)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_dependencias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plantel_clave VARCHAR(40) NOT NULL DEFAULT 'CBTIS242',
    clave_legacy VARCHAR(60) NULL,
    nombre VARCHAR(190) NOT NULL,
    municipio VARCHAR(120) NULL,
    calle VARCHAR(150) NULL,
    numero_exterior VARCHAR(20) NULL,
    colonia VARCHAR(120) NULL,
    codigo_postal VARCHAR(10) NULL,
    correo VARCHAR(190) NULL,
    telefono VARCHAR(20) NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_dependencia_legacy (plantel_clave, clave_legacy),
    KEY idx_vinc_dependencia_nombre (nombre),
    KEY idx_vinc_dependencia_plantel_activa (plantel_clave, activa)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_encargados_dependencia (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dependencia_id BIGINT UNSIGNED NOT NULL,
    profesion_siglas VARCHAR(20) NULL,
    nombre VARCHAR(190) NOT NULL,
    cargo VARCHAR(150) NULL,
    correo VARCHAR(190) NULL,
    telefono VARCHAR(20) NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    es_firmante TINYINT(1) NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_encargado_dep_nombre (dependencia_id, nombre, cargo),
    KEY idx_vinc_encargado_dependencia_activo (dependencia_id, activo),
    KEY idx_vinc_encargado_dependencia_firma (dependencia_id, es_firmante, activo),
    CONSTRAINT fk_vinc_encargado_dependencia
        FOREIGN KEY (dependencia_id) REFERENCES vinc_dependencias(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_catalogo_documentos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(190) NOT NULL,
    tipo_tramite ENUM('SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES') NOT NULL,
    papel_id_legacy INT UNSIGNED NULL,
    requiere_periodo TINYINT(1) NOT NULL DEFAULT 0,
    orden_visual TINYINT UNSIGNED NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_documento_tipo_papel (tipo_tramite, papel_id_legacy),
    KEY idx_vinc_documento_tipo_activo (tipo_tramite, activo),
    KEY idx_vinc_documento_orden (tipo_tramite, orden_visual),
    KEY idx_vinc_documento_papel (papel_id_legacy)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_documentos_reglas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    documento_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    fecha_documento DATE NULL,
    periodo_inicio DATE NULL,
    periodo_fin DATE NULL,
    membrete_id BIGINT UNSIGNED NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_regla_documento_periodo (documento_id, periodo_id),
    CHECK (periodo_fin IS NULL OR periodo_inicio IS NULL OR periodo_fin >= periodo_inicio),
    CONSTRAINT fk_vinc_regla_documento
        FOREIGN KEY (documento_id) REFERENCES vinc_catalogo_documentos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_vinc_regla_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vinc_regla_membrete
        FOREIGN KEY (membrete_id) REFERENCES membretadas(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_expedientes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumno_id BIGINT UNSIGNED NOT NULL,
    tipo_tramite ENUM('SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES') NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    dependencia_id BIGINT UNSIGNED NOT NULL,
    encargado_id BIGINT UNSIGNED NULL,
    numero_lista VARCHAR(20) NULL,
    creditos_aprobados VARCHAR(20) NULL,
    modalidad VARCHAR(60) NULL,
    area VARCHAR(120) NULL,
    estatus ENUM('CAPTURADO', 'EN_REVISION', 'VALIDADO', 'CERRADO') NOT NULL DEFAULT 'CAPTURADO',
    observaciones VARCHAR(255) NULL,
    registrado_por_usuario_id BIGINT UNSIGNED NULL,
    actualizado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_expediente_alumno_tipo_periodo (alumno_id, tipo_tramite, periodo_id),
    KEY idx_vinc_expediente_periodo_estatus (periodo_id, estatus),
    KEY idx_vinc_expediente_dependencia (dependencia_id),
    CONSTRAINT fk_vinc_expediente_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_vinc_expediente_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vinc_expediente_dependencia
        FOREIGN KEY (dependencia_id) REFERENCES vinc_dependencias(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vinc_expediente_encargado
        FOREIGN KEY (encargado_id) REFERENCES vinc_encargados_dependencia(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_vinc_expediente_usuario_registro
        FOREIGN KEY (registrado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_vinc_expediente_usuario_actualizacion
        FOREIGN KEY (actualizado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_expediente_servicio_social (
    expediente_id BIGINT UNSIGNED PRIMARY KEY,
    programa_nombre VARCHAR(190) NULL,
    subprograma_nombre VARCHAR(190) NULL,
    actividad_basica VARCHAR(190) NULL,
    area_dependencia VARCHAR(190) NULL,
    periodo_inicio DATE NULL,
    periodo_fin DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CHECK (periodo_fin IS NULL OR periodo_inicio IS NULL OR periodo_fin >= periodo_inicio),
    CONSTRAINT fk_vinc_ss_expediente
        FOREIGN KEY (expediente_id) REFERENCES vinc_expedientes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_expediente_practicas (
    expediente_id BIGINT UNSIGNED PRIMARY KEY,
    giro VARCHAR(190) NULL,
    area_practica VARCHAR(190) NULL,
    periodo_inicio DATE NULL,
    periodo_fin DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CHECK (periodo_fin IS NULL OR periodo_inicio IS NULL OR periodo_fin >= periodo_inicio),
    CONSTRAINT fk_vinc_pp_expediente
        FOREIGN KEY (expediente_id) REFERENCES vinc_expedientes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vinc_control_documental (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expediente_id BIGINT UNSIGNED NOT NULL,
    documento_id BIGINT UNSIGNED NOT NULL,
    estatus ENUM('PENDIENTE', 'ENTREGADO', 'VALIDADO', 'RECHAZADO') NOT NULL DEFAULT 'PENDIENTE',
    fecha_entrega DATE NULL,
    horas_reportadas SMALLINT UNSIGNED NULL,
    observaciones VARCHAR(255) NULL,
    validado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vinc_control_expediente_documento (expediente_id, documento_id),
    CHECK (horas_reportadas IS NULL OR horas_reportadas <= 2000),
    CONSTRAINT fk_vinc_control_expediente
        FOREIGN KEY (expediente_id) REFERENCES vinc_expedientes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_vinc_control_documento
        FOREIGN KEY (documento_id) REFERENCES vinc_catalogo_documentos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vinc_control_usuario
        FOREIGN KEY (validado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO vinc_plantel_config (clave_plantel, tipo_tramite, nombre, siglas, activa)
VALUES
    ('CBTIS242', 'GENERAL', 'Centro de Bachillerato Tecnologico industrial y de servicios No. 242', 'CBTIS 242', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    siglas = VALUES(siglas),
    activa = VALUES(activa);

INSERT INTO vinc_catalogo_documentos (codigo, nombre, tipo_tramite, papel_id_legacy, requiere_periodo, orden_visual, activo)
VALUES
    ('SS_SOLICITUD', 'Solicitud de servicio social', 'SERVICIO_SOCIAL', 7560, 0, 1, 1),
    ('SS_COMPROMISO', 'Carta compromiso', 'SERVICIO_SOCIAL', 7561, 0, 2, 1),
    ('SS_PRESENTACION', 'Carta de presentacion', 'SERVICIO_SOCIAL', 7562, 0, 3, 1),
    ('SS_ACEPTACION', 'Carta de aceptacion', 'SERVICIO_SOCIAL', 7563, 0, 4, 1),
    ('SS_INFORME_1', 'Primer informe', 'SERVICIO_SOCIAL', 7564, 1, 5, 1),
    ('SS_INFORME_2', 'Segundo informe', 'SERVICIO_SOCIAL', 7565, 1, 6, 1),
    ('SS_INFORME_3', 'Tercer informe', 'SERVICIO_SOCIAL', 7566, 1, 7, 1),
    ('SS_INFORME_FINAL', 'Informe final', 'SERVICIO_SOCIAL', 7567, 0, 8, 1),
    ('SS_LIBERACION', 'Carta de liberacion', 'SERVICIO_SOCIAL', 7568, 0, 9, 1),
    ('PP_SOLICITUD', 'Solicitud de practicas profesionales', 'PRACTICAS_PROFESIONALES', 7560, 0, 1, 1),
    ('PP_COMPROMISO', 'Carta compromiso', 'PRACTICAS_PROFESIONALES', 7561, 0, 2, 1),
    ('PP_PRESENTACION', 'Carta de presentacion', 'PRACTICAS_PROFESIONALES', 7562, 0, 3, 1),
    ('PP_ACEPTACION', 'Carta de aceptacion', 'PRACTICAS_PROFESIONALES', 7563, 0, 4, 1),
    ('PP_INFORME_1', 'Primer informe', 'PRACTICAS_PROFESIONALES', 7564, 1, 5, 1),
    ('PP_INFORME_2', 'Segundo informe', 'PRACTICAS_PROFESIONALES', 7565, 1, 6, 1),
    ('PP_INFORME_3', 'Tercer informe', 'PRACTICAS_PROFESIONALES', 7566, 1, 7, 1),
    ('PP_INFORME_FINAL', 'Informe final', 'PRACTICAS_PROFESIONALES', 7567, 0, 8, 1),
    ('PP_LIBERACION', 'Carta de liberacion', 'PRACTICAS_PROFESIONALES', 7568, 0, 9, 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    papel_id_legacy = VALUES(papel_id_legacy),
    requiere_periodo = VALUES(requiere_periodo),
    orden_visual = VALUES(orden_visual),
    activo = VALUES(activo);
