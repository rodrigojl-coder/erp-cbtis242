# Database scripts

## Orden de ejecucion

1. `001_schema.sql`
2. `002_seed_rbac.sql`
3. `003_seed_admin.sql`
4. `004_guardrails_admin.sql`
5. `005_sisemss_staging.sql`
6. `006_membretadas.sql`
7. `007_vinculacion_phase1.sql`
8. `008_vinculacion_migrar_dependencias_legacy.sql` (opcional, solo si migraras datos legacy)
9. `009_vinculacion_plantel_periodos.sql`
10. `010_vinculacion_firmantes.sql`
11. `011_migrar_alumnos_domicilios_legacy.sql` (opcional, solo si enriqueceras alumnos ya existentes con datos legacy)

## Notas importantes

- En este despliegue remoto, el esquema destino es: `cbtisco9_cbtis242`.
- El esquema legacy para migraciones de Vinculacion (script 008) es: `cbtisco9_sistema`.
- Si necesitas otros nombres, ajusta `@target_schema` y `@legacy_schema` al inicio de los scripts.
- `004_guardrails_admin.sql` usa `DELIMITER`; ejecutalo desde cliente MySQL/MariaDB (CLI o Workbench).
- `011_migrar_alumnos_domicilios_legacy.sql` tambien usa `DELIMITER`; ejecutalo desde cliente MySQL/MariaDB (CLI o Workbench).
- `005_sisemss_staging.sql` prepara staging e integracion para importacion SISEMSS.
- `006_membretadas.sql` habilita catalogo de hojas membretadas y seleccion de vigente por orientacion.
- `007_vinculacion_phase1.sql` crea el dominio base de Vinculacion (dependencias, expedientes SS/PP, reglas de documentos y control documental).
- `008_vinculacion_migrar_dependencias_legacy.sql` migra dependencias y encargados desde tablas legacy (`dependencias`, `encargadosxdependencia`) al modelo nuevo, con defaults `target=cbtisco9_cbtis242` y `legacy=cbtisco9_sistema`.
- `009_vinculacion_plantel_periodos.sql` agrega `periodo_inicio/periodo_fin` por tramite en `vinc_plantel_config`, inicializa filas `GENERAL/SS/PP` y habilita configuracion de escuela desde Administracion.
- `010_vinculacion_firmantes.sql` agrega la columna `es_firmante` en `vinc_encargados_dependencia` para que el alumno seleccione un encargado de firma por dependencia sin perder la figura de encargado principal.
- `011_migrar_alumnos_domicilios_legacy.sql` migra datos base del alumno y su domicilio desde `alumnos_nuevo` + `domicilios` del esquema legacy hacia `personas`/`domicilios` del ERP nuevo, usando `alumnos.no_control` como match principal.
- `011_migrar_alumnos_domicilios_legacy.sql` no crea alumnos nuevos y no migra tutores; solo enriquece expedientes ya existentes en el ERP nuevo.
- Los triggers evitan que borres o desactives el ultimo ADMIN activo.
- En este modelo limpio solo existe `alumnos` (no existe `alumnos_nuevo`).
- Tablas clave de contacto familiar: `domicilios`, `tutores`, `alumnos_tutores`.
- `personas` centraliza datos comunes (CURP, nombre, correo, telefonos, domicilio).
- Estrategia de identidad: `CURP` identifica a la persona en todo el ciclo; `no_control` identifica solo al alumno inscrito.
- Tablas de admision: `aspirantes`, `aspirantes_opciones_carrera`, `aspirantes_estatus_historial`, `escuelas_procedencia`.
- Vinculo tutor durante admision: `aspirantes_tutores` (antes de convertirse en alumno).
- Captura de domicilios libres del formulario: `domicilios.domicilio_libre`.
- Captura textual de opcion de carrera cuando aun no se mapea a catalogo: `aspirantes_opciones_carrera.carrera_nombre_capturada`.
- Compatibilidad MySQL/MariaDB: en `aspirantes_opciones_carrera` no se usa `CHECK` compuesto; validar en backend que `orden_opcion` sea 1, 2 o 3.

## Grupos tipo 2A, 2B, 2C

- Ya esta soportado por la tabla `grupos`.
- Se modela asi:
	`semestre = 2` y `grupo = 'A' | 'B' | 'C'`.

## Verificacion rapida

Despues de correr todos los scripts, valida:

```sql
USE cbtisco9_cbtis242;

SELECT codigo, nombre, es_superrol, activo FROM roles;

SELECT u.username, r.codigo AS rol
FROM usuarios u
JOIN usuarios_roles ur ON ur.usuario_id = u.id
JOIN roles r ON r.id = ur.rol_id
WHERE u.username = 'admin';
```
