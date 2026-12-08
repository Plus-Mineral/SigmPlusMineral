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

function expressaoFiltroTreinamentoGes(): string {
    return "AND EXISTS (
        SELECT 1
        FROM colaborador_grupo cg_alerta
        INNER JOIN matriz_treinamentos_ges mtg_alerta ON mtg_alerta.ges_id = cg_alerta.grupo_id
        INNER JOIN matriz_treinamentos_catalogo mtc_alerta ON mtc_alerta.id = mtg_alerta.catalogo_id
        WHERE cg_alerta.colaborador_id = u.id
          AND (
              (t.catalogo_id IS NOT NULL AND t.catalogo_id > 0 AND mtc_alerta.id = t.catalogo_id)
              OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND mtc_alerta.nome_treinamento = t.nome_treinamento)
          )
    )";
}

function normalizarCargaHoraria(string $carga): ?string {
    $carga = trim($carga);
    if ($carga === '') {
        return '';
    }

    if (preg_match('/^(\d{1,3}):(\d{1,2})$/', $carga, $partes)) {
        $horas = (int)$partes[1];
        $minutos = (int)$partes[2];
        if ($minutos > 59) {
            return null;
        }
        return sprintf('%02d:%02d', $horas, $minutos);
    }

    if (preg_match('/^(\d{1,3})\s*(?:h|horas?|hrs?)?$/iu', $carga, $partes)) {
        return sprintf('%02d:00', (int)$partes[1]);
    }

    return null;
}

function formatarCargaHoraria($carga): string {
    $valor = trim((string)$carga);
    $normalizada = normalizarCargaHoraria($valor);
    return $normalizada ?? ($valor !== '' ? $valor : '—');
}

function cargaHorariaEmHoras($carga): ?float {
    $valor = trim((string)($carga ?? ''));
    if ($valor === '') {
        return null;
    }

    if (preg_match('/^(\d{1,3}):([0-5]\d)(?::([0-5]\d))?$/', $valor, $partes)) {
        $horas = (float)$partes[1] + ((float)$partes[2] / 60);
        if (isset($partes[3])) {
            $horas += (float)$partes[3] / 3600;
        }
        return $horas;
    }

    if (preg_match('/^(\d+(?:[.,]\d+)?)\s*(?:h|horas?|hrs?)?$/iu', $valor, $partes)) {
        return (float)str_replace(',', '.', $partes[1]);
    }

    if (preg_match('/^(\d+)\s*h\s*(\d{1,2})\s*(?:m|min(?:utos?)?)?$/iu', $valor, $partes)) {
        return (float)$partes[1] + ((float)$partes[2] / 60);
    }

    return null;
}

function garantirTabelaHhtImportado(mysqli $conn): void {
    $sql = "CREATE TABLE IF NOT EXISTS sst_hht_mensal_importado (
        ano SMALLINT UNSIGNED NOT NULL,
        mes TINYINT UNSIGNED NOT NULL,
        hht_horas DECIMAL(14,2) NOT NULL,
        importado_por INT UNSIGNED NOT NULL,
        importado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (ano, mes)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!$conn->query($sql)) {
        throw new RuntimeException('Não foi possível preparar o armazenamento do HHT importado: ' . $conn->error);
    }
}

