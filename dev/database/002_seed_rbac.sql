-- 002_seed_rbac.sql
-- Roles y permisos iniciales.

USE cbtis242_erp_dev;

INSERT INTO roles (codigo, nombre, descripcion, es_superrol, activo)
VALUES
    ('ADMIN', 'Administrador del sistema', 'Acceso total a todos los modulos', 1, 1),
    ('DOCENTE', 'Docente', 'Gestion de grupos asignados, incidencias y calificaciones', 0, 1),
    ('CONTROL_ESCOLAR', 'Control escolar', 'Administra alumnos, inscripciones y periodos', 0, 1),
    ('ORIENTACION_EDUCATIVA', 'Orientacion educativa', 'Seguimiento de alumnos e incidencias', 0, 1),
    ('VINCULACION', 'Vinculacion', 'Gestiona dependencias, expedientes y control documental de SS/PP', 0, 1),
    ('ALUMNO', 'Alumno', 'Consulta su historial y calificaciones', 0, 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    descripcion = VALUES(descripcion),
    es_superrol = VALUES(es_superrol),
    activo = VALUES(activo);

INSERT INTO permisos (codigo, modulo, accion, descripcion, activo)
VALUES
    ('sistema.dashboard_ver', 'sistema', 'dashboard_ver', 'Ver panel principal', 1),
    ('sistema.auditoria_ver', 'sistema', 'auditoria_ver', 'Ver bitacora de auditoria', 1),

    ('alumnos.ver', 'alumnos', 'ver', 'Consultar alumnos', 1),
    ('alumnos.crear', 'alumnos', 'crear', 'Registrar alumnos', 1),
    ('alumnos.editar', 'alumnos', 'editar', 'Editar alumnos', 1),
    ('alumnos.estatus_gestionar', 'alumnos', 'estatus_gestionar', 'Cambiar estatus de alumno', 1),
    ('alumnos.carrera_gestionar', 'alumnos', 'carrera_gestionar', 'Cambiar carrera/especialidad', 1),
    ('alumnos.historial_ver', 'alumnos', 'historial_ver', 'Ver historial academico de alumno', 1),
    ('aspirantes.ver', 'aspirantes', 'ver', 'Consultar aspirantes', 1),
    ('aspirantes.crear', 'aspirantes', 'crear', 'Registrar aspirantes', 1),
    ('aspirantes.editar', 'aspirantes', 'editar', 'Editar datos de aspirantes', 1),
    ('aspirantes.evaluar', 'aspirantes', 'evaluar', 'Evaluar expediente de aspirantes', 1),
    ('aspirantes.convertir_alumno', 'aspirantes', 'convertir_alumno', 'Convertir aspirante a alumno', 1),
    ('tutores.ver', 'tutores', 'ver', 'Consultar tutores/padres de familia', 1),
    ('tutores.crear', 'tutores', 'crear', 'Registrar tutores/padres de familia', 1),
    ('tutores.editar', 'tutores', 'editar', 'Editar tutores/padres de familia', 1),
    ('tutores.asignar_alumno', 'tutores', 'asignar_alumno', 'Vincular tutores con alumnos', 1),
    ('domicilios.ver', 'domicilios', 'ver', 'Consultar domicilios de alumno y tutor', 1),
    ('domicilios.editar', 'domicilios', 'editar', 'Editar domicilios de alumno y tutor', 1),

    ('docentes.ver', 'docentes', 'ver', 'Consultar docentes', 1),
    ('docentes.crear', 'docentes', 'crear', 'Registrar docentes', 1),
    ('docentes.editar', 'docentes', 'editar', 'Editar docentes', 1),
    ('docentes.asignaciones_gestionar', 'docentes', 'asignaciones_gestionar', 'Asignar materias y grupos', 1),

    ('carreras.ver', 'carreras', 'ver', 'Consultar carreras', 1),
    ('carreras.editar', 'carreras', 'editar', 'Administrar carreras', 1),
    ('especialidades.ver', 'especialidades', 'ver', 'Consultar especialidades', 1),
    ('especialidades.editar', 'especialidades', 'editar', 'Administrar especialidades', 1),
    ('materias.ver', 'materias', 'ver', 'Consultar materias', 1),
    ('materias.editar', 'materias', 'editar', 'Administrar materias', 1),
    ('plan_estudios.gestionar', 'plan_estudios', 'gestionar', 'Administrar plan de estudios', 1),
    ('grupos.ver', 'grupos', 'ver', 'Consultar grupos', 1),
    ('grupos.gestionar', 'grupos', 'gestionar', 'Administrar grupos', 1),
    ('periodos.ver', 'periodos', 'ver', 'Consultar periodos', 1),
    ('periodos.gestionar', 'periodos', 'gestionar', 'Administrar periodos', 1),
    ('inscripciones.gestionar', 'inscripciones', 'gestionar', 'Administrar inscripciones', 1),

    ('calificaciones.capturar', 'calificaciones', 'capturar', 'Capturar calificaciones', 1),
    ('calificaciones.ver', 'calificaciones', 'ver', 'Consultar calificaciones', 1),
    ('calificaciones.analitica_ver', 'calificaciones', 'analitica_ver', 'Consultar analitica de calificaciones', 1),
    ('calificaciones.cerrar_parcial', 'calificaciones', 'cerrar_parcial', 'Cerrar parciales de evaluacion', 1),

    ('incidencias.registrar', 'incidencias', 'registrar', 'Registrar incidencias', 1),
    ('incidencias.ver', 'incidencias', 'ver', 'Consultar incidencias', 1),
    ('incidencias.gestionar', 'incidencias', 'gestionar', 'Gestionar seguimiento de incidencias', 1),

    ('vinculacion.dashboard_ver', 'vinculacion', 'dashboard_ver', 'Ver panel de vinculacion', 1),
    ('vinculacion.dependencias_gestionar', 'vinculacion', 'dependencias_gestionar', 'Gestionar catalogo de dependencias', 1),
    ('vinculacion.encargados_gestionar', 'vinculacion', 'encargados_gestionar', 'Gestionar encargados por dependencia', 1),
    ('vinculacion.expedientes_ver', 'vinculacion', 'expedientes_ver', 'Consultar expedientes de vinculacion', 1),
    ('vinculacion.expedientes_gestionar', 'vinculacion', 'expedientes_gestionar', 'Registrar y actualizar expedientes de vinculacion', 1),
    ('vinculacion.documentos_reglas_gestionar', 'vinculacion', 'documentos_reglas_gestionar', 'Gestionar fechas, periodos y membretes por documento', 1),
    ('vinculacion.control_documental_gestionar', 'vinculacion', 'control_documental_gestionar', 'Gestionar entregas y estatus documentales', 1),

    ('usuarios.ver', 'usuarios', 'ver', 'Consultar usuarios del sistema', 1),
    ('usuarios.gestionar', 'usuarios', 'gestionar', 'Administrar usuarios del sistema', 1),
    ('roles.ver', 'roles', 'ver', 'Consultar roles', 1),
    ('roles.gestionar', 'roles', 'gestionar', 'Administrar roles', 1),
    ('permisos.ver', 'permisos', 'ver', 'Consultar permisos', 1),

    ('alumno.portal_ver', 'alumno', 'portal_ver', 'Acceso al portal de alumno', 1),
    ('alumno.mi_historial_ver', 'alumno', 'mi_historial_ver', 'Ver historial academico propio', 1),
    ('alumno.mis_calificaciones_ver', 'alumno', 'mis_calificaciones_ver', 'Ver calificaciones propias', 1),
    ('alumno.mis_inasistencias_ver', 'alumno', 'mis_inasistencias_ver', 'Ver inasistencias propias', 1),
    ('alumno.mis_incidencias_ver', 'alumno', 'mis_incidencias_ver', 'Ver incidencias propias', 1),
    ('alumno.mi_vinculacion_ver', 'alumno', 'mi_vinculacion_ver', 'Ver panel de vinculacion propio', 1),
    ('alumno.mi_servicio_social_ver', 'alumno', 'mi_servicio_social_ver', 'Ver seguimiento de servicio social propio', 1),
    ('alumno.mi_practicas_ver', 'alumno', 'mi_practicas_ver', 'Ver seguimiento de practicas profesionales propio', 1)
ON DUPLICATE KEY UPDATE
    modulo = VALUES(modulo),
    accion = VALUES(accion),
    descripcion = VALUES(descripcion),
    activo = VALUES(activo);

-- ADMIN recibe todos los permisos.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permisos p
WHERE r.codigo = 'ADMIN';

-- DOCENTE.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.codigo IN (
    'sistema.dashboard_ver',
    'grupos.ver',
    'materias.ver',
    'tutores.ver',
    'calificaciones.capturar',
    'calificaciones.ver',
    'incidencias.registrar',
    'incidencias.ver'
)
WHERE r.codigo = 'DOCENTE';

-- CONTROL ESCOLAR.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.codigo IN (
    'sistema.dashboard_ver',
    'alumnos.ver',
    'alumnos.crear',
    'alumnos.editar',
    'alumnos.estatus_gestionar',
    'alumnos.carrera_gestionar',
    'alumnos.historial_ver',
    'aspirantes.ver',
    'aspirantes.crear',
    'aspirantes.editar',
    'aspirantes.evaluar',
    'aspirantes.convertir_alumno',
    'tutores.ver',
    'tutores.crear',
    'tutores.editar',
    'tutores.asignar_alumno',
    'domicilios.ver',
    'domicilios.editar',
    'docentes.ver',
    'docentes.crear',
    'docentes.editar',
    'docentes.asignaciones_gestionar',
    'carreras.ver',
    'carreras.editar',
    'especialidades.ver',
    'especialidades.editar',
    'materias.ver',
    'materias.editar',
    'plan_estudios.gestionar',
    'grupos.ver',
    'grupos.gestionar',
    'periodos.ver',
    'periodos.gestionar',
    'inscripciones.gestionar',
    'calificaciones.ver',
    'calificaciones.analitica_ver',
    'calificaciones.cerrar_parcial',
    'incidencias.ver',
    'vinculacion.dashboard_ver',
    'vinculacion.dependencias_gestionar',
    'vinculacion.encargados_gestionar',
    'vinculacion.expedientes_ver',
    'vinculacion.expedientes_gestionar',
    'vinculacion.documentos_reglas_gestionar',
    'vinculacion.control_documental_gestionar'
)
WHERE r.codigo = 'CONTROL_ESCOLAR';

-- ORIENTACION EDUCATIVA.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.codigo IN (
    'sistema.dashboard_ver',
    'alumnos.ver',
    'aspirantes.ver',
    'aspirantes.editar',
    'aspirantes.evaluar',
    'alumnos.estatus_gestionar',
    'alumnos.historial_ver',
    'tutores.ver',
    'tutores.editar',
    'tutores.asignar_alumno',
    'domicilios.ver',
    'domicilios.editar',
    'incidencias.registrar',
    'incidencias.ver',
    'incidencias.gestionar',
    'calificaciones.ver',
    'calificaciones.analitica_ver',
    'vinculacion.expedientes_ver'
)
WHERE r.codigo = 'ORIENTACION_EDUCATIVA';

-- VINCULACION.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.codigo IN (
    'sistema.dashboard_ver',
    'vinculacion.dashboard_ver',
    'vinculacion.dependencias_gestionar',
    'vinculacion.encargados_gestionar',
    'vinculacion.expedientes_ver',
    'vinculacion.expedientes_gestionar',
    'vinculacion.documentos_reglas_gestionar',
    'vinculacion.control_documental_gestionar'
)
WHERE r.codigo = 'VINCULACION';

-- ALUMNO.
INSERT IGNORE INTO roles_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.codigo IN (
    'sistema.dashboard_ver',
    'alumno.portal_ver',
    'alumno.mi_historial_ver',
    'alumno.mis_calificaciones_ver',
    'alumno.mis_inasistencias_ver',
    'alumno.mis_incidencias_ver',
    'alumno.mi_vinculacion_ver',
    'alumno.mi_servicio_social_ver',
    'alumno.mi_practicas_ver'
)
WHERE r.codigo = 'ALUMNO';

INSERT INTO tipos_incidencia (codigo, nombre, gravedad, requiere_seguimiento, activa)
VALUES
    ('DISCIPLINA', 'Falta disciplinaria', 'ALTA', 1, 1),
    ('TAREA', 'Incumplimiento de tarea', 'MEDIA', 0, 1),
    ('ASISTENCIA', 'Falta de asistencia', 'MEDIA', 1, 1),
    ('RETARDO', 'Retardo en clase', 'BAJA', 0, 1),
    ('PERMISO', 'Permiso de ausencia', 'BAJA', 0, 1),
    ('CONDUCTA', 'Conducta en aula', 'MEDIA', 1, 1),
    ('OTRO', 'Otro', 'BAJA', 0, 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    gravedad = VALUES(gravedad),
    requiere_seguimiento = VALUES(requiere_seguimiento),
    activa = VALUES(activa);
