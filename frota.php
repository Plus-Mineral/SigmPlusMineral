<?php
require_once('auth.php');
require_once(__DIR__ . '/../config.php');

// 1. Processar Atualização Rápida (KM e Responsável)
if (isset($_POST['update_frota'])) {
    $id = (int)$_POST['id'];
    $responsavel = $conn->real_escape_string($_POST['responsavel']);
    $km = (int)$_POST['km'];
    
    // Define status com base no responsável
    $status = ($responsavel == 'Pátio' || empty($responsavel)) ? 'Disponível' : 'Em Uso';

    $stmt = $conn->prepare("UPDATE frota_alugada SET responsavel_atual = ?, km_atual = ?, status_veiculo = ? WHERE id = ?");
    $stmt->bind_param("sisi", $responsavel, $km, $status, $id);
    
    if($stmt->execute()) {
        if(function_exists('registrarLog')) {
            registrarLog($conn, "Frota: Atualizou veículo ID $id para $status", "frota_alugada");
        }
        $msg = "Veículo atualizado!";
    }
}

// 1.1 Processar Edição Completa (Modal)
if (isset($_POST['edit_veiculo_completo'])) {
    $id = (int)$_POST['id'];
    $prefixo = $conn->real_escape_string($_POST['prefixo']);
    $placa = strtoupper($conn->real_escape_string($_POST['placa']));
    $modelo = $conn->real_escape_string($_POST['modelo']);
    $locadora = $conn->real_escape_string($_POST['locadora']);
    $vencimento = $_POST['vencimento_contrato'];
    $data_itaminas = !empty($_POST['data_vistoria_itaminas']) ? $_POST['data_vistoria_itaminas'] : null;
    $venc_itaminas = !empty($_POST['venc_vistoria_itaminas']) ? $_POST['venc_vistoria_itaminas'] : null;

    $sql_update = "UPDATE frota_alugada SET 
                    prefixo = ?, placa = ?, modelo = ?, locadora = ?, 
                    vencimento_contrato = ?, data_vistoria_itaminas = ?, 
                    vencimento_vistoria_itaminas = ? WHERE id = ?";
    
    $stmt_edit = $conn->prepare($sql_update);
    $stmt_edit->bind_param("sssssssi", $prefixo, $placa, $modelo, $locadora, $vencimento, $data_itaminas, $venc_itaminas, $id);
    
    if($stmt_edit->execute()) {
        $msg = "Dados do veículo $prefixo atualizados com sucesso!";
    }
}

// 2. Buscar usuários para o Select de Responsáveis
$usuarios_res = $conn->query("SELECT nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");
$lista_nomes = [];
while($u = $usuarios_res->fetch_assoc()) {
    $lista_nomes[] = $u['nome_completo'];
}

// 3. Buscar Veículos
$veiculos = $conn->query("SELECT * FROM frota_alugada ORDER BY prefixo ASC");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Frota Alugada | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { 
            --plus-dark: #073532; 
            --plus-gold: #b08d57;
            --plus-light: #f4f7f6;
        }
        body { background-color: var(--plus-light); }
        .bg-plus { background-color: var(--plus-dark) !important; color: white !important; }
        .btn-plus { background-color: var(--plus-dark); color: white; border: 1px solid var(--plus-gold); }
        .btn-plus:hover { background-color: #0a4d49; color: var(--plus-gold); }
        .card-header { border-bottom: 3px solid var(--plus-gold) !important; }

        /* Estilo para Mobile (Transforma Tabela em Cards) */
        @media (max-width: 992px) {
            .table-responsive thead { display: none; }
            .table-responsive tbody tr { 
                display: block; 
                margin-bottom: 1.5rem; 
                background: white; 
                border: 1px solid #dee2e6;
                border-radius: 10px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.05);
                padding: 10px;
            }
            .table-responsive td { 
                display: flex; 
                justify-content: space-between; 
                align-items: center; 
                border: none; 
                padding: 8px 10px !important;
                border-bottom: 1px solid #f8f9fa;
            }
            .table-responsive td::before { 
                content: attr(data-label); 
                font-weight: bold; 
                text-transform: uppercase; 
                font-size: 0.7rem; 
                color: var(--plus-dark);
            }
            /* Ajuste de inputs no mobile */
            .input-group, .form-select { width: 100% !important; max-width: 200px; }
            .btn-group { width: 100%; margin-top: 10px; }
            .btn-group .btn { flex-grow: 1; padding: 10px; }
        }
    </style>
</head>
<body class="p-2 p-md-4">

