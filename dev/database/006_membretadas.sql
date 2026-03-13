-- 006_membretadas.sql
-- Catalogo de hojas membretadas institucionales para formatos PDF.

USE cbtis242_erp_dev;

CREATE TABLE IF NOT EXISTS membretadas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(190) NOT NULL,
    anio SMALLINT UNSIGNED NOT NULL,
    orientacion ENUM('VERTICAL', 'HORIZONTAL') NOT NULL,
    archivo VARCHAR(255) NOT NULL,
    mime_type VARCHAR(80) NOT NULL,
    peso_bytes INT UNSIGNED NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    es_vigente TINYINT(1) NOT NULL DEFAULT 0,
    creado_por_usuario_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_membretadas_archivo (archivo),
    KEY idx_membretadas_orientacion (orientacion),
    KEY idx_membretadas_activa (activa),
    KEY idx_membretadas_vigente (es_vigente),
    CONSTRAINT fk_membretadas_usuario
        FOREIGN KEY (creado_por_usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;
