<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// --- LÓGICA DE EXCLUSÃO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_excluir'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }

    $id_mov = (int)($_POST['id_movimentacao'] ?? 0);

    $stmt_busca = $conn->prepare("SELECT m.*, (SELECT id FROM almoxarifado_estoque WHERE produto_id = m.produto_id AND tamanho = m.tamanho AND codigo_ca = m.codigo_ca LIMIT 1) as estoque_id FROM almoxarifado_movimentacao m WHERE m.id = ?");
    $stmt_busca->bind_param('i', $id_mov);
    $stmt_busca->execute();
    $res_busca = $stmt_busca->get_result();
    $dados = $res_busca->fetch_assoc();

    if ($dados) {
        $qtd = abs((int)$dados['quantidade']);
        $tipo = $dados['tipo'];
        $estoque_id = (int)$dados['estoque_id'];
        $data_devolucao = trim((string)($dados['data_devolucao'] ?? ''));
        $devolvido = $tipo === 'Saida' && $data_devolucao !== '' && $data_devolucao !== '0000-00-00' && $data_devolucao !== '0000-00-00 00:00:00';

        if ($qtd === 0) {
            throw new Exception('Quantidade inválida para exclusão.');
        }

        $skip_stock_update = false;
        if ($tipo === 'Saida') {
            if ($devolvido) {
                $skip_stock_update = true; // saiu e já foi devolvido, não atualiza estoque novamente ao excluir.
            } else {
                $stmt_update = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
            }
        } elseif ($tipo === 'Entrada' || $tipo === 'Devolucao') {
            $stmt_update = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ?");
        } else {
            throw new Exception('Tipo de movimentação desconhecido: ' . htmlspecialchars($tipo));
        }

        if (!$skip_stock_update) {
            if (!$stmt_update) {
                throw new Exception('Falha ao preparar atualização de estoque.');
            }
            if ($estoque_id === 0) {
                throw new Exception('Não foi possível identificar o registro de estoque para atualização.');
            }
        }

        $conn->begin_transaction();
        if (!$skip_stock_update) {
            $stmt_update->bind_param('ii', $qtd, $estoque_id);
            if (!$stmt_update->execute()) {
                $conn->rollback();
                throw new Exception('Falha ao atualizar estoque: ' . $stmt_update->error);
            }
        }

        // Verificar se o registro ainda existe antes de deletar
        $stmt_check = $conn->prepare("SELECT id FROM almoxarifado_movimentacao WHERE id = ?");
        $stmt_check->bind_param('i', $id_mov);
        $stmt_check->execute();
        $res_check = $stmt_check->get_result();
        if ($res_check->num_rows === 0) {
            $conn->rollback();
            throw new Exception('Movimentação já foi excluída.');
        }

        $stmt_delete = $conn->prepare("DELETE FROM almoxarifado_movimentacao WHERE id = ?");
        if (!$stmt_delete) {
            $conn->rollback();
            throw new Exception('Falha ao preparar exclusão da movimentação.');
        }
        $stmt_delete->bind_param('i', $id_mov);
        if (!$stmt_delete->execute()) {
            $conn->rollback();
            throw new Exception('Falha ao excluir movimentação: ' . $stmt_delete->error);
        }

        $conn->commit();

        header("Location: " . $_SERVER['PHP_SELF'] . "?" . $_SERVER['QUERY_STRING']);
        exit;
    }
}

