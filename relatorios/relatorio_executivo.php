<?php
/**
 * SIGM MASTER - RELATÓRIO DE PERFORMANCE INTEGRADO
 * Versão 3.1 - Full Build (Engenharia + Financeiro)
 */
require_once('../auth.php');
checkPageAccess($acesso_gerencial); 
require_once(__DIR__ . '/../cfg/config.php');

// 1. CONFIGURAÇÕES TÉCNICAS (DIÂMETROS EM METROS)
$D_BA01       = 0.400; 
$D_BP01       = 0.350; 
$D_BP02       = 0.380; 
$D_BP03       = 0.350; 
$D_CORREIA    = 0.500; // Tambor de Acionamento
$D_VIBRATORIO = 0.220; // Eixo excêntrico
$limiteCritico = 25.00;
$hoje         = date('Y-m-d');
$mes_atual    = date('m');
$ano_atual    = date('Y');

if (!function_exists('calcularVelocidadePeriferica')) {
    function calcularVelocidadePeriferica($rpm, $diametro) {
        if (!$rpm || $rpm <= 0) return 0;
        return (pi() * $diametro * $rpm) / 60;
    }
}

// 2. FILTROS DE TEMPO
$filtro_periodo = $_GET['periodo'] ?? 'semana';
$turno_selecionado = $_GET['filtro_turno'] ?? '';

