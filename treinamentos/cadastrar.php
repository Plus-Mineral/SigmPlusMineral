<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Cadastrar execução de treinamento (P = Planejado / R = Realizado)
 * Integra com tabela seguranca_treinamentos existente
 * Segurança: CSRF + prepared statements + sanitização + ACL
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/cursos_segurança.php');

syncCatalogoSeguranca($conn);

$mensagem = '';
$msg_tipo = '';

// ── PRÉ-CARREGA PARÂMETROS DA URL (vindo da Matriz) ─────────────────────────
$pre_catalogo = isset($_GET['catalogo_id']) ? (int)$_GET['catalogo_id'] : 0;
$pre_mes      = isset($_GET['mes']) ? trim($_GET['mes']) : '';

// ── PROCESSAMENTO POST ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Validar CSRF
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        $mensagem = 'Requisição inválida. Atualize a página e tente novamente.';
        $msg_tipo = 'error';
    } else {

        // 2. Coletar e sanitizar inputs
        $matricula       = sanitizeInput($_POST['matricula'] ?? '');
        $catalogo_id     = (int)($_POST['catalogo_id'] ?? 0);
        $nome_treino     = sanitizeInput($_POST['nome_treinamento'] ?? '');
        $carga           = sanitizeInput($_POST['carga_horaria'] ?? '');
        $data_treino     = sanitizeInput($_POST['data_treinamento'] ?? '');
        $data_venc       = !empty($_POST['data_vencimento']) ? sanitizeInput($_POST['data_vencimento']) : null;
        $tipo_registro   = in_array($_POST['tipo_registro'] ?? '', ['P','R']) ? $_POST['tipo_registro'] : 'R';
        $mes_referencia  = !empty($_POST['mes_referencia']) ? sanitizeInput($_POST['mes_referencia']) : null;
        $instrutor       = sanitizeInput($_POST['instrutor'] ?? '');
        $local           = sanitizeInput($_POST['local_treinamento'] ?? '');
        $obs             = sanitizeInput($_POST['observacoes'] ?? '');
        $bloqueia        = isset($_POST['bloqueia_credencial']) ? 1 : 0;
        $cnh_cat         = sanitizeInput($_POST['cnh_categoria'] ?? '');
        $venc_cnh        = !empty($_POST['venc_cnh']) ? sanitizeInput($_POST['venc_cnh']) : null;
        $venc_credencial = !empty($_POST['venc_credencial']) ? sanitizeInput($_POST['venc_credencial']) : null;
        $registrado_por  = $_SESSION['usuario_id'] ?? 0;

        // 3. Validações básicas
        if (empty($matricula) || empty($nome_treino) || empty($data_treino)) {
            $mensagem = 'Preencha os campos obrigatórios: Colaborador, Treinamento e Data.';
            $msg_tipo = 'error';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_treino)) {
            $mensagem = 'Data de realização inválida.';
            $msg_tipo = 'error';
        } else {
            // 4. Montar data_vencimento se não fornecida (para tipo R, usa 1 ano)
            if (empty($data_venc) && $tipo_registro === 'R') {
                $data_venc = date('Y-m-d', strtotime($data_treino . ' +1 year'));
            }
            if (empty($venc_credencial)) {
                $venc_credencial = $data_venc;
            }
            if (empty($mes_referencia)) {
                $mes_referencia = date('Y-m-01', strtotime($data_treino));
            } else {
                $mes_referencia = $mes_referencia . '-01';
            }

            // 5. Inserir com prepared statement
            $sql = "INSERT INTO seguranca_treinamentos
                    (matricula, nome_treinamento, carga_horaria,
                     data_treinamento, data_vencimento,
                     cnh_categoria, venc_cnh, venc_credencial,
                     instrutor, local_treinamento, observacoes,
                     bloqueia_credencial, catalogo_id, tipo_registro, mes_referencia)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                'sssssssssssisis',
                $matricula, $nome_treino, $carga,
                $data_treino, $data_venc,
                $cnh_cat, $venc_cnh, $venc_credencial,
                $instrutor, $local, $obs,
                $bloqueia, $catalogo_id, $tipo_registro, $mes_referencia
            );

            if ($stmt->execute()) {
                $mensagem = 'Treinamento registrado com sucesso!';
                $msg_tipo = 'success';
                // Limpar campos após sucesso
                $matricula = $catalogo_id = $nome_treino = $carga = $data_treino = $data_venc = '';
                $tipo_registro = 'R'; $bloqueia = 0;
            } else {
                $mensagem = 'Erro ao salvar: ' . $conn->error;
                $msg_tipo = 'error';
            }
            $stmt->close();
        }
    }
}

