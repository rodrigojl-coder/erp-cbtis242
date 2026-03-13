# ERP CBTIS 242 - Inicio limpio en /dev

Este folder ya tiene una base inicial para arrancar el ERP escolar con trazabilidad academica y control de acceso por roles.

## Estado actual

Se agregaron scripts SQL en `dev/database/`:

1. `001_schema.sql`: modelo base de datos (aspirantes, alumnos, docentes, tutores, domicilios, carreras, materias, grupos, inscripciones, incidencias, calificaciones, auditoria).
2. `002_seed_rbac.sql`: roles y permisos iniciales.
3. `003_seed_admin.sql`: crea usuario `admin` inicial.
4. `004_guardrails_admin.sql`: triggers para asegurar que siempre exista al menos un ADMIN activo.
5. `005_sisemss_staging.sql`: staging de importacion para SISEMSS.
6. `006_membretadas.sql`: catalogo institucional de membretadas.
7. `007_vinculacion_phase1.sql`: dominio base de Vinculacion para SS/PP (dependencias, expedientes, reglas y control documental).
8. `008_vinculacion_migrar_dependencias_legacy.sql`: migracion opcional desde tablas legacy `dependencias` y `encargadosxdependencia`.
9. `009_vinculacion_plantel_periodos.sql`: habilita periodos SS/PP por tramite y datos institucionales de escuela en Administracion.
10. `010_vinculacion_firmantes.sql`: habilita seleccion de firmante por dependencia en Vinculacion.
11. `011_migrar_alumnos_domicilios_legacy.sql`: migracion opcional para enriquecer alumnos existentes con datos de `alumnos_nuevo` + `domicilios` del legacy.

## Roles iniciales

- `ADMIN`: acceso total a todos los modulos.
- `DOCENTE`: grupos, incidencias y captura de calificaciones.
- `CONTROL_ESCOLAR`: alumnos, docentes, periodos, grupos, inscripciones y operacion academica.
- `ORIENTACION_EDUCATIVA`: seguimiento de alumnos e incidencias.
- `VINCULACION`: gestion de dependencias, expedientes SS/PP y control documental.
- `ALUMNO`: consulta de su propio portal e historial.

## Decisiones de diseno en `dev`

- Solo existe una tabla canonica de estudiantes: `alumnos`.
- En `dev` no se usa ni se crea `alumnos_nuevo`.
- La identidad transversal de persona es `CURP` en `personas`.
- `no_control` existe solo para quien ya se convirtio formalmente en alumno CBTIS.
- Se usa `personas` como base comun para alumno, docente, tutor y usuarios (evita duplicar nombre, CURP, correo, telefono y domicilio).
- Los domicilios viven en `domicilios` y se vinculan a `personas`.
- La relacion tutor-alumno se maneja en `alumnos_tutores`, lo que permite que un tutor tenga 2 o mas hijos en el CBTIS.
- El flujo de admision vive en `aspirantes` y tablas relacionadas.

## Mapeo de campos legacy al modelo nuevo

- `NO_CONTROL` -> `alumnos.no_control`
- `NOMBRE/APATERNO/AMATERNO/CURP/CORREO_ELECTRONICO/CELULAR` -> `personas`
- `CODIGO_POSTAL_VIVE/ESTADO_VIVE/MUNICIPIO_VIVE/LOCALIDAD_VIVE/COLONIA/CALLE_VIVE/NUM_CASA` -> `domicilios` (vinculado a la `persona` del alumno)
- `NOMBRE_TUTOR/APATERNO_TUTOR/AMATERNO_TUTOR/CELULAR_TUTOR` -> `personas` + `tutores`
- `CODIGO_POSTAL_TUTOR/ESTADO_TUTOR/MUNICIPIO_TUTOR/LOCALIDAD_TUTOR/COLONIA_TUTOR/CALLE_TUTOR` -> `domicilios` (vinculado a la `persona` del tutor)
- Relacion padre-hijo -> `alumnos_tutores`
- Para una migracion parcial segura, primero puede ejecutarse `011_migrar_alumnos_domicilios_legacy.sql`, que solo actualiza `personas` y `domicilios` del alumno usando match por `no_control`.
- `escuela_nombre/cct/tipo_secundaria/promedio_general` del registro de ingreso -> `aspirantes` + `escuelas_procedencia`

