<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$cargo_user = $_SESSION['funcao'] ?? 'Não Definido';
$flashFrota = $_SESSION['flash_frota'] ?? null;
unset($_SESSION['flash_frota']);
if (is_array($flashFrota)) {
    $msg = $flashFrota['mensagem'] ?? null;
    $msg_type = $flashFrota['tipo'] ?? 'success';
}

// CSRF validation for all POST operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $msg = "Requisição inválida. Atualize a página e tente novamente."; $msg_type = "danger";
    } else {

// 1. Atualização rápida
if (isset($_POST['update_frota'])) {
    $id = (int)$_POST['id'];
    $kmRaw = $_POST['km'] ?? null;
    $km = is_scalar($kmRaw) ? filter_var($kmRaw, FILTER_VALIDATE_INT) : false;
    $responsavelInput = $_POST['responsavel'] ?? '';
    $responsavelInput = is_scalar($responsavelInput) ? trim((string)$responsavelInput) : '';

    if ($id < 1 || $km === false || $km < 0) {
        $msg = "Informe um veículo e KM válidos.";
        $msg_type = "danger";
    } else {
        $conn->begin_transaction();
        try {
            $stmtAtual = $conn->prepare(
                'SELECT status_veiculo, responsavel_atual FROM frota_alugada WHERE id = ? FOR UPDATE'
            );
            $stmtAtual->bind_param('i', $id);
            $stmtAtual->execute();
            $veiculoAtual = $stmtAtual->get_result()->fetch_assoc();
            $stmtAtual->close();
            if (!$veiculoAtual) {
                throw new RuntimeException('Veículo não encontrado.');
            }

            if ($veiculoAtual['status_veiculo'] === 'Em Uso') {
                if ($responsavelInput !== '' && $responsavelInput !== $veiculoAtual['responsavel_atual']) {
                    throw new DomainException('O responsável não pode ser alterado por edição rápida. Use “Transferir” para registrar a devolução e a nova saída.');
                }
                $status = 'Em Uso';
                $responsavel = $veiculoAtual['responsavel_atual'];
            } elseif ($veiculoAtual['status_veiculo'] === 'Disponível') {
                if ($responsavelInput !== '' && !in_array($responsavelInput, ['Pátio', '-- PÁTIO --'], true)) {
                    throw new DomainException('Para retirar um veículo, use “Iniciar” e conclua o checklist de saída.');
                }
                $status = 'Disponível';
                $responsavel = '-- PÁTIO --';
            } else {
                throw new DomainException('A edição rápida não pode alterar o estado deste veículo.');
            }

            $stmt = $conn->prepare(
                'UPDATE frota_alugada SET responsavel_atual = ?, km_atual = ?, status_veiculo = ? WHERE id = ?'
            );
            $stmt->bind_param('sisi', $responsavel, $km, $status, $id);
            $stmt->execute();
            if (function_exists('registrarLog')) {
                registrarLog($conn, "Frota: Atualizou KM do veículo ID $id para $km", "frota_alugada");
            }
            $conn->commit();
            $msg = "Veículo atualizado com sucesso.";
            $msg_type = "success";
        } catch (DomainException $e) {
            $conn->rollback();
            $msg = $e->getMessage();
            $msg_type = "danger";
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Falha ao atualizar dados rápidos do veículo: ' . $e->getMessage());
            $msg = "Não foi possível atualizar o veículo.";
            $msg_type = "danger";
        }
    }
}

// 1.1 Edição completa
if (isset($_POST['edit_veiculo_completo'])) {
    $id = (int)$_POST['id'];
    $prefixo = sanitizeInput($_POST['prefixo']);
    $placa = strtoupper(sanitizeInput($_POST['placa']));
    $modelo = sanitizeInput($_POST['modelo']);
    $locadora = sanitizeInput($_POST['locadora']);
    $vencimento = sanitizeInput($_POST['vencimento_contrato']);
    $data_itaminas = !empty($_POST['data_vistoria_itaminas']) ? sanitizeInput($_POST['data_vistoria_itaminas']) : null;
    $venc_itaminas = !empty($_POST['venc_vistoria_itaminas']) ? sanitizeInput($_POST['venc_vistoria_itaminas']) : null;
    $sql_update = "UPDATE frota_alugada SET prefixo=?,placa=?,modelo=?,locadora=?,vencimento_contrato=?,data_vistoria_itaminas=?,vencimento_vistoria_itaminas=? WHERE id=?";
    $stmt_edit = $conn->prepare($sql_update);
    $stmt_edit->bind_param("sssssssi", $prefixo, $placa, $modelo, $locadora, $vencimento, $data_itaminas, $venc_itaminas, $id);
    if($stmt_edit->execute()) { $msg = "Dados do veículo $prefixo atualizados."; $msg_type = "success"; }
}

// 1.2 Exclusão
if (isset($_POST['delete_veiculo'])) {
    if (!in_array($cargo_user, $acesso_master)) {
        $msg = "Sem permissão para excluir veículos."; $msg_type = "danger";
    } else {
        $id = (int)$_POST['id'];
        $conn->begin_transaction();
        try {
            $s1 = $conn->prepare("DELETE FROM vistorias_veiculos WHERE veiculo_id = ?"); $s1->bind_param("i",$id); $s1->execute();
            $s2 = $conn->prepare("DELETE FROM frota_alugada WHERE id = ?"); $s2->bind_param("i",$id); $s2->execute();
            $conn->commit(); $msg = "Veículo e histórico excluídos."; $msg_type = "success";
        } catch (Exception $e) { $conn->rollback(); $msg = "Erro ao excluir: ".$e->getMessage(); $msg_type = "danger"; }
    }
}
// 1.3 Devolução à Locadora (Baixa Definitiva)
if (isset($_POST['devolver_veiculo'])) {
    $id = (int)$_POST['id'];
    $km_final = (int)$_POST['km_final'];
    $prefixo = sanitizeInput($_POST['prefixo_hidden']);

    $stmt = $conn->prepare("UPDATE frota_alugada SET status_veiculo = 'Devolvido', km_atual = ?, responsavel_atual = 'LOCADORA', data_devolucao_locadora = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->bind_param("ii", $km_final, $id);
    
    if($stmt->execute()) {
        if(function_exists('registrarLog')) {
            registrarLog($conn, "Frota: Veículo $prefixo devolvido à locadora com KM $km_final", "frota_alugada");
        }
        $msg = "Veículo $prefixo devolvido e BLOQUEADO para novos checklists.";
        $msg_type = "success";
    }
}

    } // fecha else do CSRF
} // fecha if POST


