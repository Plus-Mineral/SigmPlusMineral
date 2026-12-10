-- Adds the columns and index required for unified module auditing.
-- Pode ser executada mais de uma vez.
DROP PROCEDURE IF EXISTS migrar_auditoria_modulos;
DELIMITER //
CREATE PROCEDURE migrar_auditoria_modulos()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'logs_sistema' AND column_name = 'matricula'
    ) THEN
        ALTER TABLE logs_sistema ADD COLUMN matricula VARCHAR(50) NULL AFTER usuario_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'logs_sistema' AND column_name = 'nome_usuario'
    ) THEN
        ALTER TABLE logs_sistema ADD COLUMN nome_usuario VARCHAR(150) NULL AFTER matricula;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'logs_sistema' AND column_name = 'ip_usuario'
    ) THEN
        ALTER TABLE logs_sistema ADD COLUMN ip_usuario VARCHAR(45) NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'logs_sistema' AND column_name = 'dados_extra'
    ) THEN
        ALTER TABLE logs_sistema ADD COLUMN dados_extra TEXT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'logs_sistema' AND index_name = 'idx_logs_sistema_data_hora'
    ) THEN
        ALTER TABLE logs_sistema ADD INDEX idx_logs_sistema_data_hora (data_hora);
    END IF;
END//
DELIMITER ;

CALL migrar_auditoria_modulos();
DROP PROCEDURE migrar_auditoria_modulos;