### Mapeo directo del form de aspirantes

- `nombre` -> `personas.nombre_completo_capturado` (y opcionalmente parseado a `nombre`, `apellido_paterno`, `apellido_materno`)
- `curp` -> `personas.curp`
- `fecha_nacimiento` -> `personas.fecha_nacimiento`
- `sexo` -> `personas.sexo` (mapeado por backend)
- `telefono` -> `personas.telefono`
- `correo` -> `personas.correo`
- `domicilio` -> `domicilios.domicilio_libre`
- `estado` -> `domicilios.estado`
- `municipio` -> `domicilios.municipio`
- `opcion1/opcion2/opcion3` -> `aspirantes_opciones_carrera` (`carrera_id` o `carrera_nombre_capturada`)
- `tutor_nombre` -> `personas.nombre_completo_capturado` de la persona tutor
- `tutor_telefono` -> `personas.telefono` del tutor
- `tutor_tel2` -> `personas.telefono_secundario` del tutor
- `tutor_correo` -> `personas.correo` del tutor
- `tutor_domicilio/tutor_municipio/tutor_estado` -> `domicilios` del tutor
- `escuela_nombre/cct/escuela_municipio/escuela_estado` -> `aspirantes` + `escuelas_procedencia`
- `tipo_secundaria` -> `aspirantes.tipo_secundaria`
- `beca` -> `aspirantes.beca`
- `promedio_general` -> `aspirantes.promedio_secundaria`

Normalizacion sugerida al guardar:
- `sexo`: `Masculino` -> `MASCULINO`, `Femenino` -> `FEMENINO`
- `tipo_secundaria`: guardar valor libre normalizado (por ejemplo `General`, `Tecnica`, `Telesecundaria`, `Otro`)
- `beca`: `Si` -> `1`, `No` -> `0`
- `orden_opcion`: validar en backend que solo sea `1`, `2` o `3`

## Flujo aspirante a alumno

1. Se registra `persona` con `CURP`.
2. Se crea `aspirante` ligado a `persona`, con escuela de procedencia y promedio.
3. Se evaluan opciones en `aspirantes_opciones_carrera` y estatus en `aspirantes_estatus_historial`.
4. Si es aceptado y se inscribe, se crea `alumno` para la misma `persona` y se asigna `no_control`.
5. El registro de `aspirante` conserva trazabilidad (`convertido_alumno_id`).

## Ejecucion recomendada

1. Crear esquema:
```sql
SOURCE dev/database/001_schema.sql;
```
2. Cargar roles/permisos:
```sql
SOURCE dev/database/002_seed_rbac.sql;
```
3. Crear admin inicial:
```sql
SOURCE dev/database/003_seed_admin.sql;
```
4. Activar guardrails de admin:
```sql
SOURCE dev/database/004_guardrails_admin.sql;
```
5. Habilitar staging SISEMSS (import Excel + equivalencias):
```sql
SOURCE dev/database/005_sisemss_staging.sql;
```
6. Habilitar catalogo de membretadas:
```sql
SOURCE dev/database/006_membretadas.sql;
```
7. Habilitar dominio base de Vinculacion (Fase 1):
```sql
SOURCE dev/database/007_vinculacion_phase1.sql;
```
8. (Opcional) Migrar dependencias y encargados legacy al nuevo dominio:
```sql
SOURCE dev/database/008_vinculacion_migrar_dependencias_legacy.sql;
```
9. Habilitar configuracion de periodos SS/PP y datos de escuela en Vinculacion:
```sql
SOURCE dev/database/009_vinculacion_plantel_periodos.sql;
```

