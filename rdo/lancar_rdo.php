<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// Define o turno inicial baseado na sessão
$meu_turno_inicial = $_SESSION['turno'] ?? 'A';
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Novo RDO | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { 
            --plus-dark: #073532; 
            --plus-gold: #b08d57; 
            --plus-accent: #0a4d49;
        }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        
        .card-rdo { border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.08); overflow: hidden; }
        .card-header { background: var(--plus-dark) !important; color: white; border: none; }
        
        .section-title { 
            background: #fff; padding: 12px; font-weight: 800; border-radius: 8px; 
            margin: 30px 0 20px; border-left: 6px solid var(--plus-gold); 
            display: flex; justify-content: space-between; align-items: center;
            color: var(--plus-dark); font-size: 0.85rem; text-transform: uppercase;
            box-shadow: 0 2px 5px rgba(0,0,0,0.02);
        }

        .presence-card { 
            background: #fff; border: 1px solid #eee; border-radius: 10px; 
            padding: 15px; transition: 0.2s; width: 100%;
        }

        .btn-check:checked + .btn-outline-success { background-color: #198754; color: white; border-color: #198754; }
        .btn-check:checked + .btn-outline-danger { background-color: #dc3545; color: white; border-color: #dc3545; }

        #container-espinha { display: none; background: #fff; padding: 25px; border-radius: 12px; border: 1px solid #eee; margin-top: 15px; overflow-x: auto; }
        .espinha-grid { display: flex; gap: 15px; justify-content: center; min-width: 900px; padding-bottom: 10px; }
        .coluna-bicos { display: flex; flex-direction: column; gap: 5px; align-items: center; }
        .bico { width: 14px; height: 14px; background: #f0f0f0; border: 1px solid #ccc; border-radius: 3px; cursor: pointer; transition: 0.2s; }
        .bico:hover { border-color: var(--plus-gold); background: #e0e0e0; }
        .bico.selected { background: var(--plus-gold); border-color: #8c7045; }
        .label-col { font-size: 9px; font-weight: bold; color: var(--plus-dark); margin-top: 8px; }

        .parada-row { 
            background: #fff; border: 1px solid #edf2f7; border-radius: 12px; 
            padding: 20px; margin-bottom: 15px; position: relative; 
            transition: 0.3s; border-left: 4px solid var(--plus-gold);
        }
        
        .form-label { font-weight: 700; font-size: 0.75rem; color: var(--plus-dark); text-transform: uppercase; }
        .border-gold { border: 2px solid var(--plus-gold) !important; }
        .btn-gold { background: var(--plus-gold); color: white; border: none; font-weight: 600; }
    </style>
</head>
<body class="py-5">

<div class="container">
    <div class="card card-rdo">
        <div class="card-header p-4 d-flex justify-content-between align-items-center">
            <div>
                <h4 class="fw-bold mb-0 text-white">RDO DIGITAL</h4>
                <p class="small mb-0 opacity-75">Relatório Diário de Obra | Plus Mineral</p>
            </div>
            <div class="text-end">
                <span class="badge bg-white text-dark py-2 px-3 rounded-pill fw-bold shadow-sm">
                    OPERAÇÃO <i class="bi bi-shield-check text-success ms-1"></i>
                </span>
            </div>
        </div>

        <div class="card-body p-4 p-md-5">
            <form action="processar_rdo.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <label class="form-label">Data Operacional</label>
                        <input type="date" name="data_rdo" class="form-control rounded-3 shadow-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Turno Selecionado</label>
                        <select name="turno" id="selectTurno" class="form-select fw-bold border-gold shadow-sm" onchange="atualizarListaPresenca(this.value)">
                            <option value="A" <?= $meu_turno_inicial == 'A' ? 'selected' : '' ?>>Turno A</option>
                            <option value="B" <?= $meu_turno_inicial == 'B' ? 'selected' : '' ?>>Turno B</option>
                            <option value="C" <?= $meu_turno_inicial == 'C' ? 'selected' : '' ?>>Turno C</option>
                            <option value="D" <?= $meu_turno_inicial == 'D' ? 'selected' : '' ?>>Turno D</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Condição Climática</label>
                        <select name="clima" class="form-select rounded-3 shadow-sm">
                            <option value="Sol">Sol / Céu Aberto</option>
                            <option value="Nublado">Nublado</option>
                            <option value="Chuva">Chuva Leve</option>
                            <option value="Chuva Forte">Chuva Forte / Raios</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Líder de Turno</label>
                        <input type="text" class="form-control bg-light fw-bold" value="<?= $_SESSION['nome'] ?>" readonly>
                        <input type="hidden" name="lider_turno" value="<?= $_SESSION['nome'] ?>">
                    </div>
                </div>

                <div class="section-title">
                    <span>Lista de Presença <small class="ms-2 opacity-50" id="labelTurno">Turno <?= $meu_turno_inicial ?></small></span>
                </div>
                <div class="row g-2 mb-4" id="containerPresenca">
                    </div>

                <div class="section-title">Check-list de Integridade da Planta</div>
                <div class="row g-4 mb-4">
                    <div class="col-md-4">
                        <div class="p-3 border rounded-4 bg-white shadow-sm h-100">
                            <label class="d-block fw-bold mb-3 small">Nível do Tanque (> 85%)?</label>
                            <div class="btn-group w-100">
                                <input type="radio" class="btn-check" name="nivel_agua_ok" id="agua_sim" value="1" required>
                                <label class="btn btn-outline-success fw-bold btn-sm" for="agua_sim">DENTRO DA META</label>
                                <input type="radio" class="btn-check" name="nivel_agua_ok" id="agua_nao" value="0">
                                <label class="btn btn-outline-danger fw-bold btn-sm" for="agua_nao">ABAIXO</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="p-3 border rounded-4 bg-white shadow-sm h-100">
                            <label class="d-block fw-bold mb-3 small">Calha Central Obstruída?</label>
                            <div class="btn-group w-100">
                                <input type="radio" class="btn-check" name="calha_obstruida" id="calha_ok" value="0" checked>
                                <label class="btn btn-outline-success fw-bold btn-sm" for="calha_ok">LIMPA</label>
                                <input type="radio" class="btn-check" name="calha_obstruida" id="calha_erro" value="1">
                                <label class="btn btn-outline-danger fw-bold btn-sm" for="calha_erro">OBSTRUÍDA</label>
                            </div>
                            <div class="mt-3">
                                <label class="small fw-bold">Nível das Comportas:</label>
                                <select name="nivel_comportas" class="form-select form-select-sm mt-1">
                                    <option value="Correto">Correto (100% Funcional)</option>
                                    <option value="Ajuste Necessário">Ajuste Necessário</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="p-3 border rounded-4 bg-white shadow-sm h-100">
                            <label class="d-block fw-bold mb-3 small">Obstrução nos Bicos de Pato?</label>
                            <div class="btn-group w-100">
                                <input type="radio" class="btn-check" name="obstrucao_bicos" id="bicos_sim" value="1" onclick="toggleEspinha(true)">
                                <label class="btn btn-outline-danger fw-bold btn-sm" for="bicos_sim">IDENTIFICADA</label>
                                <input type="radio" class="btn-check" name="obstrucao_bicos" id="bicos_nao" value="0" onclick="toggleEspinha(false)" checked>
                                <label class="btn btn-outline-success fw-bold btn-sm" for="bicos_nao">TUDO LIMPO</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="container-espinha">
                    <p class="small text-danger fw-bold mb-3"><i class="bi bi-grid-3x3-gap me-2"></i>MAPA DE OBSTRUÇÃO: Marque os bicos afetados</p>
                    <div class="espinha-grid" id="gridEspinha"></div>
                    <input type="hidden" name="mapa_obstrucao" id="mapa_obstrucao">
                </div>

                <div class="section-title mt-4">Controle de Densidade</div>
                <div class="row">
    <!-- Vazão de Entrada -->
    <div class="col-md-6">
        <div class="section-title mt-4">Vazão de Entrada</div>
        <div class="card border-0 bg-white p-3 shadow-sm rounded-4">
            <table class="table table-sm align-middle">
                <thead>
                    <tr class="text-secondary small">
                        <th>Horário</th>
                        <th>M³/h</th>
                        <th>g/Cm³</th>
                        <th width="40"></th>
                    </tr>
                </thead>
                <tbody id="container-entrada"></tbody>
            </table>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill w-auto" onclick="addAmostra('entrada')">
                <i class="bi bi-plus-lg me-1"></i> Adicionar Entrada
            </button>
        </div>
    </div>

    <!-- Vazão de Saída -->
    <div class="col-md-6">
        <div class="section-title mt-4">Vazão de Saída</div>
        <div class="card border-0 bg-white p-3 shadow-sm rounded-4">
            <table class="table table-sm align-middle">
                <thead>
                    <tr class="text-secondary small">
                        <th>Horário</th>
                        <th>M³/h</th>
                        <th>g/Cm³</th>
                        <th width="40"></th>
                    </tr>
                </thead>
                <tbody id="container-saida"></tbody>
            </table>
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill w-auto" onclick="addAmostra('saida')">
                <i class="bi bi-plus-lg me-1"></i> Adicionar Saída
            </button>
        </div>
    </div>
</div>

                <div class="section-title mt-4">
                    Registro de Paradas e Ocorrências
                    <button type="button" class="btn btn-sm btn-gold rounded-pill px-3" onclick="addParada()">
                        <i class="bi bi-plus-circle me-1"></i> Nova Parada
                    </button>
                </div>
                <div id="container-paradas"></div>

                <div class="section-title mt-4">Evidências e Observações Técnicas</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label">Relatório Descritivo do Turno</label>
                        <textarea name="comentarios" class="form-control rounded-4 shadow-sm border-0 bg-light" rows="6" placeholder="Descreva ajustes, trocas de bico, ou qualquer anormalidade..."></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Mídia do Turno (Fotos/Vídeos)</label>
                        <div class="border-dashed border-2 p-4 rounded-4 bg-white text-center d-flex flex-column align-items-center justify-content-center h-100" style="border: 2px dashed #cbd5e0;">
                            <i class="bi bi-cloud-arrow-up fs-1 text-muted mb-2"></i>
                            <input type="file" name="midia_rdo[]" class="form-control form-control-sm" multiple accept="image/*,video/*">
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-3 mt-5">
                    <button type="submit" class="btn btn-lg w-100 text-white shadow" style="background: var(--plus-dark);">
                        <i class="bi bi-check-all me-2"></i>FINALIZAR RDO E SINCRONIZAR
                    </button>
                    <a href="dashboard.php" class="btn btn-lg btn-light border px-4">SAIR</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function addAmostra(tipo) {
    const container = document.getElementById('container-' + tipo);
    const novaLinha = document.createElement('tr');
    novaLinha.innerHTML = `
        <td><input type="time" name="dens_hora[${tipo}][]" class="form-control form-control-sm border-0 bg-light" required></td>
        <td><input type="number" step="0.01" name="dens_vazao[${tipo}][]" class="form-control form-control-sm border-0 bg-light" placeholder="m³/h" required></td>
        <td><input type="number" step="0.001" name="dens_valor[${tipo}][]" class="form-control form-control-sm border-0 bg-light" placeholder="g/cm³" required></td>
        <td class="text-end">
            <button type="button" class="btn btn-link text-danger p-0" onclick="this.closest('tr').remove()">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    container.appendChild(novaLinha);
}

// Opcional: Adicionar uma linha inicial de cada um ao carregar a página
window.onload = function() {
    addAmostra('entrada');
    addAmostra('saida');
};
</script>

<script>
    // 1. AJAX: LISTA DE PRESENÇA
    function atualizarListaPresenca(turno) {
        const container = document.getElementById('containerPresenca');
        document.getElementById('labelTurno').innerText = 'Turno ' + turno;
        container.innerHTML = '<div class="col-12 text-center py-3"><div class="spinner-border spinner-border-sm text-muted"></div></div>';

        fetch('buscar_equipe.php?turno=' + turno)
            .then(response => response.text())
            .then(data => { container.innerHTML = data; })
            .catch(err => { container.innerHTML = '<p class="text-danger">Erro ao carregar equipe.</p>'; });
    }

    
     // Gerenciar Paradas com Horário de Início e Término
    function addParada() {
        const container = document.getElementById('container-paradas');
        const div = document.createElement('div');
        div.className = 'parada-row shadow-sm';
        div.innerHTML = `
            <button type="button" class="btn-close position-absolute top-0 end-0 m-3" onclick="this.parentElement.remove()"></button>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label text-gold">Área Afetada</label>
                    <select name="area_parada[]" class="form-select border-0 bg-light shadow-sm">
                        <option value="Elétrica">Elétrica</option>
                        <option value="Mecânica">Mecânica</option>
                        <option value="Itaminas">Itaminas</option>
                        <option value="Processo">Processo / Operacional</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Início da Parada</label>
                    <input type="time" name="hora_inicio[]" class="form-control border-0 bg-light shadow-sm" onchange="calcularTempoReal(this)" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Término da Parada</label>
                    <input type="time" name="hora_termino[]" class="form-control border-0 bg-light shadow-sm" onchange="calcularTempoReal(this)" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-danger">Tempo Real (Min)</label>
                    <input type="number" name="tempo_real[]" class="form-control border-0 bg-light shadow-sm fw-bold bg-white" readonly placeholder="Auto">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Motivo Detalhado</label>
                    <input type="text" name="motivo_parada[]" class="form-control border-0 bg-light shadow-sm" placeholder="O que aconteceu?" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-secondary">Previsão Inicial (Min)</label>
                    <input type="number" name="tempo_previsao[]" class="form-control border-0 bg-light shadow-sm" placeholder="Ex: 30">
                </div>
                <div class="col-md-2">
                    <label class="form-label text-success">Horário de Retomada</label>
                    <input type="time" name="horario_retomada[]" class="form-control border-0 bg-light shadow-sm">
                </div>
            </div>
        `;
        container.appendChild(div);
    }

    // Função para calcular os minutos entre início e fim
    function calcularTempoReal(input) {
        const row = input.closest('.row');
        const hInicio = row.querySelector('[name="hora_inicio[]"]').value;
        const hTermino = row.querySelector('[name="hora_termino[]"]').value;
        const inputReal = row.querySelector('[name="tempo_real[]"]');

        if (hInicio && hTermino) {
            const inicio = new Date(`2026-01-01T${hInicio}:00`);
            const termino = new Date(`2026-01-01T${hTermino}:00`);
            
            let diff = (termino - inicio) / (1000 * 60); // Diferença em minutos
            
            // Caso a parada atravesse a meia-noite
            if (diff < 0) diff += 1440; 
            
            inputReal.value = diff;
        }
    }

    // 4. GRADE ESPINHA DE PEIXE
    function gerarGrade() {
        const grid = document.getElementById('gridEspinha');
        grid.innerHTML = '';
        const criarColuna = (i, lado) => {
            const col = document.createElement('div');
            col.className = 'coluna-bicos';
            for (let j = 1; j <= 11; j++) {
                const bico = document.createElement('div');
                bico.className = 'bico';
                bico.title = `C${i}${lado}-B${j}`;
                bico.onclick = function() { this.classList.toggle('selected'); atualizarMapa(); };
                col.appendChild(bico);
            }
            const label = document.createElement('div');
            label.className = 'label-col';
            label.innerText = 'C' + (i < 10 ? '0' + i : i);
            col.appendChild(label);
            return col;
        };

        for (let i = 1; i <= 11; i++) grid.appendChild(criarColuna(i, 'L'));
        
        const divisor = document.createElement('div');
        divisor.className = 'd-flex flex-column align-items-center mx-3';
        divisor.innerHTML = `<div style="height: 100%; width: 4px; background: var(--plus-gold); border-radius: 10px;"></div><span class="badge bg-dark mt-2" style="font-size: 8px;">CENTRO</span>`;
        grid.appendChild(divisor);

        for (let i = 11; i >= 1; i--) grid.appendChild(criarColuna(i, 'R'));
    }

    function toggleEspinha(show) {
        document.getElementById('container-espinha').style.display = show ? 'block' : 'none';
        if(show) gerarGrade();
    }

    function atualizarMapa() {
        const selecionados = [];
        document.querySelectorAll('.bico.selected').forEach(b => selecionados.push(b.title));
        document.getElementById('mapa_obstrucao').value = selecionados.join('|');
    }

    // Inicialização
    window.onload = function() {
        atualizarListaPresenca('<?= $meu_turno_inicial ?>');
        addParada();
    };
</script>

</body>
</html>