<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade); 
require_once(__DIR__ . '/../cfg/config.php');

$hoje = date('Y-m-d');

// 1. MÉDIAS GERAIS (QUÍMICA)
$sql_media = "SELECT AVG(concentrado_fe) as media_fe, AVG(concentrado_si) as media_si, 
                     AVG(alimentacao_fe) as media_ali_fe, AVG(rejeito_fe) as media_rej_fe 
              FROM qualidade WHERE data_amostra = ?";
$stmt = $conn->prepare($sql_media);
$stmt->bind_param("s", $hoje);
$stmt->execute();
$dados = $stmt->get_result()->fetch_assoc();
$valor_gauge = $dados['media_fe'] ?? 0;

// 2. BUSCA PRODUÇÕES DO DIA (TURNOS)
$sql_p = "SELECT *, horario_amostragem as hora_inicio_turno FROM producao_mineracao WHERE data_registro = ?";
$stmt_p = $conn->prepare($sql_p);
$stmt_p->bind_param("s", $hoje);
$stmt_p->execute();
$producoes = $stmt_p->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. BUSCA AMOSTRAS DO DIA
$sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
$stmt_q = $conn->prepare($sql_q);
$stmt_q->bind_param("s", $hoje);
$stmt_q->execute();
$amostras = $stmt_q->get_result()->fetch_all(MYSQLI_ASSOC);

$prod_qualidade = ['high' => 0, 'std' => 0, 'low' => 0];
$detalhes_producao = ['high' => [], 'std' => [], 'low' => []];

