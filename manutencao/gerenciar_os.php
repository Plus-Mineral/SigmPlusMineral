<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. IDENTIFICAÇÃO DO TÉCNICO LOGADO
$id_logado = $_SESSION['usuario_id'] ?? null;

if (!$id_logado) {
    die("Erro: Sessão expirada. Por favor, faça login novamente.");
}

// Busca o nome do técnico logado
$res_tecnico = $conn->query("SELECT nome_completo FROM usuarios WHERE id = $id_logado");
$dados_tecnico = $res_tecnico->fetch_assoc();
$nome_tecnico_logado = $dados_tecnico['nome_completo'] ?? 'Técnico não identificado';

// 2. BUSCA COLABORADORES ATIVOS PARA A EQUIPE
$res_colaboradores = $conn->query("SELECT id, nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");
$colaboradores = [];
while($colab = $res_colaboradores->fetch_assoc()) {
    $colaboradores[] = $colab;
}

// 3. BUSCA TODAS AS SOLICITAÇÕES PENDENTES
$sql_ss = "SELECT s.*, u.nome_completo as solicitante 
           FROM manutencao_solicitacoes s
           JOIN usuarios u ON (s.matricula_solicitante COLLATE utf8mb4_general_ci) = (u.matricula COLLATE utf8mb4_general_ci)
           WHERE s.status = 'Pendente' 
           ORDER BY s.data_solicitacao DESC";
$res_ss = $conn->query($sql_ss);

// 4. DADOS PARA O MONITORAMENTO EM TEMPO REAL
$counts = $conn->query("SELECT status, COUNT(*) as total FROM manutencao_ordens_servico GROUP BY status")->fetch_all(MYSQLI_ASSOC);
$status_map = array_column($counts, 'total', 'status');

$sql_monitor = "SELECT os.*, s.prioridade, s.numero_controle 
                FROM manutencao_ordens_servico os
                JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
                ORDER BY os.data_inicio DESC";
