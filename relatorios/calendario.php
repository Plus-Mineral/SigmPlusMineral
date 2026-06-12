<?php
require_once('../auth.php');
checkPageAccess($acesso_gerencial); 
require_once(__DIR__ . '/../cfg/config.php');
$resumo_areas = ['Itaminas' => 0, 'Processo' => 0, 'Mecânica' => 0, 'Elétrica' => 0];
$tempo_areas  = ['Itaminas' => 0, 'Processo' => 0, 'Mecânica' => 0, 'Elétrica' => 0];

$sql_resumo = "SELECT p.area, p.hora_inicio, p.horario_retomada, p.hora_termino, r.data_rdo 
               FROM rdo_paradas p INNER JOIN rdo_mineracao r ON p.rdo_id = r.id";
$res_resumo = $conn->query($sql_resumo);

while($row = $res_resumo->fetch_assoc()){
    $area = $row['area'];
    if(isset($resumo_areas[$area])){
        $resumo_areas[$area]++;
        $inicio = new DateTime($row['data_rdo'] . ' ' . $row['hora_inicio']);
        $fim    = new DateTime($row['data_rdo'] . ' ' . ($row['hora_termino'] ?: $row['hora_termino']));
        if($fim > $inicio){
            $diff = $inicio->diff($fim);
            $tempo_areas[$area] += ($diff->h * 60) + $diff->i;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset='utf-8' />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM - Cronograma de Paradas</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    
    <style>
    :root { 
        --plus-primary: #004d4d; 
        --plus-accent: #c5a059; 
        /* Novas Cores Solicitadas */
        --itaminas: #007bff;      /* Azul */
        --processo: #006666;      /* Verde-Petróleo */
        --mecanica: #fd7e14;      /* Laranja */
        --eletrica: #ffc107;      /* Amarela */
        --bg-page: #e9ecef;       /* Background de contraste levemente cinza */
    }

    body { background-color: var(--bg-page); font-family: 'Segoe UI', sans-serif; }

    .topbar {
        background: white; padding: 10px 20px; border-bottom: 3px solid var(--plus-primary);
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
    }

    .calendar-container {
        max-width: 1400px; margin: 20px auto; padding: 0 15px;
        display: flex; flex-direction: row; gap: 20px;
    }

    @media (max-width: 992px) {
        .calendar-container { flex-direction: column; }
        .sidebar-legend { width: 100% !important; }
    }

    .sidebar-legend { width: 280px; flex-shrink: 0; background: white; padding: 20px; border-radius: 12px; border: 1px solid #dee2e6; height: fit-content; }

    #calendar { 
        flex-grow: 1; 
        background: white; 
        padding: 15px; 
        border-radius: 12px; 
        box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
        border: 1px solid #dee2e6; 
        min-width: 0; 
    }

    /* Estilização dos Eventos para Contraste */
    .fc-event { border: none !important; padding: 2px 5px; color: #000 !important; font-weight: 600; shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .fc-event-time { color: inherit !important; opacity: 0.8; }
    
    /* Cores das bolinhas da legenda */
    .color-dot { width: 12px; height: 12px; border-radius: 50%; display: inline-block; margin-right: 8px; border: 1px solid rgba(0,0,0,0.1); }
    .legend-item { display: flex; align-items: center; margin-bottom: 8px; font-size: 0.9rem; font-weight: 500; }

    /* Background das células do calendário para contraste */
    .fc-daygrid-day.fc-day-today { background-color: #fff9db !important; }
    .fc-theme-standard td, .fc-theme-standard th { border: 1px solid #dee2e6 !important; }
</style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<header class="topbar">
    <div class="d-flex align-items-center">
        <a href="../dashboard.php" class="btn btn-light border btn-sm px-3 rounded-pill me-3">
            <i class="bi bi-arrow-left me-1"></i> Dashboard
        </a>
        <h5 class="mb-0 fw-bold" style="color: var(--plus-primary);">
            <i class="bi bi-calendar3 me-2"></i>Cronograma de Manutenção
        </h5>
    </div>
    <div class="text-end">
        <span class="badge" style="background: var(--plus-accent); color: #000;">Gestão de Ativos</span>
    </div>
</header>

<main class="calendar-container">
    <aside class="sidebar-legend">
    <h6 class="fw-bold mb-3" style="color: var(--plus-primary);"><i class="bi bi-bar-chart-fill me-2"></i>Resumo de Paradas (RDO)</h6>
    
    <?php foreach($resumo_areas as $nome_area => $qtd): ?>
    <div class="mb-3 p-2 rounded bg-white border-start border-4 shadow-sm" 
         style="border-color: var(--<?= strtolower(preg_replace('/[^a-zA-Z]/', '', $nome_area)) ?>) !important;">
        <div class="d-flex justify-content-between align-items-center">
            <span class="small fw-bold text-uppercase"><?= $nome_area ?></span>
            <span class="badge bg-light text-dark border"><?= $qtd ?> paradas</span>
        </div>
        <div class="d-flex align-items-center mt-1">
            <i class="bi bi-clock-history me-2 text-muted small"></i>
            <span class="small text-muted">Total: <b><?= floor($tempo_areas[$nome_area]/60) ?>h <?= ($tempo_areas[$nome_area]%60) ?>m</b></span>
        </div>
    </div>
<?php endforeach; ?>

    <hr>

    <h6 class="fw-bold mb-3" style="color: var(--plus-primary);">Legenda de Áreas</h6>
    
    <div class="legend-item">
        <div class="color-dot" style="background: var(--itaminas);"></div> Itaminas
    </div>
    <div class="legend-item">
        <div class="color-dot" style="background: var(--processo);"></div> Processo
    </div>
    <div class="legend-item">
        <div class="color-dot" style="background: var(--mecanica);"></div> Mecânica
    </div>
    <div class="legend-item">
        <div class="color-dot" style="background: var(--eletrica);"></div> Elétrica
    </div>
    
    <hr>
    
    <h6 class="fw-bold mb-3" style="color: var(--plus-primary);">Identificação</h6>
    <div class="legend-item">
        <i class="bi bi-info-circle-fill me-2 text-primary"></i> 
        <small class="text-muted"><b>[PLANO]</b>: Planejamento OS.</small>
    </div>
    <div class="legend-item">
        <i class="bi bi-check-circle-fill me-2 text-success"></i> 
        <small class="text-muted"><b>RDO</b>: Realizado em campo.</small>
    </div>
</aside>

    <div id='calendar'></div>
</main>

<div class="modal fade" id="modalEvento" tabindex="-1">
    <div class="modal-dialog shadow-lg">
        <div class="modal-content border-0">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="tituloModal">Planejar Parada Estratégica</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="corpoModal">
                <form id="formParada">
                    <input type="hidden" id="parada_id">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Título da Parada</label>
                        <input type="text" class="form-control" id="titulo" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Área Responsável</label>
                        <select class="form-select" id="area">
                            <option value="Itaminas">Itaminas</option>
                            <option value="Processo">Processo</option>
                            <option value="Mecânica">Mecânica</option>
                            <option value="Elétrica">Elétrica</option>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-6">
                            <label class="form-label fw-bold small">Início</label>
                            <input type="datetime-local" class="form-control" id="inicio">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold small">Término</label>
                            <input type="datetime-local" class="form-control" id="fim">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmarExclusao()" id="btnExcluir" style="display:none">Excluir</button>
                <button type="button" class="btn btn-primary px-4" onclick="salvarParada()">Gravar</button>
            </div>
        </div>
    </div>
</div>

<script>
    let idParadaAtual = null; // Variável global

    function confirmarExclusao() {
        if (!idParadaAtual) {
            alert("Erro: ID da parada não identificado.");
            return;
        }
        
        if (confirm('Deseja realmente excluir esta parada planejada?')) {
            // Redireciona para o arquivo de exclusão passando o ID
            window.location.href = 'excluir_parada.php?id=' + idParadaAtual;
        }
    }
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar');
    
    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        locale: 'pt-br',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,listWeek'
        },
        editable: true, 
        selectable: true,
        
        eventSources: [
            { url: 'api_eventos.php?tipo=planejado' },
            { url: 'api_eventos.php?tipo=rdo_realizado', editable: false }
        ],

        // LÓGICA DE CORES POR ÁREA
        eventDidMount: function(info) {
            const area = info.event.extendedProps.area;
            let color = '#ccc'; // cor padrão

            switch(area) {
                case 'Itaminas': color = '#007bff'; break; // Azul
                case 'Processo': color = '#006666'; break; // Verde-Petróleo
                case 'Mecânica': color = '#fd7e14'; break; // Laranja
                case 'Elétrica': color = '#ffc107'; break; // Amarela
            }

            info.el.style.backgroundColor = color;
            info.el.style.borderColor = color;
            
            // Ajuste de contraste do texto para a cor amarela
            if(area === 'Elétrica') {
                info.el.style.color = '#000';
            } else {
                info.el.style.color = '#fff';
            }
        },

        select: function(info) {
            restaurarEstruturaModal(true);
            document.getElementById('formParada').reset();
            document.getElementById('parada_id').value = '';
            document.getElementById('tituloModal').innerText = 'Planejar Parada Estratégica';
            let dataInicio = info.startStr.includes('T') ? info.startStr.slice(0,16) : info.startStr + 'T08:00';
            document.getElementById('inicio').value = dataInicio;
            document.getElementById('btnExcluir').style.display = 'none';
            new bootstrap.Modal(document.getElementById('modalEvento')).show();
        },

        eventClick: function(info) {
            const props = info.event.extendedProps;
            const tituloModal = document.getElementById('tituloModal');

            if(props.origem === 'RDO') {
                restaurarEstruturaModal(false); 
                tituloModal.innerHTML = `<i class="bi bi-file-earmark-lock-fill"></i> RDO #${props.id_original}`;
                document.getElementById('corpoModal').innerHTML = `
                    <div class="alert alert-info py-2 small">Este evento é um registro oficial do RDO e não pode ser editado aqui.</div>
                    <p class="mb-1"><b>Serviço:</b> ${info.event.title}</p>
                    <p class="mb-1"><b>Equipamento:</b> ${props.equipamento || 'N/A'}</p>
                    <p class="mb-1"><b>Área:</b> ${props.area}</p>
                    <p class="mb-0"><b>Período:</b> ${info.event.start.toLocaleString()} até ${info.event.end ? info.event.end.toLocaleString() : '---'}</p>
                `;
                new bootstrap.Modal(document.getElementById('modalEvento')).show();
            } else {
                idParadaAtual = info.event.id;
                restaurarEstruturaModal(true);
                tituloModal.innerText = 'Editar Planejamento';
                document.getElementById('parada_id').value = info.event.id;
                document.getElementById('titulo').value = info.event.title.replace('[PLANO] ', '');
                document.getElementById('area').value = props.area;
                document.getElementById('inicio').value = info.event.startStr.slice(0,16);
                document.getElementById('fim').value = info.event.endStr ? info.event.endStr.slice(0,16) : '';
                document.getElementById('btnExcluir').style.display = 'block';
                new bootstrap.Modal(document.getElementById('modalEvento')).show();
            }
        }
    });
    
    calendar.render();
});

function restaurarEstruturaModal(editavel) {
    const footer = document.querySelector('#modalEvento .modal-footer');
    footer.style.display = editavel ? 'flex' : 'none';
    // Se precisar reconstruir o formulário após visualizar um RDO
    if(editavel && !document.getElementById('formParada')) {
        location.reload(); // Forma mais segura de resetar o estado do modal complexo
    }
}

async function salvarParada() {
    const dados = {
        id: document.getElementById('parada_id').value,
        titulo: document.getElementById('titulo').value,
        area: document.getElementById('area').value,
        inicio: document.getElementById('inicio').value,
        fim: document.getElementById('fim').value,
        acao: 'salvar'
    };
    if(!dados.titulo) return alert("Título obrigatório");

    try {
        const resp = await fetch('api_eventos.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(dados)
        });
        if(resp.ok) location.reload();
    } catch (e) { console.error(e); }
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
