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
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

$mensagem = '';
$msg_tipo = '';

// ── PRÉ-CARREGA PARÂMETROS DA URL (vindo da Matriz) ─────────────────────────
$pre_catalogo  = isset($_GET['catalogo_id']) ? (int)$_GET['catalogo_id'] : 0;
$pre_mes       = isset($_GET['mes']) ? trim($_GET['mes']) : '';
$pre_matricula = isset($_GET['matricula']) ? trim($_GET['matricula']) : '';

// ── PROCESSAMENTO POST ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Validar CSRF
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        $mensagem = 'Requisição inválida. Atualize a página e tente novamente.';
        $msg_tipo = 'error';
    } else {

        // 2. Coletar e sanitizar inputs
        $matriculas_post = $_POST['matricula'] ?? [];
        if (!is_array($matriculas_post)) {
            $matriculas_post = [$matriculas_post];
        }
        $matriculas = array_values(array_unique(array_filter(array_map(
            static fn($matricula) => sanitizeInput($matricula),
            $matriculas_post
        ))));
        $catalogo_id     = (int)($_POST['catalogo_id'] ?? 0);
        $nome_treino     = sanitizeInput($_POST['nome_treinamento'] ?? '');
        $carga           = sanitizeInput($_POST['carga_horaria'] ?? '');
        $data_treino     = sanitizeInput($_POST['data_treinamento'] ?? '');
        $data_venc       = null;
        $tipo_registro   = in_array($_POST['tipo_registro'] ?? '', ['P','R']) ? $_POST['tipo_registro'] : 'R';
        $mes_referencia  = !empty($_POST['mes_referencia']) ? sanitizeInput($_POST['mes_referencia']) : null;
        $instrutor       = sanitizeInput($_POST['instrutor'] ?? '');
        $local           = sanitizeInput($_POST['local_treinamento'] ?? '');
        $obs             = sanitizeInput($_POST['observacoes'] ?? '');
        $bloqueia        = 0; // Determinado no gerenciamento de vínculos do GES
        $venc_credencial = !empty($_POST['venc_credencial']) ? sanitizeInput($_POST['venc_credencial']) : null;
        $registrado_por  = $_SESSION['usuario_id'] ?? 0;

        // 3. Validações básicas
        if (empty($matriculas) || empty($nome_treino) || empty($data_treino)) {
            $mensagem = 'Preencha os campos obrigatórios: Colaborador(es), Treinamento e Data.';
            $msg_tipo = 'error';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_treino)) {
            $mensagem = 'Data de realização inválida.';
            $msg_tipo = 'error';
        } else {
            // 4. A validade vem exclusivamente do catálogo e não pode ser alterada aqui.
            if ($tipo_registro === 'R') {
                $validade_anos = 1;
                if ($catalogo_id > 0) {
                    $stmt_validade = $conn->prepare("SELECT validade_anos FROM matriz_treinamentos_catalogo WHERE id = ? AND ativo = 1");
                    $stmt_validade->bind_param('i', $catalogo_id);
                    $stmt_validade->execute();
                    $validade_row = $stmt_validade->get_result()->fetch_assoc();
                    $stmt_validade->close();
                    $validade_anos = max(1, (int)($validade_row['validade_anos'] ?? 1));
                }
                if ($validade_anos < 99) {
                    $data_venc = date('Y-m-d', strtotime($data_treino . ' +' . $validade_anos . ' years'));
                } else {
                    // Sem vencimento definido: usa data sentinel (campo NOT NULL no banco)
                    $data_venc = '9999-12-31';
                }
            } else {
                // Tipo P: data_vencimento recebe a própria data do treinamento planejado (campo NOT NULL)
                $data_venc = $data_treino;
            }
            if (empty($venc_credencial)) {
                $venc_credencial = $data_venc;
            }
            if (empty($mes_referencia)) {
                $mes_referencia = date('Y-m-01', strtotime($data_treino));
            } else {
                $mes_referencia = $mes_referencia . '-01';
            }

            // 5. Validar os colaboradores e inserir o mesmo treinamento para todos.
            $stmt_ativo = $conn->prepare("SELECT matricula FROM usuarios WHERE matricula = ? AND status_conta = 'Ativo' AND visibilidade != 'fantasma' LIMIT 1");
            $stmt_principal = $conn->prepare("INSERT INTO seguranca_treinamentos
                (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento,
                 cnh_categoria, venc_cnh, venc_credencial, instrutor, local_treinamento,
                 observacoes, bloqueia_credencial, catalogo_id, tipo_registro, mes_referencia)
                VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_planejado = $conn->prepare("INSERT INTO seguranca_treinamentos
                (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento,
                 cnh_categoria, venc_cnh, venc_credencial, instrutor, local_treinamento,
                 observacoes, bloqueia_credencial, catalogo_id, tipo_registro, mes_referencia)
                VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, ?, ?, ?, ?, ?, 'P', ?)");
            $stmt_del_planejado_obsoleto = $conn->prepare("DELETE FROM seguranca_treinamentos 
                WHERE matricula = ? 
                  AND catalogo_id = ? 
                  AND tipo_registro = 'P' 
                  AND data_treinamento <= ?");
            $stmt_check_planejado = $conn->prepare("SELECT id FROM seguranca_treinamentos WHERE matricula = ? AND catalogo_id = ? AND tipo_registro = 'P' AND data_treinamento = ? LIMIT 1");

            $conn->begin_transaction();
            try {
                foreach ($matriculas as $matricula) {
                    $stmt_ativo->bind_param('s', $matricula);
                    $stmt_ativo->execute();
                    if (!$stmt_ativo->get_result()->fetch_assoc()) {
                        throw new RuntimeException("O colaborador $matricula não está ativo ou não foi encontrado.");
                    }

                    $stmt_principal->bind_param(
                        'sssssssssiiss',
                        $matricula, $nome_treino, $carga, $data_treino, $data_venc,
                        $venc_credencial, $instrutor, $local, $obs, $bloqueia,
                        $catalogo_id, $tipo_registro, $mes_referencia
                    );
                    if (!$stmt_principal->execute()) {
                        throw new RuntimeException('Erro ao salvar o treinamento.');
                    }

                    if ($tipo_registro === 'R' && !empty($data_venc)) {
                        $data_planejada = date('Y-m-d', strtotime($data_venc . ' -7 days'));

                        // Remove qualquer 'P' antigo ou que estava agendado até a nova data de reciclagem,
                        // pois a realização antecipada 'R' sobrepõe o agendamento anterior
                        $stmt_del_planejado_obsoleto->bind_param('sis', $matricula, $catalogo_id, $data_planejada);
                        $stmt_del_planejado_obsoleto->execute();

                        $stmt_check_planejado->bind_param('sis', $matricula, $catalogo_id, $data_planejada);
                        $stmt_check_planejado->execute();
                        if (!$stmt_check_planejado->get_result()->fetch_assoc()) {
                            $mes_planejado = date('Y-m-01', strtotime($data_planejada));
                            $stmt_planejado->bind_param(
                                'ssssssssiis',
                                $matricula, $nome_treino, $carga, $data_planejada, $data_venc,
                                $instrutor, $local, $obs, $bloqueia, $catalogo_id, $mes_planejado
                            );
                            if (!$stmt_planejado->execute()) {
                                throw new RuntimeException('Erro ao criar o treinamento planejado.');
                            }
                        }
                    }
                }
                $conn->commit();
                $mensagem = count($matriculas) . ' colaborador(es) cadastrado(s) com sucesso!';
                $msg_tipo = 'success';
            } catch (Throwable $erro) {
                $conn->rollback();
                $mensagem = $erro->getMessage();
                $msg_tipo = 'error';
            }
            $stmt_ativo->close();
            $stmt_principal->close();
            $stmt_planejado->close();
            $stmt_check_planejado->close();
        }
    }
}

