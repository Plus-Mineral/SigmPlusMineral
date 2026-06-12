<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function parseTempoEstimado($tempo) {
    if (empty($tempo)) return 0;
    $tempo = strtolower(trim($tempo));
    $hours = 0; $minutes = 0;
    if (preg_match('/(\d+)\s*h/', $tempo, $m)) $hours = (int)$m[1];
    if (preg_match('/(\d+)\s*m/', $tempo, $m)) $minutes = (int)$m[1];
    if ($hours === 0 && preg_match('/^(\d+)\s*$/', $tempo, $m)) $minutes = (int)$m[1];
    return $hours * 60 + $minutes;
}

// Export CSV / Excel (simple CSV compatible with Excel)
if (!empty($_GET['export']) && in_array($_GET['export'], ['csv','excel'])) {
    $filename = 'relatorio_os_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');
    // BOM for Excel compat (utf-8)
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['OS','Controle','Equipamento','Setor','Tempo Est (min)','Tempo Real (min)','Membros','R$/h','Custo Est (R$)','Custo Real (R$)','Custo Mat (R$)','Custo Total Est (R$)','Custo Total Real (R$)','Materiais','Fotos']);
    foreach ($detailed as $d) {
        fputcsv($out, [
            $d['id'], $d['controle'], $d['equipamento'], $d['setor'], $d['estimated_min'], $d['real_min'], $d['team_member_count'], number_format($d['hora_homem'],2,'.',''), number_format($d['custo_estimado'],2,'.',''), number_format($d['custo_real'],2,'.',''), number_format($d['material_cost'],2,'.',''), number_format($d['custo_total_estimado'],2,'.',''), number_format($d['custo_total_real'],2,'.',''), $d['material_count'], $d['photo_count']
        ]);
    }
    fclose($out);
    exit;
}

$start = !empty($_GET['start_date']) ? $_GET['start_date'] : '';
$end   = !empty($_GET['end_date']) ? $_GET['end_date'] : '';

// detectar coluna de preço em almoxarifado_produtos (fallback caso não exista)
$possiblePriceCols = ['preco','valor_unitario','valor_estimado','valor','preco_unitario','valor_unit','preco_medio'];
$price_col = null;
$colRes = $conn->query("SHOW COLUMNS FROM almoxarifado_produtos");
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        if (in_array($c['Field'], $possiblePriceCols)) { $price_col = $c['Field']; break; }
    }
}

// montar cláusula SELECT com custo de materiais se tiver coluna de preço
$material_select = "0 AS material_cost";
$join_prod = "";
if ($price_col) {
    $material_select = "SUM(m.quantidade * COALESCE(p.{$price_col},0)) AS material_cost";
    $join_prod = "LEFT JOIN almoxarifado_produtos p ON m.produto_id = p.id";
}

// cláusula WHERE por período
$where = "";
if (!empty($start)) {
    $s = date('Y-m-d', strtotime($start)) . ' 00:00:00';
    $where .= " AND os.data_inicio >= '" . $conn->real_escape_string($s) . "'";
}
if (!empty($end)) {
    $e = date('Y-m-d', strtotime($end)) . ' 23:59:59';
    $where .= " AND os.data_inicio <= '" . $conn->real_escape_string($e) . "'";
}

// Consulta agregada por OS
$sql = "SELECT os.id, s.numero_controle, os.tag_equipamento, s.setor, os.tempo_estimado,
               SUM(TIMESTAMPDIFF(MINUTE, t.data_inicio, t.data_fim)) AS real_minutes,
               COUNT(DISTINCT m.id) AS material_count,
               COUNT(DISTINCT f.id) AS photo_count,
               COUNT(DISTINCT e.usuario_id) AS team_member_count,
               SUM(COALESCE(u.salario,0)) AS sum_salario,
               " . $material_select . "
        FROM manutencao_ordens_servico os
        LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
        LEFT JOIN manutencao_os_checklist_tempos t ON t.os_id = os.id
        LEFT JOIN manutencao_os_materiais m ON m.os_id = os.id
        " . $join_prod . "
        LEFT JOIN manutencao_os_fotos f ON f.os_id = os.id
        LEFT JOIN manutencao_os_equipe e ON e.os_id = os.id
        LEFT JOIN usuarios u ON e.usuario_id = u.id
        WHERE 1=1 " . $where . "
        GROUP BY os.id
        ORDER BY os.data_inicio DESC";

$res = $conn->query($sql);
$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

