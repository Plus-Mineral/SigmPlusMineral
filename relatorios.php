<?php
require_once(__DIR__ . '/cfg/config.php');

// 1. CONFIGURAÇÕES TÉCNICAS (DIÂMETROS ESPECÍFICOS EM METROS)
$D_BA01      = 0.400; // Bomba de Alimentação
$D_BP01      = 0.350; // Bomba de Polpa 01
$D_BP02      = 0.380; // Bomba de Polpa 02 (Exemplo de diâmetro diferente)
$D_BP03      = 0.350; // Bomba de Polpa 03
$D_CORREIA   = 0.500; // Tambor de Acionamento
$D_VIBRATORIO = 0.220; // Eixo excêntrico

if (!function_exists('calcularVelocidadePeriferica')) {
    function calcularVelocidadePeriferica($rpm, $diametro) {
        if (!$rpm || $rpm <= 0) return 0;
        return (pi() * $diametro * $rpm) / 60;
    }
}

function getStatusCorMs($ms) {
    if ($ms <= 0) return 'text-muted';
    if ($ms > 25) return 'text-danger';
    if ($ms > 20) return 'text-warning';
    return 'text-success';
}

// 3. FILTROS AVANÇADOS
$filtro_periodo = $_GET['periodo'] ?? 'custom';
$turno_selecionado = $_GET['filtro_turno'] ?? '';

