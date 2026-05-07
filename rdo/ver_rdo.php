<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id = $_GET['id'] ?? 0;

// 1. Busca dados principais do RDO
$query = "SELECT * FROM rdo_mineracao WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$rdo = $stmt->get_result()->fetch_assoc();

if (!$rdo) { 
    die("RDO não encontrado."); 
}

// NOVO: Busca a Equipe (Presença) vinculada a este RDO
$query_equipe = "SELECT p.status, u.nome_completo, u.funcao 
                 FROM rdo_presenca p 
                 JOIN usuarios u ON p.usuario_id = u.id 
                 WHERE p.rdo_id = ? 
                 ORDER BY u.nome_completo ASC";
$stmt_e = $conn->prepare($query_equipe);
$stmt_e->bind_param("i", $id);
$stmt_e->execute();
$equipe = $stmt_e->get_result();

// 1. Busca todas as amostras uma única vez
$sql_densidade = "SELECT horario_amostra, valor_densidade, vazao_m3h, tipo FROM rdo_densidades WHERE rdo_id = ? ORDER BY horario_amostra ASC";
$stmt_dens = $conn->prepare($sql_densidade);
$stmt_dens->bind_param("i", $id);
$stmt_dens->execute();
$res_densidade = $stmt_dens->get_result();

// 2. Inicializa os arrays que serão usados no HTML e no JS
$amostras_entrada = [];
$amostras_saida = [];
$amostras_por_hora = []; // Para organizar o gráfico

while($d = $res_densidade->fetch_assoc()) {
    $hora = date('H:i', strtotime($d['horario_amostra']));
    
    // Organiza para as Tabelas HTML
    if ($d['tipo'] == 'entrada') {
        $amostras_entrada[] = $d;
    } else {
        $amostras_saida[] = $d;
    }

    // Organiza para o Gráfico (agrupa por hora para evitar labels duplicados no eixo X)
    $amostras_por_hora[$hora][$d['tipo']] = (float)$d['valor_densidade'];
}

// 3. Prepara as variáveis específicas para o Chart.js
$labels = [];
$dens_entrada_grafico = [];
$dens_saida_grafico = [];

// Ordena as chaves (horários) para garantir a ordem cronológica no gráfico
ksort($amostras_por_hora);

foreach($amostras_por_hora as $hora => $tipos) {
    $labels[] = $hora;
    // Se não houver leitura de um tipo em determinada hora, envia null para o gráfico não quebrar
    $dens_entrada_grafico[] = $tipos['entrada'] ?? null;
    $dens_saida_grafico[] = $tipos['saida'] ?? null;
}

// 2. Busca Paradas
$query_p = "SELECT area, hora_inicio, hora_termino, real_min, motivo, previsao_min, horario_retomada FROM rdo_paradas WHERE rdo_id = ?";
$stmt_p = $conn->prepare($query_p);
$stmt_p->bind_param("i", $id);
$stmt_p->execute();
$paradas = $stmt_p->get_result();

