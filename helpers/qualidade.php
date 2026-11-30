<?php

function camposQualidadePorFluxo(): array
{
    $componentes = [
        'fe' => ['label' => 'Fe (%)', 'required' => true],
        'si' => ['label' => 'SiO₂ (%)', 'required' => false],
        'al2o3' => ['label' => 'Al₂O₃ (%)', 'required' => false],
        'p' => ['label' => 'P (%)', 'required' => false],
        'mn' => ['label' => 'Mn (%)', 'required' => false],
        'ppc' => ['label' => 'PPC (%)', 'required' => false],
    ];
    $fluxos = [
        'alimentacao' => 'Alimentação',
        'concentrado' => 'Concentrado',
        'rejeito' => 'Rejeito',
    ];
    $resultado = [];

    foreach ($fluxos as $chave => $rotulo) {
        $resultado[$chave] = ['label' => $rotulo, 'fields' => []];
        foreach ($componentes as $componente => $definicao) {
            $campo = $chave . '_' . $componente;
            $required = $definicao['required'] && $componente === 'fe';
            if ($chave === 'concentrado' && $componente === 'si') {
                $required = true;
            }
            $resultado[$chave]['fields'][$campo] = [
                'label' => $definicao['label'],
                'required' => $required,
            ];
        }
    }

    return $resultado;
}

function camposQualidadePlanos(): array
{
    $campos = [];
    foreach (camposQualidadePorFluxo() as $fluxo) {
        foreach ($fluxo['fields'] as $campo => $definicao) {
            $campos[$campo] = $definicao;
        }
    }

    return $campos;
}

function interpretarPercentualQualidade($valor)
{
    if (!is_string($valor) && !is_numeric($valor)) {
        return false;
    }

    $valor = trim(str_replace(["\xC2\xA0", ' '], '', (string)$valor));
    if ($valor === '') {
        return null;
    }
    if (preg_match('/^-?(?:\d+(?:[.,]\d+)?|[.,]\d+)$/D', $valor) !== 1) {
        return false;
    }

    $numero = (float)str_replace(',', '.', $valor);
    if (!is_finite($numero) || $numero < 0 || $numero > 100) {
        return false;
    }

    return $numero;
}

function ligarParametrosQualidade(mysqli_stmt $stmt, string $tipos, array &$valores): void
{
    $referencias = [];
    foreach ($valores as $indice => &$valor) {
        $referencias[$indice] = &$valor;
    }
    unset($valor);
    $argumentos = array_merge([$tipos], $referencias);
    if (!call_user_func_array([$stmt, 'bind_param'], $argumentos)) {
        throw new RuntimeException('Não foi possível vincular os dados de qualidade.');
    }
}

function calcularRecuperacaoMassicaTeores(?float $alimentacaoFe, ?float $concentradoFe, ?float $rejeitoFe): ?float
{
    if ($alimentacaoFe === null || $concentradoFe === null || $rejeitoFe === null) {
        return null;
    }

    $diferencaTeores = $concentradoFe - $rejeitoFe;
    if (abs($diferencaTeores) < 0.000001) {
        return null;
    }

    return (($alimentacaoFe - $rejeitoFe) / $diferencaTeores) * 100;
}

function calcularRecuperacaoMetalurgica(?float $recuperacaoMassicaInstrumental, ?float $alimentacaoFe, ?float $concentradoFe): ?float
{
    if ($recuperacaoMassicaInstrumental === null || $alimentacaoFe === null || $concentradoFe === null || $alimentacaoFe <= 0) {
        return null;
    }

    return $recuperacaoMassicaInstrumental * ($concentradoFe / $alimentacaoFe);
}