switch ($filtro_periodo) {
    case 'hoje':   $data_inicio = $data_fim = date('Y-m-d'); break;
    case 'mes':    $data_inicio = date('Y-m-01'); $data_fim = date('Y-m-t'); break;
    case 'semana': 
        $data_inicio = date('Y-m-d', strtotime('monday this week'));
        $data_fim = date('Y-m-d', strtotime('sunday this week'));
        break;
    default:
        $data_inicio = $_GET['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
        $data_fim    = $_GET['data_fim'] ?? date('Y-m-d');
        break;
}

// 3. LÓGICA DE PROCESSAMENTO CRONOLÓGICO
function calcularVolumesCronologicos($conn, $data, $turno, $m3_hora_base, $h_total_turno) {
    $volumes = ['high' => 0, 'std' => 0, 'low' => 0, 'total_paradas' => 0];
    $sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
    $st_q = $conn->prepare($sql_q);
    $st_q->bind_param("s", $data);
    $st_q->execute();
    $amostras = $st_q->get_result()->fetch_all(MYSQLI_ASSOC);

    $inicio_turno_str = $data . ' 08:00:00'; 
    $tempo_atual = strtotime($inicio_turno_str);
    $fim_turno = $tempo_atual + ($h_total_turno * 3600);

    if (empty($amostras)) {
        $volumes['low'] = $m3_hora_base * $h_total_turno;
        return $volumes;
    }

    foreach ($amostras as $am) {
        $hora_am_timestamp = strtotime($data . ' ' . $am['hora_amostra']);
        $fim_janela = min($hora_am_timestamp, $fim_turno);
        
        if ($fim_janela > $tempo_atual) {
            $horas_na_janela = ($fim_janela - $tempo_atual) / 3600;
            $sql_p = "SELECT hora_inicio, COALESCE(NULLIF(horario_retomada, '00:00:00'), hora_termino) as h_fim 
                      FROM rdo_paradas p JOIN rdo_mineracao r ON p.rdo_id = r.id 
                      WHERE r.data_rdo = ? AND r.turno = ? AND p.hora_inicio < ? AND 
                      (COALESCE(NULLIF(p.horario_retomada, '00:00:00'), p.hora_termino)) > ?";
            
            $st_p = $conn->prepare($sql_p);
            $h_fim_sql = date('H:i:s', $fim_janela);
            $h_ini_sql = date('H:i:s', $tempo_atual);
            $st_p->bind_param("ssss", $data, $turno, $h_fim_sql, $h_ini_sql);
            $st_p->execute();
            $res_p = $st_p->get_result();

            $min_parados_janela = 0;
            while($p = $res_p->fetch_assoc()) {
                $p_start = max(strtotime($data . ' ' . $p['hora_inicio']), $tempo_atual);
                $p_end   = min(strtotime($data . ' ' . $p['h_fim']), $fim_janela);
                if ($p_start < $p_end) $min_parados_janela += ($p_end - $p_start) / 60;
            }

            $vol_liquido = ($m3_hora_base * $horas_na_janela) - (($min_parados_janela / 60) * $m3_hora_base);
            $cat = ($am['concentrado_fe'] >= 62) ? 'high' : (($am['concentrado_fe'] >= 60) ? 'std' : 'low');
            $volumes[$cat] += max(0, $vol_liquido);
            $volumes['total_paradas'] += $min_parados_janela;
            $tempo_atual = $fim_janela;
        }
    }
    return $volumes;
}

// 4. EXECUÇÃO DA QUERY PRINCIPAL
$query = "SELECT p.*, u.nome_completo AS operador FROM producao_mineracao p 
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
$stats_turno = ['A'=>['high'=>0,'std'=>0,'low'=>0], 'B'=>['high'=>0,'std'=>0,'low'=>0], 'C'=>['high'=>0,'std'=>0,'low'=>0], 'D'=>['high'=>0,'std'=>0,'low'=>0]];
$total_geral = ['high'=>0,'std'=>0,'low'=>0];

while($r = $result->fetch_assoc()) {
    $v = calcularVolumesCronologicos($conn, $r['data_registro'], $r['turno'], $r['concentrado_m3'], $r['horas_totais_turno'] ?: 12);
    $r['v_high'] = $v['high']; $r['v_std'] = $v['std']; $r['v_low'] = $v['low'];
    $r['min_paradas'] = $v['total_paradas'];
    $r['total_m3'] = $v['high'] + $v['std'] + $v['low'];
    $r['df'] = ($r['total_m3'] > 0) ? (($r['total_m3'] / $r['concentrado_m3']) / ($r['horas_totais_turno'] ?: 12)) * 100 : 0;

    if(isset($stats_turno[$r['turno']])) {
        $stats_turno[$r['turno']]['high'] += $v['high'];
        $stats_turno[$r['turno']]['std']  += $v['std'];
        $stats_turno[$r['turno']]['low']  += $v['low'];
    }
    $total_geral['high'] += $v['high']; $total_geral['std'] += $v['std']; $total_geral['low'] += $v['low'];

    // Engenharia
    $r['ms_ba']   = calcularVelocidadePeriferica($r['ba_01_rpm'], $D_BA01);
    $r['ms_bp1']  = calcularVelocidadePeriferica($r['bp_01_rpm'], $D_BP01);
    $r['ms_bp2']  = calcularVelocidadePeriferica($r['bp_02_rpm'], $D_BP02);
    $r['ms_bp3']  = calcularVelocidadePeriferica($r['bp_03_rpm'], $D_BP03);
    $r['ms_corr'] = calcularVelocidadePeriferica($r['correia_rpm'] ?? 0, $D_CORREIA);
    $r['ms_vib']  = calcularVelocidadePeriferica($r['vibratorio_rpm'] ?? 0, $D_VIBRATORIO);
    $rows[] = $r;
}

// 5. METAS E FINANCEIRO
$metas_res = $conn->query("SELECT * FROM metas_producao");
$metas_config = []; $precos_config = [];
while($m = $metas_res->fetch_assoc()) { 
    $metas_config[$m['tipo']] = $m['valor_m3']; 
    $precos_config[$m['tipo']] = $m['preco_m3'];
}
$meta_referencia = $metas_config[$filtro_periodo] ?? ($metas_config['semana'] ?? 1);
$percentual_atingimento = ($meta_referencia > 0) ? (array_sum($total_geral) / $meta_referencia) * 100 : 0;

$ganho_high = $total_geral['high'] * ($precos_config['high'] ?? 0);
$ganho_std  = $total_geral['std']  * ($precos_config['std'] ?? 0);
$ganho_low  = $total_geral['low']  * ($precos_config['low'] ?? 0);
$ganho_total = $ganho_high + $ganho_std + $ganho_low;

// -------------------------------------------------------------------------
// 2. FUNÇÕES DE PROCESSAMENTO (LÓGICA UNIFICADA)
// -------------------------------------------------------------------------

/**
 * Processa paradas separando Operação (P1), Itaminas (P2) e Manutenção (HM)
 * HM afeta a DF, enquanto P1 e P2 são perdas de Utilização.
 */
function processarParadasUnificadas($result_set) {
    $dados = [
        'p1' => 0,          // Perdas Internas (Operação)
        'p2' => 0,          // Perdas Externas (Itaminas)
        'hm' => 0,          // Horas de Manutenção (Mec/Eletr)
        'manut_para_df' => 0, // Tempo real que parou a máquina (descontando sobreposições se houver)
        'mecanica' => 0, 'eletrica' => 0, 'processo' => 0,
        'mecanica_aprov' => 0, 'eletrica_aprov' => 0, 'processo_aprov' => 0
    ];
    
    $manutencoes = [];
    $janelas_itaminas = [];

    while ($row = $result_set->fetch_assoc()) {
        $minutos = (int)$row['real_min'];
        $area = mb_strtolower($row['area'] ?? '', 'UTF-8');
        
        $h_ini = strtotime($row['hora_inicio']);
        $h_fim = (!empty($row['horario_retomada']) && $row['horario_retomada'] !== '00:00:00') 
                 ? strtotime($row['horario_retomada']) 
                 : strtotime($row['hora_termino']);

        // 1. Identifica Perdas Externas (P2 - Itaminas)
        if (strpos($area, 'itaminas') !== false) {
            $dados['p2'] += $minutos;
            $janelas_itaminas[] = ['ini' => $h_ini, 'fim' => $h_fim];
        } 
        // 2. Identifica Manutenção (HM)
        elseif (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false || 
                strpos($area, 'eletrica') !== false || strpos($area, 'elétrica') !== false) {
            
            $cat = (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false) ? 'mecanica' : 'eletrica';
            
            $dados['hm'] += $minutos;
            $dados[$cat] += $minutos;
            $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => $cat];
            
            // Impacto na DF (Tempo cronológico da parada)
            if ($h_fim > $h_ini) {
                $dados['manut_para_df'] += ($h_fim - $h_ini) / 60;
            }
        }
        // 3. Identifica Perdas Internas/Operação (P1)
        else {
            // Se for 'processo' ou qualquer outra área operacional (ex: demora pra descer)
            $dados['p1'] += $minutos;
            if (strpos($area, 'processo') !== false) {
                $dados['processo'] += $minutos;
                $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => 'processo'];
            }
        }
    }

    // 4. Cálculo de Aproveitamento HM dentro de janelas Itaminas
    foreach ($manutencoes as $m) {
        foreach ($janelas_itaminas as $j) {
            $overlap_ini = max($m['ini'], $j['ini']);
            $overlap_fim = min($m['fim'], $j['fim']);

            if ($overlap_ini < $overlap_fim) {
                $dados[$m['cat'] . '_aprov'] += ($overlap_fim - $overlap_ini) / 60;
            }
        }
    }
    return $dados;
}
// -------------------------------------------------------------------------
// 5. INDICADORES DO PERÍODO SELECIONADO (FILTRO)
// -------------------------------------------------------------------------
$per_dias_sel = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 7;
$per_data_ini = date('Y-m-d', strtotime("-$per_dias_sel days"));

