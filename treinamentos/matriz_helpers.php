<?php
function garantirMatrizTreinamentos($conn): void {
    // Garantir coluna validade_anos no catálogo
    $col = $conn->query("SHOW COLUMNS FROM matriz_treinamentos_catalogo LIKE 'validade_anos'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE matriz_treinamentos_catalogo ADD COLUMN validade_anos TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER periodicidade");
    }
    // Garantir coluna mes_referencia em seguranca_treinamentos
    $col2 = $conn->query("SHOW COLUMNS FROM seguranca_treinamentos LIKE 'mes_referencia'");
    if (!$col2 || $col2->num_rows === 0) {
        $conn->query("ALTER TABLE seguranca_treinamentos ADD COLUMN mes_referencia DATE DEFAULT NULL COMMENT 'Mês/ano de referência do planejamento na Matriz'");
        $conn->query("CREATE INDEX idx_mes_ref ON seguranca_treinamentos (mes_referencia)");
    }
    // Garantir coluna catalogo_id em seguranca_treinamentos
    $col3 = $conn->query("SHOW COLUMNS FROM seguranca_treinamentos LIKE 'catalogo_id'");
    if (!$col3 || $col3->num_rows === 0) {
        $conn->query("ALTER TABLE seguranca_treinamentos ADD COLUMN catalogo_id INT DEFAULT NULL COMMENT 'FK para matriz_treinamentos_catalogo'");
    }
    // Garantir coluna tipo_registro em seguranca_treinamentos
    $col4 = $conn->query("SHOW COLUMNS FROM seguranca_treinamentos LIKE 'tipo_registro'");
    if (!$col4 || $col4->num_rows === 0) {
        $conn->query("ALTER TABLE seguranca_treinamentos ADD COLUMN tipo_registro ENUM('P','R') DEFAULT 'R' COMMENT 'P = Planejado, R = Realizado'");
    }
}

function sincronizarMatrizTreinamentos($conn): void {
    // 1. Atualizar data de vencimento dos treinamentos Realizados (R) com base no catálogo ativo
    //    Só atualiza quando validade_anos < 99 para não atribuir NULL a campo NOT NULL
    $conn->query("UPDATE seguranca_treinamentos r
        INNER JOIN matriz_treinamentos_catalogo c ON c.id = r.catalogo_id
        SET r.data_vencimento = DATE_ADD(r.data_treinamento, INTERVAL c.validade_anos YEAR)
        WHERE r.tipo_registro = 'R'
          AND r.data_treinamento IS NOT NULL
          AND c.ativo = 1
          AND c.validade_anos < 99");

    // 2. Remover registros 'P' obsoletos: quando um colaborador realizou um treinamento 'R'
    // cuja data ou reciclagem superou um 'P' gerado anteriormente (R realizado antes ou no prazo do P antigo)
    $conn->query("DELETE p FROM seguranca_treinamentos p
        INNER JOIN (
            SELECT r.matricula, r.catalogo_id,
                   MAX(r.data_treinamento) as max_data_r,
                   MAX(r.data_vencimento) as max_venc_r
            FROM seguranca_treinamentos r
            WHERE r.tipo_registro = 'R'
              AND r.catalogo_id IS NOT NULL
              AND r.catalogo_id > 0
            GROUP BY r.matricula, r.catalogo_id
        ) ult_r ON ult_r.matricula = p.matricula AND ult_r.catalogo_id = p.catalogo_id
        WHERE p.tipo_registro = 'P'
          AND (
              -- O 'P' tinha data igual ou anterior à nova realização 'R'
              p.data_treinamento <= ult_r.max_data_r
              -- Ou o 'P' foi agendado para uma data diferente da nova data planejada do último 'R'
              OR (ult_r.max_venc_r IS NOT NULL AND p.data_treinamento < DATE_SUB(ult_r.max_venc_r, INTERVAL 7 DAY))
          )");

    // 3. Inserir o agendamento planejado 'P' na nova data planejada (7 dias antes do vencimento do último R)
    $conn->query("INSERT INTO seguranca_treinamentos
        (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento,
         cnh_categoria, venc_cnh, venc_credencial, instrutor, local_treinamento,
         observacoes, bloqueia_credencial, catalogo_id, tipo_registro, mes_referencia)
        SELECT DISTINCT u.matricula, r.nome_treinamento, r.carga_horaria,
               DATE_SUB(r.data_vencimento, INTERVAL 7 DAY), r.data_vencimento,
               r.cnh_categoria, r.venc_cnh, NULL, r.instrutor,
               r.local_treinamento, r.observacoes, r.bloqueia_credencial,
               r.catalogo_id, 'P', DATE_FORMAT(DATE_SUB(r.data_vencimento, INTERVAL 7 DAY), '%Y-%m-01')
        FROM usuarios u
        INNER JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
        INNER JOIN matriz_treinamentos_ges mg ON mg.ges_id = cg.grupo_id
        INNER JOIN matriz_treinamentos_catalogo c ON c.id = mg.catalogo_id AND c.ativo = 1
        INNER JOIN seguranca_treinamentos r ON r.id = (
            SELECT r2.id
            FROM seguranca_treinamentos r2
            WHERE r2.matricula = u.matricula
              AND r2.catalogo_id = c.id
              AND r2.tipo_registro = 'R'
            ORDER BY r2.data_treinamento DESC, r2.id DESC
            LIMIT 1
        )
        WHERE u.status_conta = 'Ativo'
          AND u.visibilidade != 'fantasma'
          AND r.data_vencimento IS NOT NULL
          AND c.validade_anos < 99
          AND NOT EXISTS (
              SELECT 1 FROM seguranca_treinamentos p
              WHERE p.tipo_registro = 'P'
                AND p.matricula = u.matricula
                AND p.catalogo_id = c.id
                AND p.data_treinamento = DATE_SUB(r.data_vencimento, INTERVAL 7 DAY)
          )
        ");
}

function expressaoDataVencimentoTreinamento(string $aliasTreinamento = 't', string $aliasCatalogo = 'c'): string {
    foreach ([$aliasTreinamento, $aliasCatalogo] as $alias) {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Alias SQL inválido.');
        }
    }

    return "CASE
        WHEN {$aliasCatalogo}.id IS NULL THEN {$aliasTreinamento}.data_vencimento
        WHEN {$aliasCatalogo}.validade_anos >= 99 THEN NULL
        WHEN {$aliasTreinamento}.data_treinamento IS NOT NULL
            THEN DATE_ADD({$aliasTreinamento}.data_treinamento, INTERVAL {$aliasCatalogo}.validade_anos YEAR)
        ELSE {$aliasTreinamento}.data_vencimento
    END";
}
