-- 001_schema.sql
-- Base de datos inicial para ERP escolar CBTIS.
-- Compatible con MySQL 8+ y MariaDB 10.5+.

CREATE DATABASE IF NOT EXISTS cbtis242_erp_dev
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE cbtis242_erp_dev;

SET NAMES utf8mb4;
SET time_zone = '-06:00';

CREATE TABLE IF NOT EXISTS domicilios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_postal VARCHAR(10) NULL,
    clave_estado VARCHAR(10) NULL,
    clave_municipio VARCHAR(10) NULL,
    clave_localidad VARCHAR(10) NULL,
    estado VARCHAR(120) NULL,
    municipio VARCHAR(120) NULL,
    localidad VARCHAR(120) NULL,
    colonia VARCHAR(120) NULL,
    calle VARCHAR(150) NULL,
    domicilio_libre VARCHAR(255) NULL,
    numero_exterior VARCHAR(20) NULL,
    numero_interior VARCHAR(20) NULL,
    referencias VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS personas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    curp VARCHAR(18) NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    apellido_paterno VARCHAR(120) NULL,
    apellido_materno VARCHAR(120) NULL,
    nombre_completo_capturado VARCHAR(255) NULL,
    correo VARCHAR(190) NULL UNIQUE,
    telefono VARCHAR(20) NULL,
    telefono_secundario VARCHAR(20) NULL,
    domicilio_id BIGINT UNSIGNED NULL,
    fecha_nacimiento DATE NULL,
    sexo ENUM('MASCULINO', 'FEMENINO', 'NO_BINARIO', 'NO_ESPECIFICA') NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_personas_domicilio
        FOREIGN KEY (domicilio_id) REFERENCES domicilios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_acceso DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_persona
        FOREIGN KEY (persona_id) REFERENCES personas(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(255) NULL,
    es_superrol TINYINT(1) NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permisos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(100) NOT NULL UNIQUE,
    modulo VARCHAR(60) NOT NULL,
    accion VARCHAR(60) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles_permisos (
    rol_id BIGINT UNSIGNED NOT NULL,
    permiso_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rol_id, permiso_id),
    CONSTRAINT fk_roles_permisos_rol
        FOREIGN KEY (rol_id) REFERENCES roles(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_roles_permisos_permiso
        FOREIGN KEY (permiso_id) REFERENCES permisos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios_roles (
    usuario_id BIGINT UNSIGNED NOT NULL,
    rol_id BIGINT UNSIGNED NOT NULL,
    asignado_por_usuario_id BIGINT UNSIGNED NULL,
    fecha_asignacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (usuario_id, rol_id),
    CONSTRAINT fk_usuarios_roles_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_usuarios_roles_rol
        FOREIGN KEY (rol_id) REFERENCES roles(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_usuarios_roles_asignado_por
        FOREIGN KEY (asignado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS carreras (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(150) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS especialidades (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    carrera_id BIGINT UNSIGNED NOT NULL,
    clave VARCHAR(20) NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_especialidades_carrera_clave (carrera_id, clave),
    CONSTRAINT fk_especialidades_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS periodos_escolares (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    estado ENUM('PLANEADO', 'ACTIVO', 'CERRADO') NOT NULL DEFAULT 'PLANEADO',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CHECK (fecha_fin >= fecha_inicio)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS escuelas_procedencia (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cct VARCHAR(20) NULL UNIQUE,
    nombre VARCHAR(190) NOT NULL,
    tipo ENUM('GENERAL', 'TECNICA', 'TELESECUNDARIA', 'PRIVADA', 'OTRA') NOT NULL DEFAULT 'GENERAL',
    estado VARCHAR(120) NULL,
    municipio VARCHAR(120) NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS materias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(150) NOT NULL,
    descripcion VARCHAR(255) NULL,
    horas_semana TINYINT UNSIGNED NOT NULL DEFAULT 1,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mapa_curricular_materias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    carrera_id BIGINT UNSIGNED NOT NULL,
    especialidad_id BIGINT UNSIGNED NULL,
    materia_id BIGINT UNSIGNED NOT NULL,
    semestre TINYINT UNSIGNED NOT NULL,
    obligatorio TINYINT(1) NOT NULL DEFAULT 1,
    vigente_desde DATE NOT NULL,
    vigente_hasta DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mapa_curricular (carrera_id, especialidad_id, materia_id, semestre, vigente_desde),
    CHECK (semestre BETWEEN 1 AND 6),
    CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde),
    CONSTRAINT fk_mapa_curricular_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_mapa_curricular_especialidad
        FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_mapa_curricular_materia
        FOREIGN KEY (materia_id) REFERENCES materias(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS grupos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    periodo_id BIGINT UNSIGNED NOT NULL,
    carrera_id BIGINT UNSIGNED NOT NULL,
    especialidad_id BIGINT UNSIGNED NULL,
    semestre TINYINT UNSIGNED NOT NULL,
    grupo VARCHAR(10) NOT NULL,
    turno ENUM('MATUTINO', 'VESPERTINO', 'MIXTO') NOT NULL,
    estatus ENUM('ACTIVO', 'CERRADO') NOT NULL DEFAULT 'ACTIVO',
    cupo_maximo SMALLINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_grupo_oferta (periodo_id, carrera_id, especialidad_id, semestre, grupo, turno),
    CHECK (semestre BETWEEN 1 AND 6),
    CONSTRAINT fk_grupos_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_grupos_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_grupos_especialidad
        FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS docentes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NOT NULL UNIQUE,
    numero_empleado VARCHAR(30) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_docentes_persona
        FOREIGN KEY (persona_id) REFERENCES personas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alumnos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NOT NULL UNIQUE,
    no_control VARCHAR(30) NOT NULL UNIQUE,
    fecha_ingreso DATE NOT NULL,
    estatus_actual ENUM('ACTIVO', 'BAJA_TEMPORAL', 'BAJA_DEFINITIVA', 'EGRESADO') NOT NULL DEFAULT 'ACTIVO',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_alumnos_persona
        FOREIGN KEY (persona_id) REFERENCES personas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aspirantes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    folio VARCHAR(30) NOT NULL UNIQUE,
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estatus ENUM('REGISTRADO', 'EN_REVISION', 'ACEPTADO', 'RECHAZADO', 'NO_CONTINUA', 'INSCRITO') NOT NULL DEFAULT 'REGISTRADO',
    escuela_procedencia_id BIGINT UNSIGNED NULL,
    escuela_procedencia_nombre VARCHAR(190) NULL,
    escuela_procedencia_cct VARCHAR(20) NULL,
    escuela_procedencia_municipio VARCHAR(120) NULL,
    escuela_procedencia_estado VARCHAR(120) NULL,
    tipo_secundaria VARCHAR(40) NULL,
    promedio_secundaria DECIMAL(4,2) NULL,
    anio_egreso SMALLINT UNSIGNED NULL,
    beca TINYINT(1) NOT NULL DEFAULT 0,
    observaciones VARCHAR(255) NULL,
    convertido_alumno_id BIGINT UNSIGNED NULL,
    fecha_conversion DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_aspirante_persona_periodo (persona_id, periodo_id),
    CHECK (promedio_secundaria IS NULL OR (promedio_secundaria BETWEEN 0.00 AND 10.00)),
    CONSTRAINT fk_aspirantes_persona
        FOREIGN KEY (persona_id) REFERENCES personas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_aspirantes_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_aspirantes_escuela
        FOREIGN KEY (escuela_procedencia_id) REFERENCES escuelas_procedencia(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_aspirantes_alumno
        FOREIGN KEY (convertido_alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aspirantes_opciones_carrera (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aspirante_id BIGINT UNSIGNED NOT NULL,
    orden_opcion TINYINT UNSIGNED NOT NULL,
    carrera_id BIGINT UNSIGNED NULL,
    carrera_nombre_capturada VARCHAR(190) NOT NULL,
    especialidad_id BIGINT UNSIGNED NULL,
    asignada TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_aspirante_orden (aspirante_id, orden_opcion),
    CONSTRAINT fk_aspirantes_opciones_aspirante
        FOREIGN KEY (aspirante_id) REFERENCES aspirantes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_aspirantes_opciones_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_aspirantes_opciones_especialidad
        FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aspirantes_estatus_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aspirante_id BIGINT UNSIGNED NOT NULL,
    estatus ENUM('REGISTRADO', 'EN_REVISION', 'ACEPTADO', 'RECHAZADO', 'NO_CONTINUA', 'INSCRITO') NOT NULL,
    fecha_evento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    motivo VARCHAR(255) NULL,
    registrado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aspirantes_historial_aspirante
        FOREIGN KEY (aspirante_id) REFERENCES aspirantes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_aspirantes_historial_usuario
        FOREIGN KEY (registrado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tutores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NOT NULL UNIQUE,
    tipo_tutor ENUM('PADRE', 'MADRE', 'TUTOR_LEGAL', 'FAMILIAR', 'OTRO') NOT NULL DEFAULT 'PADRE',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    observaciones VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tutores_persona
        FOREIGN KEY (persona_id) REFERENCES personas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aspirantes_tutores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aspirante_id BIGINT UNSIGNED NOT NULL,
    tutor_id BIGINT UNSIGNED NOT NULL,
    parentesco ENUM('PADRE', 'MADRE', 'ABUELO', 'ABUELA', 'HERMANO', 'HERMANA', 'TUTOR_LEGAL', 'OTRO') NOT NULL DEFAULT 'TUTOR_LEGAL',
    es_contacto_principal TINYINT(1) NOT NULL DEFAULT 1,
    vive_con_aspirante TINYINT(1) NOT NULL DEFAULT 0,
    comentario VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_aspirantes_tutores (aspirante_id, tutor_id),
    CONSTRAINT fk_aspirantes_tutores_aspirante
        FOREIGN KEY (aspirante_id) REFERENCES aspirantes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_aspirantes_tutores_tutor
        FOREIGN KEY (tutor_id) REFERENCES tutores(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alumnos_tutores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumno_id BIGINT UNSIGNED NOT NULL,
    tutor_id BIGINT UNSIGNED NOT NULL,
    parentesco ENUM('PADRE', 'MADRE', 'ABUELO', 'ABUELA', 'HERMANO', 'HERMANA', 'TUTOR_LEGAL', 'OTRO') NOT NULL DEFAULT 'TUTOR_LEGAL',
    es_contacto_principal TINYINT(1) NOT NULL DEFAULT 0,
    autorizado_recoger TINYINT(1) NOT NULL DEFAULT 0,
    vive_con_alumno TINYINT(1) NOT NULL DEFAULT 0,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    comentario VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_alumnos_tutores_periodo (alumno_id, tutor_id, fecha_inicio),
    CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio),
    CONSTRAINT fk_alumnos_tutores_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_alumnos_tutores_tutor
        FOREIGN KEY (tutor_id) REFERENCES tutores(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alumnos_carrera_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumno_id BIGINT UNSIGNED NOT NULL,
    carrera_id BIGINT UNSIGNED NOT NULL,
    especialidad_id BIGINT UNSIGNED NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    motivo_cambio VARCHAR(255) NULL,
    registrado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio),
    CONSTRAINT fk_alumnos_carrera_historial_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_alumnos_carrera_historial_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_alumnos_carrera_historial_especialidad
        FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_alumnos_carrera_historial_usuario
        FOREIGN KEY (registrado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alumnos_estatus_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumno_id BIGINT UNSIGNED NOT NULL,
    estatus ENUM('ACTIVO', 'BAJA_TEMPORAL', 'BAJA_DEFINITIVA', 'EGRESADO') NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    motivo VARCHAR(255) NULL,
    registrado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio),
    CONSTRAINT fk_alumnos_estatus_historial_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_alumnos_estatus_historial_usuario
        FOREIGN KEY (registrado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inscripciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alumno_id BIGINT UNSIGNED NOT NULL,
    grupo_id BIGINT UNSIGNED NOT NULL,
    fecha_inscripcion DATE NOT NULL,
    estatus ENUM('INSCRITO', 'BAJA', 'REINSCRITO', 'CONCLUIDO') NOT NULL DEFAULT 'INSCRITO',
    comentario VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inscripcion_alumno_grupo (alumno_id, grupo_id),
    CONSTRAINT fk_inscripciones_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_inscripciones_grupo
        FOREIGN KEY (grupo_id) REFERENCES grupos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cargas_docentes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    docente_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    grupo_id BIGINT UNSIGNED NOT NULL,
    materia_id BIGINT UNSIGNED NOT NULL,
    horas_asignadas TINYINT UNSIGNED NULL,
    estatus ENUM('ACTIVA', 'CANCELADA') NOT NULL DEFAULT 'ACTIVA',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_carga_docente (docente_id, grupo_id, materia_id),
    CONSTRAINT fk_cargas_docentes_docente
        FOREIGN KEY (docente_id) REFERENCES docentes(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cargas_docentes_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cargas_docentes_grupo
        FOREIGN KEY (grupo_id) REFERENCES grupos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cargas_docentes_materia
        FOREIGN KEY (materia_id) REFERENCES materias(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS evaluaciones_parciales (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    periodo_id BIGINT UNSIGNED NOT NULL,
    parcial TINYINT UNSIGNED NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    estado ENUM('PLANEADO', 'ABIERTO', 'CERRADO') NOT NULL DEFAULT 'PLANEADO',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_evaluacion_periodo_parcial (periodo_id, parcial),
    CHECK (parcial BETWEEN 1 AND 6),
    CHECK (fecha_fin >= fecha_inicio),
    CONSTRAINT fk_evaluaciones_parciales_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS calificaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    carga_docente_id BIGINT UNSIGNED NOT NULL,
    alumno_id BIGINT UNSIGNED NOT NULL,
    parcial TINYINT UNSIGNED NOT NULL,
    calificacion DECIMAL(4,2) NOT NULL,
    fecha_captura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    capturado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_calificacion (carga_docente_id, alumno_id, parcial),
    CHECK (parcial BETWEEN 1 AND 6),
    CHECK (calificacion BETWEEN 0.00 AND 10.00),
    CONSTRAINT fk_calificaciones_carga_docente
        FOREIGN KEY (carga_docente_id) REFERENCES cargas_docentes(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_calificaciones_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_calificaciones_usuario
        FOREIGN KEY (capturado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tipos_incidencia (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    gravedad ENUM('BAJA', 'MEDIA', 'ALTA') NOT NULL DEFAULT 'MEDIA',
    requiere_seguimiento TINYINT(1) NOT NULL DEFAULT 0,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS incidencias_aula (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_incidencia_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    carga_docente_id BIGINT UNSIGNED NULL,
    alumno_id BIGINT UNSIGNED NULL,
    docente_reporta_id BIGINT UNSIGNED NULL,
    fecha_hora DATETIME NOT NULL,
    descripcion TEXT NOT NULL,
    acciones_tomadas TEXT NULL,
    estatus ENUM('ABIERTA', 'EN_SEGUIMIENTO', 'CERRADA') NOT NULL DEFAULT 'ABIERTA',
    registrado_por_usuario_id BIGINT UNSIGNED NULL,
    atendido_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_incidencias_tipo
        FOREIGN KEY (tipo_incidencia_id) REFERENCES tipos_incidencia(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_incidencias_periodo
        FOREIGN KEY (periodo_id) REFERENCES periodos_escolares(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_incidencias_carga_docente
        FOREIGN KEY (carga_docente_id) REFERENCES cargas_docentes(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_incidencias_alumno
        FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_incidencias_docente_reporta
        FOREIGN KEY (docente_reporta_id) REFERENCES docentes(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_incidencias_registrado_por
        FOREIGN KEY (registrado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_incidencias_atendido_por
        FOREIGN KEY (atendido_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS auditoria_eventos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NULL,
    modulo VARCHAR(60) NOT NULL,
    accion VARCHAR(60) NOT NULL,
    entidad VARCHAR(60) NULL,
    entidad_id BIGINT UNSIGNED NULL,
    detalle_json JSON NULL,
    ip_origen VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_auditoria_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_alumnos_estatus_actual ON alumnos(estatus_actual);
CREATE INDEX idx_personas_domicilio ON personas(domicilio_id);
CREATE INDEX idx_domicilios_estado_municipio ON domicilios(estado, municipio);
CREATE INDEX idx_aspirantes_persona ON aspirantes(persona_id);
CREATE INDEX idx_aspirantes_periodo ON aspirantes(periodo_id);
CREATE INDEX idx_aspirantes_estatus ON aspirantes(estatus);
CREATE INDEX idx_aspirantes_escuela ON aspirantes(escuela_procedencia_id);
CREATE INDEX idx_aspirantes_opcion_carrera ON aspirantes_opciones_carrera(carrera_id);
CREATE INDEX idx_aspirantes_historial_aspirante_fecha ON aspirantes_estatus_historial(aspirante_id, fecha_evento);
CREATE INDEX idx_aspirantes_tutores_aspirante ON aspirantes_tutores(aspirante_id);
CREATE INDEX idx_aspirantes_tutores_tutor ON aspirantes_tutores(tutor_id);
CREATE INDEX idx_tutores_activo ON tutores(activo);
CREATE INDEX idx_alumnos_tutores_alumno ON alumnos_tutores(alumno_id);
CREATE INDEX idx_alumnos_tutores_tutor ON alumnos_tutores(tutor_id);
CREATE INDEX idx_alumnos_carrera_historial_alumno_fecha ON alumnos_carrera_historial(alumno_id, fecha_inicio);
CREATE INDEX idx_alumnos_estatus_historial_alumno_fecha ON alumnos_estatus_historial(alumno_id, fecha_inicio);
CREATE INDEX idx_inscripciones_alumno ON inscripciones(alumno_id);
CREATE INDEX idx_inscripciones_grupo ON inscripciones(grupo_id);
CREATE INDEX idx_cargas_docentes_periodo ON cargas_docentes(periodo_id);
CREATE INDEX idx_calificaciones_alumno ON calificaciones(alumno_id);
CREATE INDEX idx_calificaciones_parcial ON calificaciones(parcial);
CREATE INDEX idx_incidencias_fecha_hora ON incidencias_aula(fecha_hora);
CREATE INDEX idx_auditoria_modulo_accion ON auditoria_eventos(modulo, accion);
