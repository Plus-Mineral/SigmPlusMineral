<?php
require_once('../../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../../cfg/config.php');

$id   = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare('SELECT relatorio_html, analise_json, data_cadastro FROM aprd_analises WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$row  = $stmt->get_result()->fetch_assoc();

if (!$row) {
    http_response_code(404);
    exit('Relatório não encontrado.');
}

$analise   = json_decode($row['analise_json'], true) ?: [];
$cadastro  = date('d/m/Y \à\s H:i', strtotime($row['data_cadastro']));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plus Mineral | Relatório APRD <?= htmlspecialchars($analise['data'] ?? '', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/png" href="../../img/Plusmineral.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        :root { --aprd-teal: #087f8c; --aprd-ink: #17324d; }
        body    { background: #eef3f4; color: var(--aprd-ink); }
        .aprd-brand { color: var(--aprd-teal); }
        .rel-panel  { border: 0; border-top: 4px solid var(--aprd-teal); border-radius: 12px;
                      box-shadow: 0 6px 22px rgba(23,50,77,.12); }
        /* Iframe que ocupa a altura total do relatório gerado */
        #iframeRelatorio {
            width: 100%;
            min-height: 80vh;
            border: 0;
            border-radius: 0 0 12px 12px;
            display: block;
        }
    </style>
</head>
<body>
<main class="container py-4 py-lg-5">

    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small text-uppercase fw-bold aprd-brand">Segurança do Trabalho</div>
            <h1 class="h3 fw-bold mb-0">
                Relatório APRD —
                <?= htmlspecialchars($analise['data'] ?? 'Data N.I.', ENT_QUOTES, 'UTF-8') ?>
                <span class="text-muted fw-normal">
                    (<?= htmlspecialchars($analise['inicio'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                    –
                    <?= htmlspecialchars($analise['termino'] ?? '—', ENT_QUOTES, 'UTF-8') ?>)
                </span>
            </h1>
            <p class="text-muted mb-0 small">Cadastrado em <?= htmlspecialchars($cadastro, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="relatorio_aprd.php" class="btn btn-outline-dark">
                <i class="bi bi-clipboard-data me-1"></i> Todos os relatórios
            </a>
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-plus-lg me-1"></i> Nova análise
            </a>
        </div>
    </div>

    <!-- Relatório -->
    <div class="card rel-panel p-0 overflow-hidden">
        <iframe
            id="iframeRelatorio"
            title="Relatório de auditoria APRD"
            srcdoc="<?= htmlspecialchars($row['relatorio_html'], ENT_QUOTES, 'UTF-8') ?>"
        ></iframe>
    </div>

</main>

<script>
    // Ajusta a altura do iframe dinamicamente ao conteúdo
    const iframe = document.getElementById('iframeRelatorio');
    iframe.addEventListener('load', () => {
        try {
            const h = iframe.contentDocument.body.scrollHeight;
            if (h > 400) iframe.style.height = h + 40 + 'px';
        } catch (_) { /* cross-origin fallback — mantém min-height */ }
    });
</script>
</body>
</html>