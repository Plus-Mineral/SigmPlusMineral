<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. Busca APENAS OS 'Aberta' e 'Em Execução' para a listagem lateral
$sql_lista = "SELECT id, tag_equipamento, status, prioridade_real, data_inicio 
              FROM manutencao_ordens_servico 
              WHERE status IN ('Aberta', 'Em Execução') 
              ORDER BY CASE WHEN prioridade_real = 'Crítica' THEN 1 WHEN prioridade_real = 'Alta' THEN 2 ELSE 3 END, data_inicio ASC";
$res_lista = $conn->query($sql_lista);

$id_selecionado = $_GET['id'] ?? 0;
$os = null;

if ($id_selecionado > 0) {
    // Busca os dados principais da OS selecionada
    $sql_os = "SELECT os.*, s.numero_controle FROM manutencao_ordens_servico os
               LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
               WHERE os.id = " . intval($id_selecionado);
    $res_os = $conn->query($sql_os);
    $os = $res_os->fetch_assoc();

    if ($os) {
        // Busca a Equipe escalada para esta OS específica
        $res_equipe_os = $conn->query("SELECT u.nome_completo 
                                       FROM manutencao_os_equipe e 
                                       JOIN usuarios u ON e.usuario_id = u.id 
                                       WHERE e.os_id = $id_selecionado");

        // Busca os Materiais vinculados a esta OS específica
        $res_mat = $conn->query("SELECT m.*, p.nome, p.unidade_medida 
                                 FROM manutencao_os_materiais m 
                                 JOIN almoxarifado_produtos p ON m.produto_id = p.id 
                                 WHERE m.os_id = $id_selecionado");
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de Execução - Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-green: #004d40; --plus-gold: #c5a059; --sidebar-width: 350px; }
        body { background-color: #f0f2f5; height: 100vh; overflow: hidden; }
        
        /* Layout Split */
        .wrapper { display: flex; height: 100vh; }
        
        /* Sidebar de OS Abertas */
        .sidebar-os { 
            width: var(--sidebar-width); 
            background: white; 
            border-right: 1px solid #dee2e6; 
            display: flex; 
            flex-direction: column;
        }
        .sidebar-header { padding: 20px; background: var(--plus-green); color: white; }
        .os-list { overflow-y: auto; flex-grow: 1; }
        .os-item { 
            padding: 15px; border-bottom: 1px solid #eee; cursor: pointer; 
            transition: 0.2s; text-decoration: none; color: inherit; display: block;
        }
        .os-item:hover { background: #f8f9fa; }
        .os-item.active { border-left: 5px solid var(--plus-gold); background: #e8f5e9; }

        /* Área de Conteúdo */
        .main-content { flex-grow: 1; overflow-y: auto; padding: 20px; }
        .os-card { border: none; border-radius: 15px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .header-exec { background: var(--plus-green); color: white; padding: 20px; border-bottom: 5px solid var(--plus-gold); }
        
        .checklist-item { padding: 12px; border-bottom: 1px solid #eee; }
        .photo-preview { width: 100px; height: 100px; object-fit: cover; border-radius: 8px; border: 2px solid var(--plus-gold); }
        
        .badge-critica { background-color: #dc3545; }
        .badge-em-execucao { background-color: #0dcaf0; color: #000; }
        
        /* Sidebar Responsiva */
        .sidebar-os { 
            width: var(--sidebar-width); 
            background: white; 
            border-right: 1px solid #dee2e6; 
            display: flex; 
            flex-direction: column;
            transition: all 0.3s ease;
            z-index: 1040;
        }

        /* Botão para abrir menu no Mobile */
        .menu-toggle {
            display: none;
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1050;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
        }
        /* Ajustes Mobile (< 992px) */
        @media (max-width: 991.98px) {
            .sidebar-os {
                position: absolute;
                left: calc(-1 * var(--sidebar-width));
                height: 100%;
            }
            .sidebar-os.active { left: 0; }
            .menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar-overlay.active { display: block; }
            .main-content { padding: 10px; }
            .header-exec { padding: 15px; }
            .header-exec h3 { font-size: 1.25rem; }
        }

        .photo-preview { width: 100px; height: 100px; object-fit: cover; border-radius: 8px; border: 2px solid var(--plus-gold); }
        .badge-critica { background-color: #dc3545; }
        .checklist-item { padding: 12px; border-bottom: 1px solid #eee; }
    </style>
</head>
<body>
    
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<button class="btn btn-warning menu-toggle" id="btnToggle" onclick="toggleSidebar()">
    <i class="bi bi-list fs-3"></i>
</button>

<div class="wrapper">
    <div class="sidebar-os" id="sidebarOS">
        <div class="sidebar-header">
            
            <h5 class="mb-0 fw-bold">
            <i class="bi bi-tools me-2 text-warning"></i>OS Pendentes
        </h5>
        <a href="../dashboard.php" class="btn btn-outline-light btn-sm d-flex align-items-center gap-1">
            <i class="bi bi-house-door"></i> <span>Início</span>
        </a>
            <small class="opacity-75"><?= $res_lista->num_rows ?> ordens em aberto</small>
        </div>
        <div class="os-list">
            <?php while($item = $res_lista->fetch_assoc()): ?>
                <a href="?id=<?= $item['id'] ?>" class="os-item <?= ($id_selecionado == $item['id']) ? 'active' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <span class="fw-bold">#<?= $item['id'] ?></span>
                        <span class="badge <?= $item['prioridade_real'] == 'Crítica' ? 'badge-critica' : 'bg-secondary' ?> small">
                            <?= $item['prioridade_real'] ?>
                        </span>
                    </div>
                    <div class="small fw-bold text-truncate"><?= $item['tag_equipamento'] ?></div>
                    <div class="d-flex justify-content-between mt-2">
                        <span class="badge bg-light text-dark border"><?= $item['status'] ?></span>
                        <small class="text-muted"><?= date('d/m H:i', strtotime($item['data_inicio'])) ?></small>
                    </div>
                </a>
            <?php endwhile; ?>
        </div>
    </div>

    <main class="main-content">
        <?php if ($os): 
            $res_mat = $conn->query("SELECT m.*, p.nome FROM manutencao_os_materiais m JOIN almoxarifado_produtos p ON m.produto_id = p.id WHERE m.os_id = $id_selecionado");
            $atividades = explode("\n", $os['servico_executar'] ?? $os['descricao_servico']);
        ?>
            <div class="os-card bg-white">
                <div class="header-exec d-flex justify-content-between align-items-center">
                    <div>
                        <h3 class="mb-0">Executando OS #<?= $os['id'] ?></h3>
                        <span class="opacity-75"><?= $os['tag_equipamento'] ?></span>
                    </div>
                    <span class="badge bg-warning text-dark p-2 fs-6"><?= $os['status'] ?></span>
                </div>

                <div class="p-4">
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm bg-light">
                <div class="card-body">
                    <h6 class="info-label mb-2"><i class="bi bi-info-circle"></i> Detalhes da OS</h6>
                    <div class="mb-1"><strong>Área:</strong> <span class="text-muted"><?= $os['area_manutencao'] ?></span></div>
                    <div class="mb-1"><strong>Tipo:</strong> <span class="text-muted"><?= $os['tipo_manutencao'] ?></span></div>
                    <div><strong>Equip. Apoio:</strong> <span class="text-primary fw-bold"><?= $os['maquinas_pesadas'] ?: 'Nenhum' ?></span></div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm" style="border-top: 3px solid var(--plus-gold) !important;">
                <div class="card-body">
                    <h6 class="info-label mb-3"><i class="bi bi-people-fill"></i> Equipe Técnica</h6>
                    <div class="d-flex flex-wrap gap-1">
                        <?php if($res_equipe_os->num_rows > 0): ?>
                            <?php while($tecnico = $res_equipe_os->fetch_assoc()): ?>
                                <span class="badge bg-white text-dark border fw-medium p-2">
                                    <?= explode(' ', $tecnico['nome_completo'])[0] ?> </span>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <small class="text-muted">Sem equipe escalada.</small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body p-2 px-3">
                    <h6 class="info-label mb-2 mt-1"><i class="bi bi-box-seam"></i> Materiais</h6>
                    <div style="max-height: 80px; overflow-y: auto;">
                        <ul class="list-unstyled mb-0">
                            <?php if($res_mat->num_rows > 0): 
                                $res_mat->data_seek(0); 
                                while($m = $res_mat->fetch_assoc()): ?>
                                <li class="small d-flex justify-content-between border-bottom py-1">
                                    <span><?= $m['nome'] ?></span>
                                    <span class="badge bg-secondary"><?= $m['quantidade'] ?> <?= $m['unidade_medida'] ?></span>
                                </li>
                            <?php endwhile; else: ?>
                                <li class="small text-muted">Sem materiais.</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
       <div class="col-md-6">
    <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0 text-success"><i class="bi bi-list-check"></i> Atividades a Executar</h5>
        <small class="text-muted" id="status-geral-tarefas">0/<?= count(array_filter($atividades)) ?> concluídas</small>
    </div>
    <div class="card-body p-0">
        <?php foreach($atividades as $index => $tarefa): 
            if(trim($tarefa) == "") continue; 
            $tarefa_limpa = trim($tarefa);
        ?>
        <div class="checklist-item px-3 py-2 border-bottom">
            <div class="row align-items-center">
                <div class="col-md-6 col-12 mb-2 mb-md-0">
                    <label class="fw-medium small d-block"><?= $tarefa_limpa ?></label>
                </div>
                <div class="col-md-6 col-12 d-flex justify-content-md-end gap-2">
                    <div class="form-check">
                        <input class="form-check-input border-primary" type="checkbox" 
                               id="start_<?= $index ?>" 
                               onclick="salvarTempoReal(<?= $os['id'] ?>, <?= $index ?>, '<?= addslashes($tarefa_limpa) ?>', 'inicio')">
                        <label class="form-check-label small text-primary" for="start_<?= $index ?>">Início</label>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input border-success check-fim" type="checkbox" 
                               id="end_<?= $index ?>" 
                               onclick="salvarTempoReal(<?= $os['id'] ?>, <?= $index ?>, '<?= addslashes($tarefa_limpa) ?>', 'fim')">
                        <label class="form-check-label small text-success" for="end_<?= $index ?>">Fim</label>
                    </div>
                </div>
            </div>
            <div class="mt-1" style="min-height: 15px;">
                 <small id="status-<?= $index ?>" class="font-monospace text-muted" style="font-size: 0.7rem;"></small>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
</div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="fw-bold mb-0 text-primary"><i class="bi bi-camera"></i> Registrar Evidências</h5>
                </div>
                <div class="card-body">
                    <div class="upload-area text-center p-4 border rounded bg-light mb-3" onclick="document.getElementById('foto_os').click()" style="cursor:pointer; border-style: dashed !important;">
                        <i class="bi bi-cloud-upload display-6 text-muted"></i>
                        <p class="mb-0 small text-muted">Clique para anexar fotos (Máx. 5MB/foto)</p>
                        <input type="file" id="foto_os" class="d-none" accept="image/*" multiple onchange="previewImages()">
                    </div>
                    
                    <div id="preview-container" class="d-flex gap-2 flex-wrap mt-3"></div>
                </div>
            </div>
        </div>
    </div>
</div>
                    </div>

                    <div class="card border-0 shadow-sm bg-white mt-4">
    <div class="card-body p-3">
        <div class="d-flex gap-3">
            <?php if($os['status'] == 'Aberta'): ?>
                <button id="btn-acao" onclick="atualizarStatus('Em Execução')" class="btn btn-lg btn-warning flex-grow-1 py-3 fw-bold shadow-sm">
                    <i class="bi bi-play-circle-fill me-2"></i> INICIAR MANUTENÇÃO AGORA
                </button>
            <?php elseif($os['status'] == 'Em Execução'): ?>
                <button id="btn-acao" onclick="atualizarStatus('Finalizada')" class="btn btn-lg btn-success flex-grow-1 py-3 fw-bold shadow-sm">
                    <i class="bi bi-check-all me-2"></i> FINALIZAR E ENVIAR EVIDÊNCIAS
                </button>
            <?php endif; ?>
            
        </div>
    </div>
</div>
                </div>
            </div>
        <?php else: ?>
            <div class="h-100 d-flex flex-column align-items-center justify-content-center text-muted">
                <i class="bi bi-arrow-left-circle display-1 mb-3 opacity-25"></i>
                <h4>Selecione uma Ordem de Serviço na lista ao lado</h4>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
    // Toggle Sidebar Mobile
    function toggleSidebar() {
        document.getElementById('sidebarOS').classList.toggle('active');
        document.getElementById('sidebarOverlay').classList.toggle('active');
    }
    </script>
   
   <<script>
function atualizarContadorGeral() {
    const totalTarefas = document.querySelectorAll('.checklist-item').length;
    const concluidas = document.querySelectorAll('.check-fim:checked').length;
    const labelContador = document.getElementById('status-geral-tarefas');

    if (labelContador) {
        labelContador.innerText = `${concluidas}/${totalTarefas} concluídas`;

        if (concluidas === totalTarefas && totalTarefas > 0) {
            labelContador.classList.replace('text-muted', 'text-success');
            labelContador.classList.add('fw-bold');
        } else {
            labelContador.classList.replace('text-success', 'text-muted');
            labelContador.classList.remove('fw-bold');
        }
    }
}

function salvarTempoReal(osId, index, descricao, tipo) {
    const checkbox = document.getElementById(tipo === 'inicio' ? 'start_' + index : 'end_' + index);
    const statusLabel = document.getElementById('status-' + index);

    if (!checkbox.checked) return;

    const dados = {
        os_id: osId,
        tarefa_index: index,
        descricao: descricao,
        tipo: tipo
    };

    statusLabel.innerHTML = `<span class="text-warning">Salvando...</span>`;

    fetch('salvar_tarefa_tempo.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(dados)
        })
        .then(response => response.json())
        .then(result => {
            if (result.status === 'success') {
                const hora = new Date().toLocaleTimeString('pt-BR', {
                    hour: '2-digit',
                    minute: '2-digit'
                });
                statusLabel.innerHTML = `<span class="text-success"><i class="bi bi-check"></i> ${tipo.toUpperCase()} registrado às ${hora}</span>`;
                checkbox.disabled = true;

                if (tipo === 'fim') {
                    atualizarContadorGeral();
                }
            } else {
                alert("Erro ao salvar: " + result.message);
                checkbox.checked = false;
                statusLabel.innerHTML = "";
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            statusLabel.innerHTML = `<span class="text-danger">Erro de conexão</span>`;
            checkbox.checked = false; // Desmarca para o usuário tentar de novo
        });
}
</script>
   <script>
       let checklistDados = {}; // Objeto global para acumular dados localmente

async function atualizarStatus(novoStatus) {
    const osId = <?= $id_selecionado ?>;
    if(!confirm("Deseja alterar para " + novoStatus + "?")) return;

    const btnAcao = document.getElementById('btn-acao');
    btnAcao.disabled = true;

    try {
        const formData = new FormData();
        formData.append('os_id', osId);
        formData.append('novo_status', novoStatus);
        
        if (novoStatus === 'Finalizada') {
            formData.append('checklist_json', JSON.stringify(checklistDados));
            const inputFotos = document.getElementById('foto_os');
            for (let i = 0; i < inputFotos.files.length; i++) {
                formData.append('fotos[]', inputFotos.files[i]);
            }
        }

        const response = await fetch('atualizar_status_os.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();
        if(result.status === 'success') {
            window.location.reload();
        } else {
            throw new Error(result.message);
        }
    } catch (error) {
        alert("Erro: " + error.message);
        btnAcao.disabled = false;
    }
}
   </script>
   <script>
       function previewImages() {
    const container = document.getElementById('preview-container');
    const files = document.getElementById('foto_os').files;
    container.innerHTML = '';
    
    Array.from(files).forEach(file => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const div = document.createElement('div');
            div.className = 'position-relative animate__animated animate__fadeIn';
            div.innerHTML = `
                <img src="${e.target.result}" class="photo-preview shadow-sm" style="width:120px; height:120px; object-fit:cover; border-radius:10px; border:3px solid #fff;">
                <span class="badge bg-success position-absolute bottom-0 end-0 m-1">Pronta</span>
            `;
            container.appendChild(div);
        }
        reader.readAsDataURL(file);
    });
}
   </script>
   
</body>
</html>
