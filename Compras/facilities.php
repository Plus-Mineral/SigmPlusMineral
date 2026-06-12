<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// Valida se o usuário tem perfil administrativo ou gerencial
checkPageAccess($acesso_administrativo); 

$msg_feedback = "";

// Validação CSRF para todas as operações POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
}

// A) PROCESSAR NOVA ORDEM DE COMPRA (OC) MULTI-ITENS
if (isset($_POST['gerar_oc_multi'])) {
    $solicitante = sanitizeInput($_SESSION['usuario'] ?? $_SESSION['nome'] ?? 'Usuário Sem Nome');
    $setor = sanitizeInput($_POST['setor'] ?? '');
    $justificativa = sanitizeInput($_POST['justificativa_geral'] ?? '');
    
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO facilities_oc (solicitante, setor, descricao, status_oc) VALUES (?, ?, ?, 'Pendente')");
        $stmt->bind_param("sss", $solicitante, $setor, $justificativa);
        $stmt->execute();
        $oc_id = $conn->insert_id;

        $stmt_item = $conn->prepare("INSERT INTO facilities_oc_itens (oc_id, descricao_item, quantidade, valor_estimado_unit) VALUES (?, ?, ?, ?)");
        
        $total_geral_estimado = 0;
        foreach ($_POST['item_desc'] as $key => $desc) {
            $desc_item = sanitizeInput($desc);
            $qtd = (int)($_POST['item_qtd'][$key] ?? 0);
            $valor_un = (float)($_POST['item_valor'][$key] ?? 0);
            $total_geral_estimado += ($qtd * $valor_un);

            $stmt_item->bind_param("isid", $oc_id, $desc_item, $qtd, $valor_un);
            $stmt_item->execute();
        }

        $stmt_update = $conn->prepare("UPDATE facilities_oc SET valor_estimado = ? WHERE id = ?");
        $stmt_update->bind_param("di", $total_geral_estimado, $oc_id);
        $stmt_update->execute();

        $conn->commit();
        $msg_feedback = "<div class='alert alert-success alert-dismissible fade show'>OC #$oc_id gerada com sucesso!<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } catch (Exception $e) {
        $conn->rollback();
        $msg_feedback = "<div class='alert alert-danger'>Erro ao gerar OC: " . $e->getMessage() . "</div>";
    }
}