Si usas consola MySQL en Windows, puedes abrir `mysql` en la raiz del proyecto y ejecutar:

```bash
mysql -u root -p
```

Luego dentro del cliente usar los `SOURCE` anteriores.

## Credenciales admin inicial

- Usuario: `admin`
- Password temporal: `Admin.2026*`
- Politica: cambiar password en el primer inicio de sesion.

Para generar un hash bcrypt nuevo:

```bash
php -r "echo password_hash('TuPasswordNuevaFuerte', PASSWORD_BCRYPT), PHP_EOL;"
```

Y reemplazar el hash en `dev/database/003_seed_admin.sql`.

## Como continuar (orden sugerido)

1. `Auth + RBAC`:
- Login, cierre de sesion, middleware por rol/permisos.
- Regla de acceso: si `es_superrol = 1`, acceso inmediato.

2. `Catalogos academicos`:
- Carreras, especialidades, materias, periodos.
- Mapa curricular por semestre.

3. `Alumnos`:
- Alta alumno.
- Cambio de carrera/especialidad con historial.
- Baja temporal/definitiva y reingreso con historial de estatus.
- Gestion de tutores y vinculacion de multiples alumnos por tutor.
- Domicilio de alumno/tutor por medio de `personas` + `domicilios`.

4. `Operacion escolar`:
- Grupos por periodo.
- Inscripciones y reinscripciones.
- Carga docente por grupo/materia.

Ejemplo de representacion de grupo:
- `2A` se guarda como `semestre = 2` y `grupo = 'A'`.
- `2B` se guarda como `semestre = 2` y `grupo = 'B'`.
- `2C` se guarda como `semestre = 2` y `grupo = 'C'`.

5. `Calificaciones e incidencias`:
- Captura por parcial.
- Cierre de parcial.
- Registro y seguimiento de incidencias.

6. `Analitica`:
- Reprobacion por materia, docente, grupo, carrera.
- Tendencias por periodo.

## Convencion minima para backend PHP

Estructura recomendada:

- `dev/app/Core/` (DB, Auth, RBAC, Helpers)
- `dev/app/Modules/Alumnos/`
- `dev/app/Modules/Docentes/`
- `dev/app/Modules/Academico/`
- `dev/app/Modules/Incidencias/`
- `dev/app/Modules/Calificaciones/`
- `dev/public/` (entrypoints)

Si quieres, en el siguiente paso te puedo dejar esta estructura creada con un mini router y middleware RBAC funcional desde el dia 1.

## Plantilla institucional UI

Se dejo una plantilla Bootstrap institucional reutilizable:

- Layout base: `dev/app/Views/layouts/institucional.php`
- Parciales: `dev/app/Views/partials/sidebar.php`, `dev/app/Views/partials/topbar.php`
- Tema global: `dev/assets/css/institucional.css`
- JS base UI: `dev/assets/js/app.js`
- Logo institucional: colocar archivo en `dev/assets/img/logo.png` (la plantilla lo detecta automaticamente)
- Paginas demo unificadas:
	- `dev/index.php`
	- `dev/modulos/administracion/index.php`
	- `dev/modulos/administracion/sisemss.php`
	- `dev/modulos/escolares/index.php`
	- `dev/modulos/docentes/index.php`
	- `dev/modulos/orientacion/index.php`
	- `dev/modulos/aspirantes/index.php`
	- `dev/modulos/alumnos/index.php`
	- `dev/modulos/incidencias/index.php`

## Integracion SISEMSS en dev

