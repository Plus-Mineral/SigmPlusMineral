<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');
require_once('../cfg/function_ponto.php');

$user_id = (int)$_GET['id'];
$mes_ref = isset($_GET['mes']) ? $_GET['mes'] : date('Y-m');

$stmt_func = $conn->prepare("SELECT id, matricula, nome_completo, turno FROM usuarios WHERE id = ?");
$stmt_func->bind_param('i', $user_id);
$stmt_func->execute();
$funcionario = $stmt_func->get_result()->fetch_assoc();
$stmt_func->close();

// Definição das regras de turno
$turno_info = [
    'Administrativo' => ['inicio' => '07:00', 'fim' => '16:00', 'jornada' => 8],
    'A' => ['inicio' => '08:00', 'fim' => '20:00', 'jornada' => 11],
    'B' => ['inicio' => '08:00', 'fim' => '20:00', 'jornada' => 11],
    'C' => ['inicio' => '20:00', 'fim' => '08:00', 'jornada' => 11],
    'D' => ['inicio' => '20:00', 'fim' => '08:00', 'jornada' => 11],
];
$config_turno = $turno_info[$funcionario['turno']] ?? $turno_info['Administrativo'];

// BUSCA ESCALA DO MÊS
$escalas = [];
$stmt_e = $conn->prepare("SELECT data_escala, status FROM escala_trabalho WHERE usuario_id = ? AND DATE_FORMAT(data_escala, '%Y-%m') = ?");
$stmt_e->bind_param("is", $user_id, $mes_ref);
$stmt_e->execute();
$res_e = $stmt_e->get_result();
while($r = $res_e->fetch_assoc()) {
    $escalas[$r['data_escala']] = $r['status'];
}

// LÓGICA DE SALVAR
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_ponto'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) { exit('Token Inválido'); }
    
    $stmt_check = $conn->prepare("SELECT id FROM registro_ponto WHERE usuario_id = ? AND data_registro = ?");
    $stmt_update = $conn->prepare("UPDATE registro_ponto SET entrada_1 = ?, saida_1 = ?, saida_2 = ?, ajuste_manual = ?, editado_por_id = ? WHERE usuario_id = ? AND data_registro = ?");
    $stmt_insert = $conn->prepare("INSERT INTO registro_ponto (usuario_id, data_registro, entrada_1, saida_1, saida_2, ajuste_manual, editado_por_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($_POST['ponto'] as $data => $campos) {
        $e1 = !empty($campos['e1']) ? $campos['e1'] : null;
        $s1 = !empty($campos['s1']) ? $campos['s1'] : null;
        $s2 = !empty($campos['s2']) ? $campos['s2'] : null;
        $ajuste = (float)($campos['ajuste'] ?? 0);
        
        $stmt_check->bind_param('is', $user_id, $data);
        $stmt_check->execute();
        $res_check = $stmt_check->get_result();
        
        if ($res_check->num_rows > 0) {
            $stmt_update->bind_param('sssdiis', $e1, $s1, $s2, $ajuste, $_SESSION['user_id'], $user_id, $data);
            $stmt_update->execute();
        } elseif ($e1 || $s2 || $ajuste != 0) {
            $stmt_insert->bind_param('issssdi', $user_id, $data, $e1, $s1, $s2, $ajuste, $_SESSION['user_id']);
            $stmt_insert->execute();
        }
    }
    header("Location: ?id=$user_id&mes=$mes_ref&sucesso=1");
    exit;
}