// --- LÓGICA DE ATUALIZAÇÃO (EDIÇÃO) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_editar'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }

    $id_mov = (int)($_POST['id_movimentacao'] ?? 0);
    $nova_qtd = (int)($_POST['quantidade'] ?? 0);
    $nova_obs = sanitizeInput($_POST['observacao'] ?? '');

    $stmt_antigo = $conn->prepare("SELECT m.*, (SELECT id FROM almoxarifado_estoque WHERE produto_id = m.produto_id AND tamanho = m.tamanho AND codigo_ca = m.codigo_ca LIMIT 1) as estoque_id FROM almoxarifado_movimentacao m WHERE m.id = ?");
    $stmt_antigo->bind_param('i', $id_mov);
    $stmt_antigo->execute();
    $res_antigo = $stmt_antigo->get_result();
    $dados_antigos = $res_antigo->fetch_assoc();

    if ($dados_antigos) {
        $qtd_antiga = (int)$dados_antigos['quantidade'];
        $tipo = $dados_antigos['tipo'];
        $estoque_id = (int)$dados_antigos['estoque_id'];
        $diferenca = $nova_qtd - $qtd_antiga;

        $stmt_up = $conn->prepare("UPDATE almoxarifado_movimentacao SET quantidade = ?, observacao = ? WHERE id = ?");
        $stmt_up->bind_param('isi', $nova_qtd, $nova_obs, $id_mov);

        if ($stmt_up->execute()) {
            if ($tipo === 'Saida') {
                $stmt_stock = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ?");
            } else {
                $stmt_stock = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
            }
            $stmt_stock->bind_param('ii', $diferenca, $estoque_id);
            $stmt_stock->execute();
            $sucesso_edit = true;
        }
    }
}

// --- FILTROS E BUSCA ---
function parseFiltroData($valor, $padrao) {
    if (empty($valor)) {
        return $padrao;
    }

    try {
        return validateDate($valor);
    } catch (Exception $e) {
        return $padrao;
    }
}

$data_inicio  = parseFiltroData($_GET['data_inicio'] ?? '', date('Y-m-01'));
$data_fim     = parseFiltroData($_GET['data_fim'] ?? '', date('Y-m-d'));
$matricula    = sanitizeInput($_GET['matricula'] ?? '');
$material     = sanitizeInput($_GET['material'] ?? '');
$colaborador  = sanitizeInput($_GET['colaborador'] ?? '');
$tipo_filtro  = sanitizeInput($_GET['tipo'] ?? '');
$setor_filtro = sanitizeInput($_GET['setor'] ?? '');
$status_filtro = sanitizeInput($_GET['status_conta'] ?? '');

$allowedTipos = ['Entrada', 'Saida', 'Devolucao'];
$allowedSetores = ['Almoxarifado', 'Segurança do Trabalho', 'Ferramentas'];
$allowedStatus = ['Ativo', 'Inativo'];

$whereClauses = ["DATE(m.data_movimento) BETWEEN ? AND ?"];
$params = 'ss';
$values = [$data_inicio, $data_fim];

if ($matricula !== '') {
    $whereClauses[] = 'm.usuario_matricula LIKE ?';
    $params .= 's';
    $values[] = "%$matricula%";
}

if ($material !== '') {
    $whereClauses[] = 'p.nome LIKE ?';
    $params .= 's';
    $values[] = "%$material%";
}

if ($colaborador !== '') {
    $whereClauses[] = 'u.nome_completo LIKE ?';
    $params .= 's';
    $values[] = "%$colaborador%";
}

if (in_array($tipo_filtro, $allowedTipos, true)) {
    $whereClauses[] = 'm.tipo = ?';
    $params .= 's';
    $values[] = $tipo_filtro;
}

if (in_array($setor_filtro, $allowedSetores, true)) {
    $whereClauses[] = 'p.local_setor = ?';
    $params .= 's';
    $values[] = $setor_filtro;
}

if (in_array($status_filtro, $allowedStatus, true)) {
    $whereClauses[] = 'u.status_conta = ?';
    $params .= 's';
    $values[] = $status_filtro;
}

$where = 'WHERE ' . implode(' AND ', $whereClauses);

$sql = "SELECT m.*, 
               p.nome as produto_nome, 
               p.local_setor, 
               u.status_conta, 
               u.nome_completo as colaborador_nome 
        FROM almoxarifado_movimentacao m 
        JOIN almoxarifado_produtos p ON m.produto_id = p.id 
        LEFT JOIN usuarios u ON (m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci) 
        $where 
        ORDER BY m.data_movimento DESC";

$stmt = $conn->prepare($sql);
if ($params !== '') {
    $stmt->bind_param($params, ...$values);
}
$stmt->execute();
$res = $stmt->get_result();

// Base da query com o JOIN para trazer o nome do colaborador
$where = "WHERE DATE(m.data_movimento) BETWEEN '$data_inicio' AND '$data_fim'";

if (!empty($matricula)) {
    $where .= " AND m.usuario_matricula LIKE '%$matricula%'";
}