// ── Catálogo para o select ───────────────────────────────────────────────────
$catalogo = $conn->query(
    "SELECT id, codigo_nr, nome_treinamento, carga_horaria, periodicidade, validade_anos, categoria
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

$setores = array_values(array_filter(array_unique(array_map(
    static fn($c) => trim($c['setor'] ?? ''),
    $colaboradores
))));
sort($setores);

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

        /* Seletor Múltiplo de Colaboradores */
        .colab-multiselect { display:flex; flex-direction:column; gap:0.75rem; }
        .colab-toolbar { display:grid; grid-template-columns:1fr minmax(160px, auto) auto auto; gap:0.6rem; align-items:center; }
        .btn-action-colab {
            background:var(--steel); border:1px solid var(--border); color:var(--cloud);
            padding:0.52rem 0.8rem; border-radius:5px; font-family:'Barlow Condensed',sans-serif;
            font-size:0.8rem; font-weight:600; text-transform:uppercase; letter-spacing:0.06em;
            cursor:pointer; display:inline-flex; align-items:center; gap:0.35rem; transition:all 0.2s;
            white-space:nowrap;
        }
        .btn-action-colab:hover { background:var(--ore-lt); border-color:var(--ore); color:var(--ore); }
        .badge-counter {
            font-family:'Barlow Condensed',sans-serif; font-size:0.85rem; font-weight:700;
            letter-spacing:0.06em; padding:0.35rem 0.75rem; border-radius:4px;
            background:var(--ore-lt); border:1px solid var(--border); color:var(--ore);
            white-space:nowrap; text-align:center; transition:all 0.2s;
        }
        .badge-counter.has-selection {
            background:rgba(200,169,110,0.25); border-color:var(--ore); color:var(--white); box-shadow:0 0 8px rgba(200,169,110,0.2);
        }
        .colab-list-box {
            background:var(--steel); border:1px solid var(--border); border-radius:6px;
            max-height:260px; overflow-y:auto; padding:0.4rem; display:flex; flex-direction:column; gap:0.25rem;
        }
        .colab-list-box::-webkit-scrollbar { width:6px; }
        .colab-list-box::-webkit-scrollbar-track { background:transparent; }
        .colab-list-box::-webkit-scrollbar-thumb { background:var(--border); border-radius:3px; }
        .colab-list-box::-webkit-scrollbar-thumb:hover { background:var(--ore); }
        .colab-item {
            display:flex; align-items:center; justify-content:space-between; gap:0.75rem;
            padding:0.45rem 0.75rem; border-radius:5px; border:1px solid transparent;
            cursor:pointer; transition:background 0.15s, border-color 0.15s; user-select:none;
        }
        .colab-item:hover { background:rgba(255,255,255,0.04); }
        .colab-item.selected { background:var(--ore-lt); border-color:var(--border); }
        .colab-item-left { display:flex; align-items:center; gap:0.6rem; min-width:0; }
        .colab-item input[type=checkbox] {
            width:16px; height:16px; accent-color:var(--ore); cursor:pointer; flex-shrink:0;
        }
        .colab-mat { font-family:'Barlow Condensed',sans-serif; font-weight:700; color:var(--ore); font-size:0.88rem; letter-spacing:0.04em; }
        .colab-nome { font-size:0.88rem; color:var(--white); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .colab-setor {
            font-size:0.72rem; font-family:'Barlow Condensed',sans-serif; font-weight:600;
            letter-spacing:0.05em; text-transform:uppercase; color:var(--mist);
            background:rgba(0,0,0,0.25); border:1px solid rgba(255,255,255,0.06);
            padding:0.15rem 0.5rem; border-radius:3px; white-space:nowrap; flex-shrink:0;
        }
        .colab-chips-container {
            display:flex; flex-wrap:wrap; gap:0.4rem; margin-top:0.4rem; max-height:100px;
            overflow-y:auto; padding:0.2rem 0;
        }
        .colab-chip {
            display:inline-flex; align-items:center; gap:0.45rem; padding:0.22rem 0.6rem;
            background:var(--ore-lt); border:1px solid var(--border); border-radius:4px;
            font-size:0.78rem; color:var(--cloud); animation:fadeUp 0.2s ease both;
        }
        .colab-chip .remove-chip {
            cursor:pointer; color:var(--mist); display:inline-flex; align-items:center;
            transition:color 0.15s; font-size:0.95rem; font-weight:bold; line-height:1;
        }
        .colab-chip .remove-chip:hover { color:var(--danger); }
        .colab-empty-msg {
            padding:1.5rem; text-align:center; color:var(--mist); font-size:0.85rem; font-style:italic;
        }

        @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
        @media(max-width:768px) {
            .colab-toolbar { grid-template-columns:1fr 1fr; }
        }
        @media(max-width:640px) {
            .form-grid, .form-grid-3 { grid-template-columns:1fr; }
            .colab-toolbar { grid-template-columns:1fr; }
        }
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
                                        data-validade-anos="<?= (int)($c['validade_anos'] ?? 1) ?>"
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

                <!-- SEÇÃO 2: COLABORADORES -->
                <div class="form-section">
                    <div class="form-section-title" style="justify-content:space-between;">
                        <span style="display:flex; align-items:center; gap:0.4rem;">
                            <i class="bi bi-people-fill"></i>&nbsp;Colaborador(es) <span class="req">*</span>
                        </span>
                        <span id="contadorSelecionados" class="badge-counter">0 selecionados</span>
                    </div>

                    <div class="colab-multiselect">
                        <!-- Toolbar de filtros e seleção em massa -->
                        <div class="colab-toolbar">
                            <input type="text" id="buscaColaborador" placeholder="Buscar por nome, matrícula ou setor..." autocomplete="off">
                            <select id="filtroSetor">
                                <option value="">Todos os Setores (<?= count($colaboradores) ?>)</option>
                                <?php foreach ($setores as $st): ?>
                                    <option value="<?= htmlspecialchars($st) ?>"><?= htmlspecialchars($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn-action-colab" onclick="selecionarVisiveis()" title="Marcar todos os colaboradores visíveis na lista">
                                <i class="bi bi-check-all"></i> Marcar Visíveis
                            </button>
                            <button type="button" class="btn-action-colab" onclick="limparSelecao()" title="Desmarcar todos os colaboradores">
                                <i class="bi bi-x-circle"></i> Limpar
                            </button>
                        </div>

                        <!-- Lista de colaboradores com checkboxes -->
                        <div class="colab-list-box" id="colabListBox">
                            <?php foreach ($colaboradores as $c):
                                $is_pre_selected = (!empty($pre_matricula) && $pre_matricula === $c['matricula']);
                            ?>
                            <label class="colab-item <?= $is_pre_selected ? 'selected' : '' ?>"
                                   data-matricula="<?= htmlspecialchars($c['matricula']) ?>"
                                   data-nome="<?= htmlspecialchars(mb_strtolower($c['nome_completo'], 'UTF-8')) ?>"
                                   data-setor="<?= htmlspecialchars(mb_strtolower($c['setor'] ?? '', 'UTF-8')) ?>">
                                <div class="colab-item-left">
                                    <input type="checkbox" name="matricula[]" value="<?= htmlspecialchars($c['matricula']) ?>"
                                           class="colab-checkbox" <?= $is_pre_selected ? 'checked' : '' ?>
                                           data-display-nome="<?= htmlspecialchars($c['nome_completo']) ?>"
                                           onchange="atualizarItemColaborador(this)">
                                    <span class="colab-mat">[<?= htmlspecialchars($c['matricula']) ?>]</span>
                                    <span class="colab-nome"><?= htmlspecialchars($c['nome_completo']) ?></span>
                                </div>
                                <span class="colab-setor"><?= htmlspecialchars($c['setor'] ?? 'Geral') ?></span>
                            </label>
                            <?php endforeach; ?>
                            <div id="colabEmptyMsg" class="colab-empty-msg" style="display:none;">
                                Nenhum colaborador encontrado para os filtros informados.
                            </div>
                        </div>

                        <!-- Chips de selecionados -->
                        <div id="colabChipsArea" style="display:none;">
                            <label style="font-size:0.75rem; color:var(--mist); text-transform:uppercase; letter-spacing:0.06em;">Colaboradores Selecionados:</label>
                            <div class="colab-chips-container" id="colabChips"></div>
                        </div>

                        <!-- Vencimento da Credencial (opcional) -->
                        <div class="form-grid" style="margin-top:0.4rem;">
                            <div class="form-group">
                                <label for="venc_credencial">Vencimento da Credencial <span style="font-weight:normal; text-transform:none; color:var(--mist);">(opcional — padrão: validade do treinamento)</span></label>
                                <input type="date" name="venc_credencial" id="venc_credencial">
                            </div>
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

// Gestão da Seleção Múltipla de Colaboradores
function atualizarItemColaborador(checkbox) {
    const item = checkbox.closest('.colab-item');
    if (item) {
        item.classList.toggle('selected', checkbox.checked);
    }
    atualizarResumoSelecao();
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function atualizarResumoSelecao() {
    const checkboxes = document.querySelectorAll('.colab-checkbox:checked');
    const total = checkboxes.length;
    const contador = document.getElementById('contadorSelecionados');
    const chipsArea = document.getElementById('colabChipsArea');
    const chipsContainer = document.getElementById('colabChips');

    contador.textContent = total + (total === 1 ? ' selecionado' : ' selecionados');
    contador.classList.toggle('has-selection', total > 0);

    if (total === 0) {
        chipsArea.style.display = 'none';
        chipsContainer.innerHTML = '';
        return;
    }

    chipsArea.style.display = 'block';
    chipsContainer.innerHTML = '';

    checkboxes.forEach(cb => {
        const mat = cb.value;
        const nome = cb.getAttribute('data-display-nome') || mat;
        const chip = document.createElement('span');
        chip.className = 'colab-chip';
        chip.innerHTML = `<span><strong>[${escapeHtml(mat)}]</strong> ${escapeHtml(nome)}</span>` +
                         `<span class="remove-chip" onclick="removerSelecao('${mat}')" title="Remover">&times;</span>`;
        chipsContainer.appendChild(chip);
    });
}

function removerSelecao(matricula) {
    const cb = document.querySelector(`.colab-checkbox[value="${matricula}"]`);
    if (cb) {
        cb.checked = false;
        atualizarItemColaborador(cb);
    }
}

function filtrarColaboradores() {
    const termo = (document.getElementById('buscaColaborador').value || '').trim().toLowerCase();
    const setor = (document.getElementById('filtroSetor').value || '').trim().toLowerCase();
    const items = document.querySelectorAll('.colab-item');
    let visiveis = 0;

    items.forEach(item => {
        const mat = (item.getAttribute('data-matricula') || '').toLowerCase();
        const nome = (item.getAttribute('data-nome') || '').toLowerCase();
        const itemSetor = (item.getAttribute('data-setor') || '').toLowerCase();

        const matchTermo = !termo || mat.includes(termo) || nome.includes(termo) || itemSetor.includes(termo);
        const matchSetor = !setor || itemSetor === setor;

        if (matchTermo && matchSetor) {
            item.style.display = 'flex';
            visiveis++;
        } else {
            item.style.display = 'none';
        }
    });

    const emptyMsg = document.getElementById('colabEmptyMsg');
    if (emptyMsg) {
        emptyMsg.style.display = (visiveis === 0) ? 'block' : 'none';
    }
}

function selecionarVisiveis() {
    const items = document.querySelectorAll('.colab-item');
    items.forEach(item => {
        if (item.style.display !== 'none') {
            const cb = item.querySelector('.colab-checkbox');
            if (cb && !cb.checked) {
                cb.checked = true;
                item.classList.add('selected');
            }
        }
    });
    atualizarResumoSelecao();
}

function limparSelecao() {
    document.querySelectorAll('.colab-checkbox').forEach(cb => {
        cb.checked = false;
        const item = cb.closest('.colab-item');
        if (item) item.classList.remove('selected');
    });
    atualizarResumoSelecao();
}

document.getElementById('buscaColaborador').addEventListener('input', filtrarColaboradores);
document.getElementById('filtroSetor').addEventListener('change', filtrarColaboradores);

// Validação no envio
document.getElementById('formCadastro').addEventListener('submit', function(e) {
    const checked = document.querySelectorAll('.colab-checkbox:checked');
    if (checked.length === 0) {
        e.preventDefault();
        alert('Selecione ao menos um colaborador para registrar o treinamento.');
        document.getElementById('buscaColaborador').focus();
    }
});

// Inicialização de chips e contagem
atualizarResumoSelecao();

// Auto-dismiss flash
setTimeout(() => {
    const f = document.getElementById('flashMsg');
    if (f) f.style.transition = 'opacity 0.5s', f.style.opacity = '0', setTimeout(() => f.remove(), 500);
}, 6000);
</script>
</body>
</html>