// preparar arrays para gráficos
$labels = [];
$data_cost_real = [];
$data_cost_est = [];
$data_hora_homem = [];
$data_team = [];
$data_efficiency = [];
$data_materials = [];
$data_team_count = [];
$detailed = [];
foreach ($rows as $row) {
    $estimated_min = parseTempoEstimado($row['tempo_estimado']);
    $real_min = (int)$row['real_minutes'];
    $sum_salario = (float)($row['sum_salario'] ?? 0);
    $hora_homem = $sum_salario ? $sum_salario / 220.0 : 0.0;
    $custo_estimado = ($estimated_min / 60.0) * $hora_homem;
    $custo_real = ($real_min / 60.0) * $hora_homem;
    $material_cost = isset($row['material_cost']) ? (float)$row['material_cost'] : 0.0;
    $custo_total_estimado = $custo_estimado + $material_cost;
    $custo_total_real = $custo_real + $material_cost;

    // eficiência: quanto do estimado foi efetivamente usado (>=100 => terminou antes/mais eficiente)
    $efficiency_percent = 0.0;
    if ($estimated_min > 0) {
        $efficiency_percent = round(($estimated_min / max(1, $real_min)) * 100, 2);
    }

    $labels[] = '#'.$row['id'].' '.($row['numero_controle'] ?? '');
    $data_cost_real[] = round($custo_total_real,2);
    $data_cost_est[] = round($custo_total_estimado,2);
    $data_hora_homem[] = round($hora_homem,2);
    $data_efficiency[] = $efficiency_percent;
    $data_materials[] = (int)$row['material_count'];
    $data_team_count[] = (int)$row['team_member_count'];
    $data_team[] = (int)$row['team_member_count'];

    $detailed[] = [
        'id' => $row['id'],
        'controle' => $row['numero_controle'] ?? '',
        'equipamento' => $row['tag_equipamento'] ?? '',
        'setor' => $row['setor'] ?? '',
        'estimated_min' => $estimated_min,
        'real_min' => $real_min,
        'hora_homem' => $hora_homem,
        'custo_estimado' => $custo_estimado,
        'custo_real' => $custo_real,
        'material_cost' => $material_cost,
        'custo_total_estimado' => $custo_total_estimado,
        'custo_total_real' => $custo_total_real,
        'material_count' => (int)$row['material_count'],
        'photo_count' => (int)$row['photo_count'],
        'team_member_count' => (int)$row['team_member_count']
    ];
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Relatório de OS | Plus Mineral</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="page-header" style="margin:20px 24px 8px 24px">
        <p class="page-sub">Manutenção · Relatório</p>
        <h1 class="page-title">Relatório de Ordens de Serviço</h1>
        <div class="ore-rule"></div>
        <p class="text-muted">Gerado em: <?= date('d/m/Y H:i') ?></p>
        <a class="btn-nav" href="../dashboard.php" style="margin-top:8px;display:inline-block">Voltar ao Painel</a>
    </div>

    <div class="container" style="padding:0 24px 24px 24px">
        <div class="card" style="padding:1rem;margin-bottom:1rem">
            <div style="display:flex;gap:1rem;flex-wrap:wrap">
                <div style="flex:1;min-width:320px">
                    <canvas id="chartCost" height="160"></canvas>
                </div>
                <div style="width:360px">
                    <canvas id="chartHours" height="160"></canvas>
                </div>
            </div>
        </div>

        <div class="card" style="padding:1rem;margin-bottom:1rem">
            <h3 class="card-title">Indicadores Visuais</h3>
            <div style="display:flex;gap:1rem;flex-wrap:wrap">
                <div style="flex:1;min-width:320px">
                    <canvas id="chartEfficiency" height="160"></canvas>
                </div>
                <div style="width:360px;display:flex;flex-direction:column;gap:8px">
                    <div style="flex:1;min-height:120px"><canvas id="chartMaterialsPie" height="120"></canvas></div>
                    <div style="flex:1;min-height:120px"><canvas id="chartTeamPie" height="120"></canvas></div>
                </div>
            </div>
        </div>

        <div class="card" style="padding:1rem">
            <h3 class="card-title">Detalhamento por OS</h3>
            <form method="get" style="display:flex;gap:8px;align-items:center;margin-top:.5rem">
                <label>Período:</label>
                <input type="date" name="start_date" value="<?= htmlspecialchars($start) ?>">
                <input type="date" name="end_date" value="<?= htmlspecialchars($end) ?>">
                <button class="btn-nav btn-nav-ghost" type="submit">Aplicar</button>
                <button class="btn-nav btn-nav-ghost" name="export" value="csv" type="submit">Exportar CSV</button>
                <button class="btn-nav btn-nav-ghost" name="export" value="excel" type="submit">Exportar Excel</button>
            </form>
            <div class="data-table" style="margin-top:0.75rem;overflow:auto">
                <table style="width:100%">
                    <thead>
                        <tr>
                            <th>OS</th>
                            <th>Controle</th>
                            <th>Equipamento</th>
                            <th>Setor</th>
                            <th>Tempo Est.</th>
                            <th>Tempo Real</th>
                            <th>Membros</th>
                            <th>R$/h</th>
                            <th>Custo Est.</th>
                            <th>Custo Real</th>
                            <th>Custo Mat.</th>
                            <th>Custo Total Est.</th>
                            <th>Custo Total Real</th>
                            <th>Materiais</th>
                            <th>Fotos</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($detailed)): foreach ($detailed as $d): ?>
                        <tr>
                            <td>#<?= $d['id'] ?></td>
                            <td><?= htmlspecialchars($d['controle']) ?></td>
                            <td><?= htmlspecialchars($d['equipamento']) ?></td>
                            <td><?= htmlspecialchars($d['setor']) ?></td>
                            <td><?= floor($d['estimated_min']/60) ?>h <?= $d['estimated_min']%60 ?>m</td>
                            <td><?= floor($d['real_min']/60) ?>h <?= $d['real_min']%60 ?>m</td>
                            <td><?= $d['team_member_count'] ?></td>
                            <td>R$ <?= number_format($d['hora_homem'],2,',','.') ?></td>
                            <td>R$ <?= number_format($d['custo_estimado'],2,',','.') ?></td>
                            <td>R$ <?= number_format($d['custo_real'],2,',','.') ?></td>
                            <td>R$ <?= number_format($d['material_cost'],2,',','.') ?></td>
                            <td>R$ <?= number_format($d['custo_total_estimado'],2,',','.') ?></td>
                            <td>R$ <?= number_format($d['custo_total_real'],2,',','.') ?></td>
                            <td><?= $d['material_count'] ?></td>
                            <td><?= $d['photo_count'] ?></td>
                            <td><a class="btn-nav btn-nav-ghost" href="visualizar_os.php?id=<?= $d['id'] ?>">Detalhes</a></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="16">Nenhuma ordem encontrada.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const labels = <?= json_encode($labels) ?>;
        const costReal = <?= json_encode($data_cost_real) ?>;
        const costEst = <?= json_encode($data_cost_est) ?>;
        const hours = <?= json_encode($data_hora_homem) ?>;
        const efficiency = <?= json_encode($data_efficiency) ?>;
        const materials = <?= json_encode($data_materials) ?>;
        const teamCounts = <?= json_encode($data_team_count) ?>;

        // Paleta Plus Mineral
        const palette = {
            primary: 'rgba(78,158,110,0.95)',
            primarySoft: 'rgba(78,158,110,0.12)',
            accent: 'rgba(200,145,62,0.95)',
            accentSoft: 'rgba(200,145,62,0.12)',
            blue: 'rgba(99,140,230,0.95)',
            blueSoft: 'rgba(99,140,230,0.12)',
            grid: 'rgba(0,0,0,0.06)'
        };

        function colorScale(baseHue) {
            return labels.map((_,i)=> `hsl(${(baseHue + i*28) % 360} 65% 48%)`);
        }

        const commonOptions = {
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: 8 },
            plugins: {
                legend: { position: 'top', labels: { boxWidth: 12, padding: 10, usePointStyle: true, font: { size: 12 } } },
                tooltip: { mode: 'index', intersect: false }
            }
        };

        // Gráfico de custos (barras)
        const ctx = document.getElementById('chartCost').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    { label: 'Custo Real (R$)', data: costReal, backgroundColor: palette.primary, borderColor: palette.primary, borderWidth: 1 },
                    { label: 'Custo Estimado (R$)', data: costEst, backgroundColor: palette.accent, borderColor: palette.accent, borderWidth: 1 }
                ]
            },
            options: Object.assign({}, commonOptions, { scales: { y: { beginAtZero: true, grid: { color: palette.grid } }, x: { grid: { display: false } } } })
        });

        // R$/h (doughnut)
        const ctx2 = document.getElementById('chartHours').getContext('2d');
        new Chart(ctx2, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ label: 'R$/h', data: hours, backgroundColor: colorScale(140) }] },
            options: Object.assign({}, commonOptions, { plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 11 } } } } })
        });

        // Eficiência (%) - linha
        const ctx3 = document.getElementById('chartEfficiency').getContext('2d');
        new Chart(ctx3, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{ label: 'Eficiência (%)', data: efficiency, borderColor: palette.blue, backgroundColor: palette.blueSoft, tension: 0.25, fill: true, pointRadius: 3 }]
            },
            options: Object.assign({}, commonOptions, { scales: { y: { beginAtZero: true, grid: { color: palette.grid } }, x: { grid: { display: false } } }, plugins: { legend: { position: 'top' } } })
        });

        // Pizza: Materiais por OS
        const ctxMat = document.getElementById('chartMaterialsPie').getContext('2d');
        new Chart(ctxMat, {
            type: 'pie',
            data: { labels: labels, datasets: [{ data: materials, backgroundColor: colorScale(20) }] },
            options: Object.assign({}, commonOptions, { plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } } })
        });

        // Pizza: Distribuição da equipe
        const ctxTeam = document.getElementById('chartTeamPie').getContext('2d');
        new Chart(ctxTeam, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: teamCounts, backgroundColor: colorScale(220) }] },
            options: Object.assign({}, commonOptions, { plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } } })
        });
    </script>
</body>
</html>
