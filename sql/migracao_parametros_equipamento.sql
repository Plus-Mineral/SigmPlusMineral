CREATE TABLE IF NOT EXISTS `rdo_equipamento_historico` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rdo_id` int NOT NULL,
  `versao` int NOT NULL,
  `origem` varchar(20) NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `parametros_json` longtext NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rdo_equipamento_versao` (`rdo_id`, `versao`),
  KEY `idx_rdo_equipamento_criado` (`criado_em`),
  CONSTRAINT `fk_rdo_equipamento_historico`
    FOREIGN KEY (`rdo_id`) REFERENCES `rdo_mineracao` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rdo_equipamento_historico`
    (`rdo_id`, `versao`, `origem`, `usuario_id`, `parametros_json`, `criado_em`)
SELECT
    r.`id`,
    1,
    'rdo',
    NULL,
    JSON_OBJECT(
        'nivel_agua_ok', COALESCE(r.`nivel_agua_ok`, 0),
        'calha_obstruida', COALESCE(r.`calha_obstruida`, 0),
        'nivel_comportas', COALESCE(r.`nivel_comportas`, ''),
        'obstrucao_bicos', COALESCE(r.`obstrucao_bicos`, 0),
        'mapa_obstrucao', CASE
            WHEN r.`obstrucao_bicos` = 1 THEN COALESCE(r.`mapa_obstrucao`, '')
            ELSE ''
        END
    ),
    COALESCE(r.`criado_em`, r.`data_criacao`, CURRENT_TIMESTAMP)
FROM `rdo_mineracao` r
WHERE NOT EXISTS (
    SELECT 1
    FROM `rdo_equipamento_historico` h
    WHERE h.`rdo_id` = r.`id`
);

CREATE TABLE IF NOT EXISTS `rdo_bicos_pato_historico` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rdo_id` int NOT NULL,
  `versao` int NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `mapa_json` longtext NOT NULL,
  `contexto_json` longtext NOT NULL,
  `observacao` varchar(500) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rdo_bicos_pato_versao` (`rdo_id`, `versao`),
  KEY `idx_rdo_bicos_pato_criado` (`criado_em`),
  CONSTRAINT `fk_rdo_bicos_pato_rdo`
    FOREIGN KEY (`rdo_id`) REFERENCES `rdo_mineracao` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rdo_bicos_pato_global_historico` (
  `id` int NOT NULL AUTO_INCREMENT,
  `versao` int NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `mapa_json` longtext NOT NULL,
  `observacao` varchar(500) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bicos_pato_global_versao` (`versao`),
  KEY `idx_bicos_pato_global_criado` (`criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rdo_bicos_pato_global_historico`
    (`versao`, `usuario_id`, `mapa_json`, `observacao`, `criado_em`)
SELECT
    1,
    NULL,
    h.`mapa_json`,
    CONCAT('Mapa padrão inicial importado da operação RDO #', h.`rdo_id`),
    h.`criado_em`
FROM `rdo_bicos_pato_historico` h
WHERE NOT EXISTS (SELECT 1 FROM `rdo_bicos_pato_global_historico`)
ORDER BY h.`criado_em` DESC, h.`id` DESC
LIMIT 1;
