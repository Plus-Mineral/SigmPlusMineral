<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

/**
 * 1. LÓGICA DE DADOS (MATRIZ DE TREINAMENTOS)
 * Integração dos campos de CNH e Credencial com cálculos de validade
 */
$sql = "SELECT u.matricula, u.nome_completo, u.setor, 
               t.id as treino_id, t.nome_treinamento, t.data_vencimento, t.carga_horaria,
               t.cnh_categoria, t.venc_cnh, t.venc_credencial,
               DATEDIFF(t.data_vencimento, CURDATE()) as dias_para_vencer,
               DATEDIFF(t.venc_credencial, CURDATE()) as dias_credencial
        FROM usuarios u
        LEFT JOIN seguranca_treinamentos t ON u.matricula = t.matricula
        WHERE 1=1 " . (function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u.') : "") . "
        ORDER BY t.venc_credencial ASC, u.nome_completo ASC";

$dados = $conn->query($sql);

// Contador de Bloqueados (Vencidos em Treinamento OU Credencial)
$sql_vencidos = "SELECT COUNT(*) as total FROM seguranca_treinamentos 
                 WHERE data_vencimento < CURDATE() OR venc_credencial < CURDATE()";
$total_vencidos = $conn->query($sql_vencidos)->fetch_assoc()['total'] ?? 0;

// Cálculo de Horas Totais
$sql_horas = "SELECT SUM(TIME_TO_SEC(REPLACE(carga_horaria, 'h', ''))) as total_segundos FROM seguranca_treinamentos";
$res_horas = $conn->query($sql_horas)->fetch_assoc();
$total_segundos = $res_horas['total_segundos'] ?? 0;
$total_horas_formatado = floor($total_segundos / 3600);

