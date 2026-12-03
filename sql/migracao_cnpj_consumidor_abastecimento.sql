-- Execute após as migrações de NFC-e e imagem de abastecimento.
ALTER TABLE `consumo_combustivel`
  ADD COLUMN `cnpj_consumidor` CHAR(14) DEFAULT NULL AFTER `chave_nfce`;