// LÓGICA DE PROCESSAMENTO SINCRONIZADA
foreach ($producoes as $p) {
    $m3_hora_base = $p['concentrado_m3'];
    $h_total_turno = $p['horas_totais_turno'];
    $turno_nome = $p['turno'];
    
    // Início padrão conforme sua função (08:00) ou conforme horário do banco
    $tempo_inicio_processamento = strtotime($hoje . ' ' . $p['hora_inicio_turno']);
    $fim_turno_limite = $tempo_inicio_processamento + ($h_total_turno * 3600);
    $cursor_tempo = $tempo_inicio_processamento;

    if (!empty($amostras)) {
        foreach ($amostras as $am) {
            $hora_amostra_ts = strtotime($hoje . ' ' . $am['hora_amostra']);
            
            // Define o fim da janela (não pode passar do fim do turno)
            $fim_janela = min($hora_amostra_ts, $fim_turno_limite);
            
            if ($fim_janela > $cursor_tempo) {
                $duracao_h = ($fim_janela - $cursor_tempo) / 3600;

                // Busca paradas (Lógica exata da sua função)
                $sql_stop = "SELECT SUM(p.real_min) FROM rdo_paradas p 
                             JOIN rdo_mineracao r ON p.rdo_id = r.id 
                             WHERE r.data_rdo = ? AND r.turno = ? 
                             AND (p.hora_inicio < ? AND p.hora_termino > ?)";
                $st_p = $conn->prepare($sql_stop);
                $h_fim_sql = date('H:i:s', $fim_janela);
                $h_ini_sql = date('H:i:s', $cursor_tempo);
                $st_p->bind_param("ssss", $hoje, $turno_nome, $h_fim_sql, $h_ini_sql);
                $st_p->execute();
                $min_parados = $st_p->get_result()->fetch_row()[0] ?? 0;

                $vol_liquido = ($m3_hora_base * $duracao_h) - (($min_parados / 60) * $m3_hora_base);

                // TRATAMENTO DO TEOR (Corrigindo a vírgula para 61,12%)
                $teor_num = (float)str_replace(',', '.', $am['concentrado_fe']);
                $cat = ($teor_num >= 62) ? 'high' : (($teor_num >= 60) ? 'std' : 'low');

                if ($vol_liquido > 0) {
                    $prod_qualidade[$cat] += $vol_liquido;
                    $detalhes_producao[$cat][] = [
                        'turno' => $turno_nome,
                        'amostra' => $am['hora_amostra'],
                        'janela' => date('H:i', $cursor_tempo) . " - " . date('H:i', $fim_janela),
                        'teor' => $am['concentrado_fe'],
                        'vol' => $vol_liquido
                    ];
                }
                $cursor_tempo = $fim_janela;
            }
        }

        // PROJEÇÃO: Se o turno ainda não acabou, usa a última amostra para o tempo restante
        if ($cursor_tempo < $fim_turno_limite) {
            $agora = time();
            $fim_projecao = min($fim_turno_limite, $agora);
            
            if ($fim_projecao > $cursor_tempo) {
                $duracao_restante = ($fim_projecao - $cursor_tempo) / 3600;
                $ultima = end($amostras);
                $teor_p = (float)str_replace(',', '.', $ultima['concentrado_fe']);
                $cat_p = ($teor_p >= 62) ? 'high' : (($teor_p >= 60) ? 'std' : 'low');
                
                $vol_p = ($m3_hora_base * $duracao_restante); // Simplificado para projeção
                $prod_qualidade[$cat_p] += $vol_p;
                
                $detalhes_producao[$cat_p][] = [
                    'turno' => $turno_nome,
                    'amostra' => $ultima['hora_amostra'] . " (Proj.)",
                    'janela' => date('H:i', $cursor_tempo) . " - " . date('H:i', $fim_projecao),
                    'teor' => $ultima['concentrado_fe'],
                    'vol' => $vol_p
                ];
            }
        }
    } else {
        // Sem amostras: Tudo Low
        $vol_total = $m3_hora_base * $h_total_turno;
        $prod_qualidade['low'] += $vol_total;
    }
}

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"> <title>Dashboard Qualidade | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
    <style>
        :root { --plus-green: #073532; --plus-gold: #b08d57; }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        
        .card-header-plus { background: var(--plus-green); color: white; font-weight: bold; }
        
        /* Ajustes Mobile */
        .metric-card { cursor: pointer; border-left: 5px solid; transition: 0.2s; background: white; }
        .metric-card:hover { transform: translateY(-3px); }
        .high-grade { border-color: #198754; } 
        .std-grade { border-color: #ffc107; } 
        .low-grade { border-color: #dc3545; }

        /* Ajuste do Gauge para não quebrar em telas pequenas */
        #gauge_div {
            display: flex;
            justify-content: center;
            align-items: center;
            max-width: 100%;
        }

        @media (max-width: 576px) {
            body { padding: 10px !important; }
            .card-header-plus { font-size: 0.9rem; }
            h4 { font-size: 1.1rem; }
            .btn { padding: 10px 5px; font-size: 0.85rem; }
            .modal-dialog { margin: 10px; }
            /* Faz os volumes ficarem abaixo do nome em telas muito pequenas */
            .metric-card .d-flex { flex-direction: column; align-items: flex-start !important; }
            .metric-card h4 { margin-top: 5px; }
        }
    </style>
</head>
<body class="p-2 p-md-4">

<div class="container-fluid">
    <div class="row g-3">
        <div class="col-12 col-md-5">
            <div class="card shadow h-100 border-0 rounded-4">
                <div class="card-header card-header-plus text-center py-3 text-uppercase small">
                    Média de Teor de Fe (Hoje)
                </div>
                <div class="card-body d-flex flex-column align-items-center justify-content-center">
                    <div id="gauge_div" style="height: 200px;"></div>
                    <div class="text-center mt-2">
                        <h2 class="fw-bold mb-0" style="color: var(--plus-green)">
                            <?= number_format($valor_gauge, 2, ',', '.') ?>%
                        </h2>
                        <small class="text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 1px;">Teor Médio Atual</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-7">
            <div class="card shadow border-0 rounded-4 mb-3">
                <div class="card-header bg-white fw-bold border-bottom py-3 text-uppercase small text-muted">
                    Distribuição de Produção
                </div>
                <div class="card-body p-2 p-md-3">
                    <?php 
                    $labels = [
                        'high' => ['HIGH GRADE (>= 62%)', 'high-grade'], 
                        'std' => ['STANDARD (60-61.9%)', 'std-grade'], 
                        'low' => ['LOW GRADE (< 60%)', 'low-grade']
                    ];
                    foreach($labels as $k => $l): ?>
                    <div class="card metric-card <?= $l[1] ?> shadow-sm p-3 mb-2" data-bs-toggle="modal" data-bs-target="#modal<?= $k ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-muted" style="font-size: 0.75rem;"><?= $l[0] ?></span>
                            <h4 class="mb-0 fw-bold"><?= number_format($prod_qualidade[$k], 1, ',', '.') ?> m³</h4>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="row g-2">
                <div class="col-6 col-md-5">
                    <a href="cadastrar_qualidade.php" class="btn btn-success w-100 py-2 shadow-sm">
                        <i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline">Nova</span> Análise
                    </a>
                </div>
                <div class="col-6 col-md-5">
                    <a href="listar_amostras.php" class="btn btn-primary w-100 py-2 shadow-sm" style="background-color: var(--plus-gold); border:none;">
                        <i class="bi bi-list-check"></i> Histórico
                    </a>
                </div>
                <div class="col-12 col-md-2">
                    <a href="dashboard.php" class="btn btn-dark w-100 py-2 shadow-sm">Voltar</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php foreach(['high', 'std', 'low'] as $k): ?>
<div class="modal fade" id="modal<?= $k ?>" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header card-header-plus">
                <h6 class="modal-title fs-6">Detalhamento: <?= strtoupper($k) ?></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive"> <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr style="font-size: 0.7rem;" class="text-uppercase">
                                <th>Turno</th>
                                <th>Amostra</th>
                                <th>Janela</th>
                                <th>Teor</th>
                                <th class="text-end">Vol.</th>
                            </tr>
                        </thead>
                        <tbody style="font-size: 0.8rem;">
                            <?php if(empty($detalhes_producao[$k])): ?>
                                <tr><td colspan="5" class="text-center p-3">Nenhuma produção nesta categoria.</td></tr>
                            <?php else: ?>
                                <?php foreach($detalhes_producao[$k] as $d): ?>
                                <tr>
                                    <td><?= $d['turno'] ?></td>
                                    <td><?= $d['amostra'] ?></td>
                                    <td class="text-nowrap"><?= $d['janela'] ?></td>
                                    <td><?= $d['teor'] ?>%</td>
                                    <td class="text-end fw-bold"><?= number_format($d['vol'], 1, ',', '.') ?> m³</td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script>
    google.charts.load('current', {'packages':['gauge']});
    google.charts.setOnLoadCallback(drawChart);
    function drawChart() {
        var data = google.visualization.arrayToDataTable([['Label', 'Value'],['Fe %', <?= (float)$valor_gauge ?>]]);
        
        // Responsividade do Gauge via JS
        var gaugeWidth = window.innerWidth < 576 ? 180 : 250;
        
        var options = {
            width: gaugeWidth, height: gaugeWidth,
            min: 55, max: 68,
            redFrom: 55, redTo: 60,
            yellowFrom: 60, yellowTo: 62,
            greenFrom: 62, greenTo: 68,
            minorTicks: 5
        };
        var chart = new google.visualization.Gauge(document.getElementById('gauge_div'));
        chart.draw(data, options);
    }

    // Redesenha o gráfico se virar a tela do celular
    window.addEventListener('resize', drawChart);
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>