// B) PROCESSAR XML DA NF-e
$dados_nfe = null;
if (isset($_FILES['xml_nfe']) && $_FILES['xml_nfe']['error'] == 0) {
    try {
        $xml = simplexml_load_file($_FILES['xml_nfe']['tmp_name']);
        $xml->registerXPathNamespace('nfe', 'http://www.portalfiscal.inf.br/nfe');

        $chave   = (string)($xml->xpath('//nfe:chNFe')[0] ?? $xml->xpath('//chNFe')[0] ?? '');
        $numero  = (string)($xml->xpath('//nfe:nNF')[0] ?? '');
        $valor   = (float)($xml->xpath('//nfe:vNF')[0] ?? 0);
        $emit    = (string)($xml->xpath('//nfe:xNome')[0] ?? '');

        if (!empty($chave)) {
            $dados_nfe = ['chave' => $chave, 'numero' => $numero, 'valor' => $valor, 'emitente' => $emit];
        }
    } catch (Exception $e) {
        $msg_feedback = "<div class='alert alert-warning'>Erro no XML: " . $e->getMessage() . "</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Facilities | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        .bg-plus { background-color: var(--plus-dark); color: white; }
        .nav-link.active { background-color: var(--plus-gold) !important; color: white !important; }
        .nav-link { color: var(--plus-dark); font-weight: bold; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="bg-light">

<div class="container-fluid py-4">
    <?= $msg_feedback ?>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-plus d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-cart-check me-2"></i>Facilities & Compras</h5>
            <a href="../dashboard.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>
        
        <div class="card-body">
            <ul class="nav nav-pills mb-4 shadow-sm p-2 rounded bg-white" id="pills-tab" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-oc">1. Gerar OC</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-nfe">2. Lançar NF-e</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-financeiro">3. Financeiro</button></li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="tab-oc">
                    <div class="text-center py-5">
                        <i class="bi bi-cart-plus display-1 text-muted opacity-25"></i>
                        <h4 class="mt-3">Nova Ordem de Compra</h4>
                        <button type="button" class="btn btn-success btn-lg shadow" data-bs-toggle="modal" data-bs-target="#modalNovaOC">
                            <i class="bi bi-plus-circle me-2"></i>Criar OC
                        </button>
                    </div>
                </div>

                <div class="tab-pane fade" id="tab-nfe">
                    <div class="row">
                        <div class="col-md-5 border-end">
                            <h6>1. Importar XML</h6>
                            <form method="POST" enctype="multipart/form-data" class="bg-white p-3 border rounded">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                                <input type="file" name="xml_nfe" class="form-control mb-2" accept=".xml" required>
                                <button type="submit" class="btn btn-primary w-100">Extrair Dados</button>
                            </form>
                        </div>
                        <div class="col-md-7">
                            <h6>2. Conferência</h6>
                            <form action="salvar_nfe.php" method="POST" class="bg-white p-3 border rounded">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                                <label class="small fw-bold">Fornecedor</label>
                                <input type="text" class="form-control mb-2 bg-light" value="<?= $dados_nfe['emitente'] ?? '' ?>" readonly>
                                <label class="small fw-bold">Vincular à OC</label>
                                <select name="oc_vinculo" class="form-select mb-2" required>
                                    <option value="">-- Selecione --</option>
                                    <?php
                                    $ocs = $conn->query("SELECT id, descricao FROM facilities_oc WHERE status_oc IN ('Aprovado', 'Parcial')");
                                    while($o = $ocs->fetch_assoc()) echo "<option value='{$o['id']}'>OC #{$o['id']} - {$o['descricao']}</option>";
                                    ?>
                                </select>
                                <button type="submit" class="btn btn-dark w-100 <?= !$dados_nfe ? 'disabled' : '' ?>">Confirmar Recebimento</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="tab-financeiro">
                    <table class="table table-sm table-hover border align-middle bg-white">
                        <thead class="table-light">
                            <tr>
                                <th>OC #</th>
                                <th>Status</th>
                                <th>Setor/Solicitante</th>
                                <th>Estimado</th>
                                <th>Real (NF)</th>
                                <th>Progresso</th>
                                <th class="text-center">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <?php
                            $sql = "SELECT o.*, IFNULL(SUM(n.valor_total_nfe), 0) as total_nfe 
                                    FROM facilities_oc o LEFT JOIN facilities_nfe n ON o.id = n.oc_id 
                                    GROUP BY o.id ORDER BY o.id DESC";
                            $res = $conn->query($sql);
                            while($row = $res->fetch_assoc()):
                                $perc = ($row['valor_estimado'] > 0) ? ($row['total_nfe'] / $row['valor_estimado']) * 100 : 0;
                            ?>
                            <tr>
                                <td>#<?= $row['id'] ?></td>
                                <td><span class="badge bg-secondary"><?= $row['status_oc'] ?></span></td>
                                <td><strong><?= $row['setor'] ?></strong><br><?= $row['solicitante'] ?></td>
                                <td>R$ <?= number_format($row['valor_estimado'], 2, ',', '.') ?></td>
                                <td>R$ <?= number_format($row['total_nfe'], 2, ',', '.') ?></td>
                                <td>
                                    <div class="progress" style="height: 10px;">
                                        <div class="progress-bar bg-info" style="width: <?= min($perc, 100) ?>%"></div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-outline-primary btn-ver-detalhes" data-id="<?= $row['id'] ?>">
                                        <i class="bi bi-eye"></i> Detalhes
                                    </button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalDetalhesOC" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title">Itens da OC #<span id="detalhe_id_oc"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-sm">
                    <thead><tr><th>Descrição</th><th>Qtd</th><th>Unit.</th><th>Subtotal</th></tr></thead>
                    <tbody id="lista_itens_detalhe"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNovaOC" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <div class="modal-header bg-plus text-white">
                <h5 class="modal-title">Nova Solicitação</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="fw-bold">Setor</label><select name="setor" class="form-select"><option>Operação</option><option>Administrativo</option></select></div>
                    <div class="col-md-8"><label class="fw-bold">Justificativa</label><input type="text" name="justificativa_geral" class="form-control" required></div>
                </div>
                <table class="table table-bordered" id="tabelaItens">
                    <thead class="table-dark"><tr><th>Descrição</th><th>Qtd</th><th>Valor Est.</th><th>Subtotal</th><th></th></tr></thead>
                    <tbody>
                        <tr>
                            <td><input type="text" name="item_desc[]" class="form-control form-control-sm" required></td>
                            <td><input type="number" name="item_qtd[]" class="form-control form-control-sm qtd-input" value="1" min="1"></td>
                            <td><input type="number" step="0.01" name="item_valor[]" class="form-control form-control-sm valor-input" required></td>
                            <td class="total-linha">R$ 0,00</td>
                            <td><button type="button" class="btn btn-sm btn-danger remove-item"><i class="bi bi-trash"></i></button></td>
                        </tr>
                    </tbody>
                </table>
                <button type="button" class="btn btn-primary btn-sm" id="btnAdicionarItem">+ Adicionar Item</button>
            </div>
            <div class="modal-footer">
                <h5 class="me-auto text-primary">Total: <span id="totalGeralOC">R$ 0,00</span></h5>
                <button type="submit" name="gerar_oc_multi" class="btn btn-success">Enviar OC</button>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    // 1. ABRIR MODAL DETALHES
    $(document).on('click', '.btn-ver-detalhes', function() {
        const id = $(this).data('id');
        $('#detalhe_id_oc').text(id);
        $('#lista_itens_detalhe').html('<tr><td colspan="4">Carregando...</td></tr>');
        $('#modalDetalhesOC').modal('show');
		// Adicione isso dentro do $(document).ready de facilities.php
<?php if (isset($_POST['preparar_oc_da_os'])): ?>
    $('#modalNovaOC').modal('show');
    // Limpamos a primeira linha padrão
    $('#tabelaItens tbody').empty();
    
    <?php foreach($_POST['item_nome_compra'] as $k => $nome): ?>
        (function() {
            let row = `<tr>
                <td><input type="text" name="item_desc[]" value="<?= addslashes($nome) ?>" class="form-control form-control-sm" required></td>
                <td><input type="number" name="item_qtd[]" value="<?= $_POST['item_qtd_compra'][$k] ?>" class="form-control form-control-sm qtd-input" min="1"></td>
                <td><input type="number" step="0.01" name="item_valor[]" class="form-control form-control-sm valor-input" required placeholder="0.00"></td>
                <td class="total-linha">R$ 0,00</td>
                <td><button type="button" class="btn btn-sm btn-danger remove-item"><i class="bi bi-trash"></i></button></td>
            </tr>`;
            $('#tabelaItens tbody').append(row);
        })();
    <?php endforeach; ?>
    
    // Atualiza a justificativa automaticamente
    $('input[name="justificativa_geral"]').val("Compra emergencial para a OS #<?= $_POST['vincular_os'] ?>");
<?php endif; ?>

        $.getJSON('get_oc_items.php?id=' + id, function(data) {
            let html = '';
            let total = 0;
            data.forEach(item => {
                let sub = item.quantidade * item.valor_estimado_unit;
                total += sub;
                html += `<tr><td>${item.descricao_item}</td><td>${item.quantidade}</td><td>R$ ${item.valor_estimado_unit}</td><td>R$ ${sub.toFixed(2)}</td></tr>`;
            });
            $('#lista_itens_detalhe').html(html + `<tr class="table-dark"><td colspan="3">Total</td><td>R$ ${total.toFixed(2)}</td></tr>`);
        });
    });

    // 2. LÓGICA DA TABELA MULTI-ITENS
    function calcularTotais() {
        let totalGeral = 0;
        $('#tabelaItens tbody tr').each(function() {
            let q = parseFloat($(this).find('.qtd-input').val()) || 0;
            let v = parseFloat($(this).find('.valor-input').val()) || 0;
            let sub = q * v;
            totalGeral += sub;
            $(this).find('.total-linha').text('R$ ' + sub.toLocaleString('pt-br', {minimumFractionDigits:2}));
        });
        $('#totalGeralOC').text('R$ ' + totalGeral.toLocaleString('pt-br', {minimumFractionDigits:2}));
    }

    $('#btnAdicionarItem').click(function() {
        let row = $('#tabelaItens tbody tr:first').clone();
        row.find('input').val('');
        row.find('.qtd-input').val(1);
        row.find('.total-linha').text('R$ 0,00');
        $('#tabelaItens tbody').append(row);
    });

    $(document).on('click', '.remove-item', function() {
        if($('#tabelaItens tbody tr').length > 1) { $(this).closest('tr').remove(); calcularTotais(); }
    });

    $(document).on('input', '.qtd-input, .valor-input', calcularTotais);
});

</script>

</body>
</html>