switch ($filtro_periodo) {
    case 'hoje':
        $data_inicio = date('Y-m-d');
        $data_fim = date('Y-m-d');
        break;
    case 'semana':
        $data_inicio = date('Y-m-d', strtotime('monday this week'));
        $data_fim = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'mes':
        $data_inicio = date('Y-m-01');
        $data_fim = date('Y-m-t');
        break;
    default: // custom ou fallback
        $data_inicio = $_GET['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
        $data_fim    = $_GET['data_fim'] ?? date('Y-m-d');
        break;
}

// Ajuste da Query Principal para incluir filtro de Turno
$query = "SELECT p.*, u.nome_completo AS operador 
          FROM producao_mineracao p 
          LEFT JOIN usuarios u ON p.operador_id = u.id 
          WHERE p.data_registro BETWEEN ? AND ?";

if ($turno_selecionado) {
    $query .= " AND p.turno = ?";
}
$query .= " ORDER BY p.data_registro DESC, p.turno ASC";

$stmt = $conn->prepare($query);

if ($turno_selecionado) {
    $stmt->bind_param("sss", $data_inicio, $data_fim, $turno_selecionado);
} else {
    $stmt->bind_param("ss", $data_inicio, $data_fim);
}
$stmt->execute();
$result = $stmt->get_result();

// 4. LÓGICA DE QUALIDADE CRONOLÓGICA (CORREÇÃO PARA 00:00:00)
function calcularVolumesCronologicos($conn, $data, $turno, $m3_hora_base, $h_total_turno) {
    $volumes = ['high' => 0, 'std' => 0, 'low' => 0, 'total_paradas' => 0];
    
    $sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
    $stmt_q = $conn->prepare($sql_q);
    $stmt_q->bind_param("s", $data);
    $stmt_q->execute();
    $amostras = $stmt_q->get_result()->fetch_all(MYSQLI_ASSOC);

    $inicio_turno_str = $data . ' 08:00:00'; 
    $tempo_atual = strtotime($inicio_turno_str);
    $fim_turno = $tempo_atual + ($h_total_turno * 3600);

    if (empty($amostras)) {
        $volumes['low'] = $m3_hora_base * $h_total_turno;
        return $volumes;
    }

    foreach ($amostras as $am) {
    $hora_amostra = strtotime($data . ' ' . $am['hora_amostra']);
    $fim_janela = min($hora_amostra, $fim_turno);
    
    if ($fim_janela > $tempo_atual) {
        $horas_na_janela = ($fim_janela - $tempo_atual) / 3600;
        
        // 1. BUSCAR TODAS AS PARADAS QUE OCORRERAM NESTA JANELA
        $sql_p = "SELECT p.hora_inicio, 
                         CASE 
                            WHEN p.horario_retomada IS NULL OR p.horario_retomada = '00:00:00' THEN p.hora_termino 
                            ELSE p.horario_retomada 
                         END as hora_fim_real
                  FROM rdo_paradas p 
                  JOIN rdo_mineracao r ON p.rdo_id = r.id 
                  WHERE r.data_rdo = ? AND r.turno = ? 
                  AND p.hora_inicio < ? 
                  AND (CASE WHEN p.horario_retomada = '00:00:00' THEN p.hora_termino ELSE p.horario_retomada END) > ?
                  ORDER BY p.hora_inicio ASC";
        
        $st_p = $conn->prepare($sql_p);
        $h_fim_sql = date('H:i:s', $fim_janela);
        $h_ini_sql = date('H:i:s', $tempo_atual);
        $st_p->bind_param("ssss", $data, $turno, $h_fim_sql, $h_ini_sql);
        $st_p->execute();
        $res_p = $st_p->get_result();

        $intervalos = [];
        while($row = $res_p->fetch_assoc()) {
            // Garantir que o intervalo de parada fique restrito aos limites da janela atual
            $start = max(strtotime($data . ' ' . $row['hora_inicio']), $tempo_atual);
            $end = min(strtotime($data . ' ' . $row['hora_fim_real']), $fim_janela);
            if ($start < $end) {
                $intervalos[] = ['start' => $start, 'end' => $end];
            }
        }

        // 2. MESCLAR INTERVALOS SOBREPOSTOS (Algoritmo de Merge)
        $min_parados = 0;
        if (!empty($intervalos)) {
            usort($intervalos, function($a, $b) { return $a['start'] <=> $b['start']; });
            
            $merged = [];
            $current = $intervalos[0];
            
            for ($i = 1; $i < count($intervalos); $i++) {
                if ($intervalos[$i]['start'] <= $current['end']) {
                    // Há sobreposição, expande o fim do intervalo atual se necessário
                    $current['end'] = max($current['end'], $intervalos[$i]['end']);
                } else {
                    // Não há sobreposição, salva o anterior e começa um novo
                    $merged[] = $current;
                    $current = $intervalos[$i];
                }
            }
            $merged[] = $current;

            // 3. CALCULAR TOTAL DE MINUTOS SEM REPETIÇÃO
            foreach ($merged as $m) {
                $min_parados += ($m['end'] - $m['start']) / 60;
            }
        }

        $volumes['total_paradas'] += $min_parados;
        $vol_liquido = ($m3_hora_base * $horas_na_janela) - (($min_parados / 60) * $m3_hora_base);
        
        $teor = $am['concentrado_fe'];
        $cat = ($teor >= 62) ? 'high' : (($teor >= 60) ? 'std' : 'low');
        
        if ($vol_liquido > 0) $volumes[$cat] += $vol_liquido;
        $tempo_atual = $fim_janela;
    }
}

    // Processamento da sobra do turno (pós última amostra)
    if ($tempo_atual < $fim_turno) {
        $horas_restantes = ($fim_turno - $tempo_atual) / 3600;
        $teor_final = end($amostras)['concentrado_fe'];
        $cat = ($teor_final >= 62) ? 'high' : (($teor_final >= 60) ? 'std' : 'low');
        
        $h_fim_sql = date('H:i:s', $fim_turno);
        $h_ini_sql = date('H:i:s', $tempo_atual);
        
        $st_p->bind_param("ssss", $data, $turno, $h_fim_sql, $h_ini_sql);
        $st_p->execute();
        $min_parados = $st_p->get_result()->fetch_row()[0] ?? 0;
        $volumes['total_paradas'] += $min_parados;

        $vol_final = ($m3_hora_base * $horas_restantes) - (($min_parados / 60) * $m3_hora_base);
        if ($vol_final > 0) $volumes[$cat] += $vol_final;
    }

    return $volumes;
}

// 5. QUERY PRINCIPAL
$query = "SELECT p.*, u.nome_completo AS operador 
          FROM producao_mineracao p 
          LEFT JOIN usuarios u ON p.operador_id = u.id 
          WHERE p.data_registro BETWEEN ? AND ? 
          ORDER BY p.data_registro DESC, p.turno ASC";

$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $data_inicio, $data_fim);
$stmt->execute();
$result = $stmt->get_result();