if (!empty($material)) {
    // Escapa a string para evitar erro de SQL com aspas simples (ex: Luva d'água)
    $material_esc = $conn->real_escape_string($material);
    $where .= " AND p.nome LIKE '%$material_esc%'";
}

if (!empty($colaborador)) {
    $colab_esc = $conn->real_escape_string($colaborador);
    $where .= " AND u.nome_completo LIKE '%$colab_esc%'";
}

if (!empty($tipo_filtro)) {
    $where .= " AND m.tipo = '$tipo_filtro'";
}

// NOVO: Filtro por Setor
if (!empty($setor_filtro)) {
    $setor_esc = $conn->real_escape_string($setor_filtro);
    $where .= " AND p.local_setor = '$setor_esc'";
}

// Filtro por Status (Certifique-se que 'u' está no JOIN da query abaixo)
if ($status_filtro !== '') { // Verifica se não está vazio (considerando que '0' pode ser um valor)
    $status_esc = $conn->real_escape_string($status_filtro);
    $where .= " AND u.status_conta = '$status_esc'";
}

// Query corrigindo o conflito de COLLATION
$sql = "SELECT m.*, 
               p.nome as produto_nome, 
               p.local_setor,
               u.status_conta,
               u.nome_completo as colaborador_nome 
        FROM almoxarifado_movimentacao m
        JOIN almoxarifado_produtos p ON m.produto_id = p.id
        LEFT JOIN usuarios u ON (m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci)
        $where
        ORDER BY m.data_movimento DESC";

