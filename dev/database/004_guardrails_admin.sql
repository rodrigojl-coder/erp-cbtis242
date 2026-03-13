-- 004_guardrails_admin.sql
-- Reglas para proteger que siempre exista al menos un ADMIN activo.
-- Este archivo usa DELIMITER, ejecutalo desde cliente MySQL/MariaDB.

USE cbtis242_erp_dev;

DROP TRIGGER IF EXISTS trg_roles_proteger_admin_delete;
DROP TRIGGER IF EXISTS trg_roles_proteger_admin_update;
DROP TRIGGER IF EXISTS trg_usuarios_no_desactivar_ultimo_admin;
DROP TRIGGER IF EXISTS trg_usuarios_no_borrar_ultimo_admin;
DROP TRIGGER IF EXISTS trg_usuario_roles_no_quitar_ultimo_admin;

DELIMITER $$

CREATE TRIGGER trg_roles_proteger_admin_delete
BEFORE DELETE ON roles
FOR EACH ROW
BEGIN
    IF OLD.codigo = 'ADMIN' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede eliminar el rol ADMIN';
    END IF;
END$$

CREATE TRIGGER trg_roles_proteger_admin_update
BEFORE UPDATE ON roles
FOR EACH ROW
BEGIN
    IF OLD.codigo = 'ADMIN' THEN
        IF NEW.codigo <> 'ADMIN' THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede renombrar el rol ADMIN';
        END IF;

        IF NEW.es_superrol = 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'El rol ADMIN debe conservar es_superrol = 1';
        END IF;

        IF NEW.activo = 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede desactivar el rol ADMIN';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_usuarios_no_desactivar_ultimo_admin
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE target_is_admin INT DEFAULT 0;
    DECLARE active_admins INT DEFAULT 0;

    IF OLD.activo = 1 AND NEW.activo = 0 THEN
        SELECT COUNT(*) INTO target_is_admin
        FROM usuarios_roles ur
        INNER JOIN roles r ON r.id = ur.rol_id
        WHERE ur.usuario_id = OLD.id
          AND r.codigo = 'ADMIN';

        IF target_is_admin > 0 THEN
            SELECT COUNT(*) INTO active_admins
            FROM usuarios_roles ur
            INNER JOIN roles r ON r.id = ur.rol_id
            INNER JOIN usuarios u ON u.id = ur.usuario_id
            WHERE r.codigo = 'ADMIN'
              AND u.activo = 1;

            IF active_admins <= 1 THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'No se puede desactivar el ultimo ADMIN activo';
            END IF;
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_usuarios_no_borrar_ultimo_admin
BEFORE DELETE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE target_is_admin INT DEFAULT 0;
    DECLARE active_admins INT DEFAULT 0;

    SELECT COUNT(*) INTO target_is_admin
    FROM usuarios_roles ur
    INNER JOIN roles r ON r.id = ur.rol_id
    WHERE ur.usuario_id = OLD.id
      AND r.codigo = 'ADMIN';

    IF target_is_admin > 0 THEN
        SELECT COUNT(*) INTO active_admins
        FROM usuarios_roles ur
        INNER JOIN roles r ON r.id = ur.rol_id
        INNER JOIN usuarios u ON u.id = ur.usuario_id
        WHERE r.codigo = 'ADMIN'
          AND u.activo = 1;

        IF active_admins <= 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede eliminar el ultimo ADMIN activo';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_usuario_roles_no_quitar_ultimo_admin
BEFORE DELETE ON usuarios_roles
FOR EACH ROW
BEGIN
    DECLARE role_is_admin INT DEFAULT 0;
    DECLARE active_admins INT DEFAULT 0;
    DECLARE target_user_active INT DEFAULT 0;

    SELECT COUNT(*) INTO role_is_admin
    FROM roles
    WHERE id = OLD.rol_id
      AND codigo = 'ADMIN';

    IF role_is_admin > 0 THEN
        SELECT activo INTO target_user_active
        FROM usuarios
        WHERE id = OLD.usuario_id
        LIMIT 1;

        IF target_user_active = 1 THEN
            SELECT COUNT(*) INTO active_admins
            FROM usuarios_roles ur
            INNER JOIN roles r ON r.id = ur.rol_id
            INNER JOIN usuarios u ON u.id = ur.usuario_id
            WHERE r.codigo = 'ADMIN'
              AND u.activo = 1;

            IF active_admins <= 1 THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'No se puede quitar el rol al ultimo ADMIN activo';
            END IF;
        END IF;
    END IF;
END$$

DELIMITER ;