$rows = [];
$stats_turno = [
    'A' => ['high' => 0, 'std' => 0, 'low' => 0],
    'B' => ['high' => 0, 'std' => 0, 'low' => 0],
    'C' => ['high' => 0, 'std' => 0, 'low' => 0],
    'D' => ['high' => 0, 'std' => 0, 'low' => 0]
];
$total_periodo = ['high' => 0, 'std' => 0, 'low' => 0];

while($row = $result->fetch_assoc()) {
    $h_turno = ($row['horas_totais_turno'] > 0) ? $row['horas_totais_turno'] : 12;
    $v_qualidade = calcularVolumesCronologicos($conn, $row['data_registro'], $row['turno'], $row['concentrado_m3'], $h_turno);
    
    $row['v_high'] = $v_qualidade['high'];
    $row['v_std']  = $v_qualidade['std'];
    $row['v_low']  = $v_qualidade['low'];
    $row['min_paradas'] = $v_qualidade['total_paradas'];
    $row['vol_conc'] = $row['v_high'] + $row['v_std'] + $row['v_low'];
    
    $row['df'] = ($h_turno > 0) ? (($row['vol_conc'] / $row['concentrado_m3']) / $h_turno) * 100 : 0;

    if(isset($stats_turno[$row['turno']])) {
        $stats_turno[$row['turno']]['high'] += $row['v_high'];
        $stats_turno[$row['turno']]['std']  += $row['v_std'];
        $stats_turno[$row['turno']]['low']  += $row['v_low'];
    }

    $total_periodo['high'] += $row['v_high'];
    $total_periodo['std']  += $row['v_std'];
    $total_periodo['low']  += $row['v_low'];

    
$row['ms_ba']   = calcularVelocidadePeriferica($row['ba_01_rpm'], $D_BA01);
$row['ms_bp1']  = calcularVelocidadePeriferica($row['bp_01_rpm'], $D_BP01);
$row['ms_bp2']  = calcularVelocidadePeriferica($row['bp_02_rpm'], $D_BP02);
$row['ms_bp3']  = calcularVelocidadePeriferica($row['bp_03_rpm'] ?? 0, $D_BP03);
$row['ms_corr'] = calcularVelocidadePeriferica($row['correia_rpm'] ?? 0, $D_CORREIA);
$row['ms_vibr'] = calcularVelocidadePeriferica($row['vibratorio_rpm'] ?? 0, $D_VIBRATORIO);

    $rows[] = $row;
}

// ... (mantenha todo o seu código PHP inicial de cálculos e queries) ...

