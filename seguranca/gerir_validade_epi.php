<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $msg = '<div class="alert alert-danger">Token inválido.</div>';
    } else {
        $conn->begin_transaction();
        try {
            foreach (($_POST['validade_meses'] ?? []) as $id => $meses) {
                $id = (int)$id;
                $meses_val = $meses !== '' ? (int)$meses : null;
                if ($meses_val !== null && $meses_val <= 0) $meses_val = null;

                // Atualiza validade no produto
                $stmt = $conn->prepare("UPDATE almoxarifado_produtos SET validade_dias = ? WHERE id = ? AND local_setor = 'Segurança do Trabalho'");
                $stmt->bind_param("ii", $meses_val, $id);
                $stmt->execute();
            }

            // Recalcula data_validade_epi de TODOS os EPIs ativos do setor
            $conn->query("
                UPDATE almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON p.id = m.produto_id
                SET m.data_validade_epi = DATE_ADD(DATE(m.data_movimento), INTERVAL p.validade_dias MONTH)
                WHERE m.tipo = 'Saida'
                  AND m.data_devolucao IS NULL
                  AND p.local_setor = 'Segurança do Trabalho'
                  AND p.validade_dias IS NOT NULL
                  AND p.validade_dias > 0
            ");

            // Limpa validade de EPIs ativos cujo produto não tem mais validade configurada
            $conn->query("
                UPDATE almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON p.id = m.produto_id
                SET m.data_validade_epi = NULL
                WHERE m.tipo = 'Saida'
                  AND m.data_devolucao IS NULL
                  AND p.local_setor = 'Segurança do Trabalho'
                  AND (p.validade_dias IS NULL OR p.validade_dias <= 0)
            ");

            $conn->commit();
            $msg = '<div class="alert alert-success">Validades atualizadas! Todos os EPIs ativos foram recalculados.</div>';
        } catch (Exception $e) {
            $conn->rollback();
            $msg = '<div class="alert alert-danger">Erro: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
}

// Produtos do setor
$epis = $conn->query("SELECT id, nome, validade_dias FROM almoxarifado_produtos WHERE local_setor = 'Segurança do Trabalho' AND (status_produto IS NULL OR status_produto != 'excluido') ORDER BY nome ASC");

// Movimentações ativas (apenas para exibição)
$mov_ativo = $conn->query("
    SELECT m.id, m.usuario_matricula, m.data_movimento, m.data_validade_epi,
           p.nome AS produto_nome, p.validade_dias,
           COALESCE(u.nome_completo, 'N/I') AS colaborador_nome
    FROM almoxarifado_movimentacao m
    JOIN almoxarifado_produtos p ON p.id = m.produto_id
    JOIN usuarios u ON u.matricula COLLATE utf8mb4_general_ci = m.usuario_matricula
        AND u.status_conta = 'Ativo'
    WHERE m.tipo = 'Saida'
      AND m.data_devolucao IS NULL
      AND p.local_setor = 'Segurança do Trabalho'
    ORDER BY m.data_validade_epi IS NULL, m.data_validade_epi ASC, p.nome ASC
");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Gerenciar Validade EPI</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #0D1117; color: #F0F4F8; font-family: 'Barlow', sans-serif; padding-bottom: 4rem; }
        .panel { background: #1A2233; border: 1px solid #263248; border-radius: 6px; padding: 2rem; margin-top: 2rem; }
        .panel h2 { font-family: 'Barlow Condensed', sans-serif; color: #C8A96E; text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px solid #C8A96E; padding-bottom: 0.5rem; margin-bottom: 1.5rem; }
        .form-label { color: #8899AA; text-transform: uppercase; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.5px; }
        .form-control { background: rgba(0,0,0,0.2); border: 1px solid #263248; color: #F0F4F8; }
        .form-control:focus { border-color: #C8A96E; box-shadow: none; }
        .btn-ore { background: #C8A96E; color: #0D1117; font-weight: 700; text-transform: uppercase; border: none; padding: 0.6rem 2rem; }
        .btn-ore:hover { background: #A07840; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #263248; color: #8899AA; font-size: 0.65rem; text-transform: uppercase; letter-spacing: 1px; padding: 0.7rem 1rem; text-align: left; white-space: nowrap; }
        td { padding: 0.5rem 1rem; border-bottom: 1px solid rgba(200,169,110,0.08); color: #CDD5E0; font-size: 0.82rem; vertical-align: middle; }
        .qtd-input { width: 100px; text-align: center; }
        .badge-vencido { background: rgba(217,79,79,0.15); color: #F4A0A0; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .badge-valido { background: rgba(61,171,106,0.15); color: #6FD4A0; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .badge-semdata { background: rgba(136,153,170,0.12); color: #8899AA; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .readonly-date { padding: 0.45rem 0.7rem; background: rgba(0,0,0,0.15); border: 1px solid rgba(200,169,110,0.1); border-radius: 4px; color: #CDD5E0; font-size: 0.82rem; display: inline-block; min-width: 130px; text-align: center; }
        .modal-content { background: #1A2233; border: 1px solid #263248; color: #F0F4F8; }
        .modal-header, .modal-footer { border-color: #263248; }
        .modal-title { color: #C8A96E; font-family: 'Barlow Condensed', sans-serif; text-transform: uppercase; letter-spacing: 1px; }
        .btn-close { filter: invert(1); }
        .modal-body { max-height: calc(100vh - 220px); overflow-y: auto; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="container">

    <div class="d-flex justify-content-between align-items-center mt-4 mb-0">
        <h2 style="font-family:'Barlow Condensed',sans-serif;color:#C8A96E;text-transform:uppercase;letter-spacing:1px;margin:0;">
            <i class="bi bi-calendar-range me-2"></i>Gerenciar Validade EPI
        </h2>
        <div class="d-flex gap-2">
            <?php if ($epis && $epis->num_rows > 0): ?>
            <button type="button" class="btn-ore" data-bs-toggle="modal" data-bs-target="#modalValidadeEpi">
                <i class="bi bi-sliders me-2"></i>Configurar validade
            </button>
            <?php endif; ?>
            <a href="seguranca_dashboard.php" class="btn btn-outline-secondary btn-sm">Voltar</a>
        </div>
    </div>

    <?= $msg ?>

    <div class="modal fade" id="modalValidadeEpi" tabindex="-1" aria-labelledby="modalValidadeEpiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="modalValidadeEpiLabel"><i class="bi bi-sliders me-2"></i>Configurar validade (meses) por EPI</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <p class="text-mist small mb-3">Defina em <strong>meses</strong> a validade de cada EPI. Ao salvar, o sistema recalcula automaticamente a data de vencimento de <strong>todos os EPIs ativos</strong> com os funcionários.</p>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:60px;">#</th>
                                        <th>EPI</th>
                                        <th style="width:140px;">Validade (meses)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $i = 1; while ($epi = $epis->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= $i++ ?></td>
                                        <td><?= htmlspecialchars($epi['nome']) ?></td>
                                        <td>
                                            <input type="number" name="validade_meses[<?= $epi['id'] ?>]" class="form-control qtd-input" value="<?= htmlspecialchars($epi['validade_dias'] ?? '') ?>" min="1" placeholder="meses">
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="salvar" class="btn-ore"><i class="bi bi-save me-2"></i>Salvar e recalcular</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="panel">
        <h2><i class="bi bi-people me-2"></i>EPIs ativos com funcionários</h2>
        <p class="text-mist small mb-3">Tabela consultiva — as datas de validade são calculadas automaticamente com base na configuração acima.</p>
		<div class="d-flex align-items-center gap-3 mb-3 flex-wrap">
            <div class="search-wrap">
                <i class="bi bi-search"></i>
                <input type="text" id="filtroMatricula" placeholder="Filtrar por matrícula ou nome..." onkeyup="filtrarTabela()" style="width:100%;background:#263248;border:1px solid rgba(200,169,110,0.15);border-radius:4px;padding:0.5rem 1rem 0.5rem 2rem;font-family:'Barlow',sans-serif;font-size:0.85rem;color:#F0F4F8;outline:none;">
            </div>
            <span class="text-mist small" id="contadorRegistros"></span>
        </div>
        <div class="d-flex justify-content-end mb-2">
            <button class="btn-ore" style="padding:0.35rem 1rem;font-size:0.75rem;" onclick="exportarExcel()"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Exportar XLS</button>
        </div>
        <div class="table-responsive">
            <table id="tabelaEPIs">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Funcionário</th>
                        <th>EPI</th>
                        <th>Data Entrega</th>
                        <th>Validade (meses)</th>
                        <th>Data Validade</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($mov_ativo && $mov_ativo->num_rows > 0): ?>
                        <?php $i = 1; while ($mov = $mov_ativo->fetch_assoc()): 
                            $validade = $mov['data_validade_epi'] ?? '';
                            $hoje = date('Y-m-d');
                            if (!empty($validade) && $validade < $hoje):
                                $status_html = '<span class="badge-vencido"><i class="bi bi-exclamation-triangle"></i> Vencido</span>';
                            elseif (!empty($validade)):
                                $status_html = '<span class="badge-valido"><i class="bi bi-check-circle"></i> Válido</span>';
                            else:
                                $status_html = '<span class="badge-semdata"><i class="bi bi-dash-circle"></i> Sem validade</span>';
                            endif;
                            $meses_label = !empty($mov['validade_dias']) ? $mov['validade_dias'] . ' meses' : '—';
							$mat_esc = htmlspecialchars($mov['usuario_matricula'], ENT_QUOTES);
                            $nome_esc = htmlspecialchars($mov['colaborador_nome'], ENT_QUOTES);
                        ?>
                        <tr data-matricula="<?= strtolower($mat_esc) ?>" data-nome="<?= strtolower($nome_esc) ?>">
                            <td><?= $i++ ?></td>
                            <td><strong><?= $nome_esc ?></strong><br><small class="text-mist">Mat: <?= $mat_esc ?></small></td>
                            <td><?= htmlspecialchars($mov['produto_nome']) ?></td>
                            <td><?= date('d/m/Y', strtotime($mov['data_movimento'])) ?></td>
                            <td><?= $meses_label ?></td>
                            <td><?= !empty($validade) ? date('d/m/Y', strtotime($validade)) : '—' ?></td>
                            <td><?= $status_html ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="text-center text-mist">Nenhum EPI ativo com funcionários no momento.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
function exportarExcel() {
    var tabela = document.getElementById('tabelaEPIs').cloneNode(true);
    // Remove coluna # do clone
    var rows = tabela.querySelectorAll('tr');
    rows.forEach(function(row) {
        var cells = row.querySelectorAll('th, td');
        if (cells.length > 0) cells[0].remove();
    });
    var wb = XLSX.utils.table_to_book(tabela, { sheet: 'EPIs Ativos' });
    XLSX.writeFile(wb, 'epis_ativos_' + new Date().toISOString().slice(0,10) + '.xlsx');
}
function filtrarTabela() {
    var termo = document.getElementById('filtroMatricula').value.toLowerCase().trim();
    var linhas = document.querySelectorAll('#tabelaInspecao tbody tr');
    var visiveis = 0;
    linhas.forEach(function(tr) {
        var mat = (tr.dataset.matricula || '').toLowerCase();
        var nome = (tr.dataset.nome || '').toLowerCase();
        if (!termo || mat.indexOf(termo) !== -1 || nome.indexOf(termo) !== -1) {
            tr.style.display = '';
            visiveis++;
        } else {
            tr.style.display = 'none';
        }
    });
    document.getElementById('contadorRegistros').textContent = visiveis + ' registro(s) exibido(s)';
}
</script>

</body>
</html>
