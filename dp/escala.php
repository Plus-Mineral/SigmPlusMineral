<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');

$mes_ref = $_GET['mes'] ?? date('Y-m');
$timestamp = strtotime($mes_ref . "-01");
$qtd_dias = cal_days_in_month(CAL_GREGORIAN, date('m', $timestamp), date('Y', $timestamp));
$primeiro_dia_semana = date('w', $timestamp);

// 1. Busca APENAS funcionários que devem bater ponto (Ativos e com turno definido)
$sql = "SELECT id, nome_completo, turno FROM usuarios 
        WHERE status_conta = 'Ativo' 
        AND turno IS NOT NULL AND turno != ''
        ORDER BY turno ASC, nome_completo ASC";
$res_f = $conn->query($sql);
$lista_select = [];
while($row_f = $res_f->fetch_assoc()) { $lista_select[] = $row_f; }

// 2. Busca escalas existentes
$escalas_banco = [];
$res_escala = $conn->query("SELECT * FROM escala_trabalho WHERE DATE_FORMAT(data_escala, '%Y-%m') = '$mes_ref'");
while($row = $res_escala->fetch_assoc()){
    $escalas_banco[$row['usuario_id']][(int)date('d', strtotime($row['data_escala']))] = $row['status'];
}

$cores_turnos = [
    'A' => '#28a745', 'B' => '#ffc107', 'C' => '#007bff', 'D' => '#fd7e14', 'Administrativo' => '#6c757d'
];
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Escala SIGM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        :root { --plus-dark: #073532; }
        body { background: #f0f2f5; font-family: 'Segoe UI', sans-serif; font-size: 0.9rem; }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 1px; background: #ccc; border: 1px solid #ccc; border-radius: 8px; overflow: hidden; }
        .calendar-day { background: white; min-height: 140px; padding: 5px; }
        .day-header { font-weight: bold; border-bottom: 1px solid #eee; margin-bottom: 5px; padding-bottom: 2px; }
        .badge-turno { display: block; font-size: 0.65rem; padding: 2px 4px; margin-bottom: 2px; color: white; border-radius: 3px; cursor: pointer; text-decoration: none; border: none; width: 100%; text-align: left;}
        .badge-turno:hover { filter: brightness(0.8); }
        .badge-folga { background: #e9ecef !important; color: #6c757d !important; border: 1px dashed #ccc; }
        .weekday-header { background: var(--plus-dark); color: white; text-align: center; padding: 8px; font-weight: bold; text-transform: uppercase; font-size: 0.8rem; }
        .legenda-item { display: inline-block; margin-right: 15px; font-size: 0.8rem; font-weight: 600; }
        .legenda-cor { width: 12px; height: 12px; display: inline-block; border-radius: 2px; margin-right: 5px; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container-fluid mt-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <a href="ponto.php" class="btn btn-outline-dark btn-sm fw-bold">
                <i class="bi bi-arrow-left"></i> VOLTAR AO PONTO
            </a>
        </div>
        <div class="text-center">
            <h4 class="fw-bold mb-0 text-uppercase"><i class="bi bi-calendar3"></i> Gestão de Escala</h4>
            <span class="text-muted small">Mês de Referência: <?= date('m/Y', $timestamp) ?></span>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalGerenciarEscala">
                <i class="bi bi-gear-fill"></i> GERENCIAR
            </button>
            <input id="mes_ref_select" type="month" name="mes_ref" class="form-control form-control-sm w-auto" value="<?= $mes_ref ?>" aria-label="Selecionar mês de referência" onchange="location.href='?mes='+this.value">
        </div>
    </div>

    <div class="card mb-3 shadow-sm border-0">
        <div class="card-body p-2 px-3">
            <span class="small fw-bold text-muted me-3">LEGENDA:</span>
            <?php foreach($cores_turnos as $nome => $cor): ?>
                <span class="legenda-item">
                    <span class="legenda-cor" style="background: <?= $cor ?>"></span> Turno <?= $nome ?>
                </span>
            <?php endforeach; ?>
            <span class="legenda-item">
                <span class="legenda-cor badge-folga" style="border: 1px solid #ccc"></span> Folga
            </span>
        </div>
    </div>

    <div class="calendar-grid">
        <?php foreach(['Dom','Seg','Ter','Qua','Qui','Sex','Sab'] as $sem) echo "<div class='weekday-header'>$sem</div>"; ?>
        <?php for($i=0; $i<$primeiro_dia_semana; $i++) echo '<div class="calendar-day bg-light"></div>'; ?>

        <?php for($d=1; $d<=$qtd_dias; $d++): 
            $data_loop = $mes_ref . "-" . str_pad($d, 2, '0', STR_PAD_LEFT);
        ?>
            <div class="calendar-day">
                <div class="day-header"><?= $d ?></div>
                <?php 
foreach($lista_select as $f): 
    // Busca o status no banco. Se não existir, agora definimos como NULL ou 'vazio'
    $status = $escalas_banco[$f['id']][$d] ?? null; 

    // Só exibe o badge se houver um status definido no banco (Montagem Manual)
    if ($status !== null): 
        $cor = ($status == 'folga') ? '' : ($cores_turnos[$f['turno']] ?? '#6c757d');
?>
        <button class="badge-turno <?= $status == 'folga' ? 'badge-folga' : '' ?>" 
             style="background-color: <?= $cor ?>"
             onclick="alternarDiaRapido(this, <?= $f['id'] ?>, '<?= $data_loop ?>', '<?= $f['turno'] ?>')">
            <strong><?= $f['turno'] ?></strong> <?= explode(' ', $f['nome_completo'])[0] ?>
        </button>
<?php 
    endif; 
endforeach; 
?>
            </div>
        <?php endfor; ?>
    </div>
</div>

<div class="modal fade" id="modalGerenciarEscala" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formGerenciarEscala" class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title">Configurar Escala/Folga</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold" for="acao">1. O que deseja fazer?</label>
                    <select id="acao" name="acao" class="form-select" required onchange="toggleFiltros(this.value)">
                        <option value="">Selecione...</option>
                        <option value="escalar_turno">Escalar Turno Inteiro</option>
                        <option value="escalar_func">Escalar Funcionário Específico</option>
                        <option value="folga_turno">Dar Folga para Turno</option>
                        <option value="folga_func">Dar Folga para Funcionário</option>
                    </select>
                </div>

                <div id="div_turno" class="mb-3 d-none">
                    <label class="form-label fw-bold" for="turno">Selecione o Turno</label>
                    <select id="turno" name="turno" class="form-select">
                        <option value="A">Turno A</option>
                        <option value="B">Turno B</option>
                        <option value="C">Turno C</option>
                        <option value="D">Turno D</option>
                        <option value="Administrativo">Administrativo</option>
                    </select>
                </div>

                <div id="div_func" class="mb-3 d-none">
                    <label class="form-label fw-bold" for="usuario_id">Buscar Funcionário</label>
                    <select id="usuario_id" name="usuario_id" class="form-select select2-modal">
                        <?php foreach($lista_select as $f): ?>
                            <option value="<?= $f['id'] ?>"><?= $f['nome_completo'] ?> (<?= $f['turno'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label fw-bold" for="data_inicio">Data Início</label>
                        <input id="data_inicio" type="date" name="data_inicio" class="form-control" required value="<?= $mes_ref ?>-01">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label fw-bold" for="data_fim">Data Fim</label>
                        <input id="data_fim" type="date" name="data_fim" class="form-control" required value="<?= $mes_ref ?>-<?= $qtd_dias ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-primary fw-bold">APLICAR ALTERAÇÕES</button>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    // Inicializa Select2
    $('.select2-modal').select2({ 
        dropdownParent: $('#modalGerenciarEscala'),
        width: '100%'
    });
});

function toggleFiltros(acao) {
    $('#div_turno, #div_func').addClass('d-none');
    if(acao.includes('turno')) $('#div_turno').removeClass('d-none');
    if(acao.includes('func')) $('#div_func').removeClass('d-none');
}

// SUBMISSÃO DO MODAL (GERENCIAR ESCALA)
$('#formGerenciarEscala').submit(function(e) {
    e.preventDefault();
    const btn = $(this).find('button[type="submit"]');
    const formData = $(this).serialize();

    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processando...');

    $.ajax({
        url: 'ajax_salvar_escala.php',
        type: 'POST',
        data: formData,
        dataType: 'json',
        success: function(res) {
            if(res.success) {
                location.reload();
            } else {
                alert('Erro: ' + (res.error || 'Erro desconhecido ao processar escala.'));
                btn.prop('disabled', false).text('APLICAR ALTERAÇÕES');
            }
        },
        error: function(xhr) {
            console.error("Erro detalhado:", xhr.responseText);
            alert('Erro crítico no servidor. Verifique o console do navegador (F12).');
            btn.prop('disabled', false).text('APLICAR ALTERAÇÕES');
        }
    });
});

// CLIQUE RÁPIDO NO CALENDÁRIO
function alternarDiaRapido(el, userId, data, turno) {
    const isFolga = $(el).hasClass('badge-folga');
    const novoStatus = isFolga ? 'trabalho' : 'folga';
    
    $(el).css('opacity', '0.3');
    
    $.post('ajax_salvar_escala.php', { 
        usuario_id: userId, 
        data: data, 
        status: novoStatus 
    }, function() {
        location.reload();
    }).fail(function() {
        alert('Erro ao salvar');
        $(el).css('opacity', '1');
    });
}
</script>
</body>
</html>