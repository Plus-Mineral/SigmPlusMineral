<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. Total de Itens em Estoque (Soma física de todas as unidades)
$res_total = $conn->query("SELECT SUM(quantidade) as total FROM almoxarifado_estoque");
$total_itens = $res_total->fetch_assoc()['total'] ?? 0;

// 2. Alerta de Estoque Crítico (Ignora descontinuados)
$sql_baixo = "SELECT COUNT(DISTINCT e.produto_id) as baixo 
              FROM almoxarifado_estoque e 
              JOIN almoxarifado_produtos p ON e.produto_id = p.id 
              WHERE e.quantidade <= p.estoque_minimo 
              AND p.status_produto = 'ativo'"; 
$itens_baixos = $conn->query($sql_baixo)->fetch_assoc()['baixo'] ?? 0;

// 3. Movimentações do Dia (Entregas realizadas hoje)
$hoje = date('Y-m-d');
$res_hoje = $conn->query("SELECT COUNT(*) as saidas FROM almoxarifado_movimentacao WHERE tipo = 'Saida' AND DATE(data_movimento) = '$hoje'");
$saidas_hoje = $res_hoje->fetch_assoc()['saidas'] ?? 0;

// SQL REFATORADO: Trazendo cada variação individual com seu respectivo setor
$sql = "SELECT 
            e.id as estoque_id, 
            p.id as prod_id, 
            p.codigo_produto, 
            p.codigo_patrimonio, 
            p.nome, 
            p.local_setor, 
            p.estoque_minimo, 
            p.status_produto,
            e.codigo_ca,
            e.tamanho,
            e.quantidade
        FROM almoxarifado_produtos p
        INNER JOIN almoxarifado_estoque e ON p.id = e.produto_id
        WHERE p.status_produto = 'ativo'
        ORDER BY p.local_setor ASC, p.nome ASC, e.tamanho ASC";

$res = $conn->query($sql);

// Inicializamos os setores alvo para a separação
$setores = [
    'Almoxarifado' => [],
    'Segurança do Trabalho' => [],
    'Ferramentas' => []
];

while($row = $res->fetch_assoc()) {
    $setor = $row['local_setor'];
    
    // Identifica a CATEGORIA (Ex: "Luva", "Bota") para agrupamento visual na tabela
    $nomeLimpo = trim($row['nome']);
    $categoria = explode(' ', $nomeLimpo)[0]; 
    $row['categoria_agrupadora'] = mb_convert_case($categoria, MB_CASE_TITLE, "UTF-8");

    // Organiza o item no seu respectivo setor para alimentar as Abas (Tabs)
    if (isset($setores[$setor])) {
        $setores[$setor][] = $row;
    } else {
        // Caso o setor no banco seja diferente dos 3 principais, cai no Almoxarifado por padrão
        $setores['Almoxarifado'][] = $row;
    }
}
// Alerta Geral de Assinaturas Pendentes (Visão do DP/Master)
$exibir_alerta_assinaturas_geral = false;
$lista_pendencias_geral = [];