function obterRecuperacaoInstrumentalDiaria(mysqli $conn, ?string $dataInicial, ?string $dataFinal): array
{
    $sql = "SELECT r.data_rdo AS data_amostra, d.rdo_id, d.horario_amostra,
                   MAX(CASE WHEN d.tipo = 'entrada' THEN d.vazao_m3h END) AS vazao_entrada,
                   MAX(CASE WHEN d.tipo = 'entrada' THEN d.valor_densidade END) AS densidade_entrada,
                   MAX(CASE WHEN d.tipo = 'saida' THEN d.vazao_m3h END) AS vazao_saida,
                   MAX(CASE WHEN d.tipo = 'saida' THEN d.valor_densidade END) AS densidade_saida
            FROM rdo_densidades d
            INNER JOIN rdo_mineracao r ON r.id = d.rdo_id";
    if ($dataInicial !== null && $dataFinal !== null) {
        $sql .= " WHERE r.data_rdo BETWEEN ? AND ?";
    }
    $sql .= " GROUP BY r.data_rdo, d.rdo_id, d.horario_amostra
              HAVING vazao_entrada > 0 AND densidade_entrada > 0
                 AND vazao_saida > 0 AND densidade_saida > 0
              ORDER BY r.data_rdo, d.rdo_id, d.horario_amostra";

    $stmt = $conn->prepare($sql);
    if ($dataInicial !== null && $dataFinal !== null) {
        $stmt->bind_param('ss', $dataInicial, $dataFinal);
    }
    $stmt->execute();
    $leituras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $acumulado = [];
    foreach ($leituras as $leitura) {
        $massaEntrada = (float)$leitura['vazao_entrada'] * (float)$leitura['densidade_entrada'];
        $massaSaida = (float)$leitura['vazao_saida'] * (float)$leitura['densidade_saida'];
        if ($massaEntrada <= 0 || $massaSaida <= 0 || empty($leitura['data_amostra'])) {
            continue;
        }

        $dia = (string)$leitura['data_amostra'];
        $acumulado[$dia]['soma'] = ($acumulado[$dia]['soma'] ?? 0.0) + ($massaSaida / $massaEntrada * 100);
        $acumulado[$dia]['quantidade'] = ($acumulado[$dia]['quantidade'] ?? 0) + 1;
    }

    $medias = [];
    foreach ($acumulado as $dia => $valores) {
        $medias[$dia] = $valores['soma'] / $valores['quantidade'];
    }

    return $medias;
}

function periodosRelatorioQualidade(): array
{
    return [
        'diario' => ['label' => 'Diário · hoje', 'dias' => 1],
        'semanal' => ['label' => 'Semanal · 7 dias', 'dias' => 7],
        'mensal' => ['label' => 'Mensal · 30 dias', 'dias' => 30],
        'trimestral' => ['label' => 'Trimestral · 90 dias', 'dias' => 90],
        'semestral' => ['label' => 'Semestral · 180 dias', 'dias' => 180],
        'anual' => ['label' => 'Anual · 365 dias', 'dias' => 365],
        'total' => ['label' => 'Todo o histórico', 'dias' => null],
    ];
}

function obterRelatorioQualidade(mysqli $conn, ?string $dataInicial, ?string $dataFinal): array
{
    $campos = camposQualidadePlanos();
    $selectMedias = [];
    foreach ($campos as $campo => $definicao) {
        $selectMedias[] = "AVG(`{$campo}`) AS `{$campo}`";
    }

    $sql = 'SELECT `data_amostra`, COUNT(*) AS quantidade_amostras, '
        . implode(', ', $selectMedias) . ' FROM `qualidade`';
    if ($dataInicial !== null && $dataFinal !== null) {
        $sql .= ' WHERE `data_amostra` BETWEEN ? AND ?';
    }
    $sql .= ' GROUP BY `data_amostra` ORDER BY `data_amostra`';

    $stmt = $conn->prepare($sql);
    if ($dataInicial !== null && $dataFinal !== null) {
        $stmt->bind_param('ss', $dataInicial, $dataFinal);
    }
    $stmt->execute();
    $mediasDiarias = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $recuperacaoInstrumentalDiaria = obterRecuperacaoInstrumentalDiaria(
        $conn,
        $dataInicial,
        $dataInicial !== null ? $dataFinal : null
    );
    $relatorio = [];
    foreach ($mediasDiarias as $dia) {
        $valoresDia = [];
        foreach ($campos as $campo => $definicao) {
            $valoresDia[$campo] = $dia[$campo] !== null ? (float)$dia[$campo] : null;
        }

        $recuperacaoInstrumental = $recuperacaoInstrumentalDiaria[$dia['data_amostra']] ?? null;
        $linha = [
            'data' => (string)$dia['data_amostra'],
            'data_label' => date('d/m/Y', strtotime($dia['data_amostra'])),
            'quantidade' => (int)$dia['quantidade_amostras'],
            'quimica' => [
                'alimentacao' => [],
                'concentrado' => [],
                'rejeito' => [],
            ],
            'recuperacao_teores' => calcularRecuperacaoMassicaTeores(
                $valoresDia['alimentacao_fe'] ?? null,
                $valoresDia['concentrado_fe'] ?? null,
                $valoresDia['rejeito_fe'] ?? null
            ),
            'recuperacao_instrumentos' => $recuperacaoInstrumental,
            'recuperacao_metalurgica' => calcularRecuperacaoMetalurgica(
                $recuperacaoInstrumental,
                $valoresDia['alimentacao_fe'] ?? null,
                $valoresDia['concentrado_fe'] ?? null
            ),
        ];

        foreach (['alimentacao', 'concentrado', 'rejeito'] as $fluxo) {
            foreach (array_keys($campos) as $campo) {
                if (strpos($campo, $fluxo . '_') === 0) {
                    $componente = substr($campo, strlen($fluxo) + 1);
                    $linha['quimica'][$fluxo][$componente] = $valoresDia[$campo];
                }
            }
        }
        $relatorio[] = $linha;
    }

    return $relatorio;
}

