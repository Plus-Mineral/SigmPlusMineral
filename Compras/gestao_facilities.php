<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// Usa as variáveis que você já definiu no seu auth.php
if (!$is_master && !$is_gerente && !$is_admin) {
    header("Location: dashboard.php?erro=acesso_negado");
    exit();
}

// LÓGICA DE APROVAÇÃO / REPROVAÇÃO
if (isset($_POST['acao_oc'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    
    $id_oc = (int)$_POST['id_oc'];
    $decisao = $_POST['decisao']; // 'Aprovado' ou 'Reprovado'
    $aprovador = $_SESSION['nome_completo'];

    $stmt = $conn->prepare("UPDATE facilities_oc SET status_oc = ?, aprovado_por = ?, data_aprovacao = NOW() WHERE id = ?");
    $stmt->bind_param("ssi", $decisao, $aprovador, $id_oc);
    $stmt->execute();
    $msg = "<div class='alert alert-info'>OC #$id_oc atualizada para: $decisao</div>";
}

// BUSCA OCS PENDENTES COM SEUS ITENS
$sql = "SELECT o.*, 
        (SELECT SUM(quantidade * valor_estimado_unit) FROM facilities_oc_itens WHERE oc_id = o.id) as total_calculado
        FROM facilities_oc o 
        WHERE o.status_oc = 'Pendente' 
        ORDER BY o.data_solicitacao DESC";
$ocs_pendentes = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Aprovações Facilities | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        .bg-plus { background-color: var(--plus-dark); color: white; }
        .card-oc { border-left: 5px solid var(--plus-gold); }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="bg-light">

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4><i class="bi bi-shield-check me-2"></i>Gestão de Aprovações (Facilities)</h4>
        <a href="facilities.php" class="btn btn-outline-dark btn-sm">Voltar ao Módulo</a>
    </div>

    <?= $msg ?? '' ?>

    <?php if ($ocs_pendentes->num_rows > 0): ?>
        <?php while($oc = $ocs_pendentes->fetch_assoc()): 
            // Busca itens desta OC específica
            $id_atual = $oc['id'];
            $itens = $conn->query("SELECT * FROM facilities_oc_itens WHERE oc_id = $id_atual");
        ?>
            <div class="card shadow-sm mb-4 card-oc border-0">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <div>
                        <span class="badge bg-dark mb-1">OC #<?= $oc['id'] ?></span>
                        <h6 class="mb-0 fw-bold text-uppercase"><?= $oc['descricao'] ?></h6>
                        <small class="text-muted">Solicitado por: <strong><?= $oc['solicitante'] ?></strong> (<?= $oc['setor'] ?>)</small>
                    </div>
                    <div class="text-end">
                        <small class="d-block text-muted">Total Estimado:</small>
                        <h5 class="text-primary mb-0">R$ <?= number_format($oc['total_calculado'], 2, ',', '.') ?></h5>
                    </div>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-hover small">
                        <thead class="table-light">
                            <tr>
                                <th>Item / Serviço</th>
                                <th class="text-center">Qtd</th>
                                <th class="text-end">Vlr. Unitário</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($item = $itens->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $item['descricao_item'] ?></td>
                                    <td class="text-center"><?= $item['quantidade'] ?></td>
                                    <td class="text-end">R$ <?= number_format($item['valor_estimado_unit'], 2, ',', '.') ?></td>
                                    <td class="text-end fw-bold">R$ <?= number_format($item['quantidade'] * $item['valor_estimado_unit'], 2, ',', '.') ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        <input type="hidden" name="id_oc" value="<?= $oc['id'] ?>">
                        <button type="submit" name="acao_oc" value="Reprovado" class="btn btn-outline-danger fw-bold shadow-sm">
                            <i class="bi bi-x-lg me-1"></i> Reprovar
                        </button>
                        <button type="submit" name="acao_oc" value="Aprovado" class="btn btn-success fw-bold shadow-sm px-4">
                            <i class="bi bi-check-lg me-1"></i> Aprovar OC
                        </button>
                        <input type="hidden" name="decisao" id="decisao_<?= $oc['id'] ?>" value="Aprovado">
                    </form>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="alert alert-light text-center py-5 shadow-sm border">
            <i class="bi bi-inbox display-4 text-muted opacity-25"></i>
            <p class="mt-3 mb-0 text-muted">Nenhuma Ordem de Compra aguardando aprovação no momento.</p>
        </div>
    <?php endif; ?>
</div>

<script>
    // Pequeno ajuste para trocar o valor da decisão no submit
    document.querySelectorAll('button[name="acao_oc"]').forEach(btn => {
        btn.addEventListener('click', function() {
            const form = this.closest('form');
            form.querySelector('input[name="decisao"]').value = this.value;
        });
    });
</script>
</body>
</html>