// Contadores de Colaboradores (Respeitando filtros de visibilidade se houver)
$filtro_vis = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade() : "";
$total_ativos = $conn->query("SELECT COUNT(*) FROM usuarios WHERE status_conta = 'Ativo' $filtro_vis")->fetch_row()[0];
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SESMT | Matriz de Qualificação</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    
    <style>
        :root { --primary-color: #004085; --danger-soft: #f8d7da; }
        body { background-color: #f4f7f6; font-family: 'Segoe UI', sans-serif; }
        .card-stats { border-left: 5px solid; transition: transform 0.2s; }
        .card-stats:hover { transform: translateY(-3px); }
        .status-vencido { background-color: #dc3545; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }
        .status-alerta { background-color: #ffc107; color: #212529; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; }
        .status-ok { background-color: #198754; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; }
        .table-compact td, .table-compact th { padding: 0.5rem; font-size: 0.85rem; border: 1px solid #dee2e6; vertical-align: middle; }
        .table-matriz thead { background-color: var(--primary-color); color: white; }
		.mini-label { font-size: 0.7rem; font-weight: bold; text-transform: uppercase; margin-bottom: 2px; }
    </style>
</head>
<body>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 bg-white p-3 rounded shadow-sm">
        <div>
            <h4 class="fw-bold mb-0 text-uppercase text-primary">Engenharia de Segurança do Trabalho</h4>
            <span class="text-muted small">Matriz de Qualificação e Controle de Acessos</span>
        </div>
        <div class="d-flex gap-2">
            <a href="../dashboard.php" class="btn btn-outline-secondary shadow-sm">
                <i class="bi bi-house-door me-1"></i>Início
            </a>
            <button class="btn btn-primary fw-bold px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNovoTreinamento">
                <i class="bi bi-patch-check-fill me-2"></i>NOVA CAPACITAÇÃO
            </button>
        </div>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-dismissible fade show <?= strpos($_GET['msg'], 'sucesso') !== false ? 'alert-success' : 'alert-danger' ?>" role="alert">
            <?php
                if($_GET['msg'] == 'sucesso') echo "<strong>Sucesso!</strong> Treinamento registrado com êxito.";
                if($_GET['msg'] == 'sucesso_del') echo "Registro removido do prontuário.";
                if($_GET['msg'] == 'erro_db') echo "<strong>Erro!</strong> Não foi possível gravar.";
                if($_GET['msg'] == 'campos_vazio') echo "Preencha todos os campos obrigatórios.";
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card card-stats border-0 shadow-sm" style="border-left-color: #198754;">
                <div class="card-body">
                    <h6 class="text-muted small fw-bold text-uppercase">Ativos</h6>
                    <h3 class="fw-bold text-success mb-0"><?= $total_ativos ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-stats border-0 shadow-sm" style="border-left-color: #dc3545;">
                <div class="card-body">
                    <h6 class="text-muted small fw-bold text-uppercase">Bloqueados / Vencidos</h6>
                    <h3 class="fw-bold text-danger mb-0"><?= $total_vencidos ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-stats border-0 shadow-sm" style="border-left-color: #ffc107;">
                <div class="card-body">
                    <h6 class="text-muted small fw-bold text-uppercase">Investimento (Horas)</h6>
                    <h3 class="fw-bold text-dark mb-0"><?= number_format($total_horas_formatado, 0, ',', '.') ?>h</h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-stats border-0 shadow-sm" style="border-left-color: #0d6efd;">
                <div class="card-body">
                    <h6 class="text-muted small fw-bold text-uppercase">Total Registros</h6>
                    <h3 class="fw-bold text-primary mb-0"><?= $dados->num_rows ?></h3>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="bi bi-grid-3x3-gap me-2"></i>Matriz de Qualificação</h6>
            <input type="text" id="filtroMatriz" class="form-control form-control-sm w-25" placeholder="Filtrar matrícula ou nome...">
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-compact table-striped mb-0">
                    <thead class="text-center text-white" style="background-color: var(--primary-color);">
                        <tr>
                            <th>Matrícula</th>
                            <th class="text-start">Colaborador / Setor</th>
                            <th>Capacitação (NR/POP)</th>
                            <th>CNH / Categ.</th>
                            <th>Venc. CNH</th>
                            <th>Venc. Credencial</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody id="corpoMatriz">
                        <?php while($row = $dados->fetch_assoc()): 
                            $vencido_cnh = (!empty($row['venc_cnh']) && strtotime($row['venc_cnh']) < time());
                            $vencido_cred = (!empty($row['venc_credencial']) && strtotime($row['venc_credencial']) < time());
                            $vencido_treino = (!empty($row['data_vencimento']) && strtotime($row['data_vencimento']) < time());
                        ?>
                        <tr class="text-center">
                            <td class="fw-bold"><?= $row['matricula'] ?></td>
                            <td class="text-start">
                                <div class="fw-bold"><?= $row['nome_completo'] ?></div>
                                <div class="text-muted" style="font-size: 0.7rem;"><?= $row['setor'] ?></div>
                            </td>
                            <td><?= $row['nome_treinamento'] ?? '-' ?></td>
                            <td><?= !empty($row['cnh_categoria']) ? "CAT: " . $row['cnh_categoria'] : '-' ?></td>
                            <td class="<?= $vencido_cnh ? 'text-danger fw-bold' : '' ?>">
                                <?= !empty($row['venc_cnh']) ? date('d/m/Y', strtotime($row['venc_cnh'])) : '-' ?>
                            </td>
                            <td class="fw-bold <?= $vencido_cred ? 'text-danger' : 'text-primary' ?>">
                                <?= !empty($row['venc_credencial']) ? date('d/m/Y', strtotime($row['venc_credencial'])) : '-' ?>
                            </td>
                            <td>
                                <?php 
                                if($vencido_treino || $vencido_cred) {
                                    echo '<span class="status-vencido">BLOQUEADO</span>';
                                } elseif((isset($row['dias_para_vencer']) && $row['dias_para_vencer'] <= 30) || (isset($row['dias_credencial']) && $row['dias_credencial'] <= 30)) {
                                    echo '<span class="status-alerta">RENOVAR</span>';
                                } else {
                                    echo '<span class="status-ok">EM DIA</span>';
                                }
                                ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <a href="gerar_credencial.php?matricula=<?= $row['matricula'] ?>" class="btn btn-sm btn-dark" title="Credencial">
                                        <i class="bi bi-person-vcard"></i>
                                    </a>
                                    <button class="btn btn-sm btn-outline-danger ms-1" onclick="excluirTreino(<?= $row['treino_id'] ?>)">
                                        <i class="bi bi-trash"></i>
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

<div class="modal fade" id="modalNovoTreinamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl"> <form action="processar_treinamento.php" method="POST" class="modal-content border-0">
            <div class="modal-header text-white" style="background-color: var(--primary-color);">
                <h5 class="modal-title fw-bold"><i class="bi bi-shield-check me-2"></i>Registrar Capacitações SESMT</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">MATRÍCULA</label>
                        <input type="text" name="matricula" class="form-control input_mat_trigger" required>
                        <div id="nome_colab_loader" class="small mt-1 fw-bold text-primary" style="min-height: 20px;"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">CATEGORIA CNH</label>
                        <select name="cnh_categoria" class="form-select">
                            <option value="">N/A</option>
                            <option value="A">A</option><option value="B">B</option><option value="AB">AB</option>
                            <option value="C">C</option><option value="D">D</option><option value="E">E</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">VALIDADE CNH</label>
                        <input type="date" name="venc_cnh" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-danger">VAL. CREDENCIAL</label>
                        <input type="date" name="venc_credencial" class="form-control border-danger" required>
                    </div>
                </div>

                <hr>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i>LISTA DE CURSOS</h6>
                    <button type="button" id="btnAdicionarCurso" class="btn btn-sm btn-success fw-bold">
                        <i class="bi bi-plus-lg me-1"></i> ADICIONAR CURSO
                    </button>
                </div>

                <div id="container-cursos">
                    <div class="row g-2 curso-item border-bottom pb-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label mini-label">TREINAMENTO</label>
                            <select name="nome_treinamento[]" class="form-select form-select-sm" required>
                                <option value="">Selecione...</option>
                                <optgroup label="Normas Regulamentadoras (NRs)">
                                    <option value="NR 01 - Integração ao Ambiente da Mineração">NR 01 - Integração ao Ambiente da Mineração</option>
                                    <option value="NR 06 - Equipamentos de Proteção (EPI)">NR 06 - Equipamentos de Proteção (EPI)</option>
                                    <option value="NR 10 - Segurança em Eletricidade">NR 10 - Segurança em Eletricidade</option>
                                    <option value="NR 11 - Transporte e Movimentação">NR 11 - Transporte e Movimentação</option>
                                    <option value="NR 12 - Máquinas e Equip. - TCM / básico">NR 12 - Máquinas e Equipamentos</option>
                                    <option value="NR 12 - Ferramentas Eletroportáteis - Parafusadeira">NR 12 - Ferramentas Eletroportáteis - Parafusadeira</option>
                                    <option value="NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira">NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira</option>
                                    <option value="NR 22 - Segurança na Mineração">NR 22 - Segurança na Mineração</option>
                                    <option value="NR 34 - Trabalho a Quente">NR 34 - Trabalho a Quente</option>
                                    <option value="NR 35 - Trabalho em Altura">NR 35 - Trabalho em Altura</option>
                                </optgroup>
                                <optgroup label="Capacitações e POPs">
                                    <option value="Direção Defensiva">Direção Defensiva</option>
                                    <option value="Política de Trânsito">Política de Trânsito</option>
                                    <option value="ASO">ASO (Saúde Ocupacional)</option>
                                    <option value="Materiais Perigosos">Materiais Perigosos (HAZMAT)</option>
                                    <option value="Brigada">Brigada de Incêndio</option>
                                    <option value="Bloqueio Energia">Bloqueio de Energias Perigosas</option>
                                    <option value="Ferramental">Manuseio de Ferramental</option>
                                    <option value="PAE">PAE - Plano de Atendimento de Emergência</option>
                                </optgroup>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mini-label">REALIZAÇÃO</label>
                            <input type="date" name="data_treinamento[]" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mini-label">VENCIMENTO</label>
                            <input type="date" name="data_vencimento[]" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mini-label">CARGA H.</label>
                            <input type="text" name="carga_horaria[]" class="form-control form-control-sm" placeholder="08:00h">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 btn-remover-curso" style="display:none;">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary fw-bold">SALVAR NO PRONTUÁRIO</button>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    // 1. Busca automática do nome do colaborador
    $('.input_mat_trigger').on('change', function() {
        let mat = $(this).val();
        if(mat.length > 0) {
            $.getJSON('../almoxarifado/buscar_dados.php?acao=usuario&matricula=' + mat, function(data) {
                if(data.nome) {
                    $('#nome_colab_loader').html('<i class="bi bi-check-circle-fill text-success"></i> ' + data.nome);
                } else {
                    $('#nome_colab_loader').html('<i class="bi bi-exclamation-triangle text-danger"></i> Não localizado!');
                    $('.input_mat_trigger').val('').focus();
                }
            });
        }
    });

    // 2. Lógica de Adicionar Múltiplos Cursos
    $('#btnAdicionarCurso').on('click', function() {
        const container = $('#container-cursos');
        // Clona a primeira linha
        const novaLinha = container.find('.curso-item').first().clone();
        
        // Limpa os valores
        novaLinha.find('input').val('');
        novaLinha.find('select').val('');
        
        // Mostra o botão remover e remove IDs para evitar duplicidade
        novaLinha.find('.btn-remover-curso').show();
        
        // Adiciona ao container
        container.append(novaLinha);
    });

    // 3. Lógica de Remover Curso (Delegada para funcionar em elementos novos)
    $(document).on('click', '.btn-remover-curso', function() {
        $(this).closest('.curso-item').remove();
    });

    // 4. Auto-preenchimento de validades (+1 ano) - Reativo para todas as linhas
    $(document).on('change', 'input[name="data_treinamento[]"]', function() {
        let dataInput = new Date($(this).val());
        if(!isNaN(dataInput.getTime())) {
            let dataVence = new Date(dataInput);
            dataVence.setFullYear(dataVence.getFullYear() + 1);
            
            // Converte para formato YYYY-MM-DD para o input date
            let dataFormatada = dataVence.toISOString().split('T')[0];
            
            // Preenche o vencimento apenas desta linha
            $(this).closest('.curso-item').find('input[name="data_vencimento[]"]').val(dataFormatada);
        }
    });

    // 5. Filtro da Tabela
    $("#filtroMatriz").on("keyup", function() {
        var value = $(this).val().toLowerCase();
        $("#corpoMatriz tr").filter(function() {
            $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
        });
    });
});

function excluirTreino(id) {
    if(confirm('Remover este registro permanentemente?')) {
        window.location.href = 'processar_treinamento.php?excluir=' + id;
    }
}
</script>
</body>
</html>