// Cálculo de horas calendário (evitando o erro de zerar se for dia novo)
$per_min_cal = 0;
for ($i = 0; $i < $per_dias_sel; $i++) {
    $data_check = date('Y-m-d', strtotime("-$i days"));
    if ($data_check < $hoje) {
        $per_min_cal += 720; // 12h fixas para dias passados
    } else {
        $hora = date('H:i');
        $limite = ($hora > "20:00") ? "20:00" : ($hora < "08:00" ? "08:00" : $hora);
        $diff = (new DateTime("08:00"))->diff(new DateTime($limite));
        $per_min_cal += ($diff->h * 60) + $diff->i;
    }
}

// 1. Executa a Query do Período
$sql_per = "SELECT p.* FROM rdo_paradas p 
            INNER JOIN rdo_mineracao r ON p.rdo_id = r.id 
            WHERE r.data_rdo BETWEEN '$per_data_ini' AND '$hoje'
            ORDER BY r.data_rdo DESC";

// 2. Processa os dados primeiro
$per_res = processarParadasUnificadas($conn->query($sql_per));

// 3. Agora calcula os percentuais (Com a soma do HM corrigida)
if ($per_min_cal > 0) {
    // SOMA DAS MANUTENÇÕES (Mecânica + Elétrica)
    $total_minutos_hm = $per_res['mecanica'] + $per_res['eletrica'];
    
    // Percentual principal em VERMELHO
    $per_hm_pct = ($total_minutos_hm / $per_min_cal) * 100;

    // DF: Disponibilidade Física
    $per_df_pct = (($per_min_cal - $per_res['manut_para_df']) / $per_min_cal) * 100;
    
    // UT: Utilização (Calendário - P1 - P2 - HM)
    $total_paradas = $per_res['p1'] + $per_res['p2'] + $per_res['hm'];
    $per_ut_pct = (max(0, $per_min_cal - $total_paradas)) / $per_min_cal * 100;
    
    // Outros indicadores
    $per_p1_pct = ($per_res['p1'] / $per_min_cal) * 100;
    $per_p2_pct = ($per_res['p2'] / $per_min_cal) * 100;
} else {
    $per_hm_pct = 0; $per_df_pct = 100; $per_ut_pct = 0; $per_p1_pct = 0; $per_p2_pct = 0;
}

$per_cor_meta = ($per_ut_pct >= 80) ? 'success' : 'warning';
$per_status_txt = ($per_ut_pct >= 80) ? 'Dentro da Meta' : 'Abaixo da Meta';

// -------------------------------------------------------------------------
// 6. PROCESSAMENTO UNIFICADO DO ÚLTIMO RDO
// -------------------------------------------------------------------------

$sql_last = "SELECT r.id, r.data_rdo 
             FROM rdo_mineracao r 
             INNER JOIN rdo_paradas p ON r.id = p.rdo_id 
             ORDER BY r.data_rdo DESC, r.id DESC LIMIT 1";

$res_ult = $conn->query($sql_last);

