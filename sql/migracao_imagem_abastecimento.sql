-- Execute uma vez no banco existente para vincular a imagem ao abastecimento.
ALTER TABLE `consumo_combustivel`
  ADD COLUMN `imagem_comprovante` VARCHAR(40) DEFAULT NULL;