$res = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Histórico | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .filter-section { background: #fff; padding: 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .badge-Entrada { background-color: #198754; }
        .badge-Saida { background-color: #0d6efd; }
        .badge-Devolucao { background-color: #ffc107; color: #000; }
        tr.click-row { cursor: pointer; transition: 0.2s; }
        tr.click-row:hover { background-color: rgba(13, 110, 253, 0.05) !important; }
    </style>
</head>
<body class="bg-light">

<div class="container-fluid py-4">
    <div class="row align-items-center mb-4">
        <div class="col-md-6">
            <h3 class="fw-bold mb-0">
                <i class="bi bi-clock-history text-primary me-2"></i>Histórico de Movimentações
            </h3>
            <p class="text-muted small mb-0">Gerencie entradas, saídas e devoluções do almoxarifado</p>
        </div>
        <div class="col-md-6 text-end">
            <div class="btn-group" role="group">
                <button type="button" onclick="exportarExcel()" class="btn btn-outline-success shadow-sm">
                    <i class="bi bi-file-earmark-excel me-2"></i>Exportar Excel
                </button>
                <a href="almoxarifado_dashboard.php" class="btn btn-outline-secondary shadow-sm">
                    <i class="bi bi-arrow-left me-2"></i>Voltar
                </a>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body bg-light rounded">
            <form method="GET" class="row g-3 align-items-end">
                
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Data Início</label>
                    <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= $data_inicio ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Data Fim</label>
                    <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= $data_fim ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-bold text-secondary">Colaborador / Nome Completo</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-person"></i></span>
                        <input type="text" name="colaborador" class="form-control" placeholder="Buscar nome..." value="<?= htmlspecialchars($colaborador) ?>">
                    </div>
                </div>

                <div class="col-md-1">
                    <label class="form-label small fw-bold text-secondary">Matrícula</label>
                    <input type="text" name="matricula" class="form-control form-control-sm" placeholder="ID" value="<?= htmlspecialchars($matricula, ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Status do Usuário</label>
                    <select name="status_conta" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="Ativo" <?= $status_filtro == 'Ativo' ? 'selected' : '' ?>>Ativo</option>
                        <option value="Inativo" <?= $status_filtro == 'Inativo' ? 'selected' : '' ?>>Inativo</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Material / Produto</label>
                    <input type="text" name="material" class="form-control form-control-sm" placeholder="Nome do item..." value="<?= $material ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Setor Responsável</label>
                    <select name="setor" class="form-select form-select-sm">
                        <option value="">Todos os Setores</option>
                        <option value="Almoxarifado" <?= $setor_filtro == 'Almoxarifado' ? 'selected' : '' ?>>Almoxarifado</option>
                        <option value="Segurança do Trabalho" <?= $setor_filtro == 'Segurança do Trabalho' ? 'selected' : '' ?>>Segurança do Trabalho</option>
                        <option value="Ferramentas" <?= $setor_filtro == 'Ferramentas' ? 'selected' : '' ?>>Ferramentas</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold text-secondary">Tipo Movimentação</label>
                    <select name="tipo" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        <option value="Entrada" <?= $tipo_filtro == 'Entrada' ? 'selected' : '' ?>>Entrada</option>
                        <option value="Saida" <?= $tipo_filtro == 'Saida' ? 'selected' : '' ?>>Saída</option>
                        <option value="Devolucao" <?= $tipo_filtro == 'Devolucao' ? 'selected' : '' ?>>Devolução</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <div class="d-grid gap-2 d-md-flex">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="bi bi-filter me-1"></i> Filtrar
                        </button>
                        <a href="../almoxarifado/almoxarifado_historico.php" class="btn btn-light btn-sm border" title="Limpar Filtros">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Data/Hora</th>
                            <th>Tipo</th>
                            <th>Material</th>
                            <th>Tam/CA</th>
                            <th>Qtd</th>
                            <th>Matrícula</th>
                            <th>Colaborador</th>
                            <th>Status</th>
                            <th>Obs</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $res->fetch_assoc()): ?>
                        <tr class="click-row" onclick='abrirModalEditar(<?= json_encode($row) ?>)'>
    <td class="small"><?= date('d/m/Y H:i', strtotime($row['data_movimento'])) ?></td>
    <td><span class="badge badge-<?= $row['tipo'] ?> rounded-pill"><?= $row['tipo'] ?></span></td>
    <td><strong><?= htmlspecialchars($row['produto_nome']) ?></strong></td>
    <td><?= $row['tamanho'] ?> / <?= $row['codigo_ca'] ?></td>
    <td class="fw-bold"><?= $row['quantidade'] ?></td>
    <td><?= $row['usuario_matricula'] ?: '---' ?></td>
    <td class="small"><?= htmlspecialchars($row['colaborador_nome'] ?? 'Não identificado') ?></td>
    <td><?= $row['status_conta'] ?: '---' ?></td>
    <td class="small text-muted"><?= htmlspecialchars($row['observacao']) ?></td>
</tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditarMov" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalhes da Movimentação</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id_movimentacao" id="edit_id">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="mb-3">
                    <label class="form-label">Produto</label>
                    <input type="text" id="edit_prod_nome" class="form-control bg-light" readonly>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Quantidade</label>
                        <input type="number" name="quantidade" id="edit_qtd" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Matrícula</label>
                        <input type="text" id="edit_mat" class="form-control bg-light" readonly>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Observação</label>
                    <textarea name="observacao" id="edit_obs" class="form-control" rows="2"></textarea>
                </div>

                <div id="btn_container_devolucao" class="d-none mt-3 p-3 border-top bg-light text-center">
                    <button type="button" class="btn btn-warning fw-bold w-100" onclick="iniciarDevolucao()">
                        <i class="bi bi-arrow-return-left me-2"></i>Devolver este Item
                    </button>
                </div>
            </div>
            <div class="modal-footer d-flex justify-content-between">
                <button type="submit" name="acao_excluir" class="btn btn-outline-danger" onclick="return confirm('Tem certeza que deseja excluir esta movimentação? O estoque será ajustado automaticamente.')">
                    <i class="bi bi-trash me-1"></i> Excluir
                </button>
                <button type="submit" name="acao_editar" class="btn btn-primary">Salvar Alterações</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDevolucao" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_url" value="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="produto_id" id="dev_prod_id">
            <input type="hidden" name="id_origem" id="dev_id_origem">
            <input type="hidden" name="tipo" value="Devolucao">
            
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-arrow-return-left me-2"></i>Registrar Devolução</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 small">
                    <strong>Item:</strong> <span id="dev_display_nome"></span><br>
                    <strong>Matrícula:</strong> <span id="dev_display_mat"></span><br>
                    <strong>Colaborador:</strong> <span id="dev_display_colaborador"></span>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="fw-bold small">Data do Retorno</label>
                        <input type="date" name="data_devolucao" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="fw-bold small text-danger">Destino</label>
                        <select name="destino" class="form-select border-danger fw-bold" required>
                            <option value="estoque">Estoque (Disponível)</option>
                            <option value="manutencao">Manutenção</option>
                            <option value="descarte">Descarte</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <input type="text" name="tamanho" id="dev_tamanho" class="form-control bg-light" readonly>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" id="dev_qtd" class="form-control" min="1" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="fw-bold small">CA / Patrimônio</label>
                    <input type="text" name="codigo_ca" id="dev_ca" class="form-control bg-light" readonly>
                </div>
                
                <input type="hidden" name="matricula" id="dev_hidden_mat">
                <div class="mb-3">
                    <label class="fw-bold small">Observação da Devolução</label>
                    <textarea name="observacao" class="form-control" rows="2" placeholder="Ex: Devolvido por fim de contrato"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-warning w-100 fw-bold shadow-sm py-2">
                    <i class="bi bi-arrow-repeat me-2"></i>FINALIZAR RETORNO
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

<script>
function exportarExcel() {
    // 1. Seleciona a tabela do HTML
    const tabela = document.querySelector("table");
    
    // 2. Cria uma cópia da tabela para manipular (evita alterar a visualização do usuário)
    const tabelaClone = tabela.cloneNode(true);
    
    // 3. Remove a coluna de "Ações" ou comportamentos de clique se existirem
    // No seu caso, a tabela é simples, então vamos apenas converter
    
    // 4. Converte a tabela para um objeto de planilha (workbook)
    const wb = XLSX.utils.table_to_book(tabelaClone, { sheet: "Histórico Almoxarifado" });
    
    // 5. Gera o nome do arquivo com a data atual
    const dataHoje = new Date().toISOString().slice(0, 10);
    const nomeArquivo = "historico_almoxarifado_" + dataHoje + ".xlsx";
    
    // 6. Faz o download do arquivo
    XLSX.writeFile(wb, nomeArquivo);
}
</script>
<script>
let dadosAtuaisModal = null;

function abrirModalEditar(dados) {
    dadosAtuaisModal = dados; 
    document.getElementById('edit_id').value = dados.id;
    document.getElementById('edit_prod_nome').value = dados.produto_nome;
    document.getElementById('edit_qtd').value = dados.quantidade;
    document.getElementById('edit_mat').value = dados.usuario_matricula;
    document.getElementById('edit_obs').value = dados.observacao;
    
    const btnDev = document.getElementById('btn_container_devolucao');
    if (dados.tipo === 'Saida') {
        btnDev.classList.remove('d-none');
    } else {
        btnDev.classList.add('d-none');
    }
    new bootstrap.Modal(document.getElementById('modalEditarMov')).show();
}

function iniciarDevolucao() {
    // Fecha o modal de edição antes de abrir o de devolução
    const modalEditar = bootstrap.Modal.getInstance(document.getElementById('modalEditarMov'));
    if (modalEditar) modalEditar.hide();

    // Preenche os IDs ocultos
    document.getElementById('dev_id_origem').value = dadosAtuaisModal.id;
    document.getElementById('dev_prod_id').value = dadosAtuaisModal.produto_id;
    document.getElementById('dev_hidden_mat').value = dadosAtuaisModal.usuario_matricula;

    // Preenche as informações visuais (Alert Azul)
    document.getElementById('dev_display_nome').innerText = dadosAtuaisModal.produto_nome;
    document.getElementById('dev_display_mat').innerText = dadosAtuaisModal.usuario_matricula;
    // O nome vem do alias 'colaborador_nome' da sua Query SQL
    document.getElementById('dev_display_colaborador').innerText = dadosAtuaisModal.colaborador_nome || "Não informado";

    // Preenche os dados técnicos
    document.getElementById('dev_tamanho').value = dadosAtuaisModal.tamanho;
    document.getElementById('dev_ca').value = dadosAtuaisModal.codigo_ca;
    document.getElementById('dev_qtd').value = dadosAtuaisModal.quantidade;
    document.getElementById('dev_qtd').max = dadosAtuaisModal.quantidade; 

    // Abre o modal de devolução
    new bootstrap.Modal(document.getElementById('modalDevolucao')).show();
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
