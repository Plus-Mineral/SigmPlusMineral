<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id = $_GET['id'] ?? 0;

// Busca completa com JOIN para evitar erros de campos inexistentes
$stmt_os = $conn->prepare("SELECT os.*, s.numero_controle, s.prioridade as prioridade_solicitacao 
        FROM manutencao_ordens_servico os
        LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
        WHERE os.id = ?");
$stmt_os->bind_param('i', $id);
$stmt_os->execute();
$res_os = $stmt_os->get_result();
$os = $res_os->fetch_assoc();
$stmt_os->close();

if (!$os) die("Ordem de Serviço não encontrada.");

$atraso_texto = "";
if ($os['status'] == 'Finalizada' && !empty($os['data_previsao_termino'])) {
    $stmt_ultimo_fim = $conn->prepare("SELECT MAX(data_fim) as ultimo FROM manutencao_os_checklist_tempos WHERE os_id = ?");
    $stmt_ultimo_fim->bind_param('i', $id);
    $stmt_ultimo_fim->execute();
    $ultimo_fim = $stmt_ultimo_fim->get_result()->fetch_assoc()['ultimo'];
    $stmt_ultimo_fim->close();

    if ($ultimo_fim) {
        $prev = new DateTime($os['data_previsao_termino']);
        $real_fim = new DateTime($ultimo_fim);
        $diff = $prev->diff($real_fim);
        
        if ($real_fim > $prev) {
            $atraso_texto = " (Atraso de " . $diff->h . "h " . $diff->i . "min)";
        } else {
            $atraso_texto = " (Finalizado antecipadamente)";
        }
    }
}

// Busca Equipe
$stmt_equipe = $conn->prepare("SELECT u.nome_completo FROM manutencao_os_equipe e JOIN usuarios u ON e.usuario_id = u.id WHERE e.os_id = ?");
$stmt_equipe->bind_param('i', $id);
$stmt_equipe->execute();
$res_equipe = $stmt_equipe->get_result();
$stmt_equipe->close();

// Busca Materiais
$stmt_mat = $conn->prepare("SELECT m.*, p.nome, p.unidade_medida FROM manutencao_os_materiais m JOIN almoxarifado_produtos p ON m.produto_id = p.id WHERE m.os_id = ?");
$stmt_mat->bind_param('i', $id);
$stmt_mat->execute();
$res_mat = $stmt_mat->get_result();
$stmt_mat->close();

$tarefas_gantt = [];
$data_inicio_base = !empty($os['data_inicio']) ? date('Y-m-d', strtotime($os['data_inicio'])) : date('Y-m-d');
$status_atual = trim($os['status']);
$progresso_geral = ($status_atual == 'Finalizada') ? 100 : (($status_atual == 'Em Execução') ? 50 : 0);

// Processamento das tarefas
$linhas = preg_split('/[,\n]+/', $os['descricao_servico']);
$acumulado_dias = 0;

foreach ($linhas as $i => $linha) {
    $nome_tarefa = trim($linha);
    if (empty($nome_tarefa) || $nome_tarefa == "Nenhuma tarefa detalhada informada.") continue;

    // Simula cronologia: cada tarefa ocupa 1 dia para visualização clara no gráfico
    $start = date('Y-m-d', strtotime("$data_inicio_base + $acumulado_dias days"));
    $end = date('Y-m-d', strtotime("$start + 1 day"));
    $acumulado_dias++;

    $tarefas_gantt[] = [
        'name' => htmlspecialchars($nome_tarefa),
        'start' => $start,
        'end' => $end,
        'progress' => $progresso_geral
    ];
}

if (empty($tarefas_gantt)) {
    $tarefas_gantt[] = [
        'name' => "Execução Geral",
        'start' => $data_inicio_base,
        'end' => date('Y-m-d', strtotime($data_inicio_base . ' + 1 day')),
        'progress' => $progresso_geral
    ];
}
// Busca os tempos reais das atividades
$res_tempos = $conn->query("SELECT * FROM manutencao_os_checklist_tempos WHERE os_id = $id ORDER BY tarefa_index ASC");
$tempos_reais = [];
while($row = $res_tempos->fetch_assoc()) {
    $tempos_reais[$row['tarefa_index']] = $row;
}

// Função auxiliar para calcular duração
function calcularDuracao($inicio, $fim) {
    if (!$inicio || !$fim) return "---";
    $t1 = new DateTime($inicio);
    $t2 = new DateTime($fim);
    $intervalo = $t1->diff($t2);
    
    $partes = [];
    if ($intervalo->h > 0) $partes[] = $intervalo->h . "h";
    if ($intervalo->i > 0) $partes[] = $intervalo->i . "min";
    if ($intervalo->s > 0 && empty($partes)) $partes[] = $intervalo->s . "seg";
    
    return empty($partes) ? "0min" : implode(" ", $partes);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>OS #<?= $id ?> - Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --plus-green: #004d40; /* Verde Petróleo */
            --plus-gold: #c5a059;  /* Dourado Plus */
            --plus-dark: #1a1a1a;
            --plus-light: #f8f9fa;
        }
        body { background-color: #e9ecef; font-family: 'Segoe UI', Roboto, sans-serif; }
        
        /* Estilo Header Plus */
        .os-header { 
            background: var(--plus-green); 
            color: white; 
            border-radius: 12px 12px 0 0; 
            padding: 20px;
            border-bottom: 4px solid var(--plus-gold);
        }
        .logo-placeholder { 
            background: white; 
            padding: 10px; 
            border-radius: 8px; 
            max-width: 150px;
        }

        .card { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .section-title { 
            color: var(--plus-green); 
            font-weight: 700; 
            font-size: 0.9rem; 
            text-transform: uppercase; 
            letter-spacing: 1px;
            border-left: 4px solid var(--plus-gold);
            padding-left: 10px;
            margin-bottom: 15px;
        }

        .info-label { font-size: 11px; font-weight: 700; color: #6c757d; text-transform: uppercase; }
        .info-value { font-size: 14px; font-weight: 600; color: var(--plus-dark); display: block; padding: 5px 0; }
        
        .form-control[readonly] { background-color: transparent; border: 1px solid transparent; padding-left: 0; font-weight: 600; }
        .editable .form-control { border: 1px solid #ced4da !important; padding-left: 10px !important; background: #fff !important; }

        .badge-status { background: var(--plus-gold); color: var(--plus-dark); font-weight: 700; }
        .btn-plus { background: var(--plus-green); color: white; border: none; transition: 0.3s; }
        .btn-plus:hover { background: #00332c; color: var(--plus-gold); }
        
        /* Container do Novo Gráfico */
        .gantt-container { width: 100%; overflow-x: auto; background: white; padding: 20px; border-radius: 8px; }
        #ganttCanvas { display: block; cursor: default; }
        @media print { .no-print { display: none !important; } body { background: white; } .card { box-shadow: none; border: 1px solid #eee; } }
    </style>
</head>
<body>

<div class="container py-4">
    <div class="d-flex justify-content-between mb-3 no-print">
        <a href="../manutencao/gerenciar_os.php" class="btn btn-sm btn-light border"><i class="bi bi-arrow-left"></i> Painel de Controle</a>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-plus" onclick="habilitarEdicao()"><i class="bi bi-pencil"></i> EDITAR</button>
            <button class="btn btn-sm btn-danger" onclick="gerarPDF()"><i class="bi bi-file-pdf"></i> PDF</button>
        </div>
    </div>

    <div id="conteudo-os">
        <div class="os-header d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-0">ORDEM DE SERVIÇO #<?= $os['id'] ?></h2>
                <span class="opacity-75">Sistema Integrado de Gestão Mineral - Plus Mineral</span>
            </div>
            <div class="text-end">
                <div class="logo-placeholder mb-2">
                    <img src="../img/logo_plus.png" alt="Plus Mineral" style="max-width: 200%;">
                </div>
                <span class="badge badge-status text-uppercase"><?= $os['status'] ?></span>
            </div>
        </div>

        <div class="bg-white p-4 rounded-bottom shadow-sm">
            <div class="row g-4">
                <div class="col-md-8">
                    <div class="section-title">Informações Gerais</div>
                    <form id="formEdicao">
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="info-label">Nº Controle (SS)</label>
                                <span class="info-value text-primary"><?= $os['numero_controle'] ?? 'S/N' ?></span>
                            </div>
                            <div class="col-md-4">
                                <label class="info-label">Tag / Equipamento</label>
                                <input type="text" name="tag_equipamento" class="form-control" value="<?= $os['tag_equipamento'] ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="info-label">Prioridade Real</label>
                                <span class="info-value text-danger"><i class="bi bi-exclamation-triangle"></i> <?= $os['prioridade_real'] ?? 'Normal' ?></span>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="info-label">Data Início</label>
                                <input type="datetime-local" name="data_inicio" class="form-control" value="<?= date('Y-m-d\TH:i', strtotime($os['data_inicio'])) ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="info-label">Previsão Término</label>
                                <input type="datetime-local" name="data_previsao_termino" class="form-control" value="<?= $os['data_previsao_termino'] ? date('Y-m-d\TH:i', strtotime($os['data_previsao_termino'])) : '' ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="info-label">Tempo Estimado</label>
                                <input type="text" name="tempo_estimado" class="form-control" value="<?= $os['tempo_estimado'] ?>" readonly>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="info-label">Tipo Manutenção</label>
                                <input type="text" class="form-control" value="<?= $os['tipo_manutencao'] ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="info-label">Área</label>
                                <input type="text" class="form-control" value="<?= $os['area_manutencao'] ?>" readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="info-label">Descrição do Serviço Executado</label>
                            <textarea name="descricao_servico" rows="3" class="form-control" readonly><?= $os['descricao_servico'] ?></textarea>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="info-label">Equipamentos de Apoio</label>
                                <input type="text" name="maquinas_pesadas" class="form-control" value="<?= $os['maquinas_pesadas'] ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="info-label">Observações</label>
                                <input type="text" name="observacoes" class="form-control" value="<?= $os['observacoes'] ?? '' ?>" readonly>
                            </div>
                        </div>

                        <button type="submit" id="btnSalvar" class="btn btn-success d-none no-print w-100 fw-bold">SALVAR ALTERAÇÕES</button>
                    </form>
                    
                    <?php if ($os['status'] == 'Finalizada'): ?>
<div class="section-title mt-4">Relatório de Execução Real (Checklist)</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
            <thead class="bg-light">
                <tr>
                    <th class="ps-3">Atividade</th>
                    <th>Início</th>
                    <th>Término</th>
                    <th>Duração</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                // Usamos o mesmo loop das linhas do Gantt para manter a ordem
                foreach ($linhas as $i => $linha): 
                    $nome_tarefa = trim($linha);
                    if (empty($nome_tarefa) || $nome_tarefa == "Nenhuma tarefa detalhada informada.") continue;
                    
                    $real = $tempos_reais[$i] ?? null;
                    $inicio = $real['data_inicio'] ?? null;
                    $fim = $real['data_fim'] ?? null;
                    $duracao = calcularDuracao($inicio, $fim);
                ?>
                <tr>
                    <td class="ps-3 fw-bold"><?= htmlspecialchars($nome_tarefa) ?></td>
                    <td class="text-muted"><?= $inicio ? date('d/m/H:i', strtotime($inicio)) : '---' ?></td>
                    <td class="text-muted"><?= $fim ? date('d/m/H:i', strtotime($fim)) : '---' ?></td>
                    <td class="fw-bold text-primary"><?= $duracao ?></td>
                    <td class="text-center">
                        <?php if ($fim): ?>
                            <span class="badge bg-success-subtle text-success border border-success">Concluída</span>
                        <?php elseif ($inicio): ?>
                            <span class="badge bg-warning-subtle text-warning border border-warning">Incompleta</span>
                        <?php else: ?>
                            <span class="badge bg-light text-muted border">Não iniciada</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

                    <div class="section-title">Cronograma de Atividades</div>
                    <div class="gantt-container border">
                        <canvas id="ganttCanvas"></canvas>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card bg-light border-0">
                        <div class="card-body">
                            <div class="section-title">Equipe Técnica</div>
                            <?php while($eq = $res_equipe->fetch_assoc()): ?>
                                <div class="d-flex align-items-center mb-2 p-2 bg-white rounded shadow-sm">
                                    <i class="bi bi-person-circle fs-4 me-2 text-muted"></i>
                                    <span class="small fw-bold"><?= $eq['nome_completo'] ?></span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>

                    <div class="card border-0" style="background: #fff8e1;">
                        <div class="card-body">
                            <div class="section-title">Materiais & Peças</div>
                            <table class="table table-sm table-borderless small">
                                <thead>
                                    <tr class="text-muted">
                                        <th>ITEM</th>
                                        <th class="text-center">QTD</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($mat = $res_mat->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $mat['nome'] ?></td>
                                            <td class="text-center fw-bold"><?= $mat['quantidade'] ?> <?= $mat['unidade_medida'] ?></td>
                                        </tr>
                                    <?php endwhile; if($res_mat->num_rows == 0) echo "<tr><td colspan='2'>Nenhum material solicitado.</td></tr>"; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tarefas = <?= json_encode($tarefas_gantt) ?>;
    const canvas = document.getElementById('ganttCanvas');
    const ctx = canvas.getContext('2d');

    // Configurações de Design (Plus Mineral Style)
    const rowHeight = 40;
    const padding = 20;
    const chartWidth = 800;
    const labelWidth = 200;
    const barHeight = 25;
    
    canvas.width = chartWidth;
    canvas.height = (tarefas.length * rowHeight) + 50;

    function drawGantt() {
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        // Desenhar Fundo e Linhas
        tarefas.forEach((t, i) => {
            const y = (i * rowHeight) + 40;
            
            // Linhas horizontais
            ctx.strokeStyle = '#eee';
            ctx.beginPath();
            ctx.moveTo(0, y + rowHeight);
            ctx.lineTo(chartWidth, y + rowHeight);
            ctx.stroke();

            // Nomes das Tarefas
            ctx.fillStyle = '#333';
            ctx.font = 'bold 12px Segoe UI';
            ctx.fillText(t.name, 10, y + (rowHeight/2) + 5);

            // Desenhar Barra da Tarefa (Verde Plus)
            const barWidth = 400; // Largura fixa para exemplo linear
            const barX = labelWidth + (i * 20); // Escalonamento simples
            
            // Sombra da barra
            ctx.fillStyle = 'rgba(0,0,0,0.1)';
            ctx.fillRect(barX + 2, y + 8, barWidth, barHeight);

            // Barra Principal
            ctx.fillStyle = '#004d40';
            ctx.fillRect(barX, y + 6, barWidth, barHeight);

            // Progresso (Dourado Plus)
            if(t.progress > 0) {
                ctx.fillStyle = '#c5a059';
                ctx.fillRect(barX, y + 6, barWidth * (t.progress / 100), barHeight);
            }

            // Texto de Datas
            ctx.fillStyle = '#666';
            ctx.font = '10px Arial';
            ctx.fillText(`${t.start} até ${t.end}`, barX, y + rowHeight);
        });

        // Cabeçalho do Gráfico
        ctx.fillStyle = '#f4f4f4';
        ctx.fillRect(0, 0, chartWidth, 30);
        ctx.fillStyle = '#004d40';
        ctx.font = 'bold 11px Segoe UI';
        ctx.fillText("ATIVIDADES", 10, 20);
        ctx.fillText("CRONOGRAMA ESTIMADO (DIAS)", labelWidth + 10, 20);
    }

    drawGantt();
});
</script>

<script>

function habilitarEdicao() {
    document.getElementById('formEdicao').classList.add('editable');
    const inputs = document.querySelectorAll('#formEdicao input, #formEdicao textarea');
    inputs.forEach(i => i.readOnly = false);
    document.getElementById('btnSalvar').classList.remove('d-none');
}

async function gerarPDF() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('p', 'mm', 'a4');
    const element = document.getElementById('conteudo-os');
    
    await html2canvas(element, { scale: 2 }).then(canvas => {
        const imgData = canvas.toDataURL('image/png');
        const pdfWidth = doc.internal.pageSize.getWidth();
        const pdfHeight = (canvas.height * pdfWidth) / canvas.width;
        doc.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
        doc.save('OS_PLUS_MINERAL_<?= $id ?>.pdf');
    });
}
</script>
</body>
</html>