// 3. Busca Mídias
$query_m = "SELECT * FROM rdo_fotos WHERE rdo_id = ?";
$stmt_m = $conn->prepare($query_m);
$stmt_m->bind_param("i", $id);
$stmt_m->execute();
$midias = $stmt_m->get_result();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Visualizar RDO #<?= $rdo['id'] ?> | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        .header-print { background: var(--plus-dark); color: white; border-radius: 0 0 20px 20px; }
        .card-detalhe { border: none; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); margin-bottom: 20px; background: white; }
        .section-title { color: var(--plus-dark); font-weight: 800; border-bottom: 2px solid var(--plus-gold); padding-bottom: 5px; margin-bottom: 15px; text-transform: uppercase; font-size: 0.9rem; }
        .badge-presence { font-size: 0.7rem; padding: 4px 8px; border-radius: 5px; }
        .espinha-view { display: flex; gap: 8px; justify-content: center; overflow-x: auto; padding: 20px; background: #fff; border-radius: 10px; }
        .coluna-bicos { display: flex; flex-direction: column; gap: 3px; align-items: center; }
        .bico-v { width: 10px; height: 10px; background: #e9ecef; border-radius: 2px; }
        .bico-v.blocked { background: #dc3545; box-shadow: 0 0 5px rgba(220, 53, 69, 0.5); }
        .label-c { font-size: 8px; font-weight: bold; margin-top: 5px; }
        .media-container { border-radius: 10px; overflow: hidden; background: #000; height: 250px; display: flex; align-items: center; justify-content: center; border: 1px solid #ddd; margin-bottom: 15px; }
        .media-container img, .media-container video { max-width: 100%; max-height: 100%; object-fit: contain; }
        @media print { .no-print { display: none; } body { padding: 0; background: white; } }
    </style>
</head>
<body class="pb-5">

<div class="container mt-4">
    <div class="header-print p-4 mb-4 d-flex justify-content-between align-items-center shadow">
        <div>
            <h3 class="fw-bold mb-0">RDO #<?= $rdo['id'] ?></h3>
            <p class="mb-0 opacity-75">Data: <?= date('d/m/Y', strtotime($rdo['data_rdo'])) ?> | Turno: <?= $rdo['turno'] ?></p>
        </div>
        <div class="no-print">
            <button onclick="window.print()" class="btn btn-light btn-sm fw-bold me-2"><i class="bi bi-printer"></i> Imprimir</button>
            <a href="listar_rdos.php" class="btn btn-outline-light btn-sm fw-bold">Voltar</a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card card-detalhe p-4">
                <div class="section-title">Informações Gerais</div>
                <div class="row text-center">
                    <div class="col-3 border-end"><small class="text-muted d-block">Clima</small><strong><?= htmlspecialchars($rdo['clima']) ?></strong></div>
                    <div class="col-3 border-end"><small class="text-muted d-block">Líder</small><strong><?= htmlspecialchars($rdo['lider_turno']) ?></strong></div>
                    <div class="col-3 border-end"><small class="text-muted d-block">Tanque</small><span class="badge <?= $rdo['nivel_agua_ok'] ? 'bg-success' : 'bg-danger' ?>"><?= $rdo['nivel_agua_ok'] ? 'DENTRO DA META' : 'ABAIXO' ?></span></div>
                    <div class="col-3"><small class="text-muted d-block">Obstrução</small><span class="badge <?= $rdo['obstrucao_bicos'] ? 'bg-danger' : 'bg-success' ?>"><?= $rdo['obstrucao_bicos'] ? 'DETECTADA' : 'NÃO' ?></span></div>
					<div class="col-3"><small class="text-muted d-block">Calha Obstruida</small><span class="badge <?= $rdo['calha_obstruida'] ? 'bg-danger' : 'bg-success' ?>"><?= $rdo['calha_obstruida'] ? 'OBSTRUIDA' : 'LIMPA' ?></span></div>
					<div class="col-3"><small class="text-muted d-block">Nível das Comportas</small><span class="badge <?= $rdo['calha_obstruida'] ? 'bg-danger' : 'bg-success' ?>"><?= $rdo['calha_obstruida'] ? 'Ajuste necessário' : 'Correto' ?></span></div>
					
                </div>
            </div>

            <div class="card card-detalhe p-4">
                <div class="section-title">Equipe do Turno</div>
                <div class="row g-3">
                    <?php if($equipe && $equipe->num_rows > 0): ?>
                        <?php while($e = $equipe->fetch_assoc()): ?>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center p-2 border rounded-3 bg-white">
                                <div>
                                    <span class="d-block fw-bold small text-uppercase"><?= htmlspecialchars($e['nome_completo']) ?></span>
                                    <small class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($e['funcao']) ?></small>
                                </div>
                                <span class="badge-presence <?= $e['status'] == 'presente' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                    <?= strtoupper($e['status']) ?>
                                </span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12 text-center text-muted small py-2">Lista de presença não registrada para este RDO.</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if($rdo['obstrucao_bicos']): ?>
            <div class="card card-detalhe p-4">
                <div class="section-title text-danger">Mapa de Obstrução de Bicos</div>
                <div class="espinha-view" id="mapaView"></div>
                <input type="hidden" id="dadosMapa" value="<?= htmlspecialchars($rdo['mapa_obstrucao']) ?>">
            </div>
            <?php endif; ?>

            <div class="card card-detalhe p-4">
                <div class="section-title">Registro de Paradas</div>
                <div class="table-responsive">
                    <table class="table table-bordered bg-white shadow-sm align-middle">
                        <thead class="table-dark small text-uppercase">
                            <tr>
                                <th>Área</th>
                                <th>Início</th>
                                <th>Término</th>
                                <th class="text-success">Retomada</th>
                                <th class="text-center">Prev (min)</th>
                                <th class="text-center">Real (min)</th>
                                <th>Motivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($paradas && $paradas->num_rows > 0): ?>
                                <?php while($p = $paradas->fetch_assoc()): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border"><?= $p['area'] ?></span></td>
                                    <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                                    <td><?= date('H:i', strtotime($p['hora_termino'])) ?></td>
                                    <td class="text-success fw-bold"><?= !empty($p['horario_retomada']) ? date('H:i', strtotime($p['horario_retomada'])) : '--:--' ?></td>
                                    <td class="text-center text-muted"><?= $p['previsao_min'] ?></td>
                                    <td class="text-center fw-bold <?= $p['real_min'] > $p['previsao_min'] ? 'text-danger' : 'text-success' ?>">
                                        <?= $p['real_min'] ?>
                                    </td>
                                    <td><small><?= htmlspecialchars($p['motivo']) ?></small></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="text-center text-muted py-3">Nenhuma parada registrada.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="card card-detalhe p-4">
    <div class="section-title">Controle de Vazão e Densidade</div>
    
    <!-- Gráfico Unificado -->
    <div style="height: 250px; margin-bottom: 30px;">
        <canvas id="graficoDensidade"></canvas>
    </div>

    <div class="row">
        <!-- Tabela Entrada -->
        <div class="col-md-6 border-end">
            <h6 class="fw-bold text-primary small mb-3"><i class="bi bi-arrow-right-circle"></i> VAZÃO DE ENTRADA</h6>
            <div class="table-responsive">
                <table class="table table-sm table-hover" style="font-size: 0.85rem;">
                    <thead class="bg-light">
                        <tr>
                            <th>Horário</th>
                            <th>M³/h</th>
                            <th>g/Cm³</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($amostras_entrada as $am): ?>
                        <tr>
                            <td><?= date('H:i', strtotime($am['horario_amostra'])) ?></td>
                            <td><?= number_format($am['vazao_m3h'], 2, ',', '.') ?></td>
                            <td class="fw-bold"><?= number_format($am['valor_densidade'], 3, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; if(empty($amostras_entrada)) echo '<tr><td colspan="3" class="text-center text-muted">Nenhum registro.</td></tr>'; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tabela Saída -->
        <div class="col-md-6">
            <h6 class="fw-bold text-success small mb-3"><i class="bi bi-arrow-left-circle"></i> VAZÃO DE SAÍDA</h6>
            <div class="table-responsive">
                <table class="table table-sm table-hover" style="font-size: 0.85rem;">
                    <thead class="bg-light">
                        <tr>
                            <th>Horário</th>
                            <th>M³/h</th>
                            <th>g/Cm³</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($amostras_saida as $am): ?>
                        <tr>
                            <td><?= date('H:i', strtotime($am['horario_amostra'])) ?></td>
                            <td><?= number_format($am['vazao_m3h'], 2, ',', '.') ?></td>
                            <td class="fw-bold"><?= number_format($am['valor_densidade'], 3, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; if(empty($amostras_saida)) echo '<tr><td colspan="3" class="text-center text-muted">Nenhum registro.</td></tr>'; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

            <div class="card card-detalhe p-4">
                <div class="section-title">Relatório Descritivo do Turno</div>
                <p class="bg-light p-3 rounded-3" style="white-space: pre-wrap; min-height: 100px; font-size: 0.95rem; border: 1px solid #eee;"><?= $rdo['comentarios'] ?: 'Nenhuma observação registrada.' ?></p>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-detalhe p-4">
                <div class="section-title">Evidências Visuais</div>
                <div class="row">
                    <?php if($midias && $midias->num_rows > 0): ?>
                        <?php while($m = $midias->fetch_assoc()): 
                            $caminho = $m['caminho'];
                            $ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
                            $is_video = in_array($ext, ['mp4', 'webm', 'mov']);
                        ?>
                            <div class="col-12">
                                <div class="media-container shadow-sm">
                                    <?php if ($is_video): ?>
                                        <video controls><source src="<?= $caminho ?>" type="video/<?= $ext ?>"></video>
                                    <?php else: ?>
                                        <a href="<?= $caminho ?>" target="_blank">
                                            <img src="<?= $caminho ?>" alt="Foto Turno">
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-camera-video-off fs-1 text-muted"></i>
                            <p class="text-muted mt-2 small">Nenhuma evidência anexada.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Mesmos scripts do Mapa e do Chart.js que você já possuía...
function desenharMapaView() {
    const container = document.getElementById('mapaView');
    if(!container) return;
    const valorMapa = document.getElementById('dadosMapa').value;
    const bicosObstruidos = valorMapa ? valorMapa.split('|') : [];
    
    const criarColunaView = (i, lado) => {
        const col = document.createElement('div');
        col.className = 'coluna-bicos';
        for (let j = 1; j <= 11; j++) {
            const bico = document.createElement('div');
            const idBico = `C${i}${lado}-B${j}`;
            bico.className = 'bico-v' + (bicosObstruidos.includes(idBico) ? ' blocked' : '');
            bico.title = idBico;
            col.appendChild(bico);
        }
        const label = document.createElement('div');
        label.className = 'label-c';
        label.innerText = 'C' + (i < 10 ? '0' + i : i);
        col.appendChild(label);
        return col;
    };

    for (let i = 1; i <= 11; i++) container.appendChild(criarColunaView(i, 'L'));
    const eixo = document.createElement('div');
    eixo.className = 'mx-2 d-flex align-items-center';
    eixo.innerHTML = '<div style="width: 2px; height: 130px; background: #b08d57; opacity: 0.5;"></div>';
    container.appendChild(eixo);
    for (let i = 11; i >= 1; i--) container.appendChild(criarColunaView(i, 'R'));
}

const ctx = document.getElementById('graficoDensidade');
if (ctx) {
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($labels); ?>,
            datasets: [
                {
                    label: 'Entrada (g/cm³)',
                    data: <?php echo json_encode($dens_entrada_grafico); ?>,
                    borderColor: '#0d6efd',
                    backgroundColor: '#0d6efd',
                    borderWidth: 3,
                    tension: 0.4,
                    pointStyle: 'circle',
                    pointRadius: 5
                },
                {
                    label: 'Saída (g/cm³)',
                    data: <?php echo json_encode($dens_saida_grafico); ?>,
                    borderColor: '#e95939',
                    borderDash: [5, 5],
                    borderWidth: 2,
                    tension: 0.4,
                    pointStyle: 'rect',
                    pointRadius: 5
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top', labels: { usePointStyle: true } }
            },
            scales: {
                y: { 
                    beginAtZero: false,
                    ticks: { callback: function(value) { return value.toFixed(2); } }
                }
            }
        }
    });
}

window.onload = desenharMapaView;
</script>
</body>
</html>