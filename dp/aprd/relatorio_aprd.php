<?php
require_once('../../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../../cfg/config.php');

// Busca todas as APRDs, ordenadas da mais recente para a mais antiga
$result = $conn->query(
    'SELECT id, analise_json, data_cadastro
     FROM aprd_analises
     ORDER BY data_cadastro DESC'
);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Agrupa não conformidades de um JSON de análise por critério
function extrairNaoConformes(array $analise): array {
    $itens = $analise['itens'] ?? [];
    $nc    = [];
    foreach ($itens as $item) {
        if (($item['conforme'] ?? false) !== true) {
            $nc[] = $item;
        }
    }
    return $nc;
}

// Rótulos dos critérios
$labels = [
    1 => 'Equipamento × Serviço',
    2 => 'EPIs Obrigatórios',
    3 => 'Participantes e Liberação',
    4 => 'Assinação das Seções',
    5 => 'Riscos e Prevenções',
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plus Mineral | Não conformidades APRD</title>
    <meta name="description" content="Relatório consolidado de não conformidades das APRDs analisadas — Plus Mineral.">
    <link rel="icon" type="image/png" href="../../img/Plusmineral.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        :root {
            --aprd-teal: #087f8c;
            --aprd-ink:  #17324d;
            --aprd-bg:   #eef3f4;
        }
        body              { background: var(--aprd-bg); color: var(--aprd-ink); }
        .aprd-brand       { color: var(--aprd-teal); letter-spacing: .04em; }
        .aprd-panel       { border: 0; border-top: 4px solid var(--aprd-teal); border-radius: 12px; box-shadow: 0 6px 22px rgba(23,50,77,.11); }

        /* Linha de sumário da APRD */
        .aprd-row         { cursor: pointer; }
        .aprd-row:hover   { background: #e6f3f5; }

        /* Accordion de detalhes */
        .nc-detail        { background: #f8fdfd; border-left: 3px solid var(--aprd-teal); padding: 14px 16px; margin-top: 8px; border-radius: 0 8px 8px 0; }
        .nc-item          { padding: 6px 0; border-bottom: 1px solid #dde9ea; font-size: .875rem; }
        .nc-item:last-child { border-bottom: 0; }

        /* Filtro de data */
        #filtroData       { max-width: 200px; }

        /* Score colorido */
        .score-pill       { font-size: .85rem; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
        .score-ok         { background: #d1fae5; color: #065f46; }
        .score-med        { background: #fef3c7; color: #92400e; }
        .score-low        { background: #fee2e2; color: #991b1b; }

        /* Totalizador */
        .stat-card        { border-radius: 12px; border: 0; box-shadow: 0 3px 12px rgba(23,50,77,.09); }

        /* Critério badge */
        .badge-crit       { background: #e0f2f5; color: #087f8c; font-size: .75rem; font-weight: 600; padding: 3px 8px; border-radius: 20px; }
    </style>
</head>
<body>
<main class="container py-4 py-lg-5">

    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small text-uppercase fw-bold aprd-brand">Segurança do Trabalho</div>
            <h1 class="h2 fw-bold mb-1">Não conformidades das APRDs</h1>
            <p class="text-muted mb-0">Histórico consolidado das auditorias realizadas, enumeradas por Data / Início / Término.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Nova análise
            </a>
            <a href="../gestao_dp.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
        </div>
    </div>

    <?php
    // ── Totalizadores ────────────────────────────────────────────────────────
    $totalAPRDs   = 0;
    $totalNC      = 0;
    $totalConformes = 0;
    $rows_cache   = [];

    if ($result && $result->num_rows) {
        while ($row = $result->fetch_assoc()) {
            $a    = json_decode($row['analise_json'], true) ?: [];
            $nc   = extrairNaoConformes($a);
            $rows_cache[] = ['row' => $row, 'analise' => $a, 'nc' => $nc];
            $totalAPRDs++;
            $totalNC += count($nc);
            if (count($nc) === 0) $totalConformes++;
        }
    }
    ?>

    <!-- Cards de totais -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card stat-card text-center p-3">
                <div class="fs-2 fw-bold aprd-brand"><?= $totalAPRDs ?></div>
                <div class="small text-muted">APRDs analisadas</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card text-center p-3">
                <div class="fs-2 fw-bold text-danger"><?= $totalNC ?></div>
                <div class="small text-muted">Não conformidades</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card text-center p-3">
                <div class="fs-2 fw-bold text-success"><?= $totalConformes ?></div>
                <div class="small text-muted">APRDs conformes</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card text-center p-3">
                <div class="fs-2 fw-bold text-warning">
                    <?= $totalAPRDs > 0 ? round(($totalConformes / $totalAPRDs) * 100) : 0 ?>%
                </div>
                <div class="small text-muted">Taxa de conformidade</div>
            </div>
        </div>
    </div>

    <!-- Filtro de data -->
    <div class="d-flex align-items-center gap-2 mb-3">
        <i class="bi bi-funnel text-muted"></i>
        <input type="date" id="filtroData" class="form-control form-control-sm" title="Filtrar por data de cadastro">
        <button class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('filtroData').value='';filtrar()">
            Limpar filtro
        </button>
    </div>

    <!-- Tabela principal -->
    <div class="card aprd-panel">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tabelaAPRD">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:1%">#</th>
                            <th>Data APRD</th>
                            <th>Início</th>
                            <th>Término</th>
                            <th>Empresa / Serviço</th>
                            <th>Score</th>
                            <th class="text-center">Não conformidades</th>
                            <th>Cadastrada em</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($rows_cache)): ?>
                        <?php $seq = 1; foreach ($rows_cache as $entry): ?>
                            <?php
                            $row     = $entry['row'];
                            $a       = $entry['analise'];
                            $nc      = $entry['nc'];
                            $ncCount = count($nc);
                            $score   = (int)($a['score'] ?? 0);
                            $scoreCls = $score >= 80 ? 'score-ok' : ($score >= 50 ? 'score-med' : 'score-low');
                            $detailId = 'detail-' . (int)$row['id'];
                            $dataStr  = date('Ymd', strtotime($row['data_cadastro'])); // para filtro JS
                            ?>
                            <!-- Linha principal da APRD -->
                            <tr
                                class="aprd-row"
                                data-date="<?= $dataStr ?>"
                                onclick="toggleDetail('<?= $detailId ?>')"
                                title="Clique para ver / ocultar as não conformidades"
                            >
                                <td class="text-muted small"><?= $seq++ ?></td>
                                <td><strong><?= e($a['data'] ?? 'N.I.') ?></strong></td>
                                <td><?= e($a['inicio'] ?? '—') ?></td>
                                <td><?= e($a['termino'] ?? '—') ?></td>
                                <td>
                                    <div><?= e($a['empresa'] ?? '—') ?></div>
                                    <small class="text-muted"><?= e(mb_strimwidth($a['servico'] ?? '', 0, 60, '…')) ?></small>
                                </td>
                                <td>
                                    <span class="score-pill <?= $scoreCls ?>"><?= $score ?>/100</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $ncCount ? 'text-bg-danger' : 'text-bg-success' ?> fs-6">
                                        <?= $ncCount ?>
                                    </span>
                                </td>
                                <td><small><?= e(date('d/m/Y H:i', strtotime($row['data_cadastro']))) ?></small></td>
                                <td>
                                    <a
                                        class="btn btn-sm btn-outline-primary"
                                        href="visualizar_aprd.php?id=<?= (int)$row['id'] ?>"
                                        onclick="event.stopPropagation()"
                                    >
                                        <i class="bi bi-eye me-1"></i>Ver
                                    </a>
                                </td>
                            </tr>

                            <!-- Linha de detalhes (accordion) -->
                            <tr id="<?= $detailId ?>" class="d-none">
                                <td colspan="9" class="p-0">
                                    <div class="nc-detail">
                                        <?php if ($ncCount === 0): ?>
                                            <div class="text-success fw-semibold">
                                                <i class="bi bi-check-circle-fill me-1"></i>
                                                Nenhuma não conformidade identificada nesta APRD.
                                            </div>
                                        <?php else: ?>
                                            <div class="fw-semibold mb-2 text-danger">
                                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                                <?= $ncCount ?> não conformidade(s):
                                            </div>
                                            <?php
                                            // Agrupa por critério
                                            $porCriterio = [];
                                            foreach ($nc as $item) {
                                                $c = (int)($item['criterio'] ?? 0);
                                                $porCriterio[$c][] = $item;
                                            }
                                            ksort($porCriterio);
                                            foreach ($porCriterio as $crit => $items):
                                            ?>
                                                <div class="mb-2">
                                                    <span class="badge-crit">
                                                        Critério <?= $crit ?> — <?= e($labels[$crit] ?? 'Geral') ?>
                                                    </span>
                                                    <?php foreach ($items as $item): ?>
                                                        <div class="nc-item">
                                                            <i class="bi bi-x-circle-fill text-danger me-1"></i>
                                                            <strong><?= e($item['verificacao'] ?? '') ?></strong>
                                                            <?php if (!empty($item['evidencia'])): ?>
                                                                — <span class="text-muted"><?= e($item['evidencia']) ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox display-4 d-block mb-2 opacity-25"></i>
                                Nenhuma APRD analisada ainda.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div><!-- /table-responsive -->
        </div>
    </div>

</main>

<script>
    // Expande / colapsa o detalhe de não conformidades
    function toggleDetail(id) {
        const el = document.getElementById(id);
        if (el) el.classList.toggle('d-none');
    }

    // Filtro por data de cadastro
    const filtroEl = document.getElementById('filtroData');
    filtroEl.addEventListener('input', filtrar);

    function filtrar() {
        const val  = filtroEl.value.replace(/-/g, ''); // YYYYMMDD → remove hífens
        const rows = document.querySelectorAll('#tabelaAPRD tbody tr[data-date]');
        rows.forEach(tr => {
            const date = tr.dataset.date || '';
            // Se nada digitado, mostra tudo
            if (!val || date.startsWith(val.replace(/-/g, ''))) {
                tr.classList.remove('d-none');
            } else {
                tr.classList.add('d-none');
                // Esconde também a linha de detalhe correspondente
                const detailId = tr.getAttribute('onclick')?.match(/'([^']+)'/)?.[1];
                if (detailId) {
                    const det = document.getElementById(detailId);
                    if (det) det.classList.add('d-none');
                }
            }
        });
    }
</script>
</body>
</html>