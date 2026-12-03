-- Execute uma vez no banco existente para habilitar o lançamento com conferência de NFC-e.
ALTER TABLE `consumo_combustivel`
  MODIFY COLUMN `litros` DECIMAL(10,3) NOT NULL,
  ADD COLUMN `valor_litro` DECIMAL(10,4) DEFAULT NULL AFTER `valor_total`,
  ADD COLUMN `chave_nfce` VARCHAR(44) DEFAULT NULL AFTER `valor_litro`,
  ADD UNIQUE KEY `uq_consumo_combustivel_chave_nfce` (`chave_nfce`);
