<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$cargo_user   = $_SESSION['funcao'] ?? 'Não Definido';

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
// 1.2 Processar Exclusão (AGORA COM VALIDAÇÃO DE CARGO)
if (isset($_POST['delete_veiculo'])) {
    
    // VERIFICAÇÃO DE SEGURANÇA: O usuário é master?
    if (!in_array($cargo_user, $acesso_master)) {
        $msg = "ERRO: Você não tem permissão para excluir veículos.";
    } else {
        $id = (int)$_POST['id'];
        
        $conn->begin_transaction();

        try {
            // Apaga vistorias
            $stmt1 = $conn->prepare("DELETE FROM vistorias_veiculos WHERE veiculo_id = ?");
            $stmt1->bind_param("i", $id);
            $stmt1->execute();

            // Apaga veículo
            $stmt2 = $conn->prepare("DELETE FROM frota_alugada WHERE id = ?");
            $stmt2->bind_param("i", $id);
            $stmt2->execute();

            $conn->commit();
            $msg = "Veículo e histórico excluídos com sucesso!";
        } catch (Exception $e) {
            $conn->rollback();
            $msg = "Erro ao excluir: " . $e->getMessage();
        }
    }
}

// 2. Buscar usuários para o Select de Responsáveis
$usuarios_res = $conn->query("SELECT nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");
$lista_nomes = [];
while($u = $usuarios_res->fetch_assoc()) {
    $lista_nomes[] = $u['nome_completo'];
}

// 3. Buscar Veículos com o responsável do último checklist (Subquery)
$sql_veiculos = "
    SELECT f.*, 
           (SELECT u.nome_completo 
            FROM vistorias_veiculos v 
            LEFT JOIN usuarios u ON v.usuario_id = u.id
            WHERE v.veiculo_id = f.id 
            ORDER BY v.data_hora DESC, v.id DESC 
            LIMIT 1) as ultimo_responsavel_checklist
    FROM frota_alugada f 
    ORDER BY f.prefixo ASC";

$veiculos = $conn->query($sql_veiculos);