// 2. Dados
$usuarios_res = $conn->query("SELECT nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");
$lista_nomes = [];
while($u = $usuarios_res->fetch_assoc()) $lista_nomes[] = $u['nome_completo'];

$sql_veiculos = "SELECT f.*,
    (SELECT v.usuario_id FROM vistorias_veiculos v
     WHERE v.veiculo_id = f.id AND v.tipo_operacao IN ('saida', 'baixa')
     ORDER BY v.data_hora DESC, v.id DESC LIMIT 1) AS usuario_ultima_operacao,
    (SELECT v.tipo_operacao FROM vistorias_veiculos v
     WHERE v.veiculo_id = f.id AND v.tipo_operacao IN ('saida', 'baixa')
     ORDER BY v.data_hora DESC, v.id DESC LIMIT 1) AS tipo_ultima_operacao
    FROM frota_alugada f
    WHERE COALESCE(f.status_veiculo, '') <> 'Devolvido'
    ORDER BY f.prefixo ASC";
$veiculos = $conn->query($sql_veiculos);

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controle de Frota | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --ore: #C8A96E; --ore-dk: #A07840; --ore-lt: rgba(200,169,110,0.1);
        --ink: #0D1117; --slate: #1A2233; --steel: #263248;
        --mist: #8899AA; --cloud: #CDD5E0; --white: #F0F4F8;
        --danger: #D94F4F; --success: #3DAB6A; --warning: #E8A838; --info: #4A90D9;
        --radius: 8px; --radius-lg: 12px;
    }
    body {
        font-family: 'Barlow', sans-serif;
        background: #111827; color: var(--cloud);
        min-height: 100vh; padding: 1.5rem; font-size: 14px;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 1280px; margin: 0 auto; }

    /* PAGE HEADER */
    .page-header {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .page-title { font-family:'Barlow Condensed',sans-serif; font-size:1.5rem; font-weight:700; color:var(--white); }
    .page-title span { color: var(--ore); }
    .page-sub { font-size:0.72rem; color:var(--mist); margin-top:2px; }

    /* BUTTONS */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.75rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; text-decoration: none; border: 1px solid;
        cursor: pointer; transition: all 0.15s; font-family: 'Barlow',sans-serif;
    }
    .btn-ghost    { border-color:rgba(200,169,110,0.2); color:var(--mist); background:transparent; }
    .btn-ghost:hover    { border-color:var(--ore); color:var(--ore); }
    .btn-ore      { border-color:var(--ore); color:var(--ink); background:var(--ore); }
    .btn-ore:hover      { background:var(--ore-dk); border-color:var(--ore-dk); }
    .btn-warning-o { border-color:rgba(232,168,56,0.3); color:#F0C874; background:transparent; }
    .btn-warning-o:hover { background:rgba(232,168,56,0.1); }
    .btn-success-o { border-color:rgba(61,171,106,0.3); color:#6FD4A0; background:transparent; }
    .btn-success-o:hover { background:rgba(61,171,106,0.1); }
    .btn-danger-o  { border-color:rgba(217,79,79,0.25); color:#F4A0A0; background:transparent; }
    .btn-danger-o:hover  { background:rgba(217,79,79,0.1); }
    .btn-info-o    { border-color:rgba(74,144,217,0.3); color:#90C0F0; background:transparent; }
    .btn-info-o:hover    { background:rgba(74,144,217,0.1); }
    .btn-sm { padding:5px 10px; font-size:0.7rem; }

    /* ALERT */
    .alert-bar {
        border-radius: var(--radius); padding: 10px 14px; margin-bottom: 1rem;
        font-size: 0.8rem; display: flex; align-items: center; gap: 8px;
    }
    .alert-bar.success { background:rgba(61,171,106,0.08); border:1px solid rgba(61,171,106,0.25); color:#6FD4A0; }
    .alert-bar.danger  { background:rgba(217,79,79,0.08);  border:1px solid rgba(217,79,79,0.25);  color:#F4A0A0; }

    /* DESKTOP TABLE */
    .table-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg); overflow: hidden;
    }
    table.frota-table { width:100%; border-collapse:collapse; }
    table.frota-table thead th {
        padding: 11px 14px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.1); white-space: nowrap;
    }
    table.frota-table tbody td {
        padding: 10px 14px; border-bottom: 1px solid rgba(255,255,255,0.03);
        color: var(--cloud); vertical-align: middle;
    }
    table.frota-table tbody tr:last-child td { border-bottom: none; }
    table.frota-table tbody tr:hover td { background: rgba(200,169,110,0.03); }

    /* INLINE INPUT */
    .km-input {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 6px 10px;
        font-family: 'Barlow',sans-serif; font-size: 0.82rem;
        color: var(--white); outline: none; width: 100px;
        transition: border-color 0.15s;
    }
    .km-input:focus { border-color: var(--ore); }
    .km-suffix {
        background: rgba(200,169,110,0.08); border: 1px solid rgba(200,169,110,0.15);
        border-left: none; border-radius: 0 var(--radius) var(--radius) 0;
        padding: 6px 8px; font-size: 0.7rem; color: var(--mist); font-weight: 600;
    }
    .km-wrap { display: flex; }
    .km-wrap .km-input { border-radius: var(--radius) 0 0 var(--radius); }

    /* RESPONSAVEL SELECT */
    .resp-select {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 6px 10px;
        font-family: 'Barlow',sans-serif; font-size: 0.78rem;
        color: var(--white); outline: none; width: 100%;
        transition: border-color 0.15s; max-width: 200px;
    }
    .resp-select:focus { border-color: var(--ore); }
    .resp-select option { background: var(--slate); }

    /* BADGE */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700; white-space: nowrap;
    }
    .badge.disponivel { background:rgba(61,171,106,0.15); color:#6FD4A0; border:1px solid rgba(61,171,106,0.25); }
    .badge.em-uso     { background:rgba(232,168,56,0.15); color:#F0C874; border:1px solid rgba(232,168,56,0.25); }
    .badge.placa      { background:rgba(136,153,170,0.1); color:var(--mist); border:1px solid rgba(136,153,170,0.2); font-size:0.58rem; }

    /* VENCIMENTO */
    .venc-ok      { color: var(--success); font-weight: 600; }
    .venc-warn    { color: var(--warning); font-weight: 600; }
    .venc-expired { color: var(--danger);  font-weight: 600; }
    .venc-line { display: flex; align-items: center; gap: 5px; font-size: 0.78rem; margin-bottom: 3px; }
    .venc-line i { font-size: 0.75rem; }

    /* ACTIONS GROUP */
    .action-group { display: flex; gap: 5px; align-items: center; flex-wrap: nowrap; }

    /* MOBILE CARDS */
    .mobile-cards { display: none; }
    .vehicle-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        padding: 1rem; margin-bottom: 0.75rem;
        position: relative;
    }
    .vehicle-card-header { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 0.75rem; }
    .vehicle-prefixo { font-family:'Barlow Condensed',sans-serif; font-size:1.4rem; font-weight:700; color:var(--ore); line-height:1; }
    .vehicle-modelo { font-size:0.78rem; color:var(--mist); margin-top:2px; }
    .vehicle-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; font-size:0.8rem; }
    .vehicle-row label { font-size:0.58rem; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:var(--mist); display:block; margin-bottom:3px; }
    .vehicle-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px solid rgba(200,169,110,0.08); }

    /* MODAL */
    .modal-overlay {
        position: fixed; inset: 0; background: rgba(0,0,0,0.75);
        backdrop-filter: blur(4px); z-index: 2000;
        display: none; align-items: center; justify-content: center; padding: 1rem;
    }
    .modal-overlay.active { display: flex; }
    .modal-box {
        background: var(--slate); border: 1px solid rgba(200,169,110,0.2);
        border-radius: var(--radius-lg); width: 100%; max-width: 520px;
        max-height: 90vh; overflow-y: auto;
    }
    .modal-head {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1rem 1.25rem; border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.03); position: sticky; top: 0;
    }
    .modal-title { font-family:'Barlow Condensed',sans-serif; font-size:1rem; font-weight:700; color:var(--white); display:flex; align-items:center; gap:8px; }
    .modal-body { padding: 1.25rem; }
    .modal-footer-bar { display:flex; gap:8px; padding:1rem 1.25rem; border-top:1px solid rgba(200,169,110,0.1); }
    .btn-close-modal { background:none; border:none; color:var(--mist); font-size:1.1rem; cursor:pointer; transition:color 0.15s; }
    .btn-close-modal:hover { color:var(--white); }

    .mfield { display:flex; flex-direction:column; gap:4px; margin-bottom:0.9rem; }
    .mfield label { font-size:0.58rem; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:var(--mist); }
    .mfield input, .mfield select {
        background:var(--steel); border:1px solid rgba(200,169,110,0.15);
        border-radius:var(--radius); padding:8px 12px;
        font-family:'Barlow',sans-serif; font-size:0.85rem;
        color:var(--white); outline:none; transition:border-color 0.15s; width:100%;
    }
    .mfield input:focus, .mfield select:focus { border-color: var(--ore); }
    .mfield select option { background: var(--slate); }
    .mgrid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .table-card { animation: fadeUp 0.35s ease both; }

    @media(max-width:900px) {
        table.frota-table { display: none; }
        .mobile-cards { display: block; }
    }
    .badge.devolvido { background:rgba(136,153,170,0.2); color:#FFF; border:1px solid rgba(255,255,255,0.2); opacity: 0.8; }
        .btn-locked { border-color:rgba(255,255,255,0.1); color:rgba(255,255,255,0.3); background:transparent; cursor:not-allowed; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title"><i class="bi bi-truck-flatbed" style="color:var(--ore);margin-right:8px;font-size:1.2rem;"></i>Controle de <span>Frota</span></div>
            <div class="page-sub">Gestão de veículos alugados · Plus Mineral S.A.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="lancar_abastecimento.php" class="btn btn-info-o"><i class="bi bi-fuel-pump"></i> Abastecimento</a>
            <?php if (in_array($cargo_user, $acesso_administrativo, true)): ?>
                <a href="historico_abastecimentos.php" class="btn btn-info-o"><i class="bi bi-file-earmark-bar-graph"></i> Relatório de Abastecimentos</a>
                <a href="alertas_abastecimento.php" class="btn btn-warning-o"><i class="bi bi-bell"></i> Alertas</a>
                <a href="atualizar_precos_anp.php" class="btn btn-warning-o"><i class="bi bi-fuel-pump"></i> Preços ANP</a>
            <?php endif; ?>
            <a href="historico_vistorias.php" class="btn btn-warning-o"><i class="bi bi-clock-history"></i> Histórico</a>
            <a href="cadastrar_veiculo.php" class="btn btn-ore"><i class="bi bi-plus-lg"></i> Novo Veículo</a>
            <a href="../dashboard.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Painel</a>
        </div>
    </div>

    <!-- ALERT -->
    <?php if(isset($msg)): ?>
    <div class="alert-bar <?= $msg_type ?? 'success' ?>">
        <i class="bi bi-<?= ($msg_type ?? 'success') === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?>"></i>
        <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <!-- ── DESKTOP TABLE ── -->
    <div class="table-card">
        <div style="overflow-x:auto;">
            <table class="frota-table">
                <thead>
                    <tr>
                        <th style="padding-left:20px;">Veículo</th>
                        <th>Modelo / Locadora</th>
                        <th>KM Atual</th>
                        <th>Vencimentos</th>
                        <th>Responsável</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:center;padding-right:20px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                while($v = $veiculos->fetch_assoc()):
                    $disponivel = $v['status_veiculo'] == 'Disponível';
                    $devolvido = $v['status_veiculo'] == 'Devolvido';
                    $exibir_nome = $v['responsavel_atual'];
                    $responsavelSaidaId = ($v['tipo_ultima_operacao'] ?? '') === 'saida'
                        ? (int)$v['usuario_ultima_operacao']
                        : 0;
                    $usuarioPodeDarBaixa = $responsavelSaidaId > 0
                        && $responsavelSaidaId === (int)($_SESSION['usuario_id'] ?? 0);
                    $hoje = strtotime('today');
    $venc_contrato = strtotime($v['vencimento_contrato']);
    $dias_c = ($venc_contrato - $hoje) / 86400;
    $class_c = $dias_c < 0 ? 'venc-expired' : ($dias_c <= 15 ? 'venc-warn' : 'venc-ok');
                ?>
                <tr>
                    <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= $v['id'] ?>">

                    <td style="padding-left:20px;">
                        <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.2rem;font-weight:700;color:var(--ore);line-height:1;"><?= htmlspecialchars($v['prefixo']) ?></div>
                        <span class="badge placa" style="margin-top:3px;"><?= htmlspecialchars($v['placa']) ?></span>
                    </td>

                    <td>
                        <div style="font-weight:600;color:var(--white);font-size:0.82rem;"><?= htmlspecialchars($v['modelo']) ?></div>
                        <div style="font-size:0.72rem;color:var(--mist);margin-top:1px;"><?= htmlspecialchars($v['locadora']) ?></div>
                    </td>

                    <td>
                        <div class="km-wrap">
                            <input type="number" name="km" class="km-input" value="<?= $v['km_atual'] ?>" <?= $devolvido ? 'disabled' : '' ?>>
                            <span class="km-suffix">KM</span>
                        </div>
                    </td>

                    <td>
                        <div class="venc-line">
            <i class="bi bi-file-earmark-text" style="color:var(--mist);"></i>
            <span class="<?= $class_c ?>"><?= date('d/m/Y', $venc_contrato) ?></span>
            <?php if($dias_c < 0): ?>
                <span style="font-size:0.6rem;color:var(--danger);">Vencido</span>
            <?php elseif($dias_c <= 15): ?>
                <span style="font-size:0.6rem;color:var(--warning);"><?= (int)$dias_c ?>d</span>
            <?php endif; ?>
        </div>
                        <?php if($v['vencimento_vistoria_itaminas']): ?>
                        <div class="venc-line">
                            <i class="bi bi-shield-check" style="color:var(--mist);"></i>
                            <span style="color:var(--cloud);font-size:0.78rem;"><?= date('d/m/Y', strtotime($v['vencimento_vistoria_itaminas'])) ?></span>
                        </div>
                        <?php endif; ?>
                    </td>

                    <td>
                        <select name="responsavel" class="resp-select" <?= $devolvido ? 'disabled' : '' ?>>
                            <?php if($devolvido): ?>
                                <option>LOCADORA (Devolvido)</option>
                            <?php else: ?>
                                <option value="Pátio">— Pátio —</option>
                                <?php foreach($lista_nomes as $nome): ?>
                                <option value="<?= htmlspecialchars($nome) ?>" <?= $exibir_nome==$nome?'selected':'' ?>><?= htmlspecialchars($nome) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </td>

                    <td style="text-align:center;">
                        <span class="badge <?= $devolvido ? 'devolvido' : ($disponivel ? 'disponivel' : 'em-uso') ?>">
                            <?= $v['status_veiculo'] ?>
                        </span>
                    </td>

                    <td style="text-align:center;padding-right:20px;">
                        <div class="action-group">
                            <?php if($devolvido): ?>
                                <button type="button" class="btn btn-locked btn-sm" title="Veículo Devolvido">
                                    <i class="bi bi-lock-fill"></i> Bloqueado
                                </button>
                            <?php else: ?>
                                <button type="submit" name="update_frota" class="btn btn-ore btn-sm"><i class="bi bi-save"></i></button>
                                
                                <?php if($disponivel): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=saida" class="btn btn-success-o btn-sm"><i class="bi bi-clipboard-check"></i> Iniciar</a>
                                <?php elseif($v['status_veiculo'] === 'Em Uso' && $usuarioPodeDarBaixa): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=baixa" class="btn btn-danger-o btn-sm"><i class="bi bi-box-arrow-in-down"></i> Baixa</a>
                                <?php elseif($v['status_veiculo'] === 'Em Uso'): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=saida" class="btn btn-warning-o btn-sm" title="Registrar devolução automática e nova saída"><i class="bi bi-arrow-left-right"></i> Transferir</a>
                                <?php endif; ?>

                                <a href="lancar_abastecimento.php?veiculo_id=<?= (int)$v['id'] ?>" class="btn btn-info-o btn-sm" title="Lançar abastecimento"><i class="bi bi-fuel-pump"></i></a>

                                <?php if(in_array($cargo_user, $acesso_administrativo)): ?>
                                    <button type="button" class="btn btn-warning-o btn-sm" onclick="abrirModalDevolucao(<?= $v['id'] ?>, '<?= $v['prefixo'] ?>', <?= $v['km_atual'] ?>)">
                                        <i class="bi bi-arrow-return-left"></i> Encerrar contrato do Veículo
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                    </form>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── MOBILE CARDS ── -->
    <div class="mobile-cards">
    <?php
    $veiculos->data_seek(0);
    while($v = $veiculos->fetch_assoc()):
                    $disponivel = $v['status_veiculo'] == 'Disponível';
                    $devolvido = $v['status_veiculo'] == 'Devolvido';
                    $exibir_nome = $v['responsavel_atual'];
                    $responsavelSaidaId = ($v['tipo_ultima_operacao'] ?? '') === 'saida'
                        ? (int)$v['usuario_ultima_operacao']
                        : 0;
                    $usuarioPodeDarBaixa = $responsavelSaidaId > 0
                        && $responsavelSaidaId === (int)($_SESSION['usuario_id'] ?? 0);
                    $hoje = strtotime('today');
    $venc_contrato = strtotime($v['vencimento_contrato']);
    $dias_c = ($venc_contrato - $hoje) / 86400;
    $class_c = $dias_c < 0 ? 'venc-expired' : ($dias_c <= 15 ? 'venc-warn' : 'venc-ok');
                ?>
    <div class="vehicle-card">
        <div class="vehicle-card-header">
            <div>
                <div class="vehicle-prefixo"><?= htmlspecialchars($v['prefixo']) ?></div>
                <div class="vehicle-modelo"><?= htmlspecialchars($v['modelo']) ?> · <?= htmlspecialchars($v['locadora']) ?></div>
                <span class="badge placa" style="margin-top:5px;"><?= htmlspecialchars($v['placa']) ?></span>
            </div>
            <span class="badge <?= $devolvido ? 'devolvido' : ($disponivel ? 'disponivel' : 'em-uso') ?>">
                            <?= $v['status_veiculo'] ?>
                        </span>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="id" value="<?= $v['id'] ?>">

            <div style="margin-bottom:10px;">
                <label style="font-size:0.58rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--mist);display:block;margin-bottom:4px;">KM Atual</label>
                <div class="km-wrap">
                            <input type="number" name="km" class="km-input" value="<?= $v['km_atual'] ?>" <?= $devolvido ? 'disabled' : '' ?>>
                            <span class="km-suffix">KM</span>
                        </div>
            </div>

            <div style="margin-bottom:10px;">
                <label style="font-size:0.58rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--mist);display:block;margin-bottom:4px;">Responsável</label>
                <select name="responsavel" class="resp-select" style="max-width:100%;" <?= $devolvido ? 'disabled' : '' ?>>
                    <?php if($devolvido): ?>
                                <option>LOCADORA (Devolvido)</option>
                            <?php else: ?>
                                <option value="Pátio">— Pátio —</option>
                                <?php foreach($lista_nomes as $nome): ?>
                                <option value="<?= htmlspecialchars($nome) ?>" <?= $exibir_nome==$nome?'selected':'' ?>><?= htmlspecialchars($nome) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                </select>
            </div>

            <div style="font-size:0.75rem;margin-bottom:6px;">
                <div class="venc-line"><i class="bi bi-file-earmark-text" style="color:var(--mist);"></i> Contrato: <span class="<?= $class_c ?>"><?= date('d/m/Y', $venc_contrato) ?></span></div>
                <?php if($v['vencimento_vistoria_itaminas']): ?>
                <div class="venc-line"><i class="bi bi-shield-check" style="color:var(--mist);"></i> Vistoria: <span style="color:var(--cloud);"><?= date('d/m/Y', strtotime($v['vencimento_vistoria_itaminas'])) ?></span></div>
                <?php endif; ?>
            </div>

            <div class="vehicle-actions">
			<?php if($devolvido): ?>
                                <button type="button" class="btn btn-locked btn-sm" title="Veículo Devolvido">
                                    <i class="bi bi-lock-fill"></i> Bloqueado
                                </button>
                            <?php else: ?>
                                <button type="submit" name="update_frota" class="btn btn-ore btn-sm"><i class="bi bi-save"></i></button>
                                
                                <?php if($disponivel): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=saida" class="btn btn-success-o btn-sm"><i class="bi bi-clipboard-check"></i> Iniciar</a>
                                <?php elseif($v['status_veiculo'] === 'Em Uso' && $usuarioPodeDarBaixa): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=baixa" class="btn btn-danger-o btn-sm"><i class="bi bi-box-arrow-in-down"></i> Baixa</a>
                                <?php elseif($v['status_veiculo'] === 'Em Uso'): ?>
                                    <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=saida" class="btn btn-warning-o btn-sm" title="Registrar devolução automática e nova saída"><i class="bi bi-arrow-left-right"></i> Transferir</a>
                                <?php endif; ?>

                                <a href="lancar_abastecimento.php?veiculo_id=<?= (int)$v['id'] ?>" class="btn btn-info-o btn-sm"><i class="bi bi-fuel-pump"></i> Abastecer</a>

                                <?php if(in_array($cargo_user, $acesso_administrativo)): ?>
                                    <button type="button" class="btn btn-warning-o btn-sm" onclick="abrirModalDevolucao(<?= $v['id'] ?>, '<?= $v['prefixo'] ?>', <?= $v['km_atual'] ?>)">
                                        <i class="bi bi-arrow-return-left"></i> Encerrar contrato do Veículo
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
        </form>
    </div>
    <?php endwhile; ?>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>
<div id="modalDevolucao" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-head">
            <div class="modal-title">
                <i class="bi bi-arrow-return-left" style="color:var(--warning);"></i> 
                Devolução à Locadora
            </div>
            <button class="btn-close-modal" onclick="fecharModal()">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="id" id="dev_id">
                <input type="hidden" name="prefixo_hidden" id="dev_prefixo_hidden">
                
                <p style="font-size: 0.85rem; color: var(--mist); margin-bottom: 1.5rem;">
                    Você está registrando a devolução do veículo <strong id="txt_prefixo" style="color:var(--ore);"></strong>. 
                    Esta ação marcará o veículo como indisponível no sistema.
                </p>

                <div class="mfield">
                    <label>KM Final na Devolução</label>
                    <div class="km-wrap">
                        <input type="number" name="km_final" id="dev_km" class="km-input" required>
                        <span class="km-suffix">KM</span>
                    </div>
                </div>

                <div class="mfield">
                    <label>Observações da Devolução</label>
                    <textarea name="obs_devolucao" class="resp-select" style="max-width:100%; height:80px; padding:10px;" placeholder="Ex: Devolvido com avaria no para-choque..."></textarea>
                </div>
            </div>
            <div class="modal-footer-bar">
                <button type="button" class="btn btn-ghost" onclick="fecharModal()" style="flex:1;">Cancelar</button>
                <button type="submit" name="devolver_veiculo" class="btn btn-ore" style="flex:1;">Confirmar Devolução</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirModalDevolucao(id, prefixo, km) {
    document.getElementById('dev_id').value = id;
    document.getElementById('dev_prefixo_hidden').value = prefixo;
    document.getElementById('txt_prefixo').innerText = prefixo;
    document.getElementById('dev_km').value = km;
    document.getElementById('modalDevolucao').classList.add('active');
}

function fecharModal() {
    document.getElementById('modalDevolucao').classList.remove('active');
}

// Fechar modal ao clicar fora
window.onclick = function(event) {
    const modal = document.getElementById('modalDevolucao');
    if (event.target == modal) fecharModal();
}

function confirmarExclusao(id, prefixo) {
    if(confirm("ATENÇÃO: Excluir o veículo " + prefixo + " e TODAS as vistorias vinculadas?\n\nEsta ação não pode ser desfeita.")) {
        const btn = document.getElementById('btn_delete_' + id) || document.getElementById('btn_delete_mob_' + id);
        if(btn) btn.click();
    }
}
</script>

<script>
function confirmarExclusao(id, prefixo) {
    if(confirm("ATENÇÃO: Excluir o veículo " + prefixo + " e TODAS as vistorias vinculadas?\n\nEsta ação não pode ser desfeita.")) {
        const btn = document.getElementById('btn_delete_' + id) || document.getElementById('btn_delete_mob_' + id);
        if(btn) btn.click();
    }
}
</script>
</body>
</html>