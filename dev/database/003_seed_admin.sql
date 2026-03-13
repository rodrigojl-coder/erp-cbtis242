-- 003_seed_admin.sql
-- Crea el primer usuario administrador.
-- Password temporal: Admin.2026*
-- Importante: cambiar la password en el primer inicio de sesion.

USE cbtis242_erp_dev;

START TRANSACTION;

INSERT INTO personas (
    curp,
    nombre,
    apellido_paterno,
    apellido_materno,
    correo,
    telefono,
    fecha_nacimiento,
    sexo
)
VALUES (
    'XEXX010101HNEXXXA4',
    'Administrador',
    'Sistema',
    'ERP',
    'admin@cbtis242.local',
    '0000000000',
    '2000-01-01',
    'NO_ESPECIFICA'
)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    apellido_paterno = VALUES(apellido_paterno),
    apellido_materno = VALUES(apellido_materno),
    correo = VALUES(correo),
    telefono = VALUES(telefono);

SET @persona_admin_id := (
    SELECT id
    FROM personas
    WHERE curp = 'XEXX010101HNEXXXA4'
       OR correo = 'admin@cbtis242.local'
    LIMIT 1
);

INSERT INTO usuarios (
    persona_id,
    username,
    password_hash,
    activo,
    must_change_password
)
VALUES (
    @persona_admin_id,
    'admin',
    '$2y$10$IPDjy6Gb2CyqM9HABF6aMe3Xlyk6wEnVE52jzub4hJ/ocd4WEyHOW',
    1,
    1
)
ON DUPLICATE KEY UPDATE
    persona_id = VALUES(persona_id),
    password_hash = VALUES(password_hash),
    activo = VALUES(activo),
    must_change_password = VALUES(must_change_password);

SET @usuario_admin_id := (
    SELECT id
    FROM usuarios
    WHERE username = 'admin'
    LIMIT 1
);

INSERT INTO usuarios_roles (usuario_id, rol_id, asignado_por_usuario_id)
SELECT @usuario_admin_id, r.id, @usuario_admin_id
FROM roles r
WHERE r.codigo = 'ADMIN'
ON DUPLICATE KEY UPDATE
    asignado_por_usuario_id = VALUES(asignado_por_usuario_id),
    fecha_asignacion = CURRENT_TIMESTAMP;

COMMIT;