function calcularDistribuicaoQualidadeTurno(array $amostras, array $paradas, DateTimeImmutable $inicio, DateTimeImmutable $fim, float $vazao): array
{
    $resultado = [
        'high' => 0.0,
        'std' => 0.0,
        'low' => 0.0,
        'unclassified' => 0.0,
        'details' => ['high' => [], 'std' => [], 'low' => [], 'unclassified' => []],
    ];
    if ($fim <= $inicio) {
        return $resultado;
    }

    usort($amostras, static function (array $a, array $b): int {
        return $a['timestamp']->getTimestamp() <=> $b['timestamp']->getTimestamp();
    });
    $amostras = array_values(array_filter($amostras, static function (array $amostra) use ($inicio, $fim): bool {
        return $amostra['timestamp'] >= $inicio && $amostra['timestamp'] < $fim;
    }));

    $intervalosParada = [];
    foreach ($paradas as $parada) {
        $inicioParada = $parada['inicio'] > $inicio ? $parada['inicio'] : $inicio;
        $fimParada = $parada['fim'] < $fim ? $parada['fim'] : $fim;
        if ($inicioParada < $fimParada) {
            $intervalosParada[] = ['inicio' => $inicioParada, 'fim' => $fimParada];
        }
    }
    usort($intervalosParada, static function (array $a, array $b): int {
        return $a['inicio']->getTimestamp() <=> $b['inicio']->getTimestamp();
    });
    $paradasUnificadas = [];
    foreach ($intervalosParada as $intervalo) {
        $ultimo = count($paradasUnificadas) - 1;
        if ($ultimo >= 0 && $intervalo['inicio'] <= $paradasUnificadas[$ultimo]['fim']) {
            if ($intervalo['fim'] > $paradasUnificadas[$ultimo]['fim']) {
                $paradasUnificadas[$ultimo]['fim'] = $intervalo['fim'];
            }
        } else {
            $paradasUnificadas[] = $intervalo;
        }
    }

    $janelas = [];
    $cursor = $inicio;
    foreach ($amostras as $indice => $amostra) {
        $instante = $amostra['timestamp'];
        if ($instante > $cursor) {
            $janelas[] = [
                'inicio' => $cursor,
                'fim' => $instante,
                'teor' => null,
                'amostra' => null,
            ];
            $cursor = $instante;
        }
        $proxima = $amostras[$indice + 1]['timestamp'] ?? $fim;
        $fimJanela = $proxima < $fim ? $proxima : $fim;
        if ($fimJanela > $instante) {
            $janelas[] = [
                'inicio' => $instante,
                'fim' => $fimJanela,
                'teor' => $amostra['teor'],
                'amostra' => $instante,
            ];
        }
        $cursor = $fimJanela > $cursor ? $fimJanela : $cursor;
    }
    if ($cursor < $fim) {
        $janelas[] = [
            'inicio' => $cursor,
            'fim' => $fim,
            'teor' => null,
            'amostra' => null,
        ];
    }
    if (!$amostras) {
        $janelas = [[
            'inicio' => $inicio,
            'fim' => $fim,
            'teor' => null,
            'amostra' => null,
        ]];
    }

    foreach ($janelas as $janela) {
        $duracaoSegundos = $janela['fim']->getTimestamp() - $janela['inicio']->getTimestamp();
        $paradaSegundos = 0;
        foreach ($paradasUnificadas as $parada) {
            $sobreposicaoInicio = max($janela['inicio']->getTimestamp(), $parada['inicio']->getTimestamp());
            $sobreposicaoFim = min($janela['fim']->getTimestamp(), $parada['fim']->getTimestamp());
            if ($sobreposicaoInicio < $sobreposicaoFim) {
                $paradaSegundos += $sobreposicaoFim - $sobreposicaoInicio;
            }
        }

        $horasLiquidas = max(0, $duracaoSegundos - $paradaSegundos) / 3600;
        $volume = max(0, $vazao) * $horasLiquidas;
        $teor = $janela['teor'];
        $categoria = $teor === null
            ? 'unclassified'
            : ((float)$teor >= 62 ? 'high' : ((float)$teor >= 60 ? 'std' : 'low'));
        $resultado[$categoria] += $volume;
        $resultado['details'][$categoria][] = [
            'sample_time' => $janela['amostra'] instanceof DateTimeImmutable ? $janela['amostra'] : null,
            'start' => $janela['inicio'],
            'end' => $janela['fim'],
            'grade' => $teor,
            'stopped_minutes' => $paradaSegundos / 60,
            'volume' => $volume,
        ];
    }

    return $resultado;
}