$quantidade_dias = cal_days_in_month(CAL_GREGORIAN, date('m', strtotime($mes_ref)), date('Y', strtotime($mes_ref)));
$stmt_ponto_row = $conn->prepare("SELECT * FROM registro_ponto WHERE usuario_id = ? AND data_registro = ?");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Ajuste de Ponto - SIGM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background: #f4f7f6; font-size: 0.9rem; }
        .header-info { background: white; border-top: 4px solid var(--plus-gold); padding: 1.5rem; border-radius: 10px; margin-bottom: 1.5rem; }
        .table-ponto input { border: 1px solid #ced4da; border-radius: 4px; width: 100%; text-align: center; }
        .table-ponto input[readonly] { background-color: #f8f9fa; color: #adb5bd; }
        .linha-folga { background-color: #e8f5e9 !important; } /* Verde claro para folga na escala */
        .linha-falta { background-color: #fff5f5; }
        .resumo-badge { font-size: 0.7rem; padding: 3px 7px; border-radius: 10px; display: inline-block; }
        .label-escala { font-size: 0.65rem; font-weight: bold; text-transform: uppercase; display: block; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="pb-5">

<div class="container mt-4">
    <?php if(isset($_GET['sucesso'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Alterações salvas com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="header-info shadow-sm d-flex justify-content-between align-items-center">
        <div>
            <h5 class="mb-1 fw-bold"><?= $funcionario['nome_completo'] ?> <span class="badge bg-dark ms-2">Turno <?= $funcionario['turno'] ?></span></h5>
            <p class="mb-0 text-muted small">Matrícula: <?= $funcionario['matricula'] ?> | Período: <?= date('m/Y', strtotime($mes_ref)) ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="escala.php?mes=<?= $mes_ref ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-calendar-event"></i> Ver Escala</a>
            <a href="relatorio_ponto.php?id=<?= $user_id ?>&mes=<?= $mes_ref ?>" class="btn btn-sm btn-outline-dark"><i class="bi bi-file-earmark-pdf"></i> Visualizar Espelho</a>
        </div>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 12px;">
            <table class="table table-sm table-hover align-middle mb-0 table-ponto">
                <thead class="table-dark">
                    <tr>
                        <th class="ps-3" width="12%">Data</th>
                        <th width="15%">Entrada</th>
                        <th width="15%">Saída (Int)</th>
                        <th width="15%">Saída Final</th>
                        <th width="15%" class="text-center bg-primary">Ajuste H.E</th>
                        <th class="text-center">Resumo Real-Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    for ($dia = 1; $dia <= $quantidade_dias; $dia++): 
                        $data_loop = $mes_ref . "-" . str_pad($dia, 2, '0', STR_PAD_LEFT);
                        $status_escala = $escalas[$data_loop] ?? 'trabalho';
                        $dia_semana = date('D', strtotime($data_loop));
                        
                        $stmt_ponto_row->bind_param('is', $user_id, $data_loop);
                        $stmt_ponto_row->execute();
                        $p = $stmt_ponto_row->get_result()->fetch_assoc();

                        $s1_sugestao = (in_array($funcionario['turno'], ['C', 'D'])) ? '22:00' : '12:00';
                        $classe_linha = ($status_escala == 'folga') ? 'linha-folga' : '';
                    ?>
                    <tr class="linha-ponto <?= $classe_linha ?>" data-data="<?= $data_loop ?>" data-folga="<?= ($status_escala == 'folga') ? '1' : '0' ?>">
                        <td class="ps-3">
                            <span class="fw-bold"><?= date('d/m', strtotime($data_loop)) ?></span>
                            <small class="text-muted d-block"><?= strtr($dia_semana, ['Sun'=>'Dom','Mon'=>'Seg','Tue'=>'Ter','Wed'=>'Qua','Thu'=>'Qui','Fri'=>'Sex','Sat'=>'Sab']) ?></small>
                            <span class="label-escala <?= ($status_escala == 'folga') ? 'text-success' : 'text-muted opacity-50' ?>">
                                <?= ($status_escala == 'folga') ? '<i class="bi bi-sun"></i> Folga' : 'Trabalho' ?>
                            </span>
                        </td>
                        <td><input type="time" class="input-e1" name="ponto[<?= $data_loop ?>][e1]" value="<?= $p['entrada_1'] ?? '' ?>"></td>
                        <td><input type="time" name="ponto[<?= $data_loop ?>][s1]" value="<?= $p['saida_1'] ?? $s1_sugestao ?>" readonly></td>
                        <td><input type="time" class="input-s2" name="ponto[<?= $data_loop ?>][s2]" value="<?= $p['saida_2'] ?? '' ?>"></td>
                        <td class="bg-primary bg-opacity-10">
                            <input type="number" step="0.1" class="input-ajuste fw-bold text-primary" name="ponto[<?= $data_loop ?>][ajuste]" value="<?= $p['ajuste_manual'] ?? '0.00' ?>">
                        </td>
                        <td class="text-center container-resumo">
                            </td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-4 d-grid">
            <button type="submit" name="salvar_ponto" class="btn btn-success shadow-sm fw-bold p-3">
                <i class="bi bi-check-circle me-2"></i> SALVAR ALTERAÇÕES DO MÊS
            </button>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
const configTurno = <?= json_encode($config_turno) ?>;

function calcularPontoReal(linha) {
    const e1 = linha.find('.input-e1').val();
    const s2 = linha.find('.input-s2').val();
    const ajuste = parseFloat(linha.find('.input-ajuste').val()) || 0;
    const isFolga = linha.data('folga') === 1;
    const container = linha.find('.container-resumo');

    if (!e1 || !s2) {
        if(isFolga) {
            container.html('<span class="badge bg-success">Escala: Folga</span>');
        } else {
            container.html('<span class="badge bg-light text-danger">Falta?</span>');
        }
        return;
    }

    const parseMinutos = (h) => {
        const [hrs, min] = h.split(':').map(Number);
        return hrs * 60 + min;
    };

    let minE1 = parseMinutos(e1);
    let minS2 = parseMinutos(s2);
    
    // Virada de dia
    if (minS2 < minE1) minS2 += 1440; 

    let totalMinutos = (minS2 - minE1) - 60; // Desconta 1h almoço
    let horasTrabalhadas = Math.max(0, totalMinutos / 60);

    // Se é folga, tudo que ele trabalhou é extra. 
    // Se não é folga, extra é o que passou da jornada.
    let cargaEsperada = isFolga ? 0 : configTurno.jornada;
    let extras = Math.max(0, horasTrabalhadas - cargaEsperada) + ajuste;

    let html = `<span class="resumo-badge bg-white border text-dark">Trab: ${horasTrabalhadas.toFixed(2)}h</span>`;
    if (extras > 0) html += `<span class="resumo-badge bg-warning text-dark ms-1">Extra: ${extras.toFixed(2)}h</span>`;
    if (!isFolga && horasTrabalhadas < configTurno.jornada) {
        let debito = configTurno.jornada - horasTrabalhadas;
        html += `<span class="resumo-badge bg-danger text-white ms-1">Devendo: ${debito.toFixed(2)}h</span>`;
    }
    
    container.html(html);
}

$(document).ready(function() {
    $('.linha-ponto').each(function() { calcularPontoReal($(this)); });

    $('.input-e1, .input-s2, .input-ajuste').on('input change', function() {
        calcularPontoReal($(this).closest('.linha-ponto'));
    });
});
</script>

</body>
</html>