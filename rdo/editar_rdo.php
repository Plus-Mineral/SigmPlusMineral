<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: listar_rdos.php"); exit; }

// 1. BUSCA DADOS PRINCIPAIS (RDO)
$stmt = $conn->prepare("SELECT * FROM rdo_mineracao WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$rdo = $stmt->get_result()->fetch_assoc();

if (!$rdo) { die("RDO não encontrado."); }

// 2. BUSCA PARADAS
$res_paradas = $conn->query("SELECT * FROM rdo_paradas WHERE rdo_id = $id");

// 3. BUSCA DENSIDADES
$res_dens = $conn->query("SELECT * FROM rdo_densidades WHERE rdo_id = $id ORDER BY horario_amostra ASC");

// 4. BUSCA PRESENÇA (Apenas funcionários do turno do RDO)
$turno_rdo = $rdo['turno'];
$sql_pre = "SELECT 
                u.id AS usuario_id, 
                u.nome_completo, 
                p.status 
            FROM usuarios u 
            LEFT JOIN rdo_presenca p ON u.id = p.usuario_id AND p.rdo_id = $id
            WHERE u.turno = '$turno_rdo'
            ORDER BY u.nome_completo ASC";
$res_presenca = $conn->query($sql_pre);

// 5. BUSCA MÍDIAS
$res_midias = $conn->query("SELECT * FROM rdo_fotos WHERE rdo_id = $id");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar RDO #<?= $id ?> | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; --plus-accent: #0a4d49; }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        .card-rdo { border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.08); overflow: hidden; }
        .card-header { background: var(--plus-dark) !important; color: white; border: none; }
        .section-title { 
            background: #fff; padding: 12px; font-weight: 800; border-radius: 8px; 
            margin: 30px 0 20px; border-left: 6px solid var(--plus-gold); 
            display: flex; justify-content: space-between; align-items: center;
            color: var(--plus-dark); font-size: 0.85rem; text-transform: uppercase;
        }
        .parada-row { background: #fff; border: 1px solid #edf2f7; border-radius: 12px; padding: 20px; margin-bottom: 15px; position: relative; border-left: 4px solid var(--plus-gold); }
        .bico { width: 14px; height: 14px; background: #f0f0f0; border: 1px solid #ccc; border-radius: 3px; cursor: pointer; }
        .bico.selected { background: var(--plus-gold); border-color: #8c7045; }
        .espinha-grid { display: flex; gap: 15px; justify-content: center; min-width: 900px; padding-bottom: 10px; }
        .coluna-bicos { display: flex; flex-direction: column; gap: 5px; align-items: center; }
        #container-espinha { display: <?= $rdo['obstrucao_bicos'] ? 'block' : 'none' ?>; background: #fff; padding: 25px; border-radius: 12px; border: 1px solid #eee; margin-top: 15px; overflow-x: auto; }
        .btn-gold { background-color: var(--plus-gold); color: white; border: none; }
        .btn-gold:hover { background-color: #8c7045; color: white; }
		.media-preview { position: relative; width: 100px; height: 100px; border-radius: 8px; overflow: hidden; border: 2px solid #ddd; }
.media-preview img, .media-preview video { width: 100%; height: 100%; object-fit: cover; }
.btn-remove-media { 
    position: absolute; top: 2px; right: 2px; 
    background: rgba(255,0,0,0.8); color: white; border: none; 
    border-radius: 50%; width: 20px; height: 20px; font-size: 12px; 
}
.media-item.marked-delete { opacity: 0.3; filter: grayscale(1); border: 2px solid red; }
    </style>
</head>
<body class="py-5">

<div class="container">
    <div class="card card-rdo">
        <div class="card-header p-4 d-flex justify-content-between align-items-center">
            <div>
                <h4 class="fw-bold mb-0 text-white">EDITAR RDO #<?= $id ?></h4>
                <p class="small mb-0 opacity-75">Registro Original: <?= date('d/m/Y', strtotime($rdo['data_rdo'])) ?></p>
            </div>
            <a href="listar_rdos.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>

        <div class="card-body p-4 p-md-5">
            <form action="atualizar_rdo.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Data Operacional</label>
                        <input type="date" name="data_rdo" class="form-control" value="<?= $rdo['data_rdo'] ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Turno</label>
                        <select name="turno" class="form-select">
                            <?php foreach(['A','B','C','D'] as $t): ?>
                                <option value="<?= $t ?>" <?= $rdo['turno'] == $t ? 'selected' : '' ?>>Turno <?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Condição Climática</label>
                        <select name="clima" class="form-select">
                            <?php foreach(['Sol','Nublado','Chuva','Chuva Forte'] as $c): ?>
                                <option value="<?= $c ?>" <?= $rdo['clima'] == $c ? 'selected' : '' ?>><?= $c ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Líder de Turno</label>
                        <input type="text" name="lider_turno" class="form-control" value="<?= htmlspecialchars($rdo['lider_turno']) ?>">
                    </div>
                </div>

                <div class="section-title">Check-list de Integridade</div>
                <div class="row g-4 mb-4">
                    <div class="col-md-4">
                        <label class="fw-bold mb-2">Tanque > 85%?</label>
                        <select name="nivel_agua_ok" class="form-select">
                            <option value="1" <?= $rdo['nivel_agua_ok'] == 1 ? 'selected' : '' ?>>Sim (Dentro da Meta)</option>
                            <option value="0" <?= $rdo['nivel_agua_ok'] == 0 ? 'selected' : '' ?>>Não (Abaixo)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="fw-bold mb-2">Calha Obstruída?</label>
                        <select name="calha_obstruida" class="form-select">
                            <option value="0" <?= $rdo['calha_obstruida'] == 0 ? 'selected' : '' ?>>Não</option>
                            <option value="1" <?= $rdo['calha_obstruida'] == 1 ? 'selected' : '' ?>>Sim</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="fw-bold mb-2">Bicos Entupidos?</label>
                        <select name="obstrucao_bicos" class="form-select" onchange="toggleEspinha(this.value == '1')">
                            <option value="0" <?= $rdo['obstrucao_bicos'] == 0 ? 'selected' : '' ?>>Não</option>
                            <option value="1" <?= $rdo['obstrucao_bicos'] == 1 ? 'selected' : '' ?>>Sim</option>
                        </select>
                    </div>
                </div>

                <div id="container-espinha">
                    <p class="small text-danger fw-bold">MAPA DE OBSTRUÇÃO</p>
                    <div class="espinha-grid" id="gridEspinha"></div>
                    <input type="hidden" name="mapa_obstrucao" id="mapa_obstrucao" value="<?= htmlspecialchars($rdo['mapa_obstrucao'] ?? '') ?>">
                </div>

                <div class="section-title mt-4">Lista de Presença</div>
                <div class="table-responsive border rounded-3 p-2 bg-white">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th>Funcionário (Turno <?= $turno_rdo ?>)</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($res_presenca->num_rows > 0): ?>
                <?php while($pre = $res_presenca->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($pre['nome_completo']) ?></td>
                    <td class="text-center">
                        <div class="btn-group btn-group-sm">
                            <input type="radio" class="btn-check" name="presenca[<?= $pre['usuario_id'] ?>]" id="p_<?= $pre['usuario_id'] ?>" value="presente" <?= $pre['status'] == 'presente' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-success" for="p_<?= $pre['usuario_id'] ?>">Presente</label>

                            <input type="radio" class="btn-check" name="presenca[<?= $pre['usuario_id'] ?>]" id="a_<?= $pre['usuario_id'] ?>" value="ausente" <?= $pre['status'] == 'ausente' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-danger" for="a_<?= $pre['usuario_id'] ?>">Ausente</label>

                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="2" class="text-center text-muted">Nenhum funcionário encontrado para o Turno <?= $turno_rdo ?>.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

                <div class="section-title mt-4">
                    Registro de Paradas
                    <button type="button" class="btn btn-sm btn-gold rounded-pill px-3" onclick="addParada()">+ Nova Parada</button>
                </div>
                <div id="container-paradas">
                    <?php while($p = $res_paradas->fetch_assoc()): ?>
                    <div class="parada-row shadow-sm">
                        <button type="button" class="btn-close position-absolute top-0 end-0 m-3" onclick="this.parentElement.remove()"></button>
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label text-gold">Área</label>
                                <select name="area_parada[]" class="form-select">
                                    <option value="Elétrica" <?= $p['area'] == 'Elétrica' ? 'selected' : '' ?>>Elétrica</option>
                                    <option value="Mecânica" <?= $p['area'] == 'Mecânica' ? 'selected' : '' ?>>Mecânica</option>
                                    <option value="Processo" <?= $p['area'] == 'Processo' ? 'selected' : '' ?>>Processo</option>
									<option value="Itaminas" <?= $p['area'] == 'Itaminas' ? 'selected' : '' ?>>Itaminas</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Início</label>
                                <input type="time" name="hora_inicio[]" class="form-control" value="<?= $p['hora_inicio'] ?>" onchange="calcularTempoReal(this)">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Término</label>
                                <input type="time" name="hora_termino[]" class="form-control" value="<?= $p['hora_termino'] ?>" onchange="calcularTempoReal(this)">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label text-danger">Real (Min)</label>
                                <input type="number" name="tempo_real[]" class="form-control bg-light" value="<?= $p['real_min'] ?>" readonly>
                            </div>
							<div class="col-md-2">
                    <label class="form-label text-success">Horário de Retomada</label>
                    <input type="time" name="horario_retomada[]" class="form-control border-0 bg-light shadow-sm">
                </div>
                            <div class="col-md-3">
                                <label class="form-label">Motivo</label>
                                <input type="text" name="motivo_parada[]" class="form-control" value="<?= $p['motivo'] ?>">
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>

                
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
                <!-- Exemplo para Entrada (Repetir lógica para Saída) -->
<tbody id="container-entrada">
    <?php 
    $res_dens->data_seek(0); // Volta o ponteiro do resultado
    while($d = $res_dens->fetch_assoc()): 
        if($d['tipo'] != 'entrada') continue;
    ?>
    <tr>
        <td><input type="time" name="dens_hora[entrada][]" class="form-control form-control-sm" value="<?= $d['horario_amostra'] ?>" required></td>
        <td><input type="number" step="0.01" name="dens_vazao[entrada][]" class="form-control form-control-sm" value="<?= $d['vazao_m3h'] ?>" required></td>
        <td><input type="number" step="0.001" name="dens_valor[entrada][]" class="form-control form-control-sm" value="<?= $d['valor_densidade'] ?>" required></td>
        <td><button type="button" class="btn btn-link text-danger p-0" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    </tr>
    <?php endwhile; ?>
</tbody>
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
                <tbody id="container-saida">
                <?php 
    $res_dens->data_seek(0); // Volta o ponteiro do resultado
    while($d = $res_dens->fetch_assoc()): 
        if($d['tipo'] != 'saida') continue;
    ?>
    <tr>
        <td><input type="time" name="dens_hora[saida][]" class="form-control form-control-sm" value="<?= $d['horario_amostra'] ?>" required></td>
        <td><input type="number" step="0.01" name="dens_vazao[saida][]" class="form-control form-control-sm" value="<?= $d['vazao_m3h'] ?>" required></td>
        <td><input type="number" step="0.001" name="dens_valor[saida][]" class="form-control form-control-sm" value="<?= $d['valor_densidade'] ?>" required></td>
        <td><button type="button" class="btn btn-link text-danger p-0" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    </tr>
    <?php endwhile; ?>
</tbody>
            </table>
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill w-auto" onclick="addAmostra('saida')">
                <i class="bi bi-plus-lg me-1"></i> Adicionar Saída
            </button>
        </div>
    </div>
</div>
				
				<div class="section-title mt-4">Evidências e Mídias</div>
<div class="card border-0 bg-white p-3 shadow-sm">
    <div class="row g-3 mb-3" id="lista-midias-atuais">
        <?php while($m = $res_midias->fetch_assoc()): 
            $ext = pathinfo($m['caminho'], PATHINFO_EXTENSION);
            $is_video = in_array(strtolower($ext), ['mp4', 'webm', 'ogg']);
        ?>
        <div class="col-auto media-item" id="midia_container_<?= $m['id'] ?>">
            <div class="media-preview">
                <?php if($is_video): ?>
                    <video src="<?= $m['caminho'] ?>"></video>
                <?php else: ?>
                    <img src="<?= $m['caminho'] ?>" alt="Evidência">
                <?php endif; ?>
                <button type="button" class="btn-remove-media" onclick="removerMidia(<?= $m['id'] ?>)">×</button>
            </div>
            <input type="hidden" name="delete_midias[]" id="input_del_<?= $m['id'] ?>" value="" disabled>
        </div>
        <?php endwhile; ?>
    </div>

    <label class="form-label fw-bold">Adicionar Novas Mídias</label>
    <input type="file" name="novas_midias[]" class="form-control" multiple accept="image/*,video/*">
    <div class="form-text">Você pode selecionar várias imagens ou vídeos de uma vez.</div>
</div>

                <div class="section-title mt-4">Observações Gerais</div>
                <textarea name="comentarios" class="form-control" rows="4"><?= htmlspecialchars($rdo['comentarios']) ?></textarea>

                <div class="d-flex gap-3 mt-5">
                    <button type="submit" class="btn btn-lg w-100 text-white shadow" style="background: var(--plus-dark);">ATUALIZAR RDO</button>
                    <a href="listar_rdos.php" class="btn btn-lg btn-light border">CANCELAR</a>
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
    const mapaSalvo = "<?= $rdo['mapa_obstrucao'] ?>";
    const bicosSelecionados = mapaSalvo ? mapaSalvo.split('|') : [];

    function gerarGrade() {
        const grid = document.getElementById('gridEspinha');
        if (!grid) return;
        grid.innerHTML = '';

        const criarColuna = (i, lado) => {
            const col = document.createElement('div');
            col.className = 'coluna-bicos';
            for (let j = 1; j <= 11; j++) {
                const bico = document.createElement('div');
                const bicoId = `C${i}${lado}-B${j}`;
                const isSelected = bicosSelecionados.includes(bicoId);
                bico.className = 'bico' + (isSelected ? ' selected' : '');
                bico.title = bicoId;
                bico.onclick = function() { 
                    this.classList.toggle('selected'); 
                    atualizarMapa(); 
                };
                col.appendChild(bico);
            }
            const label = document.createElement('div');
            label.className = 'small fw-bold mt-1';
            label.innerText = 'C' + (i < 10 ? '0' + i : i);
            col.appendChild(label);
            return col;
        };

        for (let i = 1; i <= 11; i++) grid.appendChild(criarColuna(i, 'L'));
        const eixo = document.createElement('div');
        eixo.className = 'mx-2';
        eixo.innerHTML = '<div style="height: 180px; width: 4px; background: var(--plus-gold); border-radius: 10px;"></div>';
        grid.appendChild(eixo);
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

    function calcularTempoReal(input) {
        const row = input.closest('.row');
        const hIni = row.querySelector('[name="hora_inicio[]"]').value;
        const hFim = row.querySelector('[name="hora_termino[]"]').value;
        const inputReal = row.querySelector('[name="tempo_real[]"]');

        if (hIni && hFim) {
            let [h1, m1] = hIni.split(':').map(Number);
            let [h2, m2] = hFim.split(':').map(Number);
            let total1 = h1 * 60 + m1;
            let total2 = h2 * 60 + m2;
            if (total2 < total1) total2 += 1440; // Virada de dia
            inputReal.value = total2 - total1;
        }
    }

    function addParada() {
        const container = document.getElementById('container-paradas');
        const div = document.createElement('div');
        div.className = 'parada-row shadow-sm';
        div.innerHTML = `
            <button type="button" class="btn-close position-absolute top-0 end-0 m-3" onclick="this.parentElement.remove()"></button>
            <div class="row g-3">
                <div class="col-md-3"><label class="form-label">Área</label>
                    <select name="area_parada[]" class="form-select">
                        <option value="Elétrica">Elétrica</option>
                        <option value="Mecânica">Mecânica</option>
                        <option value="Processo">Processo</option>
						<option value="Itaminas">Itaminas</option>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label">Início</label><input type="time" name="hora_inicio[]" class="form-control" onchange="calcularTempoReal(this)"></div>
                <div class="col-md-2"><label class="form-label">Fim</label><input type="time" name="hora_termino[]" class="form-control" onchange="calcularTempoReal(this)"></div>
                <div class="col-md-2"><label class="form-label">Real (Min)</label><input type="number" name="tempo_real[]" class="form-control bg-light" readonly></div>
				<div class="col-md-2">
                    <label class="form-label text-success">Horário de Retomada</label>
                    <input type="time" name="horario_retomada[]" class="form-control border-0 bg-light shadow-sm">
                </div>
            </div>
                <div class="col-md-3"><label class="form-label">Motivo</label><input type="text" name="motivo_parada[]" class="form-control"></div>
            </div>`;
        container.appendChild(div);
    }

    

    window.onload = () => {
        if(document.getElementById('mapa_obstrucao').value !== "") gerarGrade();
    };
	function removerMidia(id) {
    const container = document.getElementById('midia_container_' + id);
    const inputDel = document.getElementById('input_del_' + id);
    
    if (container.classList.contains('marked-delete')) {
        // Desfazer marcação de exclusão
        container.classList.remove('marked-delete');
        inputDel.value = "";
        inputDel.disabled = true;
    } else {
        // Marcar para exclusão
        if(confirm("Deseja realmente excluir esta mídia ao atualizar?")) {
            container.classList.add('marked-delete');
            inputDel.value = id;
            inputDel.disabled = false;
        }
    }
}
</script>
</body>
</html>