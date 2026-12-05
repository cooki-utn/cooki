-- Arreglos de noviembre: el modo cocina (paso a paso) también con las recetas de la IA.
-- Solo si ya tenías la base (si no: docker compose down -v && docker compose up -d).
--   mysql -u cooki -p cooki < database/migraciones/011-cocinar-ia.sql
-- En el hosting: phpMyAdmin → la base → Importar → este archivo. Se importa UNA sola vez
-- (si se importa de nuevo, el ALTER da "Duplicate column name": no pasa nada, ya estaba hecho).

SET NAMES utf8mb4;

-- Una sesión es de una receta del recetario (receta_id) o de una de la IA (receta_ia_id)
CREATE TABLE IF NOT EXISTS paso_ia_completado (
    sesion_id      INT UNSIGNED NOT NULL,
    numero         TINYINT UNSIGNED NOT NULL,          -- 1 = el primer paso
    completado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (sesion_id, numero),
    CONSTRAINT fk_pic_sesion FOREIGN KEY (sesion_id) REFERENCES sesion_cocina(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sesion_cocina
    MODIFY receta_id INT UNSIGNED NULL,
    ADD COLUMN receta_ia_id INT UNSIGNED NULL AFTER receta_id,
    ADD CONSTRAINT fk_sesion_receta_ia FOREIGN KEY (receta_ia_id) REFERENCES receta_ia(id) ON DELETE CASCADE;