function obterDistribuicaoProducaoQualidade(mysqli $conn, string $data, ?DateTimeImmutable $agora = null): array
{
    $distribuicao = [
        'high' => 0.0,
        'std' => 0.0,
        'low' => 0.0,
        'unclassified' => 0.0,
        'details' => ['high' => [], 'std' => [], 'low' => [], 'unclassified' => []],
    ];
    $agora = $agora ?? new DateTimeImmutable();

    $stmtProducao = $conn->prepare(
        'SELECT id, data_registro, turno, concentrado_m3, horas_totais_turno, hora_inicio_turno, hora_fim_turno
         FROM producao_mineracao WHERE data_registro = ? ORDER BY turno, id'
    );
    $stmtProducao->bind_param('s', $data);
    $stmtProducao->execute();
    $producoes = $stmtProducao->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtProducao->close();

    foreach ($producoes as $producao) {
        $horaInicioSalva = (string)($producao['hora_inicio_turno'] ?? '');
        $horaFimSalva = (string)($producao['hora_fim_turno'] ?? '');
        $horariosSalvosValidos = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $horaInicioSalva) === 1
            && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $horaFimSalva) === 1
            && substr($horaInicioSalva, 0, 5) !== substr($horaFimSalva, 0, 5);
        if ($horariosSalvosValidos) {
            $inicio = new DateTimeImmutable($data . ' ' . $horaInicioSalva);
            $fimProgramado = new DateTimeImmutable($data . ' ' . $horaFimSalva);
            if ($fimProgramado < $inicio) {
                $fimProgramado = $fimProgramado->modify('+1 day');
            }
        } else {
            $inicioTurno = in_array($producao['turno'], ['C', 'D'], true) ? '20:00:00' : '08:00:00';
            $inicio = new DateTimeImmutable($data . ' ' . $inicioTurno);
            $duracaoHoras = (float)($producao['horas_totais_turno'] ?? 0);
            $duracaoHoras = min(12.0, $duracaoHoras > 0 ? $duracaoHoras : 12.0);
            $fimProgramado = $inicio->modify('+' . (int)floor($duracaoHoras) . ' hours')
                ->modify('+' . (int)round(($duracaoHoras - floor($duracaoHoras)) * 60) . ' minutes');
        }
        $fim = $fimProgramado;
        if ($data === $agora->format('Y-m-d')) {
            $fim = $fimProgramado < $agora ? $fimProgramado : $agora;
        }
        if ($fim <= $inicio) {
            continue;
        }

        $dataFim = $fim->format('Y-m-d');
        $stmtAmostras = $conn->prepare(
            'SELECT data_amostra, hora_amostra, concentrado_fe
             FROM qualidade
             WHERE (data_amostra > ? OR (data_amostra = ? AND hora_amostra >= ?))
               AND (data_amostra < ? OR (data_amostra = ? AND hora_amostra < ?))
             ORDER BY data_amostra, hora_amostra, id'
        );
        $dataInicio = $inicio->format('Y-m-d');
        $horaInicio = $inicio->format('H:i:s');
        $horaFim = $fim->format('H:i:s');
        $stmtAmostras->bind_param('ssssss', $dataInicio, $dataInicio, $horaInicio, $dataFim, $dataFim, $horaFim);
        $stmtAmostras->execute();
        $registrosAmostras = $stmtAmostras->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtAmostras->close();

        $amostras = [];
        foreach ($registrosAmostras as $amostra) {
            $amostras[] = [
                'timestamp' => new DateTimeImmutable($amostra['data_amostra'] . ' ' . $amostra['hora_amostra']),
                'teor' => $amostra['concentrado_fe'] !== null ? (float)$amostra['concentrado_fe'] : null,
            ];
        }

        $stmtParadas = $conn->prepare(
            "SELECT p.hora_inicio,
                    COALESCE(NULLIF(p.horario_retomada, '00:00:00'), p.hora_termino) AS hora_fim
             FROM rdo_paradas p
             INNER JOIN rdo_mineracao r ON r.id = p.rdo_id
             WHERE r.data_rdo = ? AND r.turno = ?
               AND p.hora_inicio IS NOT NULL
               AND COALESCE(NULLIF(p.horario_retomada, '00:00:00'), p.hora_termino) IS NOT NULL"
        );
        $turno = (string)$producao['turno'];
        $stmtParadas->bind_param('ss', $data, $turno);
        $stmtParadas->execute();
        $registrosParadas = $stmtParadas->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtParadas->close();

        $paradas = [];
        $turnoAvancaDia = $fim->format('Y-m-d') !== $inicio->format('Y-m-d');
        $horaInicioTurno = $inicio->format('H:i:s');
        foreach ($registrosParadas as $parada) {
            $horaInicioParada = (string)$parada['hora_inicio'];
            $horaFimParada = (string)$parada['hora_fim'];
            $dataInicioParada = $data;
            $dataFimParada = $data;
            if ($turnoAvancaDia && $horaInicioParada < $horaInicioTurno) {
                $dataInicioParada = (new DateTimeImmutable($data))->modify('+1 day')->format('Y-m-d');
            }
            if ($turnoAvancaDia && ($horaFimParada < $horaInicioTurno || $horaFimParada < $horaInicioParada)) {
                $dataFimParada = (new DateTimeImmutable($data))->modify('+1 day')->format('Y-m-d');
            }
            $inicioParada = new DateTimeImmutable($dataInicioParada . ' ' . $horaInicioParada);
            $fimParada = new DateTimeImmutable($dataFimParada . ' ' . $horaFimParada);
            if ($fimParada <= $inicioParada) {
                continue;
            }
            $paradas[] = ['inicio' => $inicioParada, 'fim' => $fimParada];
        }

        $apuracao = calcularDistribuicaoQualidadeTurno(
            $amostras,
            $paradas,
            $inicio,
            $fim,
            (float)($producao['concentrado_m3'] ?? 0)
        );
        foreach (['high', 'std', 'low', 'unclassified'] as $categoria) {
            $distribuicao[$categoria] += $apuracao[$categoria];
            foreach ($apuracao['details'][$categoria] as $detalhe) {
                $distribuicao['details'][$categoria][] = array_merge($detalhe, [
                    'turno' => $turno,
                    'producao_id' => (int)$producao['id'],
                ]);
            }
        }
    }

    return $distribuicao;
}