$res_monitor = $conn->query($sql_monitor);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Gerenciamento de OS - PLUS Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    <style>
        :root {
            --verde-petroleo: #004d4d;
            --dourado: #c5a059;
            --fundo-cinza: #eef2f3;
        }

        body { font-family: 'Segoe UI', sans-serif; background: var(--fundo-cinza); }
        
        /* Cards de Solicitação */
        .card-ss {
            background: #fff; border-radius: 10px; margin-bottom: 15px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05); border-left: 6px solid var(--verde-petroleo);
            display: flex; overflow: hidden;
        }
        .info-ss { padding: 20px; flex-grow: 1; }
        .acoes-ss { background: #f8f9fa; padding: 20px; display: flex; align-items: center; border-left: 1px solid #eee; }

        .badge-prioridade { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .urgente { background: #ffdede; color: #cf0000; }
        .media { background: #fff4de; color: #a65f00; }

        .btn-abrir-os { background: var(--dourado); color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold; transition: 0.3s; }
        .btn-abrir-os:hover { background: #b08d4a; }

        /* Modal */
        #modalOS { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1050; }
        .modal-content-custom { background: white; width: 95%; max-width: 800px; margin: 30px auto; border-radius: 12px; padding: 25px; border-top: 8px solid var(--dourado); max-height: 90vh; overflow-y: auto; }

        /* Tags de Equipe */
        .membro-tag { background: #e0e0e0; padding: 5px 12px; border-radius: 15px; font-size: 12px; display: flex; align-items: center; gap: 8px; border: 1px solid #ccc; }
        .membro-tag i { cursor: pointer; color: #ff4d4d; }

        /* Tabela de Monitoramento */
        .bg-soft-danger { background-color: #f8d7da; color: #842029; }
        .bg-soft-info { background-color: #d1ecf1; color: #087990; }
        .table thead th { font-size: 11px; text-transform: uppercase; color: #666; background: #f8f9fa; }
        
        #listaProdutos { position: absolute; width: 100%; background: white; border: 1px solid #ddd; z-index: 100; max-height: 200px; overflow-y: auto; display: none; }
        .produto-item { padding: 10px; cursor: pointer; border-bottom: 1px solid #eee; }
        .produto-item:hover { background: #f0f0f0; }
        /* Item 4: Cores diferenciadas para prioridade no painel */
.card-ss.prioridade-alta { border-left: 8px solid #ff8c00; background-color: #fffaf0; }
.card-ss.prioridade-urgente { border-left: 8px solid #ff0000; background-color: #fff5f5; animation: blink 2s infinite; }

@keyframes blink { 0% { opacity: 1; } 50% { opacity: 0.8; } 100% { opacity: 1; } }
        
    </style>
</head>
<body>

<nav class="navbar navbar-light bg-white shadow-sm mb-4">
    <div class="container-fluid">
        <a href="../dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-house-door"></i> Início
        </a>
        <span class="navbar-text fw-bold" style="color: var(--verde-petroleo)">SIGM - Gestão Mineral</span>
    </div>
</nav>

<div class="container-fluid px-4">
    <div class="row">
        <div class="col-lg-4">
            <h4 class="mb-3" style="color: var(--verde-petroleo);"><i class="bi bi-bell"></i> Pendentes</h4>
            
            <?php if(isset($_GET['aviso_compra'])): ?>
                <div class="alert alert-warning mb-3 shadow-sm border-0 border-start border-4 border-warning">
                    <small class="fw-bold"><i class="bi bi-exclamation-triangle"></i> OS #<?= $_GET['os_id'] ?> Criada com Falta!</small>
                    <a href="../Compras/facilities.php" class="btn btn-dark btn-sm d-block mt-2">Resolver em Compras</a>
                </div>
            <?php endif; ?>

            <div style="max-height: 80vh; overflow-y: auto; padding-right: 5px;">
                <?php while($ss = $res_ss->fetch_assoc()): ?>
                <div class="card-ss">
                    <div class="info-ss">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="badge-prioridade <?= strtolower($ss['prioridade']) == 'urgente' ? 'urgente' : 'media' ?>">
                                <?= $ss['prioridade'] ?>
                            </span>
                            <small class="text-muted"><?= date('d/m H:i', strtotime($ss['data_solicitacao'])) ?></small>
                        </div>
                        <h6 class="mb-1 fw-bold"><?= $ss['numero_controle'] ?></h6>
                        <p class="small text-secondary mb-2"><?= mb_strimwidth($ss['descricao_defeito'], 0, 80, "...") ?></p>
                        <button class="btn btn-sm btn-primary w-100" onclick="abrirModal('<?= $ss['numero_controle'] ?>', '<?= $ss['id'] ?>', '<?= addslashes($ss['equipamento']) ?>')">
                            ABRIR ORDEM DE SERVIÇO
                        </button>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>

        <div class="col-lg-8">
            <h4 class="mb-3 text-dark"><i class="bi bi-activity"></i> Monitoramento em Tempo Real</h4>
            
            <div class="row g-2 mb-4">
                <?php 
                $status_config = [
                    'Aberta' => ['bg' => 'bg-primary', 'icon' => 'bi-folder'],
                    'Em Execução' => ['bg' => 'bg-warning text-dark', 'icon' => 'bi-play-circle'],
                    'Aguardando Peça' => ['bg' => 'bg-danger', 'icon' => 'bi-pause-circle'],
                    'Concluída' => ['bg' => 'bg-success', 'icon' => 'bi-check-all']
                ];
                foreach($status_config as $label => $cfg): ?>
                <div class="col-md-3">
                    <div class="card border-0 shadow-sm <?= $cfg['bg'] ?> p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="fw-bold"><?= strtoupper($label) ?></small>
                            <i class="bi <?= $cfg['icon'] ?>"></i>
                        </div>
                        <h3 class="mb-0 mt-2"><?= $status_map[$label] ?? 0 ?></h3>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-3">OS / Controle</th>
                                <th>Equipamento</th>
                                <th>Técnico</th>
                                <th>Início</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Ação</th>
                            </tr>
                        </thead>
                        <tbody>
    <?php while($row = $res_monitor->fetch_assoc()): 
        $os_id = $row['id'];
        $st = $row['status'];

        // 1. Busca Equipe Alocada
        $sql_equipe = "SELECT u.nome_completo FROM manutencao_os_equipe e 
                       JOIN usuarios u ON e.usuario_id = u.id 
                       WHERE e.os_id = $os_id";
        $res_equipe = $conn->query($sql_equipe);
        $equipe_nomes = [];
        if ($res_equipe) {
            while($e = $res_equipe->fetch_assoc()) { 
                $equipe_nomes[] = explode(' ', $e['nome_completo'])[0];
            }
        }
        $lista_equipe = !empty($equipe_nomes) ? implode(', ', $equipe_nomes) : 'Responsável Único';

        // 2. Definição do Badge de Status
        $badge = match($st) {
            'Aberta' => 'bg-primary',
            'Em Execução' => 'bg-warning text-dark',
            'Aguardando Peça' => 'bg-danger',
            'Concluída' => 'bg-success',
            'Cancelada' => 'bg-secondary',
            default => 'bg-secondary'
        };
    ?>
    <tr class="linha-os-hover">
        <td class="ps-3">
            <span class="fw-bold text-primary">#<?= $os_id ?></span><br>
            <small class="text-muted"><?= $row['numero_controle'] ?></small>
        </td>
        
        <td>
            <small class="fw-semibold"><?= $row['tag_equipamento'] ?></small><br>
            <small class="text-muted" style="font-size: 0.75rem;">
                <?= mb_strimwidth($row['descricao_servico'], 0, 45, "...") ?>
            </small>
        </td>
        
        <td>
            <small title="<?= implode(', ', $equipe_nomes) ?>">
                <i class="bi bi-people-fill text-secondary"></i> <?= $lista_equipe ?>
            </small>
        </td>
        
        <td>
            <small><?= date('d/m H:i', strtotime($row['data_inicio'])) ?></small>
        </td>
        
        <td>
            <span class="badge <?= $badge ?> rounded-pill" style="font-size: 10px;">
                <?= $st ?>
            </span>
        </td>
        
        <td class="text-end pe-3">
            <div class="d-flex justify-content-end gap-1">
                <button class="btn btn-sm btn-outline-primary border-0" 
                        onclick="event.stopPropagation(); abrirTrocaStatus('<?= $os_id ?>')"
                        title="Alterar Status">
                    <i class="bi bi-pencil-square"></i>
                </button>
            
                
                <button class="btn btn-sm btn-outline-secondary border-0" onclick="visualizarOS('<?= $os_id ?>')" title="Ver Detalhes"><i class="bi bi-eye"></i>
                </button>
            </div>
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


<div id="modalOS">
    <div class="modal-content-custom">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 id="tituloOS" class="mb-0 fw-bold" style="color: var(--verde-petroleo);">Abertura de OS</h4>
            <button type="button" class="btn-close" onclick="fecharModal()"></button>
        </div>
        <hr>
        
        <form action="salvar_os.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="id_ss" id="id_ss_input">
            
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label>TÉCNICO RESPONSÁVEL</label>
                    <input type="text" name="tecnico_abertura" value="<?= $nome_tecnico_logado ?>" readonly class="form-control bg-light">
                </div>
                <div class="col-md-6">
    <label>DATA/HORA INÍCIO</label>
    <input type="datetime-local" name="data_inicio" id="data_inicio" value="<?= date('Y-m-d\TH:i') ?>" required class="form-control">
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="small fw-bold text-danger">PRIORIDADE REAL DA OS</label>
        <select name="prioridade_real" class="form-select border-danger">
            <option value="Baixa">Baixa</option>
            <option value="Média" selected>Média</option>
            <option value="Alta">Alta</option>
            <option value="Urgente">Urgente</option>
        </select>
    </div>
    <div class="col-md-4">
        <label class="small fw-bold text-primary">PREVISÃO DE TÉRMINO</label>
        <input type="datetime-local" name="data_previsao_termino" id="data_previsao_termino" class="form-control border-primary" required>
    </div>
    <div class="col-md-4">
        <label class="small fw-bold">DURAÇÃO ESTIMADA</label>
        <input type="text" name="tempo_estimado" id="tempo_estimado" class="form-control bg-light" placeholder="Calculando..." readonly>
    </div>
</div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label>TAG / EQUIPAMENTO</label>
                    <input type="text" name="tag_equipamento" id="tag_input" required class="form-control">
                </div>
                <div class="col-md-6">
                    <label>ADICIONAR À EQUIPE</label>
                    <div class="d-flex gap-1">
                        <select id="select_colaborador" class="form-select">
                            <option value="">Pesquisar...</option>
                            <?php foreach($colaboradores as $colab): ?>
                                <option value="<?= $colab['id'] ?>" data-nome="<?= $colab['nome_completo'] ?>">
                                    <?= $colab['nome_completo'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" onclick="adicionarMembroEquipe()" class="btn btn-dark"><i class="bi bi-plus"></i></button>
                    </div>
                    <div id="lista_equipe_visual" class="mt-2 d-flex flex-wrap gap-1"></div>
                    <div id="equipe_inputs_hidden"></div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label>TIPO DE MANUTENÇÃO</label>
                    <select name="tipo_manutencao" class="form-select">
                        <option value="Corretiva">Corretiva</option>
                        <option value="Preventiva">Preventiva</option>
                        <option value="Preditiva">Preditiva</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label>ÁREA</label>
                    <select name="area_manutencao" class="form-select">
                        <option value="Mecânica">Mecânica</option>
                        <option value="Elétrica">Elétrica</option>
                        <option value="Processo">Processo</option>
                    </select>
                </div>
            </div>

            
            <div class="p-3 rounded-3 mb-3" style="background: #f0f7ff; border: 1px dashed #0d6efd;">
    <label class="text-primary fw-bold mb-2">
        <i class="bi bi-card-checklist"></i> PLANEJAMENTO DE TAREFAS (GANTT)
    </label>
    
    <div id="container-tarefas">
        <div class="row g-2 mb-2 tarefa-item">
            <div class="col-md-7">
                <input type="text" name="tarefas_desc[]" class="form-control form-control-sm" placeholder="Descrição da tarefa..." required>
            </div>
            <div class="col-md-3">
                <div class="input-group input-group-sm">
                    <input type="number" name="tarefas_duracao[]" class="form-control" placeholder="Duração" required>
                    <span class="input-group-text">horas</span>
                </div>
            </div>
            <div class="col-md-2 text-end">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="adicionarLinhaTarefa()"><i class="bi bi-plus-lg"></i></button>
            </div>
        </div>
    </div>
</div>
            
            <div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="small fw-bold">EQUIPAMENTOS DE APOIO</label>
        <input type="text" name="maquinas_pesadas" id="maquinas_input" class="form-control" placeholder="Ex: PTA, Munck, Guindaste">
    </div>
    <div class="mb-3">
        <label class="small fw-bold">OBSERVAÇÕES GERAIS</label>
        <input type="text" name="observacoes_os" rows="2" id="obs_input" class="form-control">
    </div>
</div>

            <div class="p-3 rounded-3 mb-3" style="background: #fff8e1; border: 1px dashed #c5a059;">
                <label class="text-warning-emphasis fw-bold mb-2">
                    <i class="bi bi-box-seam"></i> REQUISIÇÃO DE MATERIAIS / EPI / FERRAMENTAS
                </label>
                <div class="position-relative">
                    <input type="text" id="inputBusca" onkeyup="buscarMaterial(this.value)" class="form-control" placeholder="Digite o nome, código, CA ou patrimônio...">
                    <div id="listaProdutos" class="shadow-lg border-0 rounded-3"></div>
                </div>

                <table class="table table-sm mt-3 mb-0" id="tabelaItens">
                    <thead class="table-light">
                        <tr class="text-secondary" style="font-size: 11px;">
                            <th>CÓDIGO</th>
                            <th>DESCRIÇÃO / ESPECIFICAÇÕES</th>
                            <th width="100" class="text-center">QTD</th>
                            <th width="40"></th>
                        </tr>
                    </thead>
                    <tbody style="border-top: 0;">
                        </tbody>
                </table>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-primary flex-grow-1 py-2 fw-bold">GERAR ORDEM DE SERVIÇO</button>
                <button type="button" class="btn btn-light border py-2" onclick="fecharModal()">CANCELAR</button>
            </div>
        </form>
    </div>
</div>

<div id="modalTrocaStatus" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.6); z-index:2000;">
    <div class="modal-content-custom" style="max-width: 400px; margin: 100px auto;">
        <h5 class="fw-bold mb-3">Atualizar Status - OS #<span id="os_id_display_status"></span></h5>
        <form action="atualizar_os.php" method="POST">
            <input type="hidden" name="os_id" id="os_id_input_status">
            
            <label class="small fw-bold">NOVO STATUS:</label>
            <select name="novo_status" class="form-select mb-3" required>
                <option value="Aberta">Aberta</option>
                <option value="Em Execução">Em Execução</option>
                <option value="Aguardando Peça">Aguardando Peça</option>
                <option value="Finalizada">Finalizada</option> 
                <option value="Cancelada">Cancelada</option>
            </select>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">SALVAR</button>
                <button type="button" class="btn btn-light border" onclick="fecharModalStatus()">VOLTAR</button>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
    // --- LÓGICA EXCLUSIVA: MODAL TROCA STATUS ---
function abrirTrocaStatus(id) {
    const modalStatus = document.getElementById('modalTrocaStatus');
    if (modalStatus) {
        modalStatus.style.display = 'block';
        document.getElementById('os_id_display_status').innerText = id;
        document.getElementById('os_id_input_status').value = id;
    }
}

function fecharModalStatus() {
    const modalStatus = document.getElementById('modalTrocaStatus');
    if (modalStatus) modalStatus.style.display = 'none';
}
</script>

<script>
// --- LÓGICA EXCLUSIVA: MODAL TROCA STATUS ---
$(document).ready(function() {
    $('#select_colaborador').select2({ dropdownParent: $('#modalOS'), width: '100%' });
});

function abrirModal(numero, id, equipamento) {
    document.getElementById('modalOS').style.display = 'block';
    document.getElementById('tituloOS').innerText = 'Gerar OS: ' + numero;
    document.getElementById('id_ss_input').value = id;
    document.getElementById('tag_input').value = equipamento;
}

function fecharModal() { document.getElementById('modalOS').style.display = 'none'; }

// ==========================================
// 2. GESTÃO DE EQUIPE E MATERIAIS
// ==========================================
$(document).ready(function() {
    $('#select_colaborador').select2({ dropdownParent: $('#modalOS'), width: '100%' });
});

function adicionarMembroEquipe() {
    const select = $('#select_colaborador');
    const id = select.val();
    const nome = select.find(':selected').data('nome');
    if (!id || document.getElementById('hidden_colab_' + id)) return;

    $('#lista_equipe_visual').append(`<div class="membro-tag" id="tag_colab_${id}">${nome.split(' ')[0]} <i class="bi bi-x-circle-fill" onclick="removerMembro('${id}')"></i></div>`);
    $('#equipe_inputs_hidden').append(`<input type="hidden" name="equipe_ids[]" value="${id}" id="hidden_colab_${id}">`);
    select.val(null).trigger('change');
}

function removerMembro(id) { $(`#tag_colab_${id}, #hidden_colab_${id}`).remove(); }

function buscarMaterial(valor) {
    let lista = document.getElementById('listaProdutos');
    if(valor.length < 2) { lista.style.display = 'none'; return; }
    
    fetch('buscar_almoxarifado.php?q=' + valor)
    .then(r => r.json())
    .then(data => {
        lista.innerHTML = ''; 
        lista.style.display = 'block';
        
        data.forEach(item => {
            let div = document.createElement('div');
            div.className = 'produto-item small';
            
            // Adicionado Tamanho e CA na visualização da busca
            let infoExtra = ` | Tam: ${item.tamanho || 'N/A'} | CA: ${item.codigo_ca || 'N/A'}`;
            
            div.innerHTML = `
                <b>${item.codigo}</b> - ${item.descricao} 
                <span class="text-muted" style="font-size: 0.8em;">${infoExtra}</span>
                <span class="badge bg-secondary float-end">${item.estoque}</span>
            `;
            
            div.onclick = () => adicionarItem(item);
            lista.appendChild(div);
        });
    });
}

function adicionarItem(item) {
    let tbody = document.querySelector('#tabelaItens tbody');
    let row = tbody.insertRow();
    
    // Formatando a descrição para incluir CA e Tamanho na tabela
    let descricaoCompleta = `${item.descricao}`;
    if(item.codigo_ca && item.codigo_ca !== 'N/A') descricaoCompleta += ` <br><small class="text-muted">CA: ${item.codigo_ca}</small>`;
    if(item.tamanho) descricaoCompleta += ` <small class="text-muted">| Tam: ${item.tamanho}</small>`;

    row.innerHTML = `
        <td class="small">
            ${item.codigo}
            <input type="hidden" name="produto_id[]" value="${item.id}">
            <input type="hidden" name="estoque_id[]" value="${item.estoque_id}">
        </td>
        <td class="small">${descricaoCompleta}</td>
        <td>
            <input type="number" name="qtd[]" value="1" min="1" max="${item.estoque}" class="form-control form-control-sm">
        </td>
        <td>
            <button type="button" onclick="this.parentElement.parentElement.remove()" class="btn btn-sm text-danger">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    
    document.getElementById('listaProdutos').style.display = 'none';
    document.getElementById('inputBusca').value = '';
}

// ==========================================
// 3. PLANEJAMENTO E DATAS
// ==========================================
function visualizarOS(id) {
    window.location.href = 'visualizar_os.php?id=' + id;
}

function adicionarLinhaTarefa() {
    const container = document.getElementById('container-tarefas');
    const novaLinha = document.createElement('div');
    novaLinha.className = 'row g-2 mb-2 tarefa-item';
    novaLinha.innerHTML = `
        <div class="col-md-7">
            <input type="text" name="tarefas_desc[]" class="form-control form-control-sm" placeholder="Descrição da tarefa..." required>
        </div>
        <div class="col-md-3">
            <div class="input-group input-group-sm">
                <input type="number" name="tarefas_duracao[]" class="form-control" placeholder="Duração" required>
                <span class="input-group-text">horas</span>
            </div>
        </div>
        <div class="col-md-2 text-end">
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.tarefa-item').remove()"><i class="bi bi-trash"></i></button>
        </div>
    `;
    container.appendChild(novaLinha);
}

document.addEventListener('DOMContentLoaded', function() {
    const dataInicio = document.getElementById('data_inicio');
    const dataPrevisao = document.getElementById('data_previsao_termino');
    const tempoEstimado = document.getElementById('tempo_estimado');

    function calcularDiferenca() {
        if (dataInicio.value && dataPrevisao.value) {
            const inicio = new Date(dataInicio.value);
            const fim = new Date(dataPrevisao.value);

            if (fim > inicio) {
                const diffMs = fim - inicio;
                const diffHorasTotal = diffMs / (1000 * 60 * 60);
                const dias = Math.floor(diffHorasTotal / 24);
                const horas = Math.round(diffHorasTotal % 24);

                let resultado = "";
                if (dias > 0) resultado += dias + (dias === 1 ? " dia " : " dias ");
                if (horas > 0 || dias === 0) resultado += horas + "h";
                tempoEstimado.value = resultado;
            } else {
                tempoEstimado.value = "Data inválida";
            }
        }
    }
    dataInicio.addEventListener('change', calcularDiferenca);
    dataPrevisao.addEventListener('change', calcularDiferenca);
});
</script>
</body>
</html>
