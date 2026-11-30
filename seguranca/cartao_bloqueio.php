<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$matriculaBusca = isset($_GET['matricula']) && is_string($_GET['matricula'])
    ? trim($_GET['matricula'])
    : '';
$colaborador = null;
$mensagemBusca = '';

if ($matriculaBusca !== '') {
    try {
        $stmt = $conn->prepare(
            "SELECT u.matricula, u.nome_completo, u.setor, u.foto_perfil,
                    sg.nome AS grupo_nome, sg.ges_numero AS grupo_ges_numero
             FROM usuarios u
             LEFT JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
             LEFT JOIN setores_grupos sg ON sg.id = cg.grupo_id
             WHERE u.matricula = ?
             ORDER BY cg.data_vinculo DESC
             LIMIT 1"
        );
        $stmt->bind_param('s', $matriculaBusca);
        $stmt->execute();
        $colaborador = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        if (!$colaborador) {
            $mensagemBusca = 'Nenhum colaborador foi encontrado para esta matrícula.';
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Falha ao consultar colaborador para cartão de bloqueio: ' . $e->getMessage());
        $mensagemBusca = 'Não foi possível consultar o colaborador. Tente novamente ou contate o suporte.';
    }
}

$setorColaborador = '';
$fotoColaborador = '';
if ($colaborador) {
    $setorColaborador = !empty($colaborador['grupo_nome'])
        ? 'GES ' . $colaborador['grupo_ges_numero'] . ' - ' . $colaborador['grupo_nome']
        : (string)($colaborador['setor'] ?? '');
    if (!empty($colaborador['foto_perfil'])) {
        $fotoColaborador = '../perfil/img/' . rawurlencode(basename((string)$colaborador['foto_perfil']));
    }
}

$valoresCartao = [
    'perigo' => isset($_GET['perigo']) && is_string($_GET['perigo']) ? $_GET['perigo'] : 'PERIGO',
    'aviso' => isset($_GET['aviso']) && is_string($_GET['aviso']) ? $_GET['aviso'] : 'NÃO LIGUE',
    'instrucao' => isset($_GET['instrucao']) && is_string($_GET['instrucao'])
        ? $_GET['instrucao']
        : 'ESTOU TRABALHANDO NESTE EQUIPAMENTO',
    'nome' => isset($_GET['nome']) && is_string($_GET['nome'])
        ? $_GET['nome']
        : (string)($colaborador['nome_completo'] ?? ''),
    'matricula_cartao' => isset($_GET['matricula_cartao']) && is_string($_GET['matricula_cartao'])
        ? $_GET['matricula_cartao']
        : (string)($colaborador['matricula'] ?? $matriculaBusca),
    'setor_cartao' => isset($_GET['setor_cartao']) && is_string($_GET['setor_cartao'])
        ? $_GET['setor_cartao']
        : $setorColaborador,
    'aviso_verso' => isset($_GET['aviso_verso']) && is_string($_GET['aviso_verso'])
        ? $_GET['aviso_verso']
        : 'ESTA ETIQUETA E CADEADO SÓ PODEM SER REMOVIDOS PELA PESSOA INDICADA NO VERSO.',
];

$fotoNome = $colaborador['nome_completo'] ?? 'Foto do colaborador';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cartão de bloqueio | Segurança</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root { color-scheme: dark; --ink:#0D1117; --slate:#1A2233; --steel:#263248; --ore:#C8A96E; --mist:#8899AA; --white:#F0F4F8; --red:#e40012; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; padding:1.25rem; background:var(--ink); color:var(--white); font:14px Barlow,sans-serif; }
        .page { width:min(1120px,100%); margin:auto; }
        .top,.panel { background:var(--slate); border:1px solid rgba(200,169,110,.18); border-radius:8px; margin-bottom:1rem; }
        .top { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; padding:1rem 1.2rem; }
        h1,h2,p { margin-top:0; }
        h1 { margin-bottom:.2rem; color:var(--ore); font-size:1.35rem; }
        h2 { margin-bottom:.8rem; font-size:1rem; }
        .muted { color:var(--mist); font-size:.82rem; }
        .panel { padding:1rem 1.2rem; }
        .actions,.search,.editor,.cards { display:flex; gap:.7rem; flex-wrap:wrap; }
        .search { align-items:end; }
        .field { display:flex; flex:1 1 190px; flex-direction:column; gap:.3rem; }
        .field label { color:var(--mist); font-size:.68rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; }
        .field input,.field textarea { width:100%; min-height:38px; padding:.5rem .6rem; color:var(--white); background:var(--steel); border:1px solid rgba(200,169,110,.25); border-radius:4px; font:inherit; }
        .field textarea { min-height:62px; resize:vertical; }
        .btn { display:inline-flex; align-items:center; justify-content:center; gap:.4rem; min-height:38px; padding:.5rem .8rem; border:1px solid rgba(200,169,110,.35); border-radius:4px; color:var(--white); background:transparent; font:600 .82rem Barlow,sans-serif; text-decoration:none; cursor:pointer; }
        .btn.primary { color:var(--ink); background:var(--ore); border-color:var(--ore); }
        .notice { margin:.7rem 0 0; color:#f1bbbb; }
        .cards { justify-content:center; align-items:flex-start; gap:1.2rem; padding:.5rem; }
        .lock-card { position:relative; flex:0 0 54mm; width:54mm; height:86mm; overflow:hidden; border:1px solid #111; border-radius:2mm; color:#111; background:var(--red); box-shadow:0 3px 14px #0005; }
        .front { padding:2mm; }
        .hole { position:absolute; top:2mm; left:2mm; width:3.5mm; height:3.5mm; border:1px solid #111; border-radius:50%; background:#fff; }
        .front-danger { display:flex; align-items:center; justify-content:center; height:14mm; margin-top:3mm; border:1px solid #111; border-radius:2mm; background:#050505; }
        .front-danger span { width:85%; padding:1.1mm; border-radius:50%; background:#f22908; color:#fff; font-size:10pt; font-weight:800; text-align:center; }
        .front-warning { display:flex; align-items:center; justify-content:center; min-height:7mm; margin-top:.6mm; border:1px solid #111; border-radius:1.5mm; background:#fff; font-size:8pt; font-weight:800; }
        .front-middle { display:grid; grid-template-columns:1fr .8fr; gap:1mm; height:26mm; margin-top:.8mm; }
        .work-instruction { display:flex; align-items:center; justify-content:center; padding:1.5mm; border:1px solid #111; border-radius:2mm; background:#fff; font-size:7pt; font-weight:800; line-height:1.35; text-align:center; white-space:pre-line; }
        .employee-photo { width:100%; height:100%; object-fit:cover; border:1px solid #111; background:#eee; }
        .photo-empty { display:grid; place-items:center; padding:1mm; color:#444; background:#eee; font-size:6pt; text-align:center; }
        .identification { position:absolute; right:1.3mm; bottom:1.3mm; left:1.3mm; display:grid; align-content:center; gap:1.4mm; min-height:26mm; padding:2.2mm; border:1px solid #111; border-radius:3mm; background:#fff; }
        .identity-line { overflow:hidden; color:#111; font-size:6.5pt; line-height:1.2; overflow-wrap:anywhere; }
        .identity-line strong { font-weight:700; }
        .back { display:grid; place-items:center; padding:2mm; }
        .back-inner { display:flex; width:100%; height:100%; flex-direction:column; align-items:center; justify-content:center; padding:4mm 3mm; border:1px solid #111; border-radius:8mm; background:#fff; text-align:center; }
        .logo { display:block; width:24mm; height:14mm; margin-bottom:4mm; object-fit:contain; background:#005343; }
        .back-message { color:#111; font-size:8pt; font-weight:800; line-height:1.45; white-space:pre-line; }
        .cards-title { flex-basis:100%; margin:0; color:var(--mist); font-size:.7rem; text-align:center; }
        @media(max-width:620px) { body { padding:.65rem; } .cards { gap:.6rem; } }
        @page { size:A4 portrait; margin:15mm; }
        @media print {
            :root { color-scheme:light; }
            body { min-height:0; padding:0; background:#fff; }
            .no-print { display:none !important; }
            .page { width:auto; margin:0; }
            .print-area { display:block !important; border:0; margin:0; padding:0; background:#fff; }
            .cards { display:flex; gap:8mm; padding:0; }
            .lock-card { box-shadow:none; print-color-adjust:exact; -webkit-print-color-adjust:exact; }
        }
    </style>
</head>
<body>
<main class="page">
    <header class="top no-print">
        <div>
            <h1>Cartão de bloqueio</h1>
            <div class="muted">Consulte a matrícula para carregar os dados do perfil; ajuste os campos e imprima frente e verso.</div>
        </div>
        <a class="btn" href="seguranca_dashboard.php"><i class="bi bi-arrow-left"></i> Dashboard de segurança</a>
    </header>

    <section class="panel no-print">
        <h2>Identificar colaborador</h2>
        <form class="search" method="GET">
            <div class="field">
                <label for="matricula">Matrícula</label>
                <input id="matricula" name="matricula" value="<?= h($matriculaBusca) ?>" autocomplete="off" required>
            </div>
            <button class="btn primary" type="submit"><i class="bi bi-search"></i> Buscar no perfil</button>
        </form>
        <?php if ($mensagemBusca !== ''): ?><p class="notice" role="alert"><?= h($mensagemBusca) ?></p><?php endif; ?>
        <?php if ($colaborador && $fotoColaborador === ''): ?><p class="muted" style="margin:.7rem 0 0">Este perfil não possui foto cadastrada; o cartão será impresso sem foto.</p><?php endif; ?>
    </section>

    <section class="panel no-print">
        <h2>Editar informações do cartão</h2>
        <p class="muted">Os dados trazidos do perfil são sugestões e podem ser editados. As alterações valem apenas para esta impressão.</p>
        <div class="editor">
            <div class="field"><label for="perigo">Título de risco</label><input id="perigo" maxlength="30" value="<?= h($valoresCartao['perigo']) ?>" data-preview="preview-perigo"></div>
            <div class="field"><label for="aviso">Aviso</label><input id="aviso" maxlength="50" value="<?= h($valoresCartao['aviso']) ?>" data-preview="preview-aviso"></div>
            <div class="field"><label for="instrucao">Instrução de bloqueio</label><textarea id="instrucao" maxlength="160" data-preview="preview-instrucao"><?= h($valoresCartao['instrucao']) ?></textarea></div>
            <div class="field"><label for="nome">Nome completo</label><input id="nome" maxlength="250" value="<?= h($valoresCartao['nome']) ?>" data-preview="preview-nome" disabled></div>
            <div class="field"><label for="matricula-cartao">Matrícula impressa</label><input id="matricula-cartao" maxlength="40" value="<?= h($valoresCartao['matricula_cartao']) ?>" data-preview="preview-matricula" disabled></div>
            <div class="field"><label for="setor-cartao">Setor</label><input id="setor-cartao" maxlength="120" value="<?= h($valoresCartao['setor_cartao']) ?>" data-preview="preview-setor" disabled></div>
            <div class="field"><label for="aviso-verso">Aviso do verso</label><textarea id="aviso-verso" maxlength="220" data-preview="preview-aviso-verso"><?= h($valoresCartao['aviso_verso']) ?></textarea></div>
        </div>
        <div class="actions" style="margin-top:.8rem">
            <button type="button" class="btn primary" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir cartão</button>
        </div>
    </section>

    <section class="panel print-area">
        <div class="cards">
            <p class="cards-title no-print">Prévia de impressão · frente e verso</p>
            <article class="lock-card front" aria-label="Frente do cartão de bloqueio">
                <div class="hole"></div>
                <div class="front-danger"><span id="preview-perigo"><?= h($valoresCartao['perigo']) ?></span></div>
                <div class="front-warning" id="preview-aviso"><?= h($valoresCartao['aviso']) ?></div>
                <div class="front-middle">
                    <div class="work-instruction" id="preview-instrucao"><?= h($valoresCartao['instrucao']) ?></div>
                    <?php if ($fotoColaborador !== ''): ?>
                        <img class="employee-photo" src="<?= h($fotoColaborador) ?>" alt="<?= h($fotoNome) ?>">
                    <?php else: ?>
                        <div class="employee-photo photo-empty"><span>FOTO<br>DO COLABORADOR</span></div>
                    <?php endif; ?>
                </div>
                <div class="identification">
                    <div class="identity-line">Nome: <strong id="preview-nome"><?= h($valoresCartao['nome']) ?></strong></div>
                    <div class="identity-line">Matrícula: <strong id="preview-matricula"><?= h($valoresCartao['matricula_cartao']) ?></strong></div>
                    <div class="identity-line">Setor: <strong id="preview-setor"><?= h($valoresCartao['setor_cartao']) ?></strong></div>
                </div>
            </article>
            <article class="lock-card back" aria-label="Verso do cartão de bloqueio">
                <div class="back-inner">
                    <img class="logo" src="../img/Plusmineral.png" alt="Plus Mineral">
                    <div class="back-message" id="preview-aviso-verso"><?= h($valoresCartao['aviso_verso']) ?></div>
                </div>
            </article>
        </div>
    </section>
</main>
<script>
document.querySelectorAll('[data-preview]').forEach((field) => {
    const preview = document.getElementById(field.dataset.preview);
    const updatePreview = () => { preview.textContent = field.value; };
    field.addEventListener('input', updatePreview);
});
</script>
</body>
</html>
