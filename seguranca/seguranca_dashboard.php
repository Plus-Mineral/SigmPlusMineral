<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

/**
 * 1. LÓGICA DE DADOS (MATRIZ DE TREINAMENTOS)
 * Agrupada por funcionário
 */
$filtro = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u.') : "";
$sql = "SELECT u.matricula, u.nome_completo, u.setor, u.status_conta,
               GROUP_CONCAT(CONCAT(t.nome_treinamento, ' (Venc: ', DATE_FORMAT(t.data_vencimento, '%d/%m/%Y'), ', Carga: ', t.carga_horaria, CASE WHEN t.bloqueia_credencial = 1 THEN ' - BLOQUEIA CREDENCIAL' ELSE '' END, ')') ORDER BY t.data_vencimento SEPARATOR '<br>') as treinamentos,
               t.cnh_categoria, t.venc_cnh,
               -- Calcula vencimento da credencial baseado no primeiro treinamento que bloqueia credencial
               (SELECT MIN(st.data_vencimento) FROM seguranca_treinamentos st
                WHERE st.matricula = u.matricula AND st.bloqueia_credencial = 1) as venc_credencial,
               MIN(CASE WHEN t.bloqueia_credencial = 1 THEN DATEDIFF(t.data_vencimento, CURDATE()) ELSE NULL END) as min_dias_para_vencer,
               DATEDIFF((SELECT MIN(st.data_vencimento) FROM seguranca_treinamentos st
                        WHERE st.matricula = u.matricula AND st.bloqueia_credencial = 1), CURDATE()) as dias_credencial
        FROM usuarios u
        LEFT JOIN seguranca_treinamentos t ON u.matricula = t.matricula
         WHERE 1=1
        GROUP BY u.matricula
        ORDER BY u.status_conta ASC, u.nome_completo ASC";

$dados = $conn->query($sql);

// Contador de Bloqueados (Vencidos em Treinamento que bloqueia credencial OU Credencial vencida)
$sql_vencidos = "SELECT COUNT(DISTINCT matricula) as total FROM seguranca_treinamentos 
                 WHERE (bloqueia_credencial = 1 AND data_vencimento < CURDATE()) 
                 OR (matricula IN (SELECT st.matricula FROM seguranca_treinamentos st WHERE st.bloqueia_credencial = 1 GROUP BY st.matricula HAVING MIN(st.data_vencimento) < CURDATE()))";
$total_vencidos = $conn->query($sql_vencidos)->fetch_assoc()['total'] ?? 0;

// Cálculo de Horas Totais
$sql_horas = "SELECT SUM(TIME_TO_SEC(REPLACE(carga_horaria, 'h', ''))) as total_segundos FROM seguranca_treinamentos";
$res_horas = $conn->query($sql_horas)->fetch_assoc();
$total_segundos = $res_horas['total_segundos'] ?? 0;
$total_horas_formatado = floor($total_segundos / 3600);


// Contadores de Colaboradores
$total_ativos = $conn->query("SELECT COUNT(*) FROM usuarios WHERE status_conta = 'Ativo'")->fetch_row()[0];
$total_inativos = $conn->query("SELECT COUNT(*) FROM usuarios WHERE status_conta != 'Ativo'")->fetch_row()[0];

// Verificar credenciais que vencem em 30 dias (apenas colaboradores ativos)
$sql_alerta_credencial = "SELECT u.matricula, u.nome_completo, t.venc_credencial, 
                         DATEDIFF(t.venc_credencial, CURDATE()) as dias_restantes
                         FROM usuarios u
                         INNER JOIN seguranca_treinamentos t ON u.matricula = t.matricula
                         WHERE u.status_conta = 'Ativo' 
                         AND t.venc_credencial BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                         GROUP BY u.matricula
                         ORDER BY t.venc_credencial ASC";