- La tabla canonica del ERP sigue siendo `calificaciones` (normalizada por `carga_docente_id` y `alumno_id`).
- El Excel de SISEMSS debe cargarse en `sisemss_calificaciones` (staging).
- Los empates de grupo se guardan en `sisemss_grupos_equivalencia`.
- Si hay nombres de materia sucios/diferentes, se pueden corregir en `sisemss_materias_equivalencia`.
- Vista de analisis local real: `vw_sisemss_calificaciones_resueltas`.
- Importador disponible en `dev/modulos/administracion/sisemss.php`.
	- Soporta archivos: `.csv`, `.txt`, `.xlsx`, `.xls`.
	- Permite forzar `periodo` y limpiar staging antes de importar.
	- Tambien permite importar directamente archivos ya colocados en `dev/uploads`.

Regla: cualquier nuevo modulo debe renderizarse con `render_app_layout()` para conservar botoneria, tablas y navegacion consistentes.

## Sesion y roles (web)

- Core de autenticacion: `dev/app/Core/Auth.php`
- Login: `dev/login.php`
- Logout: `dev/logout.php`
- Login alumno habilitado:
	- Usuario = `CURP`
	- Password = `No. de control`
	- Si el alumno no existe en `usuarios`, puede iniciar con `personas + alumnos`.
- Cada modulo debe usar:
	- `auth_require_login('/dev')`
	- `auth_require_module_access('clave_modulo', '/dev')`
- El menu lateral se construye automatico segun el rol con `auth_menu_for_user()`.

## Portal del alumno (real)

- Modulos nuevos:
	- `dev/modulos/alumno/portal.php`
	- `dev/modulos/alumno/calificaciones.php`
	- `dev/modulos/alumno/inasistencias.php`
	- `dev/modulos/alumno/incidencias.php`
- Core de consultas alumno: `dev/app/Core/AlumnoPortal.php`
- El dashboard general (`dev/index.php`) redirige automaticamente al alumno a su panel.
- En esta fase, las inasistencias se consultan desde `incidencias_aula` filtrando `tipos_incidencia.codigo = 'ASISTENCIA'`.

## Panel del docente (operativo)

- Modulo principal: `dev/modulos/docentes/index.php`.
- Al iniciar sesion con rol `DOCENTE`, el home redirige directo al panel docente.
- El pase de lista trabaja por **excepcion**:
- Por defecto todos los alumnos se consideran `PRESENTE`.
- Solo se registran incidencias de `FALTA`, `RETARDO` o `PERMISO`.
- Se manejan hasta `4` sesiones por grupo en el mismo dia (bloques 1/4 a 4/4).
- El panel tambien permite:
- Registrar incidencias de aula manuales.
- Ver panorama del grupo (mas reportes, mas faltas, bajo aprovechamiento).

## Organizacion de carpetas en modulos

- Se organiza por dominio funcional, no por rol:
	- `dev/modulos/administracion/`
	- `dev/modulos/escolares/`
	- `dev/modulos/docentes/`
	- `dev/modulos/orientacion/`
	- `dev/modulos/aspirantes/`
	- `dev/modulos/alumnos/`
	- `dev/modulos/incidencias/`
	- `dev/modulos/alumno/`

`dev/modulos/escolares/index.php` ya incluye flujo base para:
- Crear carreras.
- Crear grupos asociados a carrera y periodo.
- Reasignar carrera de un grupo existente (por ejemplo, 2D -> PROGRAMACION).

`dev/modulos/administracion/index.php` ya incluye flujo base para:
- Que el admin actualice sus datos personales y su password.
- Registrar nuevos usuarios y asignarles rol.
- Consultar y buscar usuarios registrados.

## Backend listo para Flutter

- Helper de respuestas API: `dev/php/_core/api_response.php`
- Endpoint ejemplo: `dev/php/aspirantes/guardar_aspirante.php`
- Contrato JSON sugerido para todos los endpoints:
	- exito: `{ ok: true, message: string, data: object }`
	- error: `{ ok: false, message: string, error_code: string|null, details: array }`
- CORS habilitado en entorno dev para pruebas desde app movil/web.