// ── Catálogo para o select ───────────────────────────────────────────────────
$catalogo = $conn->query(
    "SELECT id, codigo_nr, nome_treinamento, carga_horaria, periodicidade, categoria
     FROM matriz_treinamentos_catalogo
     WHERE ativo = 1
     ORDER BY categoria, codigo_nr, nome_treinamento"
)->fetch_all(MYSQLI_ASSOC);

// ── Colaboradores para o select ──────────────────────────────────────────────
$colaboradores = $conn->query(
    "SELECT matricula, nome_completo, setor
     FROM usuarios
     WHERE status_conta = 'Ativo' AND visibilidade != 'fantasma'
     ORDER BY nome_completo"
)->fetch_all(MYSQLI_ASSOC);

$csrf = generateCsrfToken();

// Build catálogo by id map for JS auto-fill
$catalogo_map = [];
foreach ($catalogo as $c) {
    $catalogo_map[$c['id']] = $c;
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Treinamento | Plus Mineral</title>
    <meta name="description" content="Cadastrar execução de treinamento na Matriz de Treinamentos SSO 2025/2026.">
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
        :root {
            --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,0.12);
            --ink:#0D1117; --slate:#1A2233; --steel:#263248; --steel-lt:#2e3d56;
            --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
            --border:rgba(200,169,110,0.15);
            --danger:#D94F4F; --danger-bg:rgba(217,79,79,0.10);
            --success:#4CAF50; --success-bg:rgba(76,175,80,0.10);
        }
        html { scroll-behavior:smooth; }
        body { font-family:'Barlow',sans-serif; background:var(--ink); color:var(--cloud); min-height:100vh; }
        body::before {
            content:''; position:fixed; inset:0;
            background-image:
                repeating-linear-gradient(0deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px);
            pointer-events:none; z-index:0;
        }
        .topbar { position:sticky; top:0; z-index:100; background:var(--slate); border-bottom:1px solid var(--border); padding:0 1.5rem; height:56px; display:flex; align-items:center; justify-content:space-between; }
        .topbar-brand { display:flex; align-items:center; gap:0.6rem; text-decoration:none; }
        .topbar-brand .sigm { font-family:'Barlow Condensed',sans-serif; font-size:1.5rem; font-weight:700; color:var(--ore); }
        .topbar-brand .divider-v { width:1px; height:22px; background:var(--border); }
        .topbar-brand .module-name { font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:600; letter-spacing:0.16em; text-transform:uppercase; color:var(--mist); }
        .topbar-nav { display:flex; align-items:center; gap:0.4rem; }
        .btn-nav { display:inline-flex; align-items:center; gap:0.35rem; padding:0.35rem 0.8rem; font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:600; letter-spacing:0.09em; text-transform:uppercase; text-decoration:none; border-radius:4px; border:1px solid transparent; transition:all 0.2s; cursor:pointer; background:transparent; color:var(--cloud); }
        .btn-nav:hover { background:var(--ore-lt); border-color:var(--border); color:var(--ore); }
        .btn-nav.primary { background:var(--ore); color:var(--ink); border-color:var(--ore); }
        .btn-nav.primary:hover { background:var(--ore-dk); }

        main { position:relative; z-index:1; padding:2rem; max-width:860px; margin:0 auto; }
        .form-card { background:var(--slate); border:1px solid var(--border); border-radius:10px; overflow:hidden; animation:fadeUp 0.4s ease both; }
        .form-card-header { padding:1.4rem 1.8rem; border-bottom:1px solid var(--border); background:linear-gradient(to right, var(--steel), var(--slate)); }
        .form-card-header h2 { font-family:'Barlow Condensed',sans-serif; font-size:1.3rem; font-weight:700; color:var(--white); }
        .form-card-header p { color:var(--mist); font-size:0.85rem; margin-top:0.2rem; }
        .form-body { padding:1.8rem; }

        .form-section { margin-bottom:1.75rem; }
        .form-section-title { font-family:'Barlow Condensed',sans-serif; font-size:0.75rem; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:var(--ore); margin-bottom:0.9rem; padding-bottom:0.4rem; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:0.4rem; }
        .form-grid { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
        .form-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:1rem; }
        .form-group { display:flex; flex-direction:column; gap:0.3rem; }
        .form-group.full { grid-column:1/-1; }
        label { font-size:0.78rem; font-weight:600; letter-spacing:0.06em; text-transform:uppercase; color:var(--mist); }
        label .req { color:var(--ore); margin-left:2px; }
        input, select, textarea {
            background:var(--steel); color:var(--cloud); border:1px solid var(--border);
            border-radius:5px; padding:0.55rem 0.9rem; font-family:'Barlow',sans-serif; font-size:0.9rem;
            width:100%; transition:border-color 0.2s, box-shadow 0.2s;
        }
        input:focus, select:focus, textarea:focus { outline:none; border-color:var(--ore); box-shadow:0 0 0 3px rgba(200,169,110,0.08); }
        textarea { resize:vertical; min-height:80px; }

        /* Tipo P/R Toggle */
        .tipo-toggle { display:flex; gap:0.5rem; }
        .tipo-btn { flex:1; padding:0.6rem; text-align:center; border-radius:5px; border:1px solid var(--border); cursor:pointer; transition:all 0.2s; font-family:'Barlow Condensed',sans-serif; font-size:0.9rem; font-weight:700; letter-spacing:0.08em; }
        .tipo-btn input[type=radio] { display:none; }
        .tipo-btn-P:has(input:checked), .tipo-btn-P.active { background:rgba(91,155,213,0.18); border-color:rgba(91,155,213,0.4); color:#5B9BD5; }
        .tipo-btn-R:has(input:checked), .tipo-btn-R.active { background:rgba(76,175,80,0.18); border-color:rgba(76,175,80,0.4); color:#4CAF50; }

        /* Flash message */
        .flash { padding:0.9rem 1.2rem; border-radius:6px; margin-bottom:1.5rem; display:flex; align-items:center; gap:0.6rem; font-size:0.9rem; animation:fadeUp 0.35s ease both; }
        .flash.success { background:var(--success-bg); border:1px solid rgba(76,175,80,0.25); color:var(--success); }
        .flash.error   { background:var(--danger-bg);  border:1px solid rgba(217,79,79,0.25);  color:var(--danger); }

        .form-footer { padding:1.2rem 1.8rem; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; background:rgba(0,0,0,0.15); }

        @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
        @media(max-width:640px) { .form-grid, .form-grid-3 { grid-template-columns:1fr; } }
    </style>
</head>
<body>

<header class="topbar">
    <a href="index.php" class="topbar-brand">
        <span class="sigm">SIGM</span>
        <span class="divider-v"></span>
        <span class="module-name">Registrar Treinamento</span>
    </a>
    <nav class="topbar-nav">
        <a href="index.php"  class="btn-nav"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="matriz.php" class="btn-nav"><i class="bi bi-grid-3x3-gap"></i> Matriz</a>
        <a href="../dashboard.php" class="btn-nav"><i class="bi bi-house"></i></a>
    </nav>
</header>

<main>
    <?php if ($mensagem): ?>
    <div class="flash <?= $msg_tipo ?>" id="flashMsg">
        <i class="bi bi-<?= $msg_tipo === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?>"></i>
        <?= htmlspecialchars($mensagem) ?>
        <?php if ($msg_tipo === 'success'): ?>
        <a href="matriz.php" style="margin-left:auto; color:inherit; font-weight:600;">Ver Matriz →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="form-card">
        <div class="form-card-header">
            <h2><i class="bi bi-plus-circle-fill" style="color:var(--ore); margin-right:0.4rem;"></i>Registrar Execução de Treinamento</h2>
            <p>Registre treinamentos realizados (R) ou planejados (P) na Matriz SSO 2025/2026</p>
        </div>
        <form method="POST" action="cadastrar.php" id="formCadastro">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <div class="form-body">

                <!-- SEÇÃO 1: TREINAMENTO -->
                <div class="form-section">
                    <div class="form-section-title"><i class="bi bi-mortarboard"></i>&nbsp;Treinamento</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="catalogo_id">Selecionar do Catálogo</label>
                            <select name="catalogo_id" id="catalogo_id" onchange="preencherCatalogo(this.value)">
                                <option value="0">— Escolha um treinamento —</option>
                                <?php
                                $cat_grp = '';
                                foreach ($catalogo as $c):
                                    if ($c['categoria'] !== $cat_grp) {
                                        if ($cat_grp) echo '</optgroup>';
                                        $cat_grp = $c['categoria'];
                                        echo '<optgroup label="' . htmlspecialchars($cat_grp) . '">';
                                    }
                                ?>
                                    <option value="<?= $c['id'] ?>"
                                        data-carga="<?= htmlspecialchars($c['carga_horaria'] ?? '') ?>"
                                        data-periodo="<?= htmlspecialchars($c['periodicidade'] ?? '') ?>"
                                        <?= $pre_catalogo === $c['id'] ? 'selected' : '' ?>>
                                        [<?= htmlspecialchars($c['codigo_nr']) ?>] <?= htmlspecialchars($c['nome_treinamento']) ?>
                                    </option>
                                <?php endforeach;
                                if ($cat_grp) echo '</optgroup>'; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tipo_registro">Tipo de Registro <span class="req">*</span></label>
                            <div class="tipo-toggle">
                                <label class="tipo-btn tipo-btn-R" id="label-R">
                                    <input type="radio" name="tipo_registro" id="tipo-R" value="R" checked>
                                    <i class="bi bi-check-circle"></i>&nbsp;R — Realizado
                                </label>
                                <label class="tipo-btn tipo-btn-P" id="label-P">
                                    <input type="radio" name="tipo_registro" id="tipo-P" value="P">
                                    <i class="bi bi-calendar-event"></i>&nbsp;P — Planejado
                                </label>
                            </div>
                        </div>
                        <div class="form-group full">
                            <label for="nome_treinamento">Nome do Treinamento <span class="req">*</span></label>
                            <input type="text" name="nome_treinamento" id="nome_treinamento" required placeholder="Ou descreva o treinamento manualmente" maxlength="200">
                        </div>
                    </div>
                    <div class="form-grid-3" style="margin-top:1rem;">
                        <div class="form-group">
                            <label for="carga_horaria">Carga Horária</label>
                            <input type="text" name="carga_horaria" id="carga_horaria" placeholder="Ex: 8 horas" maxlength="20">
                        </div>
                        <div class="form-group">
                            <label for="data_treinamento">Data de Realização / Início <span class="req">*</span></label>
                            <input type="date" name="data_treinamento" id="data_treinamento" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group">
                            <label for="data_vencimento">Data de Vencimento</label>
                            <input type="date" name="data_vencimento" id="data_vencimento">
                        </div>
                        <div class="form-group">
                            <label for="mes_referencia">Mês Referência (Matriz)</label>
                            <input type="month" name="mes_referencia" id="mes_referencia" value="<?= $pre_mes ?>">
                        </div>
                        <div class="form-group">
                            <label for="instrutor">Instrutor</label>
                            <input type="text" name="instrutor" id="instrutor" placeholder="Nome do instrutor" maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="local_treinamento">Local</label>
                            <input type="text" name="local_treinamento" id="local_treinamento" placeholder="Local de realização" maxlength="100">
                        </div>
                    </div>
                </div>

                <!-- SEÇÃO 2: COLABORADOR -->
                <div class="form-section">
                    <div class="form-section-title"><i class="bi bi-person-badge"></i>&nbsp;Colaborador</div>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="matricula">Colaborador <span class="req">*</span></label>
                            <select name="matricula" id="matricula" required>
                                <option value="">— Selecione o colaborador —</option>
                                <?php foreach ($colaboradores as $c): ?>
                                <option value="<?= htmlspecialchars($c['matricula']) ?>">
                                    [<?= htmlspecialchars($c['matricula']) ?>] <?= htmlspecialchars($c['nome_completo']) ?> — <?= htmlspecialchars($c['setor'] ?? '') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="cnh_categoria">CNH Categoria</label>
                            <input type="text" name="cnh_categoria" id="cnh_categoria" placeholder="Ex: B, C, D..." maxlength="5">
                        </div>
                        <div class="form-group">
                            <label for="venc_cnh">Vencimento CNH</label>
                            <input type="date" name="venc_cnh" id="venc_cnh">
                        </div>
                        <div class="form-group">
                            <label for="venc_credencial">Vencimento da Credencial</label>
                            <input type="date" name="venc_credencial" id="venc_credencial">
                        </div>
                        <div class="form-group" style="align-self:flex-end;">
                            <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
                                <input type="checkbox" name="bloqueia_credencial" id="bloqueia_credencial" value="1" style="width:auto; accent-color:var(--ore);">
                                Bloqueia credencial quando vencer
                            </label>
                        </div>
                    </div>
                </div>

                <!-- SEÇÃO 3: OBSERVAÇÕES -->
                <div class="form-section">
                    <div class="form-section-title"><i class="bi bi-chat-text"></i>&nbsp;Observações</div>
                    <div class="form-group">
                        <label for="observacoes">Observações Adicionais</label>
                        <textarea name="observacoes" id="observacoes" placeholder="Informações complementares, número do certificado, etc."></textarea>
                    </div>
                </div>

            </div>
            <div class="form-footer">
                <a href="matriz.php" class="btn-nav"><i class="bi bi-arrow-left"></i> Voltar à Matriz</a>
                <button type="submit" class="btn-nav primary"><i class="bi bi-save"></i>&nbsp;Salvar Registro</button>
            </div>
        </form>
    </div>
</main>

<script>
// Dados do catálogo para auto-preenchimento
const catalogoMap = <?= json_encode($catalogo_map) ?>;

function preencherCatalogo(id) {
    const item = catalogoMap[id];
    if (!item) return;
    document.getElementById('nome_treinamento').value = item.nome_treinamento || '';
    document.getElementById('carga_horaria').value    = item.carga_horaria || '';
}

// Pré-preencher se veio da Matriz
(function() {
    const preId = <?= $pre_catalogo ?>;
    if (preId > 0) preencherCatalogo(preId);

    // Pré-preencher mês
    const preMes = <?= json_encode($pre_mes) ?>;
    if (preMes) document.getElementById('mes_referencia').value = preMes;
})();

// Auto-calcular vencimento ao mudar data (1 ano por padrão)
document.getElementById('data_treinamento').addEventListener('change', function() {
    const venc = document.getElementById('data_vencimento');
    if (!venc.value) {
        const d = new Date(this.value);
        d.setFullYear(d.getFullYear() + 1);
        venc.value = d.toISOString().split('T')[0];
        document.getElementById('venc_credencial').value = venc.value;
    }
});

// Auto-dismiss flash
setTimeout(() => {
    const f = document.getElementById('flashMsg');
    if (f) f.style.transition = 'opacity 0.5s', f.style.opacity = '0', setTimeout(() => f.remove(), 500);
}, 6000);
</script>
</body>
</html>