if ($is_dp || $is_almoxarifado) {
    $sql_geral = "SELECT 
                u.nome_completo, 
                u.matricula,
                COUNT(m.id) as total_pendente
              FROM usuarios u
              INNER JOIN almoxarifado_movimentacao m 
                ON u.matricula COLLATE utf8mb4_unicode_ci = m.usuario_matricula COLLATE utf8mb4_unicode_ci
              WHERE m.status_assinatura = 'pendente'
              AND u.status_conta = 'Ativo'
              GROUP BY u.matricula, u.nome_completo
              ORDER BY total_pendente DESC";
                  
    $res_geral = $conn->query($sql_geral);
    if($res_geral && $res_geral->num_rows > 0) {
        $exibir_alerta_assinaturas_geral = true;
        while($row = $res_geral->fetch_assoc()) {
            $lista_pendencias_geral[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Almoxarifado | Dashboard Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
    <style>
        .header-container { background: #fff; padding: 1.5rem; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); margin-bottom: 2rem;}
        .btn-action { padding: 0.6rem 1.6rem; border-radius: 10px; font-weight: 600; transition: all 0.3s ease; display: inline-flex; align-items: center; }
        .stats-mini-card { padding: 1rem; border-radius: 12px; background: #f8f9fa; border-left: 4px solid #dee2e6; }
        #signature-pad { border: 1px solid #ccc; background-color: #fff; width: 100%; height: 200px; touch-action: none; }
    </style>
</head>
<body class="bg-light">

<div class="container-fluid py-4">
    <div class="header-container">
        <div class="row align-items-center">
    <div class="col-md-4">
        <h3 class="mb-1 fw-bold"><i class="bi bi-boxes text-primary me-2"></i>Gestão de Materiais</h3>
        <p class="text-muted small mb-0">Plus Mineral | Almoxarifado Central</p>
    </div>
    <div class="col-md-8 text-md-end mt-3 mt-md-0">
        <div class="d-flex flex-wrap gap-2 justify-content-md-end">
            <a href="../dashboard.php" class="btn btn-action btn-outline-secondary shadow-sm">
                <i class="bi bi-house-door me-2"></i>Início
            </a>

            <a href="ficha_epi.php" class="btn btn-action btn-warning">
                <i class="bi bi-file-earmark-person me-2"></i>Ficha de EPI
            </a>
			
			<a href="ficha_ferramentas.php" class="btn btn-action btn-primary">
    <i class="bi bi-tools me-2"></i>Ficha de Ferramentas
</a>
            
            <a href="almoxarifado_cadastrar.php" class="btn btn-action btn-outline-primary shadow-sm">
                <i class="bi bi-plus-circle me-2"></i>Cadastrar Produto
            </a>
            
            <a href="almoxarifado_historico.php" class="btn btn-action btn-dark shadow-sm">
    <i class="bi bi-clock-history me-2"></i>Histórico / Relatórios
</a>
        </div>
    </div>
</div>
<br>

         <div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="small text-uppercase fw-bold opacity-75">Total em Estoque</h6>
                        <h2 class="mb-0 fw-bold"><?= number_format($total_itens, 0, ',', '.') ?> <small class="fs-6 fw-normal">unid.</small></h2>
                    </div>
                    <i class="bi bi-box-seam fs-1 opacity-25"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4 mb-3" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#modalAlertasEstoque">
        <div class="stats-mini-card border-warning bg-warning bg-opacity-10 h-100 p-3 rounded shadow-sm">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <small class="text-uppercase fw-bold text-warning" style="font-size: 0.7rem;">Reposição Necessária</small>
                    <h4 class="mb-0 fw-bold text-warning"><?= $itens_baixos ?> <small class="fs-6 fw-normal">alertas</small></h4>
                </div>
                <i class="bi bi-exclamation-triangle fs-2 text-warning opacity-50"></i>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card border-0 shadow-sm bg-danger text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="small text-uppercase fw-bold opacity-75">Saídas (Hoje)</h6>
                        <h2 class="mb-0 fw-bold"><?= $saidas_hoje ?> <small class="fs-6 fw-normal">entregas</small></h2>
                    </div>
                    <i class="bi bi-person-badge fs-1 opacity-25"></i>
                </div>
            </div>
        </div>
    </div>
</div>

    
    <?php if ($exibir_alerta_assinaturas_geral): ?>
<div class="container mt-3 px-2 px-md-3">
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="d-flex flex-column flex-sm-row">
            <div style="width: 10px; background: #0d6efd;" class="d-none d-sm-block"></div>
            <div style="height: 10px; background: #0d6efd;" class="d-block d-sm-none w-100"></div> 
            
            <div class="card-body bg-white p-3 p-md-4">
                <div class="d-flex align-items-center mb-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 p-2 me-3">
                        <i class="bi bi-person-exclamation text-primary fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem;">Gestão de Assinaturas Pendentes</h5>
                        <p class="text-muted small mb-0">Funcionários com retiradas de EPI aguardando assinatura:</p>
                    </div>
                </div>

                <div class="row g-2 g-md-3">
                    <?php foreach($lista_pendencias_geral as $p): ?>
                    <div class="col-12 col-sm-6 col-md-4">
                        <div class="p-2 border rounded-3 bg-light d-flex justify-content-between align-items-center">
                            <div class="text-truncate me-2">
                                <small class="text-muted d-block" style="font-size: 0.7rem;">Mat: <?= $p['matricula'] ?></small>
                                <span class="fw-bold text-dark" style="font-size: 0.9rem;"><?= $p['nome_completo'] ?></span>
                            </div>
                            <span class="badge bg-danger rounded-pill">
                                <?= $p['total_pendente'] ?> <i class="bi bi-pen small"></i>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-3 pt-3 border-top text-center text-md-end">
                    <a href="relatorio_pendencias.php" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold w-100 w-md-auto">
                        Ver Relatório Detalhado <i class="bi bi-search ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <div class="col-md-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 pt-3">
                <h6 class="fw-bold"><i class="bi bi-grid-3x3-gap me-2"></i>Gestão de Estoque por Setor</h6>
                
                <div class="row mt-3">
                    <div class="col-md-6 ms-auto">
                        <div class="input-group shadow-sm">
                            <span class="input-group-text bg-primary text-white border-0">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" id="filtroGlobal" class="form-control" placeholder="Buscar por Nome, CA ou Patrimônio...">
                            <button class="btn btn-outline-secondary" type="button" id="limparBusca">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <ul class="nav nav-pills mt-3" id="pills-tab" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-almoxarifado">
                            <i class="bi bi-box-seam me-1"></i> Almoxarifado
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-seguranca">
                            <i class="bi bi-shield-shaded me-1"></i> Seg. do Trabalho
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-ferramentas">
                            <i class="bi bi-tools me-1"></i> Ferramentas
                        </button>
                    </li>
                </ul>

                <div class="card-body px-0">
                    <div class="tab-content" id="pills-tabContent">
                        <?php 
                        $mapeamento = [
                            'tab-almoxarifado' => 'Almoxarifado',
                            'tab-seguranca' => 'Segurança do Trabalho',
                            'tab-ferramentas' => 'Ferramentas'
                        ];

                        foreach($mapeamento as $idTab => $nomeSetor): 
                            $active = ($idTab == 'tab-almoxarifado') ? 'show active' : '';
                        ?>
                        <div class="tab-pane fade <?= $active ?>" id="<?= $idTab ?>" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th width="10%">ID Est.</th>
                                            <th width="15%">Ref/CA/Patr.</th>
                                            <th width="30%">Produto / Descrição</th>
                                            <th width="10%">Tam.</th>
                                            <th width="10%" class="text-center">Qtd</th>
                                            <th width="15%">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if(empty($setores[$nomeSetor])): ?>
                                            <tr><td colspan="6" class="text-center text-muted py-4">Nenhum item cadastrado.</td></tr>
                                        <?php else: 
                                            $categorias = [];
                                            foreach($setores[$nomeSetor] as $item) {
                                                $primeiraPalavra = explode(' ', trim($item['nome']))[0];
                                                $categorias[$primeiraPalavra][] = $item;
                                            }

                                            foreach($categorias as $nomeCat => $produtos): ?>
                                                <tr class="bg-light">
                                                    <td colspan="6" class="fw-bold text-primary py-2 shadow-sm">
                                                        <i class="bi bi-collection me-2"></i><?= mb_strtoupper($nomeCat) ?>
                                                    </td>
                                                </tr>

                                                <?php foreach($produtos as $item): 
                                                    $corQtd = ($item['quantidade'] <= 0) ? 'text-danger' : 'text-dark';
                                                ?>
                                                <tr class="linha-produto" 
                                                    data-id="<?= $item['prod_id'] ?>" 
                                                    data-estoque-id="<?= $item['estoque_id'] ?>"
                                                    data-nome="<?= htmlspecialchars($item['nome']) ?>"
                                                    data-setor="<?= $nomeSetor ?>"
                                                    data-ca="<?= $item['codigo_ca'] ?>" 
                                                    data-tamanho="<?= $item['tamanho'] ?>"
                                                    onclick="abrirAcaoRapida(this)" style="cursor:pointer;">
                                                    
                                                    <td class="text-muted small">#<?= $item['estoque_id'] ?></td>
                                                    
                                                    <td>
                                                        <small class="badge bg-white text-dark border">
                                                            <?= !empty($item['codigo_ca']) && $item['codigo_ca'] !== 'N/A' ? $item['codigo_ca'] : ($item['codigo_patrimonio'] ?: 'ID: '.$item['prod_id']) ?>
                                                        </small>
                                                    </td>

                                                    <td class="fw-bold">
                                                        <?= htmlspecialchars($item['nome']) ?>
                                                        <div class="text-muted fw-normal" style="font-size: 0.75rem;">
                                                            CA: <?= $item['codigo_ca'] ?: 'N/A' ?>
                                                        </div>
                                                    </td>

                                                    <td><span class="badge bg-secondary"><?= $item['tamanho'] ?: 'Único' ?></span></td>

                                                    <td class="text-center fw-bold <?= $corQtd ?>">
                                                        <?= (int)$item['quantidade'] ?>
                                                    </td>

                                                    <td>
                                                        <?php if($item['quantidade'] <= 0): ?>
                                                            <span class="badge bg-danger text-uppercase">Esgotado</span>
                                                        <?php elseif($item['quantidade'] <= $item['estoque_minimo']): ?>
                                                            <span class="badge bg-warning text-dark text-uppercase">Repor</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-success text-uppercase">Estável</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>




<div class="modal fade" id="modalEscolhaAcao" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content text-center">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title w-100 fw-bold" id="nomeProdutoAcao">Produto</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Selecione a movimentação:</p>
                <div class="d-grid gap-2">
    <button class="btn btn-success" onclick="dispararAcao('Entrada')">
        <i class="bi bi-plus-circle me-2"></i>Dar Entrada
    </button>
    <button class="btn btn-primary" onclick="dispararAcao('Saida')">
        <i class="bi bi-box-arrow-up me-2"></i>Dar Saída
    </button>
    
    <button class="btn btn-info text-dark" onclick="dispararAcao('Editar')">
        <i class="bi bi-pencil me-2"></i>Editar Produto
    </button>
</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditarProduto" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="almoxarifado_acoes.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="acao" value="editar_produto">
            <input type="hidden" name="produto_id" id="edit_prod_id">
            
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Editar Produto: <span id="label_nome_produto" class="text-info"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="p-3 border rounded-3 bg-light mb-4">
                    <label class="fw-bold small text-primary">Identificar Produto (Código ou CA)</label>
                    <input type="text" id="edit_busca_trigger" class="form-control form-control-lg border-primary" placeholder="Digite o código para carregar os dados..." autocomplete="off">
                </div>

                <div class="info_prod_area_edit d-none">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="fw-bold small">Nome do Produto</label>
                            <input type="text" name="nome" id="edit_nome" class="form-control" required>
                        </div>

                        <div class="col-md-12">
                            <label class="fw-bold small text-primary">Certificados (CA) Disponíveis</label>
                            <input type="text" name="codigo_ca" id="edit_ca" class="form-control border-primary" placeholder="Ex: 12345, 67890 (separe por vírgula)">
                            <div class="form-text">Ao alterar, o sistema atualizará a grade do produto.</div>
                        </div>

                        <div class="col-md-8">
                            <label class="fw-bold small text-success">Grade de Tamanhos</label>
                            <input type="text" name="tamanhos" id="edit_tamanhos" class="form-control border-success" placeholder="Ex: P, M, G, 40, 42">
                        </div>
                        
                        <div class="col-md-12 mt-3">
    <div class="form-check form-switch p-3 border rounded-3 bg-white shadow-sm">
        <input class="form-check-input" type="checkbox" name="limpar_grade" id="limpar_grade" value="1">
        <label class="form-check-label fw-bold text-danger" for="limpar_grade">
            <i class="bi bi-trash3-fill me-1"></i> APAGAR GRADE ATUAL E SUBSTITUIR
        </label>
        <div class="small text-muted mt-1">
            <b>Desmarcado:</b> Adiciona novos CAs/Tamanhos à lista que já existe.<br>
            <b>Marcado:</b> Remove tudo o que existe hoje e deixa apenas o que você digitou acima.
        </div>
    </div>
</div>

                        <div class="col-md-4">
                            <label class="fw-bold small">Estoque Mínimo</label>
                            <input type="number" name="estoque_minimo" id="edit_minimo" class="form-control" required>
                        </div>
                        
                        
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                    <i class="bi bi-save me-2"></i>SALVAR ALTERAÇÕES
                </button>
            </div>
        </form>
    </div>
</div>

                  

<div class="modal fade" id="modalEntrada" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Entrada">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">

            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-arrow-down-circle me-2"></i>Entrada de Material</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="fw-bold small">Data de Entrada</label>
                    <input type="date" name="data_movimento" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Código</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie ou digite o código" required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-success"></div>
                    </div>
                </div>
                
                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando identificação...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
                </div>

                <div class="mb-0">
                    <label class="fw-bold small text-secondary">Observação / Origem</label>
                    <textarea name="observacao" class="form-control" rows="2" placeholder="Ex: NF 123, Reposição..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-success w-100 fw-bold shadow-sm py-2">
                    <i class="bi bi-check-circle me-2"></i>CONFIRMAR ENTRADA
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalSaida" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Saida">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">
            <input type="hidden" name="setor_item" class="hidden_setor">

            <div class="modal-header bg-primary text-white"> 
                <h5 class="modal-title"><i class="bi bi-box-seam me-2"></i>Registrar Saída (Entrega)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="fw-bold small">Data da Entrega</label>
                    <input type="date" name="data_movimento" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Buscar Item (CA ou Patrimônio)</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie o item..." required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-primary"></div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Matrícula do Destinatário</label>
                    <input type="text" name="matricula" class="form-control matricula_trigger" required placeholder="Digite a matrícula...">
                    <div class="res_colaborador_display fw-bold text-primary mt-2 small">
                        <em>Aguardando identificação...</em>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="fw-bold small text-secondary">Observação</label>
                    <textarea name="observacao" class="form-control" rows="2" placeholder="Ex: Número de série..."></textarea>
                </div>

                <div class="alert alert-info py-2 px-3 mb-0" style="font-size: 0.8rem;">
                    <i class="bi bi-info-circle-fill me-2"></i> Este item gerará uma pendência de assinatura para o colaborador.
                </div>
            </div>

            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-primary w-100 py-2 fw-bold shadow-sm">
                    <i class="bi bi-check-lg me-2"></i>CONFIRMAR ENTREGA
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDevolucao" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Devolucao">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">

            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-arrow-return-left me-2"></i>Registrar Devolução</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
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

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Matrícula de quem está devolvendo</label>
                    <input type="text" name="matricula" class="form-control matricula_trigger" required placeholder="Digite a matrícula...">
                    <div class="res_colaborador_display fw-bold text-primary mt-2 small"><em>Aguardando...</em></div>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">CA ou Patrimônio do Item</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie o item" required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-warning"></div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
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






<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
//Status produto
    function alternarStatusVariacao(idVariacao, statusAtual) {
    const novoStatus = (statusAtual === 'ativo') ? 'descontinuado' : 'ativo';
    const acaoMsg = (novoStatus === 'ativo') ? 'reativar' : 'descontinuar';

    if (confirm(`Deseja realmente ${acaoMsg} apenas esta variação (Tamanho/CA)?`)) {
        window.location.href = `almoxarifado_acoes.php?acao=status_variacao&id=${idVariacao}&status=${novoStatus}`;
    }
}
</script>

<script>
/** * CATEGORIA 1: FILTRO E INTERFACE GLOBAL 
 * Mantive sua lógica, apenas garanti que busque também pelo ID do estoque
 */
$(document).ready(function() {
    $('#filtroGlobal').on('keyup', function() {
        const termo = $(this).val().toLowerCase().trim();
        const $abaAtiva = $('.tab-pane.active'); 
        let encontrados = 0;

        $abaAtiva.find('.linha-produto').each(function() {
            const $linha = $(this);
            const textoNome = $linha.find('.fw-bold').text().toLowerCase();
            const textoCa = ($linha.data('ca') || '').toString().toLowerCase();
            const textoIdEstoque = ($linha.data('estoque-id') || '').toString().toLowerCase();
            const textoIdProd = ($linha.data('id') || '').toString().toLowerCase();

            const match = (textoNome.includes(termo) || 
                           textoCa.includes(termo) || 
                           textoIdEstoque.includes(termo) ||
                           textoIdProd.includes(termo));

            if (match) {
                $linha.show();
                encontrados++;
            } else {
                $linha.hide();
            }
        });

        // Esconde categorias vazias
        $abaAtiva.find('tr.bg-light').each(function() {
            const $cabecalho = $(this);
            const $produtosSeguintes = $cabecalho.nextUntil('tr.bg-light', '.linha-produto');
            const temVisivel = $produtosSeguintes.filter(':visible').length > 0;
            $cabecalho.toggle(temVisivel);
        });

        const $feedback = $('#resultadoContagem');
        if (termo.length > 0) {
            $feedback.fadeIn(100);
            $('#itensEncontrados').text(encontrados);
        } else {
            $feedback.fadeOut(100);
            $abaAtiva.find('tr').show();
        }
    });

    $('#limparBusca').on('click', function() {
        $('#filtroGlobal').val('').trigger('keyup').focus();
    });
});
</script>
<script>
/** * CATEGORIA 2: EDIÇÃO DE PRODUTO (DINÂMICA) 
 * Baseada na lógica de busca do Modal de Entrada
 */
$(document).on('change', '#edit_busca_trigger', function() {
    const termo = $(this).val().trim();
    const $modal = $('#modalEditarProduto');
    const $areaInfo = $modal.find('.info_prod_area_edit');
    const $selectTamanho = $('#edit_tamanho_modelo');
    const $hiddenProdId = $('#edit_prod_id');

    if (termo.length === 0) return;

    // Busca os dados completos do produto
    $.getJSON('buscar_dados.php?acao=produto&ca=' + encodeURIComponent(termo), function(data) {
        if (!data.error) {
            // Preenche os campos de texto básicos
            $areaInfo.removeClass('d-none');
            $('#label_nome_produto').text(data.nome);
            $('#edit_nome').val(data.nome);
            $('#edit_minimo').val(data.minimo);
            $hiddenProdId.val(data.id);

            // Popula o Select de Tamanhos/Grade para visualização/seleção
            $selectTamanho.empty().append('<option value="">Selecione para editar...</option>');
            
            if (data.grades && data.grades.length > 0) {
                // Formata os campos de CA e Tamanhos com a lista completa para edição global
                let listaCAs = [...new Set(data.grades.map(g => g.ca))].filter(ca => ca && ca !== 'N/A' && ca !== '---').join(', ');
                let listaTams = [...new Set(data.grades.map(g => g.tamanho))].join(', ');

                $('#edit_ca').val(listaCAs);
                $('#edit_tamanhos').val(listaTams);

                // Popula o select caso queira ver os detalhes individuais
                data.grades.forEach(item => {
                    let caTexto = (item.ca && item.ca !== '---') ? ` (CA: ${item.ca})` : '';
                    $selectTamanho.append(`<option value="${item.tamanho}">${item.tamanho}${caTexto}</option>`);
                });
            }
        } else {
            $areaInfo.addClass('d-none');
            alert("Produto não encontrado.");
        }
    });
    // Opcional: Limpar duplicatas no próprio campo antes de enviar
$(document).on('blur', '#edit_tamanhos, #edit_ca', function() {
    let valor = $(this).val();
    let unico = [...new Set(valor.split(',').map(s => s.trim()))].filter(s => s !== '').join(', ');
    $(this).val(unico);
});
});

// Função para abrir o modal via botão da tabela (caso ainda use)
function prepararModalEdicao(dados) {
    const $modal = $('#modalEditarProduto');
    $modal.find('form')[0].reset();
    
    // Se já vierem dados da linha, preenchemos o gatilho de busca e disparamos o evento
    if(dados.id || dados.codigo) {
        $('#edit_busca_trigger').val(dados.codigo || dados.id).trigger('change');
    }
    
    const instance = bootstrap.Modal.getInstance($modal[0]) || new bootstrap.Modal($modal[0]);
    instance.show();
}
</script>
<script>
/** * CATEGORIA 3: MOVIMENTAÇÕES (ENTRADA/SAÍDA/DEVOLUÇÃO) 
 * Ajustado para suportar múltiplos CAs por produto/tamanho
 */
$(document).ready(function() {
    
    // 1. Gatilho de busca (quando digita ou escaneia o código/CA)
    $(document).on('change', '.busca_ca_trigger', function() {
        const termo = $(this).val().trim();
        const $modal = $(this).closest('.modal');
        const $selectTamanho = $modal.find('.select_tamanho_trigger');
        const $areaInfo = $modal.find('.info_prod_area');
        const $hiddenProdId = $modal.find('.hidden_prod_id');

        if (termo.length === 0) return;

        // Chamada AJAX para buscar o produto e suas variações (grades)
        $.getJSON('buscar_dados.php?acao=produto&ca=' + encodeURIComponent(termo), function(data) {
            if (!data.error) {
                // Exibe área de informações e define o ID do produto
                $areaInfo.removeClass('d-none');
                $modal.find('.res_nome_display').html(`<i class="bi bi-tag-fill me-2"></i>${data.nome}`);
                $hiddenProdId.val(data.id);

                // Limpa e popula o Select de Tamanhos
                $selectTamanho.empty().append('<option value="">Selecione o Tamanho/CA...</option>');
                
                // Popula as opções com base no que o banco retornou
                if (data.grades && data.grades.length > 0) {
                    data.grades.forEach(item => {
                        // Formatação do label: "G (CA: 12345) - Qtd: 10"
                        let caTexto = (item.ca && item.ca !== '---' && item.ca !== 'N/A') ? ` (CA: ${item.ca})` : '';
                        let label = `${item.tamanho}${caTexto} - Estoque: ${item.qtd}`;

                        // Guardamos o CA no atributo data-ca para recuperar no próximo evento
                        $selectTamanho.append(`<option value="${item.tamanho}" data-ca="${item.ca || 'N/A'}">${label}</option>`);
                    });

                    // Lógica de pré-seleção
                    if (data.grades.length === 1) {
                        $selectTamanho.val(data.grades[0].tamanho).trigger('change');
                    }
                }
            } else {
                // Caso não encontre nada
                $areaInfo.addClass('d-none');
                $hiddenProdId.val('');
                $selectTamanho.empty().append('<option value="">Item não encontrado ou sem estoque</option>');
                alert("Produto não localizado para o código: " + termo);
            }
        }).fail(function() {
            console.error("Erro na requisição de busca de dados.");
        });
    });

    // 2. Atualiza o input hidden 'codigo_ca'
$(document).on('change', '.select_tamanho_trigger', function() {
    const $option = $(this).find('option:selected');
    let caSelecionado = $option.data('ca'); 

    // Se for 'N/A', indefinido ou vazio, mandamos string vazia para o PHP
    if (!caSelecionado || caSelecionado === 'N/A') {
        caSelecionado = '';
    }
    
    const $modal = $(this).closest('.modal');
    // Busca por nome garante que pegamos o input correto independente da classe
    $modal.find('input[name="codigo_ca"]').val(caSelecionado);
    
    console.log("Produto ID:", $modal.find('.hidden_prod_id').val(), "| CA Enviado:", caSelecionado);
});

});
</script>

<script>
/** * CATEGORIA 4: ORQUESTRADOR DE AÇÕES (AJUSTADA)
 * Esta função captura o clique na linha da tabela e prepara os modais
 */
let dadosTemporarios = {};

function abrirAcaoRapida(elemento) {
    // Captura os dados da linha clicada (id, estoque-id, nome, ca, tamanho, setor)
    dadosTemporarios = { ...elemento.dataset };
    
    const label = document.getElementById('nomeProdutoAcao');
    if (label) {
        const infoExtra = dadosTemporarios.tamanho ? ` (${dadosTemporarios.tamanho})` : '';
        label.innerText = dadosTemporarios.nome + infoExtra;
    }
    
    const modalEl = document.getElementById('modalEscolhaAcao');
    let instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    instance.show();
}

function dispararAcao(tipo) {
    const instanceEscolha = bootstrap.Modal.getInstance(document.getElementById('modalEscolhaAcao'));
    if (instanceEscolha) instanceEscolha.hide();

    if (tipo === 'Editar') {
        prepararModalEdicao({
            codigo: dadosTemporarios.id,
            id: dadosTemporarios.id
        });
    } else {
        const idModal = '#modal' + tipo;
        const $modal = $(idModal);
        
        if ($modal.length) {
            $modal.find('form')[0].reset();
            $modal.find('.info_prod_area').addClass('d-none');
            
                // --- CORREÇÃO AQUI: Passar o setor e o estoque_id para o input hidden do modal ---
                $modal.find('.hidden_setor').val(dadosTemporarios.setor);
                $modal.find('.hidden_estoque_id').val(dadosTemporarios.estoqueId || '');
            if (dadosTemporarios.setor === 'Segurança do Trabalho') {
                $modal.find('.alert-info').fadeIn();
            } else {
                $modal.find('.alert-info').hide();
            }

            let instanceAcao = bootstrap.Modal.getInstance($modal[0]) || new bootstrap.Modal($modal[0]);
            instanceAcao.show();

            setTimeout(() => {
                const busca = (dadosTemporarios.ca && dadosTemporarios.ca !== 'N/A') 
                             ? dadosTemporarios.ca 
                             : dadosTemporarios.id;

                $modal.find('.busca_ca_trigger').val(busca).trigger('change');

                $(document).one('ajaxComplete', function() {
                    if (dadosTemporarios.tamanho) {
                        $modal.find('.select_tamanho_trigger').val(dadosTemporarios.tamanho).trigger('change');
                    }
                });
            }, 400);
        }
    }
}
</script>
<script>
// 2. BUSCA DE COLABORADOR PELA MATRÍCULA
    $('.matricula_trigger').on('change', function() {
        let mat = $(this).val();
        let $displayUser = $(this).closest('.modal').find('.res_colaborador_display');

        if (mat.length > 0) {
            $.getJSON('buscar_dados.php?acao=usuario&matricula=' + mat, function(data) {
                if (data && data.nome) {
                    $displayUser.html('<i class="bi bi-person-check-fill me-1 text-success"></i> ' + data.nome);
                } else {
                    $displayUser.html('<span class="text-danger"><i class="bi bi-x-circle"></i> Funcionário não encontrado!</span>');
                }
            });
        }
    });
</script>
<?php if(isset($_GET['erro'])): ?>
<script>
    // Usa o SweetAlert2 se você tiver, ou um alert comum
    alert("Ops! " + "<?= htmlspecialchars($_GET['erro']) ?>");
</script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
