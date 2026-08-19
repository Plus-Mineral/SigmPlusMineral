<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$mov_ativo = $conn->query("
    SELECT m.id, m.usuario_matricula, m.data_movimento, m.data_validade_epi,
           p.nome AS produto_nome, p.validade_dias,
           COALESCE(u.nome_completo, 'N/I') AS colaborador_nome
    FROM almoxarifado_movimentacao m
    JOIN almoxarifado_produtos p ON p.id = m.produto_id
    LEFT JOIN usuarios u ON u.matricula COLLATE utf8mb4_general_ci = m.usuario_matricula
    WHERE m.tipo = 'Saida'
      AND m.data_devolucao IS NULL
      AND p.local_setor = 'Segurança do Trabalho'
    ORDER BY u.nome_completo ASC, p.nome ASC
");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Inspeção de EPI</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #0D1117; color: #F0F4F8; font-family: 'Barlow', sans-serif; padding-bottom: 4rem; }
        .panel { background: #1A2233; border: 1px solid #263248; border-radius: 6px; padding: 2rem; margin-top: 2rem; }
        .panel h2 { font-family: 'Barlow Condensed', sans-serif; color: #C8A96E; text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px solid #C8A96E; padding-bottom: 0.5rem; margin-bottom: 1.5rem; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #263248; color: #8899AA; font-size: 0.65rem; text-transform: uppercase; letter-spacing: 1px; padding: 0.7rem 1rem; text-align: left; white-space: nowrap; }
        td { padding: 0.5rem 1rem; border-bottom: 1px solid rgba(200,169,110,0.08); color: #CDD5E0; font-size: 0.82rem; vertical-align: middle; }
        .badge-vencido { background: rgba(217,79,79,0.15); color: #F4A0A0; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .badge-valido { background: rgba(61,171,106,0.15); color: #6FD4A0; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .badge-semdata { background: rgba(136,153,170,0.12); color: #8899AA; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 600; }
        .search-wrap { position: relative; min-width: 250px; }
        .search-wrap i { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #8899AA; font-size: 0.85rem; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="container">

    <div class="d-flex justify-content-between align-items-center mt-4 mb-0">
        <h2 style="font-family:'Barlow Condensed',sans-serif;color:#C8A96E;text-transform:uppercase;letter-spacing:1px;margin:0;">
            <i class="bi bi-shield-check me-2"></i>Inspeção de EPI
        </h2>
        <a href="seguranca_dashboard.php" class="btn btn-outline-secondary btn-sm">Voltar</a>
    </div>

    <div class="panel">
        <div class="d-flex align-items-center gap-3 mb-3 flex-wrap">
            <div class="search-wrap">
                <i class="bi bi-search"></i>
                <input type="text" id="filtroMatricula" placeholder="Filtrar por matrícula ou nome..." onkeyup="filtrarTabela()" style="width:100%;background:#263248;border:1px solid rgba(200,169,110,0.15);border-radius:4px;padding:0.5rem 1rem 0.5rem 2rem;font-family:'Barlow',sans-serif;font-size:0.85rem;color:#F0F4F8;outline:none;">
            </div>
            <span class="text-mist small" id="contadorRegistros"></span>
        </div>
        <div class="table-responsive">
            <table id="tabelaInspecao">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Funcionário</th>
                        <th>EPI</th>
                        <th>Data Entrega</th>
                        <th>Validade (meses)</th>
                        <th>Data Validade</th>
                        <th>Status</th>
                        <th style="text-align:center;">Ação</th>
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
                            <td style="text-align:center;white-space:nowrap;">
                                <button class="btn btn-sm btn-success" onclick="inspecionarEPI(<?= $mov['id'] ?>,'<?= $mat_esc ?>')">
                                    <i class="bi bi-check-lg"></i> Inspecionar
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="text-center text-mist">Nenhum EPI ativo com funcionários no momento.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
function formatDate(d) {
    if (!d) return '—';
    var dt = new Date(d);
    if (isNaN(dt.getTime())) return d;
    return dt.toLocaleDateString('pt-BR');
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

function inspecionarEPI(movId, matricula) {
    if (!confirm('Confirmar inspeção: o EPI está em boas condições? A validade será estendida em +6 meses.')) return;
    $.post('processar_epi_inspecao.php', {
        movimentacao_id: movId,
        resultado: 'boa',
        comentario: 'Inspeção via Inspeção de EPI'
    }, function(r) {
        try { var json = typeof r === 'object' ? r : JSON.parse(r); } catch(e) { alert('Resposta inválida'); return; }
        if (json.success) {
            alert('Inspeção registrada! Nova validade: ' + formatDate(json.novo_vencimento));
            location.reload();
        } else {
            alert('Falha: ' + (json.message || 'erro'));
        }
    }).fail(function() {
        alert('Erro de conexão ao registrar inspeção.');
    });
}

document.addEventListener('DOMContentLoaded', function() {
    var linhas = document.querySelectorAll('#tabelaInspecao tbody tr');
    document.getElementById('contadorRegistros').textContent = linhas.length + ' registro(s) exibido(s)';
});
</script>
</body>
</html>