if ($u = $res_ult->fetch_assoc()) {
    $ult_id = $u['id']; 
    $ult_data = $u['data_rdo'];
    $ult_min_cal = ($ult_data < date('Y-m-d')) ? 720 : (isset($per_min_cal) ? $per_min_cal : 720); 
    
    // Busca todas as paradas de uma vez para popular os cards e a tabela
    $sql_paradas = "SELECT * FROM rdo_paradas WHERE rdo_id = $ult_id";
    $query_paradas = $conn->query($sql_paradas); // Esta variável será usada na Tabela de Detalhes
    
    // Processamos os dados usando a função do Bloco 2
    $ult_res = processarParadasUnificadas($query_paradas);
    
    // Resetamos o ponteiro para que a tabela de detalhes possa ler a query novamente
    $query_paradas->data_seek(0);

    if ($ult_min_cal > 0) {
        // DF: Considera o tempo que a máquina ficou indisponível por manutenção
        $ult_df_pct = (($ult_min_cal - $ult_res['manut_para_df']) / $ult_min_cal) * 100;
        
        // HM: Soma total de manutenção para exibição no card
        $total_hm_minutos = $ult_res['mecanica'] + $ult_res['eletrica'] + $ult_res['processo'];
        $ult_hm_pct = ($total_hm_minutos / $ult_min_cal) * 100;

        // UT: Tempo de produção real (Calendário - P1 - P2 - HM Real)
        $total_paradas = $ult_res['p1'] + $ult_res['p2'] + $ult_res['manut_para_df'];
        $ult_ut_pct = (max(0, $ult_min_cal - $total_paradas)) / $ult_min_cal * 100;
        
        $ult_p1_pct = ($ult_res['p1'] / $ult_min_cal) * 100;
        $ult_p2_pct = ($ult_res['p2'] / $ult_min_cal) * 100;
    }
} else {
    $ult_id = "N/A"; $ult_df_pct = 0; $ult_ut_pct = 0; $ult_hm_pct = 0;
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SIGM PLUS | Performance Master</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
   <style>
        :root { 
            --plus-dark: #0f172a; 
            --high: #10b981; 
            --std: #f59e0b; 
            --low: #ef4444; 
            --bg-body: #f8fafc;
        }
        
        body { background: var(--bg-body); font-family: 'Inter', system-ui, sans-serif; font-size: 0.85rem; color: #334155; }
        
        /* Ajustes Executivos */
        .card-report { 
            border: 1px solid #e2e8f0; 
            border-radius: 8px; 
            box-shadow: none;
            background: #ffffff;
            page-break-inside: avoid;
        }

        .table thead th { 
            background: #f1f5f9; 
            color: #475569; 
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.65rem; 
            padding: 10px;
            border-bottom: 2px solid #cbd5e1;
        }
        
        .badge-turno { background: #f1f5f9; border: 1px solid #cbd5e1; color: #475569; padding: 4px 8px; border-radius: 4px; font-weight: 700; }

        /* Estilos de Impressão Empresarial */
        @media print {
            @page { size: A4; margin: 15mm; }
            body { background: white; padding: 0 !important; }
            .no-print { display: none !important; }
            .card-report { border: 1px solid #ddd !important; margin-bottom: 20px !important; }
            .container-fluid { width: 100% !important; padding: 0 !important; }
            
            /* Cabeçalho de PDF Profissional */
            .print-header {
                display: flex !important;
                justify-content: space-between;
                align-items: center;
                border-bottom: 2px solid var(--plus-dark);
                padding-bottom: 10px;
                margin-bottom: 20px;
            }
        }
        
        .print-header { display: none; }
    </style>
</head>
<body class="p-3 p-md-5">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold text-dark mb-0">Performance Master <span class="text-primary">3.1</span></h3>
            <p class="text-muted mb-0">Engenharia e Controle de Produção</p>
        </div>
        <div class="no-print">
    <a href="../dashboard.php" class="btn btn-light border btn-sm px-3 rounded-pill me-2">
        <i class="bi bi-arrow-left me-1"></i> Voltar
    </a>
    <button onclick="window.print()" class="btn btn-dark btn-sm px-4 rounded-pill">
        <i class="bi bi-printer me-2"></i> Gerar Relatório PDF Detalhado
    </button>
</div>
    </div>

    <div class="card card-report p-3 mb-4 no-print">
        <form class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-bold small text-muted">Período de Análise</label>
                <select name="periodo" class="form-select form-select-sm border-light-subtle">
                    <option value="semana" <?= $filtro_periodo=='semana'?'selected':'' ?>>Esta Semana</option>
                    <option value="mes" <?= $filtro_periodo=='mes'?'selected':'' ?>>Este Mês</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small text-muted">Turno Específico</label>
                <select name="filtro_turno" class="form-select form-select-sm border-light-subtle">
                    <option value="">Todos os Turnos (A, B, C, D)</option>
                    <?php foreach(['A','B','C','D'] as $t) echo "<option value='$t' ".($turno_selecionado==$t?'selected':'').">Turno $t</option>"; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100 rounded-pill">
                    <i class="bi bi-filter me-1"></i> Aplicar Filtros
                </button>
            </div>
        </form>
    </div>
    
    <div class="card card-report overflow-hidden mb-5">
        <div class="card-header bg-white py-3 border-0">
            <h6 class="fw-bold mb-0"><i class="bi bi-list-check me-2"></i>Detalhamento da Produção</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead>
                    <tr>
                        <th class="text-start ps-4">DATA / TURNO</th>
                        <th>PARADAS</th>
                        <th>HIGH (m³)</th>
                        <th>STD (m³)</th>
                        <th>LOW (m³)</th>
                        <th class="bg-light">TOTAL REAL</th>
                        <th>DESMP. %</th>
                        <th class="no-print">ENG.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($rows as $idx => $r): ?>
                    <tr>
                        <td class="text-start ps-4">
                            <span class="fw-bold text-dark"><?= date('d/m/Y', strtotime($r['data_registro'])) ?></span>
                            <span class="badge-turno ms-2"><?= $r['turno'] ?></span>
                        </td>
                        <td class="<?= $r['min_paradas'] > 30 ? 'text-danger' : 'text-muted' ?> fw-bold">
                            <?= $r['min_paradas'] ?> min
                        </td>
                        <td class="text-success fw-bold"><?= number_format($r['v_high'], 1) ?></td>
                        <td class="text-warning fw-bold"><?= number_format($r['v_std'], 1) ?></td>
                        <td class="text-danger fw-bold"><?= number_format($r['v_low'], 1) ?></td>
                        <td class="bg-light fw-bold text-dark"><?= number_format($r['total_m3'], 1) ?></td>
                        <td>
                            <div class="d-flex align-items-center justify-content-center">
                                <span class="me-2 small fw-bold"><?= (int)$r['df'] ?>%</span>
                                <div class="progress" style="height: 6px; width: 40px;">
                                    <div class="progress-bar bg-<?= $r['df'] > 85 ? 'success':'danger' ?>" style="width: <?= $r['df'] ?>%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="no-print">
                            <button class="btn btn-sm btn-outline-secondary border-0" data-bs-toggle="modal" data-bs-target="#m-<?= $idx ?>">
                                <i class="bi bi-search"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="card card-report p-4 h-100 bg-dark text-white">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-uppercase tracking-wider">Meta</h6>
                    <i class="bi bi-target text-warning fs-5"></i>
                </div>
                <div class="text-center my-3">
                    <h1 class="display-5 fw-bold mb-0 text-warning"><?= number_format($percentual_atingimento, 1) ?>%</h1>
                    <span class="text-white-50 small">Progresso do período</span>
                </div>
                <div class="mt-4">
                    <div class="d-flex justify-content-between small mb-1"><span>Produção Real</span><span><?= number_format(array_sum($total_geral), 1) ?> m³</span></div>
                    <div class="progress" style="height:6px; background: rgba(255,255,255,0.1);">
                        <div class="progress-bar bg-warning" style="width:<?= min(100, $percentual_atingimento) ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card card-report p-4 h-100">
                <h6 class="fw-bold mb-3 text-muted text-uppercase">Distribuição por Categoria</h6>
                <div style="height: 200px;"><canvas id="chartTurnos"></canvas></div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card card-report p-4 h-100 border-start border-4 border-success">
                <div class="d-flex justify-content-between mb-2">
                    <h6 class="fw-bold text-muted text-uppercase">Receita Estimada</h6>
                    <span class="badge bg-success-subtle text-success">Previsão</span>
                </div>
                <h2 class="fw-bold text-dark mb-3">R$ <?= number_format($ganho_total, 2, ',', '.') ?></h2>
                <div style="height: 150px;"><canvas id="chartFinanceiro"></canvas></div>
            </div>
        </div>
    </div>
    <div class="d-flex justify-content-end mb-3">
    <div class="btn-group shadow-sm">
        <a href="?periodo=7" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 7 ? 'active' : '' ?>">7 Dias</a>
        <a href="?periodo=15" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 15 ? 'active' : '' ?>">15 Dias</a>
        <a href="?periodo=30" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 30 ? 'active' : '' ?>">30 Dias</a>
    </div>
</div>

<div class="card border-0 shadow-sm p-3 mb-4">
    <div class="row text-center align-items-center">
        <div class="col border-end">
            <small class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">Horas Calendário</small>
            <h4 class="fw-bold mb-0"><?= round($per_min_cal / 60, 1) ?>h</h4>
        </div>

        <div class="col border-end">
            <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">Disp. Física (DF)</h6>
            <h4 class="fw-bold mb-0 text-success"><?= number_format($per_df_pct, 1) ?>%</h4>
            <small class="text-muted" style="font-size: 0.55rem;">Impacto HM</small>
        </div>

        <div class="col border-end">
            <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">HM - Manutenção</h6>
            <h5 class="fw-bold mb-0 text-danger"><?= number_format($per_hm_pct, 1) ?>%</h5>
            <div class="d-flex justify-content-center gap-2" style="font-size: 0.55rem;">
                <span class="text-muted">M: <?= number_format(($per_res['mecanica']/$per_min_cal)*100, 1) ?>%</span>
                <span class="text-muted">E: <?= number_format(($per_res['eletrica']/$per_min_cal)*100, 1) ?>%</span>
            </div>
        </div>

        <div class="col border-end">
            <div class="row g-0">
                <div class="col border-end">
                    <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">P i - Operação</h6>
                    <h5 class="fw-bold mb-0 text-primary"><?= number_format($per_p1_pct, 1) ?>%</h5>
                </div>
                <div class="col">
                    <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">P e - Itaminas</h6>
                    <h5 class="fw-bold mb-0 text-warning"><?= number_format($per_p2_pct, 1) ?>%</h5>
                </div>
            </div>
        </div>

        <div class="col bg-light rounded py-2 border-top border-4 border-<?= $per_cor_meta ?>">
            <h6 class="text-dark fw-bold small text-uppercase" style="font-size: 0.65rem;">
                Utilização Efetiva 
                <span class="badge bg-<?= $per_cor_meta ?> float-end" style="font-size: 0.5rem;">META 80%</span>
            </h6>
            <h3 class="fw-bold mb-0 text-<?= $per_cor_meta ?>">
                <?= number_format($per_ut_pct, 1, ',', '.') ?>%
            </h3>
            <div class="progress mt-2 mx-auto" style="height: 6px; width: 80%;">
                <div class="progress-bar bg-<?= $per_cor_meta ?>" style="width: <?= min(100, $per_ut_pct) ?>%"></div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-1">
                <small class="text-muted" style="font-size: 0.6rem;">Período Selecionado</small>
                <small class="fw-bold text-<?= $per_cor_meta ?>" style="font-size: 0.6rem;"><?= $per_status_txt ?></small>
            </div>
        </div>
    </div>

    <div class="row mt-3 border-top pt-2 g-2">
        <div class="col-12">
            <small class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.55rem;">
                <i class="fas fa-tools me-1"></i> HM Aproveitado em Janela P e (Manutenção Preventiva Oportunista)
            </small>
            <div class="d-flex gap-4 justify-content-center">
                <div class="small">
                    <span class="text-secondary" style="font-size: 0.6rem;">Mecânica:</span> 
                    <b class="text-dark"><?= round($per_res['mecanica_aprov'] / 60, 1) ?>h</b>
                </div>
                <div class="small border-start ps-3">
                    <span class="text-secondary" style="font-size: 0.6rem;">Elétrica:</span> 
                    <b class="text-dark"><?= round($per_res['eletrica_aprov'] / 60, 1) ?>h</b>
                </div>
                <div class="small border-start ps-3">
                    <span class="text-secondary" style="font-size: 0.6rem;">Processo:</span> 
                    <b class="text-dark"><?= round($per_res['processo_aprov'] / 60, 1) ?>h</b>
                </div>
            </div>
        </div>
    </div>
</div>


<div class="row">
    <div class="col-xl-4 col-lg-5">
        <div class="card shadow mb-4 border-0">
            <div class="card-header py-3 bg-white">
                <h6 class="m-0 font-weight-bold text-primary">Distribuição do Tempo (%)</h6>
            </div>
            <div class="card-body">
                <div class="chart-pie pt-4 pb-2">
                    <canvas id="graficoPizzaTempo"></canvas>
                </div>
                <div class="mt-4 text-center small">
                    <span class="mr-2"><i class="fas fa-circle text-success"></i> Produção</span>
                    <span class="mr-2"><i class="fas fa-circle text-primary"></i> P1</span>
                    <span class="mr-2"><i class="fas fa-circle text-warning"></i> P2</span>
                    <span class="mr-2"><i class="fas fa-circle text-danger"></i> HM</span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-8 col-lg-7">
        <div class="card shadow mb-4 border-0">
            <div class="card-header py-3 bg-white">
                <h6 class="m-0 font-weight-bold text-primary">Horas Reais por Categoria (h)</h6>
            </div>
            <div class="card-body">
                <div class="chart-bar">
                    <canvas id="graficoBarrasHoras"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>


<div class="card shadow-sm border-0 mb-3">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-chart-line mr-2"></i>Indicadores: Último RDO 
            <small class="text-muted ml-2">(ID: #<?= $ult_id ?> | Data: <?= date('d/m/Y', strtotime($ult_data)) ?>)</small>
        </h6>
        <?php $ult_cor = ($ult_ut_pct >= 80) ? 'success' : 'warning'; ?>
        <span class="badge badge-<?= $ult_cor ?> px-3 py-2">
            <?= ($ult_ut_pct >= 80) ? 'Dentro da Meta' : 'Abaixo da Meta' ?>
        </span>
    </div>
    
    <div class="card-body">
        <div class="row text-center">
            <div class="col-md-4 mb-3 border-right">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Disp. Física (DF)</div>
                <div class="h4 mb-0 font-weight-bold text-dark"><?= number_format($ult_df_pct, 1) ?>%</div>
                <div class="progress progress-sm mt-2">
                    <div class="progress-bar bg-success" style="width: <?= $ult_df_pct ?>%"></div>
                </div>
                <small class="text-muted" style="font-size: 0.6rem;">Impacto apenas de Manutenção (HM)</small>
            </div>

            <div class="col-md-4 mb-3 border-right">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Utilização (UT)</div>
                <div class="h4 mb-0 font-weight-bold text-<?= $ult_cor ?>"><?= number_format($ult_ut_pct, 1) ?>%</div>
                <div class="progress progress-sm mt-2">
                    <div class="progress-bar bg-<?= $ult_cor ?>" style="width: <?= $ult_ut_pct ?>%"></div>
                </div>
                <small class="text-muted" style="font-size: 0.6rem;">Meta: 80.0% (Descontado P i, P e e HM)</small>
            </div>

            <div class="col-md-4 mb-3">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Tempo Calendário</div>
                <div class="h4 mb-0 font-weight-bold text-dark"><?= round($ult_min_cal / 60, 1) ?>h</div>
                <p class="text-muted small mt-2 mb-0">Base: 08:00 às 20:00</p>
                <small class="badge badge-light border text-dark font-weight-normal">
                    <?= ($ult_data == date('Y-m-d')) ? 'Turno em andamento' : 'Turno Encerrado' ?>
                </small>
            </div>
        </div>

        <hr>

        <div class="row mt-3">
            <div class="col-6">
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Paradas P i (Operação)</div>
                <div class="d-flex align-items-center justify-content-between">
                    <span class="h5 mb-0 font-weight-bold text-gray-800"><?= round($ult_res['p1'] / 60, 1) ?>h</span>
                    <span class="badge badge-primary-soft text-primary" style="background-color: #e0e7ff;"><?= number_format($ult_p1_pct, 1) ?>%</span>
                </div>
                <div class="progress progress-sm mt-2" style="height: 4px;">
                    <div class="progress-bar bg-primary" style="width: <?= $ult_p1_pct ?>%"></div>
                </div>
            </div>

            <div class="col-6 border-left">
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Paradas P e (Itaminas)</div>
                <div class="d-flex align-items-center justify-content-between">
                    <span class="h5 mb-0 font-weight-bold text-gray-800"><?= round($ult_res['p2'] / 60, 1) ?>h</span>
                    <span class="badge badge-warning-soft text-warning" style="background-color: #fef3c7;"><?= number_format($ult_p2_pct, 1) ?>%</span>
                </div>
                <div class="progress progress-sm mt-2" style="height: 4px;">
                    <div class="progress-bar bg-warning" style="width: <?= $ult_p2_pct ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</div>



<div class="row mb-4">
    <div class="col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3">
                <h6 class="text-muted fw-bold small text-uppercase mb-3" style="font-size: 0.65rem;">
                    <i class="fas fa-tools me-2 text-primary"></i>Manutenção Realizada (Total RDO)
                </h6>
                <div class="row text-center">
                    <div class="col border-end">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">MECÂNICA</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['mecanica'] / 60, 1) ?>h</h5>
                    </div>
                    <div class="col border-end">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">ELÉTRICA</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['eletrica'] / 60, 1) ?>h</h5>
                    </div>
                    <div class="col">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">PROCESSO</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['processo'] / 60, 1) ?>h</h5>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <div class="card border-0 shadow-sm bg-light h-100 border-start border-warning" style="border-width: 4px !important;">
            <div class="card-body p-3">
                <h6 class="text-warning fw-bold small text-uppercase mb-3" style="font-size: 0.65rem;">
                    <i class="fas fa-clock me-2"></i>Aproveitado em Janela Itaminas (Pe)
                </h6>
                <div class="row text-center">
                    <?php 
                    $manuts = [
                        'MEC (P2)' => ['total' => $ult_res['mecanica'], 'aprov' => $ult_res['mecanica_aprov']],
                        'ELE (P2)' => ['total' => $ult_res['eletrica'], 'aprov' => $ult_res['eletrica_aprov']],
                        'PROC (P2)' => ['total' => $ult_res['processo'], 'aprov' => $ult_res['processo_aprov']]
                    ];
                    
                    foreach($manuts as $label => $dados): 
                        // O cálculo assume que 'total' está em minutos e 'aprov' em horas decimais (conforme função revisada)
                        // Se 'aprov' já for retornado em horas, não dividimos por 60.
                        $total_horas = $dados['total'] / 60;
                        $pct_aprov = ($total_horas > 0) ? ($dados['aprov'] / $total_horas) * 100 : 0;
                    ?>
                    <div class="col">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;"><?= $label ?></small>
                        <h5 class="fw-bold mb-0 text-warning"><?= round($dados['aprov'], 1) ?>h</h5>
                        <div class="progress mt-1" style="height: 3px; width: 50%; margin: 0 auto;">
                            <div class="progress-bar bg-warning" style="width: <?= min(100, $pct_aprov) ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3 shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light text-muted text-uppercase">
                    <tr>
                        <th class="ps-3 py-2">Área / Tipo</th>
                        <th class="py-2">Início</th>
                        <th class="py-2">Término</th>
                        <th class="py-2">Duração</th>
                        <th class="py-2">Motivo</th>
                        <th class="pe-3 py-2 text-end">Aprov. Pe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Supondo que você use a variável $query_paradas para a listagem
                    if ($query_paradas && $query_paradas->num_rows > 0):
                        $query_paradas->data_seek(0);
                        while($p = $query_paradas->fetch_assoc()): 
                            $cor_badge = (strpos(mb_strtolower($p['area']), 'itaminas') !== false) ? 'bg-warning text-dark' : 'bg-primary';
                            if(strpos(mb_strtolower($p['area']), 'mecanica') !== false || strpos(mb_strtolower($p['area']), 'eletrica') !== false) $cor_badge = 'bg-danger';
                    ?>
                    <tr class="align-middle">
                        <td class="ps-3">
                            <span class="badge <?= $cor_badge ?> rounded-pill" style="font-size: 0.6rem;">
                                <?= htmlspecialchars($p['area']) ?>
                            </span>
                        </td>
                        <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                        <td><?= (!empty($p['horario_retomada']) && $p['horario_retomada'] != '00:00:00') ? date('H:i', strtotime($p['horario_retomada'])) : date('H:i', strtotime($p['hora_termino'])) ?></td>
                        <td class="fw-bold"><?= round($p['real_min'] / 60, 1) ?>h</td>
                        <td class="text-muted"><?= htmlspecialchars($p['motivo']) ?></td>
                        <td class="pe-3 text-end">
                            <?php if(isset($p['aproveitado_p2']) && $p['aproveitado_p2'] == 'Sim'): ?>
                                <i class="fas fa-check-circle text-success" title="Aproveitado"></i>
                            <?php else: ?>
                                <span class="text-light">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="6" class="text-center py-3 text-muted">Nenhum registro encontrado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>



    

<div class="d-none d-print-block text-center mt-5">
    <hr>
    <p class="text-muted small">Relatório gerado em <?= date('d/m/Y H:i') ?> | SIGM MASTER - Plus Mineral</p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>

// Configurações Globais
Chart.defaults.font.family = 'Nunito', '-apple-system,system-ui,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif';
Chart.defaults.color = '#858796';

// --- 1. GRÁFICO DE PIZZA ---
var ctxPizza = document.getElementById("graficoPizzaTempo");
var graficoPizza = new Chart(ctxPizza, {
  type: 'doughnut',
  data: {
    labels: ["Produção", "P1 (Op)", "P2 (Ita)", "HM (Manut)"],
    datasets: [{
      data: [
        <?= number_format($per_ut_pct, 1) ?>, 
        <?= number_format($per_p1_pct, 1) ?>, 
        <?= number_format($per_p2_pct, 1) ?>, 
        <?= number_format($per_hm_pct, 1) ?>
      ],
      backgroundColor: ['#1cc88a', '#4e73df', '#f6c23e', '#e74a3b'],
      hoverBackgroundColor: ['#17a673', '#2e59d9', '#dda20a', '#be2617'],
      hoverBorderColor: "rgba(234, 236, 244, 1)",
    }],
  },
  options: {
    maintainAspectRatio: false,
    plugins: {
        tooltip: {
            callbacks: {
                label: function(context) { return context.label + ': ' + context.raw + '%'; }
            }
        },
        legend: { display: false }
    },
    cutout: '70%',
  },
});

// --- 2. GRÁFICO DE BARRAS ---
var ctxBar = document.getElementById("graficoBarrasHoras");
var graficoBar = new Chart(ctxBar, {
  type: 'bar',
  data: {
    labels: ["P1 (Op)", "P2 (Ita)", "Mecânica", "Elétrica", "Processo"],
    datasets: [{
      label: "Horas",
      backgroundColor: "#4e73df",
      hoverBackgroundColor: "#2e59d9",
      borderColor: "#4e73df",
      data: [
        <?= round($per_res['p1'] / 60, 1) ?>, 
        <?= round($per_res['p2'] / 60, 1) ?>, 
        <?= round($per_res['mecanica'] / 60, 1) ?>, 
        <?= round($per_res['eletrica'] / 60, 1) ?>, 
        <?= round($per_res['processo'] / 60, 1) ?>
      ],
    }],
  },
  options: {
    maintainAspectRatio: false,
    scales: {
      y: {
        beginAtZero: true,
        title: { display: true, text: 'Horas (h)' }
      }
    },
    plugins: {
        legend: { display: false }
    }
  }
});
// --- SCRIPT DE GRÁFICOS ATUALIZADO ---

// 1. Gráfico Financeiro (Barras Simples)
const ctxFinanceiro = document.getElementById('chartFinanceiro');
if(ctxFinanceiro) {
    new Chart(ctxFinanceiro, {
        type: 'bar',
        data: {
            labels: ['High', 'Std', 'Low'],
            datasets: [{
                label: 'Receita (R$)',
                data: [<?= (float)$ganho_high ?>, <?= (float)$ganho_std ?>, <?= (float)$ganho_low ?>],
                backgroundColor: ['#10b981', '#f59e0b', '#ef4444'],
                borderRadius: 8,
                barThickness: 35
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { 
                y: { 
                    beginAtZero: true,
                    ticks: { callback: (v) => 'R$ ' + v.toLocaleString('pt-BR') }
                } 
            }
        }
    });
}

const ctxTur = document.getElementById('chartTurnos');
if(ctxTur) {
    new Chart(ctxTur, {
        type: 'bar',
        data: {
            labels: ['Turno A', 'Turno B', 'Turno C', 'Turno D'],
            datasets: [
                { 
                    label: 'High Grade', 
                    data: [
                        <?= $stats_turno['A']['high'] ?>, 
                        <?= $stats_turno['B']['high'] ?>, 
                        <?= $stats_turno['C']['high'] ?>, 
                        <?= $stats_turno['D']['high'] ?>
                    ], 
                    backgroundColor: '#10b981',
                    borderRadius: 4
                },
                { 
                    label: 'Standard', 
                    data: [
                        <?= $stats_turno['A']['std'] ?>, 
                        <?= $stats_turno['B']['std'] ?>, 
                        <?= $stats_turno['C']['std'] ?>, 
                        <?= $stats_turno['D']['std'] ?>
                    ], 
                    backgroundColor: '#f59e0b',
                    borderRadius: 4
                },
                { 
                    label: 'Low Grade', 
                    data: [
                        <?= $stats_turno['A']['low'] ?>, 
                        <?= $stats_turno['B']['low'] ?>, 
                        <?= $stats_turno['C']['low'] ?>, 
                        <?= $stats_turno['D']['low'] ?>
                    ], 
                    backgroundColor: '#ef4444',
                    borderRadius: 4
                }
            ]
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: false, 
            plugins: { 
                legend: { 
                    position: 'top',
                    labels: { usePointStyle: true, font: { size: 11 } }
                },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: { 
                x: { 
                    stacked: false, // Desativado para mostrar lado a lado
                    grid: { display: false }
                }, 
                y: { 
                    stacked: false, // Desativado para mostrar lado a lado
                    beginAtZero: true,
                    title: { display: true, text: 'Volume (m³)', font: { weight: 'bold' } }
                } 
            },
            // Ajuste de espaçamento entre as barras do mesmo grupo
            categoryPercentage: 0.8,
            barPercentage: 0.9
        }
    });

}

</script>
</body>
</html>