// REMOVA A LINHA ABAIXO DO SEU CÓDIGO:
// $veiculos = $conn->query("SELECT * FROM frota_alugada ORDER BY prefixo ASC");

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

        @media (max-width: 992px) {
            .table-responsive thead { display: none; }
            .table-responsive tbody tr { 
                display: block; 
                margin-bottom: 1.5rem; 
                background: white; 
                border: 1px solid #dee2e6;
                border-radius: 10px;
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
            .input-group, .form-select { width: 100% !important; max-width: 200px; }
            .btn-group { width: 100%; margin-top: 10px; }
        }
    </style>
</head>
<body class="p-2 p-md-4">

<div class="container-fluid">
    <?php if(isset($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
        <div class="card-header bg-plus p-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h5 class="mb-0"><i class="bi bi-truck-flatbed me-2"></i>Controle de Frota</h5>
                <div class="d-flex flex-wrap gap-2">
                    <a href="historico_vistorias.php" class="btn btn-warning btn-sm text-dark fw-bold">
                        <i class="bi bi-clock-history"></i> Histórico
                    </a>
                    <a href="cadastrar_veiculo.php" class="btn btn-primary btn-sm">Novo Veículo</a>
                    <a href="../dashboard.php" class="btn btn-outline-light btn-sm">Voltar</a>
                </div>
            </div>
        </div>

        <div class="card-body p-0 p-md-2">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase">
                            <th class="ps-4">Veículo</th>
                            <th>Modelo/Locadora</th>
                            <th>KM Atual</th>
                            <th>Vencimentos</th>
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
                                
                                <td data-label="Contrato/Vistoria">
                                    <?php 
                                        $hoje = strtotime('today');
                                        $venc_contrato = strtotime($v['vencimento_contrato']);
                                        $dias_contrato = ($venc_contrato - $hoje) / 86400;
                                        $class_c = ($dias_contrato < 0) ? 'text-danger' : (($dias_contrato <= 15) ? 'text-warning' : 'text-success');
                                    ?>
                                    <div class="d-flex flex-column align-items-end align-items-md-start small">
                                        <span><i class="bi bi-file-earmark-text"></i> <b class="<?= $class_c ?>"><?= date('d/m/Y', $venc_contrato) ?></b></span>
                                        <?php if($v['vencimento_vistoria_itaminas']): ?>
                                            <span><i class="bi bi-shield-check"></i> <b><?= date('d/m/Y', strtotime($v['vencimento_vistoria_itaminas'])) ?></b></span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td data-label="Responsável">
    <?php 
        // Lógica: Se estiver em uso e houver um responsável no checklist, usamos ele.
        // Caso contrário, usamos o responsavel_atual da tabela frota.
        $exibir_nome = $v['responsavel_atual'];
        if ($v['status_veiculo'] == 'Em Uso' && !empty($v['ultimo_responsavel_checklist'])) {
            $exibir_nome = $v['ultimo_responsavel_checklist'];
        }
    ?>
    <select name="responsavel" class="form-select form-select-sm border-secondary shadow-sm">
        <option value="Pátio">-- PÁTIO --</option>
        <?php foreach($lista_nomes as $nome): ?>
            <option value="<?= $nome ?>" <?= ($exibir_nome == $nome) ? 'selected' : '' ?>>
                <?= $nome ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php if ($v['status_veiculo'] == 'Em Uso' && !empty($v['ultimo_responsavel_checklist'])): ?>
        <small class="text-muted d-block" style="font-size: 0.65rem;">
            <i class="bi bi-info-circle"></i> Via último checklist
        </small>
    <?php endif; ?>
</td>
                                
                                <td class="text-center" data-label="Status">
                                    <span class="badge rounded-pill <?= ($v['status_veiculo'] == 'Disponível') ? 'bg-success-subtle text-success border-success' : 'bg-warning-subtle text-dark border-warning' ?> border px-3">
                                        <?= $v['status_veiculo'] ?>
                                    </span>
                                </td>
                                
                                <td class="text-center pe-md-4">
                                    <div class="btn-group shadow-sm">
                                        <button type="submit" name="update_frota" class="btn btn-sm btn-primary" title="Salvar KM/Responsável">
                                            <i class="bi bi-save"></i>
                                        </button>

                                        <?php if ($v['status_veiculo'] == 'Em Uso'): ?>
                                            <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=baixa" class="btn btn-sm btn-danger" title="Dar Baixa (Entrega)">
                                                <i class="bi bi-box-arrow-in-down"></i> Baixa
                                            </a>
                                        <?php else: ?>
                                            <a href="checklist_veiculo.php?id=<?= $v['id'] ?>&tipo=saida" class="btn btn-sm btn-success" title="Iniciar Retirada">
                                                <i class="bi bi-clipboard-check"></i> Iniciar
                                            </a>
                                        <?php endif; ?>
                                        <!-- Botão de Excluir -->
                                        <?php if (in_array($cargo_user, $acesso_master)): ?>
        <button type="button" class="btn btn-sm btn-outline-danger" 
                onclick="confirmarExclusao(<?= $v['id'] ?>, '<?= $v['prefixo'] ?>')" title="Excluir Veículo">
            <i class="bi bi-trash"></i>
        </button>
        <?php endif; ?>
    </div>
    
    <!-- Input escondido para o ID que será enviado via JS -->
    <input type="submit" id="btn_delete_<?= $v['id'] ?>" name="delete_veiculo" style="display:none;">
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
<script>
function confirmarExclusao(id, prefixo) {
    if (confirm("ATENÇÃO: Você está prestes a excluir o veículo " + prefixo + " e TODAS as vistorias vinculadas a ele.\n\nEsta ação não pode ser desfeita. Deseja continuar?")) {
        document.getElementById('btn_delete_' + id).click();
    }
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