// Adicione esta lógica para capturar as preferências do relatório
$visibilidade = $_GET['show'] ?? ['data', 'paradas', 'high', 'std', 'low', 'total', 'df', 'graficos'];
function exibir($campo, $array) { return in_array($campo, $array); }

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório Master | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { --plus-dark: #0f172a; --high-grade: #198754; --std-grade: #ffc107; --low-grade: #dc3545; }
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; font-size: 0.82rem; }
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table thead th { background: var(--plus-dark); color: white; text-transform: uppercase; font-size: 0.65rem; padding: 12px; }
        .section-title { border-left: 4px solid var(--plus-dark); padding-left: 10px; font-weight: bold; margin: 20px 0 10px 0; }
        
        /* Estilos de Impressão e Relatório */
        @media print { 
            .no-print { display: none !important; } 
            body { background-color: white !important; }
            .card { box-shadow: none !important; border: 1px solid #eee !important; }
            .container-fluid { padding: 0 !important; }
        }
        .config-panel { background: #f1f5f9; border-radius: 8px; padding: 15px; border: 1px dashed #cbd5e1; }
    </style>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="container-fluid py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Relatório de Apresentação</h4>
            <small class="text-muted">Configure os dados antes de imprimir para o cliente ou gerência</small>
        </div>
        <div class="d-flex gap-2">
            
            <button onclick="window.print()" class="btn btn-dark btn-sm">
                <i class="bi bi-printer me-1"></i> Gerar PDF
            </button>
            <a href="dashboard.php" class="btn btn-outline-dark btn-sm">Voltar</a>
        </div>
    </div>
	
	<div class="card p-3 mb-4 no-print shadow-sm border-0">
    <form method="GET" class="row g-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label fw-bold">Período</label>
            <select name="periodo" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="custom" <?= $filtro_periodo == 'custom' ? 'selected' : '' ?>>Personalizado</option>
                <option value="hoje" <?= $filtro_periodo == 'hoje' ? 'selected' : '' ?>>Hoje</option>
                <option value="semana" <?= $filtro_periodo == 'semana' ? 'selected' : '' ?>>Esta Semana</option>
                <option value="mes" <?= $filtro_periodo == 'mes' ? 'selected' : '' ?>>Este Mês</option>
            </select>
        </div>

        <div class="col-md-2 <?= $filtro_periodo != 'custom' ? 'opacity-50' : '' ?>">
            <label class="form-label fw-bold">De:</label>
            <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= $data_inicio ?>">
        </div>
        <div class="col-md-2 <?= $filtro_periodo != 'custom' ? 'opacity-50' : '' ?>">
            <label class="form-label fw-bold">Até:</label>
            <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= $data_fim ?>">
        </div>

        <div class="col-md-2">
            <label class="form-label fw-bold">Turno</label>
            <select name="filtro_turno" class="form-select form-select-sm">
                <option value="">Todos os Turnos</option>
                <?php foreach(['A', 'B', 'C', 'D'] as $t): ?>
                    <option value="<?= $t ?>" <?= $turno_selecionado == $t ? 'selected' : '' ?>>Turno <?= $t ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm w-100">
                <i class="bi bi-filter"></i> Filtrar Dados
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#configRelatorio">
                <i class="bi bi-gear"></i> Colunas
            </button>
        </div>
    </form>
</div>

    <div class="collapse no-print mb-4" id="configRelatorio">
        <div class="config-panel">
            <h6 class="fw-bold mb-3"><i class="bi bi-eye-fill me-2"></i>O que deseja mostrar neste relatório?</h6>
            <form method="GET" class="row g-3">
                <input type="hidden" name="data_inicio" value="<?= $data_inicio ?>">
                <input type="hidden" name="data_fim" value="<?= $data_fim ?>">
                
                <div class="col-md-10">
                    <div class="d-flex flex-wrap gap-3">
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="graficos" <?= exibir('graficos', $visibilidade) ? 'checked' : '' ?>> Gráficos</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="paradas" <?= exibir('paradas', $visibilidade) ? 'checked' : '' ?>> Paradas</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="high" <?= exibir('high', $visibilidade) ? 'checked' : '' ?>> 62%</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="std" <?= exibir('std', $visibilidade) ? 'checked' : '' ?>> 60% - 62%</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="low" <?= exibir('low', $visibilidade) ? 'checked' : '' ?>> - 60%</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="df" <?= exibir('df', $visibilidade) ? 'checked' : '' ?>> Disponibilidade (DF)</label>
                        <label class="form-check-label me-2"><input type="checkbox" name="show[]" value="parametros" <?= exibir('parametros', $visibilidade) ? 'checked' : '' ?>> Botão Parâmetros</label>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <button type="submit" class="btn btn-success btn-sm w-100">Atualizar Vista</button>
                </div>
            </form>
        </div>
    </div>

    <?php if(exibir('graficos', $visibilidade)): ?>
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card h-100 p-3">
                <h6 class="fw-bold mb-3"><i class="bi bi-grid-3x3-gap me-2"></i>Volume por Turno e Qualidade (m³)</h6>
                <div style="height: 250px;"><canvas id="chartTurnosAgrupado"></canvas></div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100 p-3">
                <h6 class="fw-bold mb-3"><i class="bi bi-trophy-fill me-2"></i>Total Produzido (m³)</h6>
                <div style="height: 250px;"><canvas id="chartTotalQualidade"></canvas></div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <h6 class="section-title">DETALHAMENTO DE PRODUÇÃO</h6>
    <div class="card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="text-center">
                        <th>Data/Turno</th>
                        <th>Paradas</th>
                        <th>+ 62% (m³)</th>
                        <th>60% - 62% (m³)</th>
                        <th>- 60% (m³)</th>
                        <th>Total Real</th>
                        <th>DF%</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($rows as $idx => $r): ?>
                    <tr class="text-center">
                        <td><strong><?= date('d/m', strtotime($r['data_registro'])) ?></strong> <small class="text-muted">T-<?= $r['turno'] ?></small></td>
                        <td class="text-danger"><?= $r['min_paradas'] ?> min</td>
                        <td class="fw-bold text-success"><?= number_format($r['v_high'], 1) ?></td>
                        <td class="fw-bold text-warning"><?= number_format($r['v_std'], 1) ?></td>
                        <td class="fw-bold text-danger"><?= number_format($r['v_low'], 1) ?></td>
                        <td class="bg-light fw-bold"><?= number_format($r['vol_conc'], 1) ?></td>
                        <td><?= number_format($r['df'], 0) ?>%</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#modal-<?= $idx ?>">
                                <i class="bi bi-eye"></i> Parâmetros
                            </button>
                        </td>
                    </tr>

                  <div class="modal fade" id="modal-<?= $idx ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg border-0">
        <div class="modal-content shadow-lg">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title d-flex align-items-center">
                    <i class="bi bi-speedometer2 me-2"></i>
                    Parâmetros de Engenharia | <?= date('d/m', strtotime($r['data_registro'])) ?> (Turno <?= $r['turno'] ?>)
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light p-4">
                
                <div class="d-flex align-items-center mb-3">
                    <div class="bg-primary p-1 rounded me-2"></div>
                    <span class="fw-bold text-dark" style="font-size: 0.75rem; letter-spacing: 1px;">SISTEMA DE BOMBEAMENTO (RPM → m/s)</span>
                </div>

                

                <div class="row g-3 mb-4">
                    <div class="col-md-3 col-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-2 text-center">
                                <small class="text-muted fw-bold d-block mb-1">BA 01</small>
                                <span class="d-block fs-5 fw-bold"><?= $r['ba_01_rpm'] ?></span>
                                <small class="text-muted">RPM</small>
                                <div class="mt-2 py-1 rounded bg-success-subtle text-success fw-bold" style="font-size: 0.7rem;">
                                    <?= number_format($r['ms_ba'], 2) ?> m/s
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-2 text-center">
                                <small class="text-muted fw-bold d-block mb-1">BP 01</small>
                                <span class="d-block fs-5 fw-bold"><?= $r['bp_01_rpm'] ?></span>
                                <small class="text-muted">RPM</small>
                                <div class="mt-2 py-1 rounded bg-primary-subtle text-primary fw-bold" style="font-size: 0.7rem;">
                                    <?= number_format($r['ms_bp1'], 2) ?> m/s
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-2 text-center">
                                <small class="text-muted fw-bold d-block mb-1">BP 02</small>
                                <span class="d-block fs-5 fw-bold"><?= $r['bp_02_rpm'] ?></span>
                                <small class="text-muted">RPM</small>
                                <div class="mt-2 py-1 rounded bg-primary-subtle text-primary fw-bold" style="font-size: 0.7rem;">
                                    <?= number_format($r['ms_bp2'], 2) ?> m/s
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-2 text-center">
                                <small class="text-muted fw-bold d-block mb-1">BP 03</small>
                                <span class="d-block fs-5 fw-bold"><?= $r['bp_03_rpm'] ?? 0 ?></span>
                                <small class="text-muted">RPM</small>
                                <div class="mt-2 py-1 rounded bg-primary-subtle text-primary fw-bold" style="font-size: 0.7rem;">
                                    <?= number_format($r['ms_bp3'], 2) ?> m/s
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center mb-3">
                    <div class="bg-warning p-1 rounded me-2"></div>
                    <span class="fw-bold text-dark" style="font-size: 0.75rem; letter-spacing: 1px;">MECÂNICA E VIBRAÇÃO</span>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-3 border-start border-warning border-4 rounded">
                                <small class="text-muted fw-bold d-block">CORREIA</small>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fs-5 fw-bold"><?= $r['correia_rpm'] ?? 0 ?> <small class="text-muted" style="font-size: 0.6rem;">RPM</small></span>
                                    <span class="text-warning fw-bold"><?= number_format($r['ms_corr'], 2) ?> m/s</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-3 border-start border-info border-4 rounded">
                                <small class="text-muted fw-bold d-block">VIBRATÓRIO</small>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fs-5 fw-bold"><?= $r['vibratorio_rpm'] ?? 0 ?> <small class="text-muted" style="font-size: 0.6rem;">RPM</small></span>
                                    <span class="text-info fw-bold"><?= number_format($r['ms_vibr'], 2) ?> m/s</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm text-center bg-white">
                            <div class="card-body p-3">
                                <small class="text-muted fw-bold d-block mb-1">AMPLITUDE</small>
                                <span class="fs-4 fw-bold text-secondary"><?= number_format($r['amplitude_vibratorio'] ?? 0, 2) ?></span>
                                <small class="fw-bold">mm</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 p-3 rounded bg-white border d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-muted d-block">Operador</small>
                        <span class="fw-bold"><?= $r['operador'] ?></span>
                    </div>
                    <div class="text-end">
                        <small class="text-muted d-block">Eficiência do Turno (DF)</small>
                        <span class="badge bg-<?= $r['df'] >= 90 ? 'success' : 'danger' ?> px-3 py-2 fs-6"><?= number_format($r['df'], 1) ?>%</span>
                    </div>
                </div>

            </div>
        </div>
		
    </div>
	
</div>
                    <?php endforeach; ?>
                </tbody>
            </table>
			<div class="d-none d-print-block mt-5">
        <div class="row text-center border-top pt-4">
            <div class="col-6">
                <div style="height: 60px;"></div>
                <hr class="mx-5">
                <small>Responsável Técnico - Plus Mineral</small>
            </div>
            <div class="col-6">
                <div style="height: 60px;"></div>
                <hr class="mx-5">
                <small>Validação do Cliente</small>
            </div>
        </div>
    </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Gráfico 1: Agrupado por Turno
new Chart(document.getElementById('chartTurnosAgrupado'), {
    type: 'bar',
    data: {
        labels: ['T-A', 'T-B', 'T-C', 'T-D'],
        datasets: [
            { label: 'High', data: [<?= $stats_turno['A']['high'] ?>, <?= $stats_turno['B']['high'] ?>, <?= $stats_turno['C']['high'] ?>, <?= $stats_turno['D']['high'] ?>], backgroundColor: '#198754' },
            { label: 'Std', data: [<?= $stats_turno['A']['std'] ?>, <?= $stats_turno['B']['std'] ?>, <?= $stats_turno['C']['std'] ?>, <?= $stats_turno['D']['std'] ?>], backgroundColor: '#ffc107' },
            { label: 'Low', data: [<?= $stats_turno['A']['low'] ?>, <?= $stats_turno['B']['low'] ?>, <?= $stats_turno['C']['low'] ?>, <?= $stats_turno['D']['low'] ?>], backgroundColor: '#dc3545' }
        ]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
});

// Gráfico 2: Total Qualidade
new Chart(document.getElementById('chartTotalQualidade'), {
    type: 'bar',
    data: {
        labels: ['High', 'Standard', 'Low'],
        datasets: [{
            data: [<?= $total_periodo['high'] ?>, <?= $total_periodo['std'] ?>, <?= $total_periodo['low'] ?>],
            backgroundColor: ['#198754', '#ffc107', '#dc3545'],
            borderRadius: 5
        }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
});
</script>
</body>
</html>