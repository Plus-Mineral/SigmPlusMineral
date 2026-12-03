-- Execute após as migrações de NFC-e, CNPJ do consumidor e imagem de abastecimento.
ALTER TABLE `consumo_combustivel`
  ADD COLUMN `cnpj_posto` CHAR(14) DEFAULT NULL AFTER `cnpj_consumidor`,
  ADD COLUMN `endereco_posto` VARCHAR(255) DEFAULT NULL AFTER `cnpj_posto`,
  ADD COLUMN `municipio_posto` VARCHAR(100) DEFAULT NULL AFTER `endereco_posto`,
  ADD COLUMN `uf_posto` CHAR(2) DEFAULT NULL AFTER `municipio_posto`,
  ADD COLUMN `preco_unitario_nf` DECIMAL(10,4) DEFAULT NULL AFTER `valor_litro`,
  ADD COLUMN `preco_ref_anp` DECIMAL(10,4) DEFAULT NULL AFTER `preco_unitario_nf`,
  ADD COLUMN `desvio_preco_percentual` DECIMAL(8,2) DEFAULT NULL AFTER `preco_ref_anp`,
  ADD COLUMN `data_referencia_anp` DATE DEFAULT NULL AFTER `desvio_preco_percentual`;

CREATE TABLE `anp_precos_municipais` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `data_inicio` DATE NOT NULL,
  `data_fim` DATE NOT NULL,
  `municipio` VARCHAR(100) NOT NULL,
  `uf` CHAR(2) NOT NULL,
  `tipo_combustivel` ENUM('Gasolina','Diesel','Etanol','GNV') NOT NULL,
  `preco_medio` DECIMAL(10,4) NOT NULL,
  `postos_pesquisados` INT NOT NULL DEFAULT 0,
  `importado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anp_preco_localidade_semana` (`data_fim`,`municipio`,`uf`,`tipo_combustivel`),
  KEY `idx_anp_preco_localidade_data` (`municipio`,`uf`,`tipo_combustivel`,`data_fim`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `abastecimento_alertas` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `abastecimento_id` INT NOT NULL,
  `tipo` ENUM('preco','hodometro') NOT NULL,
  `descricao` VARCHAR(500) NOT NULL,
  `valor_observado` DECIMAL(12,4) DEFAULT NULL,
  `valor_referencia` DECIMAL(12,4) DEFAULT NULL,
  `desvio_percentual` DECIMAL(8,2) DEFAULT NULL,
  `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revisado_por` INT DEFAULT NULL,
  `revisado_em` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_alerta_abastecimento_tipo` (`abastecimento_id`,`tipo`),
  KEY `idx_alerta_abastecimento_pendente` (`revisado_em`,`criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