function obterIndicadoresSst(mysqli $conn): array {
    $ano = (int)date('Y');
    $hoje = new DateTimeImmutable('today');
    $mesAtual = (int)$hoje->format('n');
    $dataInicio = sprintf('%04d-01-01', $ano);
    $jornadaDiaria = 7.33;

    $funcionariosResult = $conn->query(
        "SELECT status_conta, data_contratacao, data_desligamento
         FROM usuarios
         WHERE visibilidade != 'fantasma'"
    );
    if (!$funcionariosResult) {
        throw new RuntimeException('Não foi possível consultar os funcionários para os indicadores de SST: ' . $conn->error);
    }
    $funcionarios = $funcionariosResult->fetch_all(MYSQLI_ASSOC);

    $trabalhadoresMes = [];
    $diasUteisMes = [];
    $hhtMes = [];
    $hhiMes = [];
    $horasTreinamentoMes = array_fill(0, 12, 0.0);
    $hhtAnual = 0.0;
    $hhiAnual = 0.0;

    for ($mes = 1; $mes <= 12; $mes++) {
        $inicioMes = new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $mes));
        if ($inicioMes > $hoje) {
            $trabalhadoresMes[] = 0;
            $diasUteisMes[] = 0;
            $hhtMes[] = 0.0;
            $hhiMes[] = 0.0;
            continue;
        }

        $fimMes = $inicioMes->modify('last day of this month');
        $dataReferencia = $fimMes > $hoje ? $hoje : $fimMes;
        $dataReferenciaSql = $dataReferencia->format('Y-m-d');
        $efetivo = 0;
        foreach ($funcionarios as $funcionario) {
            $admissao = $funcionario['data_contratacao'] ?? null;
            $desligamento = $funcionario['data_desligamento'] ?? null;
            if (
                (!empty($admissao) && $admissao > $dataReferenciaSql)
                || (!empty($desligamento) && $desligamento < $dataReferenciaSql)
                || (empty($desligamento) && $funcionario['status_conta'] !== 'Ativo')
                || ($mes === $mesAtual && $funcionario['status_conta'] !== 'Ativo')
            ) {
                continue;
            }
            $efetivo++;
        }

        $diasUteis = 0;
        for ($dia = $inicioMes; $dia <= $dataReferencia; $dia = $dia->modify('+1 day')) {
            if ((int)$dia->format('N') <= 5) {
                $diasUteis++;
            }
        }

        $hht = $efetivo * $diasUteis * $jornadaDiaria;
        $hhi = $hht * 0.02;
        $trabalhadoresMes[] = $efetivo;
        $diasUteisMes[] = $diasUteis;
        $hhtMes[] = round($hht, 2);
        $hhiMes[] = round($hhi, 2);
        $hhtAnual += $hht;
        $hhiAnual += $hhi;
    }

    $dataHoje = $hoje->format('Y-m-d');
    $stmt = $conn->prepare(
        "SELECT MONTH(data_treinamento) AS mes, carga_horaria
         FROM seguranca_treinamentos
         WHERE tipo_registro = 'R'
           AND data_treinamento BETWEEN ? AND ?"
    );
    if (!$stmt) {
        throw new RuntimeException('Não foi possível preparar a consulta das horas de treinamento: ' . $conn->error);
    }
    if (!$stmt->bind_param('ss', $dataInicio, $dataHoje) || !$stmt->execute()) {
        $erro = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Não foi possível consultar as horas de treinamento: ' . $erro);
    }

    $treinamentosResult = $stmt->get_result();
    while ($treinamento = $treinamentosResult->fetch_assoc()) {
        $horas = cargaHorariaEmHoras($treinamento['carga_horaria'] ?? null);
        if ($horas !== null) {
            $horasTreinamentoMes[(int)$treinamento['mes'] - 1] += $horas;
        }
    }
    $stmt->close();
    foreach ($horasTreinamentoMes as $indice => $horas) {
        $horasTreinamentoMes[$indice] = round($horas, 2);
    }

    $resultadoTabelaHht = $conn->query(
        "SELECT 1
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = 'sst_hht_mensal_importado'
         LIMIT 1"
    );
    if (!$resultadoTabelaHht) {
        throw new RuntimeException('Não foi possível verificar a tabela de HHT importado: ' . $conn->error);
    }
    $hhtImportadoPorMes = [];
    $hhtImportadoEm = null;
    $temTabelaHht = $resultadoTabelaHht->num_rows > 0;
    $resultadoTabelaHht->free();
    if ($temTabelaHht) {
        $stmtHhtImportado = $conn->prepare(
            'SELECT mes, hht_horas, importado_em
             FROM sst_hht_mensal_importado
             WHERE ano = ?
             ORDER BY mes ASC'
        );
        if (!$stmtHhtImportado) {
            throw new RuntimeException('Não foi possível preparar a consulta do HHT importado: ' . $conn->error);
        }
        if (!$stmtHhtImportado->bind_param('i', $ano) || !$stmtHhtImportado->execute()) {
            $erro = $stmtHhtImportado->error;
            $stmtHhtImportado->close();
            throw new RuntimeException('Não foi possível consultar o HHT importado: ' . $erro);
        }

        $hhtImportadoResult = $stmtHhtImportado->get_result();
        while ($hhtImportado = $hhtImportadoResult->fetch_assoc()) {
            $mesImportado = (int)$hhtImportado['mes'];
            if ($mesImportado < 1 || $mesImportado > 12 || array_key_exists($mesImportado, $hhtImportadoPorMes)) {
                $stmtHhtImportado->close();
                throw new RuntimeException('Há meses duplicados ou inválidos no HHT importado.');
            }
            $hhtImportadoPorMes[$mesImportado] = round((float)$hhtImportado['hht_horas'], 2);
            if ($hhtImportadoEm === null || $hhtImportado['importado_em'] > $hhtImportadoEm) {
                $hhtImportadoEm = $hhtImportado['importado_em'];
            }
        }
        $stmtHhtImportado->close();
    }

    $hhtOrigem = 'estimado';
    if ($hhtImportadoPorMes !== []) {
        if (count($hhtImportadoPorMes) !== 12) {
            throw new RuntimeException('O HHT importado está incompleto para o ano atual; reimporte os 12 meses.');
        }
        for ($mes = 1; $mes <= 12; $mes++) {
            if (!array_key_exists($mes, $hhtImportadoPorMes)) {
                throw new RuntimeException('O HHT importado está incompleto para o ano atual; reimporte os 12 meses.');
            }
            $hhtMes[$mes - 1] = $hhtImportadoPorMes[$mes];
            $hhiMes[$mes - 1] = round($hhtMes[$mes - 1] * 0.02, 2);
        }
        $hhtAnual = array_sum($hhtMes);
        $hhiAnual = array_sum($hhiMes);
        $hhtOrigem = 'importado';
    }

    return [
        'ano' => $ano,
        'hoje' => $dataHoje,
        'hht_origem' => $hhtOrigem,
        'hht_importado_em' => $hhtImportadoEm,
        'mes_atual' => $mesAtual,
        'jornada_diaria' => $jornadaDiaria,
        'trabalhadores_mes' => $trabalhadoresMes,
        'dias_uteis_mes' => $diasUteisMes,
        'hht_mes' => $hhtMes,
        'hhi_mes' => $hhiMes,
        'horas_treinamento_mes' => $horasTreinamentoMes,
        'efetivo_mes_atual' => $trabalhadoresMes[$mesAtual - 1] ?? 0,
        'hht_anual' => round($hhtAnual, 2),
        'hhi_anual' => round($hhiAnual, 2),
    ];
}