<div class="container-fluid">
    <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
        <div class="card-header bg-plus p-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h5 class="mb-0"><i class="bi bi-truck-flatbed me-2"></i>Controle de Frota</h5>
                <div class="d-flex flex-wrap gap-2">
                    <a href="historico_vistorias.php" class="btn btn-warning btn-sm text-dark fw-bold flex-grow-1 flex-md-grow-0">
                        <i class="bi bi-clock-history"></i> <span class="d-md-none">Histórico</span>
                    </a>
                    <a href="cadastrar_veiculo.php" class="btn btn-primary btn-sm flex-grow-1 flex-md-grow-0">Novo Veículo</a>
                    <a href="dashboard.php" class="btn btn-outline-light btn-sm flex-grow-1 flex-md-grow-0">Voltar</a>
                </div>
            </div>
        </div>

        <div class="card-body p-0 p-md-2">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase">
                            <th class="ps-4">Veículo</th>
                            <th>Info/Locadora</th>
                            <th>KM Atual</th>
                            <th>Contrato</th>
                            <th>Vistoria</th>
                            <th>Responsável</th>
                            <th class="text-center">Status</th>
                            <th class="text-center pe-4">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($v = $veiculos->fetch_assoc()): ?>
                        <tr>
                            <form method="POST">
                                <input type="hidden" name="id" value="<?= $v['id'] ?>">
                                
                                <td class="ps-4" data-label="Veículo">
                                    <div class="text-end text-md-start">
                                        <span class="fw-bold text-dark d-block"><?= $v['prefixo'] ?></span>
                                        <small class="badge bg-secondary opacity-75"><?= $v['placa'] ?></small>
                                    </div>
                                </td>
                                
                                <td data-label="Modelo">
                                    <div class="text-end text-md-start">
                                        <span class="d-block small fw-semibold"><?= $v['modelo'] ?></span>
                                        <small class="text-muted italic"><?= $v['locadora'] ?></small>
                                    </div>
                                </td>
                                
                                <td data-label="KM">
                                    <div class="input-group input-group-sm">
                                        <input type="number" name="km" class="form-control" value="<?= $v['km_atual'] ?>">
                                        <span class="input-group-text">KM</span>
                                    </div>
                                </td>
                                
                                <td data-label="Contrato">
                                    <?php 
                                        $hoje = strtotime('today');
                                        $venc_contrato = strtotime($v['vencimento_contrato']);
                                        $dias_contrato = ($venc_contrato - $hoje) / 86400;
                                        $badge_class = ($dias_contrato < 0) ? 'bg-danger' : (($dias_contrato <= 15) ? 'bg-warning text-dark' : 'bg-success');
                                        $text_label = ($dias_contrato < 0) ? 'Vencido' : (($dias_contrato <= 15) ? 'Expira em breve' : 'Regular');
                                    ?>
                                    <div class="d-flex flex-column align-items-end align-items-md-start">
                                        <span class="small fw-bold mb-1"><?= date('d/m/Y', $venc_contrato) ?></span>
                                        <span class="badge <?= $badge_class ?>" style="font-size: 0.65rem;"><?= $text_label ?></span>
                                    </div>
                                </td>

                                <td data-label="Vistoria">
                                    <?php 
                                        $venc_vistoria = $v['vencimento_vistoria_itaminas'] ? strtotime($v['vencimento_vistoria_itaminas']) : null;
                                        if (!$venc_vistoria) {
                                            $badge_vistoria = 'bg-secondary'; $label_vistoria = 'Não definida';
                                        } else {
                                            $dias_vistoria = ($venc_vistoria - $hoje) / 86400;
                                            if ($dias_vistoria < 0) { $badge_vistoria = 'bg-danger'; $label_vistoria = 'VENCIDA'; }
                                            elseif ($dias_vistoria <= 30) { $badge_vistoria = 'bg-warning text-dark'; $label_vistoria = round($dias_vistoria) . ' dias'; }
                                            else { $badge_vistoria = 'bg-success'; $label_vistoria = 'OK'; }
                                        }
                                    ?>
                                    <div class="d-flex flex-column align-items-end align-items-md-start">
                                        <span class="small fw-bold mb-1"><?= $venc_vistoria ? date('d/m/Y', $venc_vistoria) : '-' ?></span>
                                        <span class="badge <?= $badge_vistoria ?>" style="font-size: 0.65rem;"><?= $label_vistoria ?></span>
                                    </div>
                                </td>
                                
                                <td data-label="Responsável">
                                    <select name="responsavel" class="form-select form-select-sm border-secondary shadow-sm">
                                        <option value="Pátio">-- PÁTIO --</option>
                                        <?php foreach($lista_nomes as $nome): ?>
                                            <option value="<?= $nome ?>" <?= ($v['responsavel_atual'] == $nome) ? 'selected' : '' ?>>
                                                <?= $nome ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                
                                <td class="text-center" data-label="Status">
                                    <span class="badge rounded-pill <?= ($v['status_veiculo'] == 'Disponível') ? 'bg-success-subtle text-success border-success' : 'bg-warning-subtle text-dark border-warning' ?> border px-3">
                                        <?= $v['status_veiculo'] ?>
                                    </span>
                                </td>
                                
                                <td class="text-center pe-md-4">
                                    <div class="btn-group shadow-sm">
                                        <button type="submit" name="update_frota" class="btn btn-sm btn-primary" title="Salvar">
                                            <i class="bi bi-save"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal<?= $v['id'] ?>">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <a href="checklist_veiculo.php?id=<?= $v['id'] ?>" class="btn btn-sm btn-dark">
                                            <i class="bi bi-clipboard-check"></i>
                                        </a>
                                    </div>
                                </td>
                            </form>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>