$result_alerta = $conn->query($sql_alerta_credencial);
$alertas_credencial = [];
while ($row = $result_alerta->fetch_assoc()) {
    $alertas_credencial[] = $row;
}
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
        .status-critico { background-color: #b02a37; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }
        .status-ok { background-color: #198754; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; }
        .table-compact td, .table-compact th { padding: 0.5rem; font-size: 0.85rem; border: 1px solid #dee2e6; vertical-align: middle; }
        .table-matriz thead { background-color: var(--primary-color); color: white; }
		.mini-label { font-size: 0.7rem; font-weight: bold; text-transform: uppercase; margin-bottom: 2px; }
        .secao-ativos { border-top: 3px solid #198754; }
        .secao-inativos { border-top: 3px solid #6c757d; }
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

    <?php if(!empty($alertas_credencial)): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <h6 class="alert-heading mb-2">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>ALERTA: Credenciais Próximas do Vencimento</strong>
            </h6>
            <p class="mb-2">As seguintes credenciais de colaboradores ativos vencerão nos próximos 30 dias:</p>
            <ul class="mb-0">
                <?php foreach($alertas_credencial as $alerta): ?>
                    <li>
                        <strong><?php echo htmlspecialchars($alerta['nome_completo']); ?></strong> 
                        (Matrícula: <?php echo htmlspecialchars($alerta['matricula']); ?>) - 
                        Vence em: <strong><?php echo date('d/m/Y', strtotime($alerta['venc_credencial'])); ?></strong>
                        (<?php echo $alerta['dias_restantes']; ?> dias restantes)
                    </li>
                <?php endforeach; ?>
            </ul>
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
            <div class="card card-stats border-0 shadow-sm" style="border-left-color: #6c757d;">
                <div class="card-body">
                    <h6 class="text-muted small fw-bold text-uppercase">Inativos</h6>
                    <h3 class="fw-bold text-secondary mb-0"><?= $total_inativos ?></h3>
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
                            <th>Capacitações (NR/POP)</th>
                            <th>CNH / Categ.</th>
                            <th>Venc. CNH</th>
                            <th>Venc. Credencial</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody id="corpoMatriz">
                        <?php 
                        $current_status = '';
                        while($row = $dados->fetch_assoc()): 
                            $vencido_cnh = (!empty($row['venc_cnh']) && strtotime($row['venc_cnh']) < time());
                            $vencido_cred = (!empty($row['venc_credencial']) && strtotime($row['venc_credencial']) < time());
                            $min_dias_treino = $row['min_dias_para_vencer'];
                            $dias_cred = $row['dias_credencial'];
                            $status_atual = $row['status_conta'];
                            
                            if ($status_atual != $current_status) {
                                $current_status = $status_atual;
                                $secao_class = ($status_atual == 'Ativo') ? 'secao-ativos' : 'secao-inativos';
                                echo "<tr class='$secao_class'><td colspan='8' class='text-center fw-bold bg-light'>" . strtoupper($status_atual == 'Ativo' ? 'Colaboradores Ativos' : 'Colaboradores Inativos') . "</td></tr>";
                            }
                        ?>
                        <tr class="text-center">
                            <td class="fw-bold"><?= $row['matricula'] ?></td>
                            <td class="text-start">
                                <div class="fw-bold"><?= $row['nome_completo'] ?></div>
                                <div class="text-muted" style="font-size: 0.7rem;"><?= $row['setor'] ?></div>
                            </td>
                            <td class="text-start"><?= $row['treinamentos'] ? $row['treinamentos'] : '-' ?></td>
                            <td><?= !empty($row['cnh_categoria']) ? "CAT: " . $row['cnh_categoria'] : '-' ?></td>
                            <td class="<?= $vencido_cnh ? 'text-danger fw-bold' : '' ?>">
                                <?= !empty($row['venc_cnh']) ? date('d/m/Y', strtotime($row['venc_cnh'])) : '-' ?>
                            </td>
                            <td class="fw-bold <?= $vencido_cred ? 'text-danger' : 'text-primary' ?>">
                                <?= !empty($row['venc_credencial']) ? date('d/m/Y', strtotime($row['venc_credencial'])) : '-' ?>
                            </td>
                            <td>
                                <?php 
                                if($vencido_cred || ($min_dias_treino !== null && $min_dias_treino < 0)) {
                                    echo '<span class="status-vencido">BLOQUEADO</span>';
                                } elseif(($dias_cred <= 15) || ($min_dias_treino !== null && $min_dias_treino <= 15)) {
                                    echo '<span class="status-critico">CRÍTICO</span>';
                                } elseif(($dias_cred <= 30) || ($min_dias_treino !== null && $min_dias_treino <= 30)) {
                                    echo '<span class="status-alerta">RENOVAR</span>';
                                } else {
                                    echo '<span class="status-ok">EM DIA</span>';
                                }
                                ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <button class="btn btn-sm btn-warning" onclick="editarTreinos('<?= $row['matricula'] ?>')" title="Editar Treinamentos">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="gerar_credencial.php?matricula=<?= $row['matricula'] ?>" class="btn btn-sm btn-dark" title="Credencial">
                                        <i class="bi bi-person-vcard"></i>
                                    </a>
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
                        <div class="col-md-2">
                            <label class="form-label mini-label">BLOQUEIA CRED.</label>
                            <div class="form-check form-switch">
                                <input type="hidden" name="bloqueia_credencial[]" value="0">
                                <input type="checkbox" name="bloqueia_credencial[]" class="form-check-input bloqueia-credencial" value="1">
                            </div>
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

<div class="modal fade" id="modalEditarTreinamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form action="processar_treinamento.php" method="POST" class="modal-content border-0">
            <div class="modal-header text-white" style="background-color: var(--primary-color);">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Editar Capacitações SESMT</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="editar_matricula" id="editar_matricula">
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">MATRÍCULA</label>
                        <input type="text" id="editar_matricula_display" class="form-control" readonly>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">CATEGORIA CNH</label>
                        <select name="cnh_categoria" id="editar_cnh_categoria" class="form-select">
                            <option value="">N/A</option>
                            <option value="A">A</option><option value="B">B</option><option value="AB">AB</option>
                            <option value="C">C</option><option value="D">D</option><option value="E">E</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">VALIDADE CNH</label>
                        <input type="date" name="venc_cnh" id="editar_venc_cnh" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-danger">VAL. CREDENCIAL</label>
                        <input type="date" name="venc_credencial" id="editar_venc_credencial" class="form-control border-danger" required>
                    </div>
                </div>

                <hr>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i>LISTA DE CURSOS</h6>
                    <button type="button" id="btnAdicionarCursoEditar" class="btn btn-sm btn-success fw-bold">
                        <i class="bi bi-plus-lg me-1"></i> ADICIONAR CURSO
                    </button>
                </div>

                <div id="container-cursos-editar">
                    <!-- Cursos serão carregados aqui -->
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" name="editar" class="btn btn-primary fw-bold">ATUALIZAR PRONTUÁRIO</button>
            </div>
        </form>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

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
    
    // Função unificada para atualizar a validade da credencial em tempo real
function calcularValidadeCredencialDinamica(containerSelector, targetInputSelector) {
    let datasVencimento = [];

    // Percorre cada linha de curso no container específico (Novo ou Edição)
    $(containerSelector + ' .curso-item').each(function() {
        const isBloqueador = $(this).find('.bloqueia-credencial').is(':checked');
        const dataVenc = $(this).find('input[name^="data_vencimento"]').val();

        // Só considera se o checkbox estiver marcado e houver uma data preenchida
        if (isBloqueador && dataVenc) {
            datasVencimento.push(dataVenc);
        }
    });

    if (datasVencimento.length > 0) {
        // Ordena as strings de data (formato YYYY-MM-DD permite ordenação direta)
        datasVencimento.sort();
        // Define o valor do input principal com a menor data (índice 0)
        $(targetInputSelector).val(datasVencimento[0]);
    } else {
        // Opcional: Limpa o campo se nada estiver marcado para bloquear
        $(targetInputSelector).val('');
    }
}

// Eventos para o Modal de NOVO TREINAMENTO
$(document).on('change', '#container-cursos .bloqueia-credencial, #container-cursos input[name^="data_vencimento"]', function() {
    calcularValidadeCredencialDinamica('#container-cursos', 'input[name="venc_credencial"]');
});

// Eventos para o Modal de EDIÇÃO
$(document).on('change', '#container-cursos-editar .bloqueia-credencial, #container-cursos-editar input[name^="data_vencimento"]', function() {
    calcularValidadeCredencialDinamica('#container-cursos-editar', '#editar_venc_credencial');
});

// Gatilho adicional: Quando um curso é removido, recalcula automaticamente
$(document).on('click', '.btn-remover-curso', function() {
    // Timeout pequeno para esperar o elemento ser removido do DOM antes de contar
    setTimeout(() => {
        calcularValidadeCredencialDinamica('#container-cursos', 'input[name="venc_credencial"]');
        calcularValidadeCredencialDinamica('#container-cursos-editar', '#editar_venc_credencial');
    }, 50);
});

    // 2. Lógica de Adicionar Múltiplos Cursos
    $('#btnAdicionarCurso').on('click', function() {
        const container = $('#container-cursos');
        // Clona a primeira linha
        const novaLinha = container.find('.curso-item').first().clone();
        
        // Limpa os valores, mantendo hidden de bloqueia_credencial em 0
        novaLinha.find('input:not([type="hidden"])').val('');
        novaLinha.find('input[type="checkbox"]').prop('checked', false);
        novaLinha.find('input[type="hidden"][name^="bloqueia_credencial"]').val('0');
        
        // Mostra o botão remover e remove IDs para evitar duplicidade
        novaLinha.find('.btn-remover-curso').show();
        
        // Adiciona ao container
        container.append(novaLinha);
        atualizarNomesCursos('#container-cursos');
    });

    // 3. Lógica de Remover Curso (Delegada para funcionar em elementos novos)
    $(document).on('click', '.btn-remover-curso', function() {
        $(this).closest('.curso-item').remove();
        atualizarNomesCursos('#container-cursos');
        atualizarNomesCursos('#container-cursos-editar');
    });

    // 4. Auto-preenchimento de validades (+1 ano) - Reativo para todas as linhas
    $(document).on('change', 'input[name^="data_treinamento"]', function() {
        let dataInput = new Date($(this).val());
        if(!isNaN(dataInput.getTime())) {
            let dataVence = new Date(dataInput);
            dataVence.setFullYear(dataVence.getFullYear() + 1);
            
            // Converte para formato YYYY-MM-DD para o input date
            let dataFormatada = dataVence.toISOString().split('T')[0];
            
            // Preenche o vencimento apenas desta linha
            $(this).closest('.curso-item').find('input[name^="data_vencimento"]').val(dataFormatada);
        }
    });

    // 4.1. Lógica para calcular validade da credencial baseada no primeiro treinamento que bloqueia
    function atualizarValidadeCredencial() {
        let treinamentosBloqueadores = [];
        
        // Percorre todas as linhas de treinamento
        $('.curso-item').each(function() {
            let checkbox = $(this).find('input[name^="bloqueia_credencial"]');
            let dataVencimento = $(this).find('input[name^="data_vencimento"]').val();
            
            if (checkbox.is(':checked') && dataVencimento) {
                treinamentosBloqueadores.push(dataVencimento);
            }
        });
        
        // Ordena as datas e pega a primeira (mais próxima)
        if (treinamentosBloqueadores.length > 0) {
            treinamentosBloqueadores.sort();
            $('input[name="venc_credencial"]').val(treinamentosBloqueadores[0]);
        }
    }

    // Atualiza quando checkbox é alterado ou data de vencimento muda
    $(document).on('change', 'input[name^="bloqueia_credencial"], input[name^="data_vencimento"]', atualizarValidadeCredencial);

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

function editarTreinos(matricula) {
    $('#editar_matricula').val(matricula);
    $('#editar_matricula_display').val(matricula);
    
    // Carregar dados do colaborador
    $.getJSON('../almoxarifado/buscar_dados.php?acao=usuario&matricula=' + matricula, function(data) {
        if(data.nome) {
            $('#editar_matricula_display').val(matricula + ' - ' + data.nome);
        }
    });
    
    // Carregar treinamentos existentes
    $.getJSON('buscar_treinamentos.php?matricula=' + matricula, function(data) {
        $('#container-cursos-editar').empty();
        console.log('Dados recebidos:', data);
        if(data.treinamentos && data.treinamentos.length > 0) {
            data.treinamentos.forEach(function(treino, index) {
                console.log('Adicionando treinamento ' + index + ':', treino);
                adicionarCursoEditar(treino);
            });
        } else {
            adicionarCursoEditar(); // Adiciona um vazio se não houver
        }
        $('#editar_cnh_categoria').val(data.cnh_categoria || '');
        $('#editar_venc_cnh').val(data.venc_cnh || '');
        $('#editar_venc_credencial').val(data.venc_credencial || '');
        atualizarNomesCursos('#container-cursos-editar');
    });
    
    $('#modalEditarTreinamento').modal('show');
}

function adicionarCursoEditar(treino = null) {
    const container = $('#container-cursos-editar');
    const novaLinha = `
        <div class="row g-2 curso-item border-bottom pb-3 mb-3">
            <input type="hidden" name="treino_id[]" value="${treino ? treino.id : ''}">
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
                <input type="date" name="data_treinamento[]" class="form-control form-control-sm" value="${treino ? treino.data_treinamento : ''}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label mini-label">VENCIMENTO</label>
                <input type="date" name="data_vencimento[]" class="form-control form-control-sm" value="${treino ? treino.data_vencimento : ''}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label mini-label">CARGA H.</label>
                <input type="text" name="carga_horaria[]" class="form-control form-control-sm" value="${treino ? treino.carga_horaria : ''}" placeholder="08:00h">
            </div>
            <div class="col-md-2">
                <label class="form-label mini-label">BLOQUEIA CRED.</label>
                <div class="form-check form-switch">
                    <input type="hidden" name="bloqueia_credencial[]" value="0">
                    <input type="checkbox" name="bloqueia_credencial[]" class="form-check-input bloqueia-credencial" value="1" ${treino && treino.bloqueia_credencial == 1 ? 'checked' : ''}>
                </div>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="button" class="btn btn-sm btn-outline-danger w-100 btn-remover-curso" style="display:${treino ? 'block' : 'none'};">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        </div>`;
    container.append(novaLinha);
    atualizarNomesCursos('#container-cursos-editar');
    
    // Selecionar o valor correto se houver
    if(treino) {
        const $lastRow = container.find('.curso-item').last();
        $lastRow.find('select[name^="nome_treinamento"]').val(treino.nome_treinamento);
        $lastRow.find('input[name^="data_treinamento"]').val(treino.data_treinamento);
        $lastRow.find('input[name^="data_vencimento"]').val(treino.data_vencimento);
        $lastRow.find('input[name^="carga_horaria"]').val(treino.carga_horaria);
        $lastRow.find('input[name^="bloqueia_credencial"]').prop('checked', treino.bloqueia_credencial == 1);
    }
}

function atualizarNomesCursos(containerSelector) {
    $(containerSelector).find('.curso-item').each(function(index) {
        $(this).attr('data-row-index', index);
        $(this).find('input, select').each(function() {
            const name = $(this).attr('name');
            if (!name) return;

            // Preserve current name base and append new index
            const baseMatch = name.match(/^(.+?)\[\d*\]$/);
            const base = baseMatch ? baseMatch[1] : name.replace(/\[\]$/, '');
            $(this).attr('name', `${base}[${index}]`);
        });
    });
}


// Lógica para adicionar curso no modal de edição
$('#btnAdicionarCursoEditar').on('click', function() {
    adicionarCursoEditar();
});

// Atualiza nomes nas linhas iniciais caso o modal seja reaberto
$('#modalNovoTreinamento').on('show.bs.modal', function() {
    atualizarNomesCursos('#container-cursos');
});
$('#modalEditarTreinamento').on('show.bs.modal', function() {
    atualizarNomesCursos('#container-cursos-editar');
});

// Lógica de remover curso no modal de edição
$(document).on('click', '#container-cursos-editar .btn-remover-curso', function() {
    $(this).closest('.curso-item').remove();
});
</script>
</body>
</html>
