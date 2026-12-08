<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Editar registro de treinamento existente
 * Segurança: CSRF + prepared statements + sanitização + ACL
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/cursos_segurança.php');
require_once(__DIR__ . '/matriz_helpers.php');

$mensagem = '';
$msg_tipo = '';

// ── BUSCAR REGISTRO ──────────────────────────────────────────────────────────
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: index.php?erro=registro_invalido');
    exit;
}

$stmt_get = $conn->prepare(
    "SELECT st.*, mtc.nome_treinamento as catalogo_nome
     FROM seguranca_treinamentos st
     LEFT JOIN matriz_treinamentos_catalogo mtc ON mtc.id = st.catalogo_id
     WHERE st.id = ?"
);
$stmt_get->bind_param('i', $id);
$stmt_get->execute();
$registro = $stmt_get->get_result()->fetch_assoc();
$stmt_get->close();

if (!$registro) {
    header('Location: index.php?erro=registro_nao_encontrado');
    exit;
}

// ── PROCESSAMENTO POST ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        $mensagem = 'Requisição inválida. Atualize a página e tente novamente.';
        $msg_tipo = 'error';
    } else {

        $matricula        = sanitizeInput($_POST['matricula'] ?? '');
        $catalogo_id      = (int)($_POST['catalogo_id'] ?? 0);
        $data_treinamento = sanitizeInput($_POST['data_treinamento'] ?? '');
        $tipo_registro    = in_array($_POST['tipo_registro'] ?? '', ['P', 'R']) ? $_POST['tipo_registro'] : 'P';
        $instrutor        = sanitizeInput($_POST['instrutor'] ?? '');
        $local_trein      = sanitizeInput($_POST['local_treinamento'] ?? '');
        $observacoes      = sanitizeInput($_POST['observacoes'] ?? '');
        $data_vencimento  = sanitizeInput($_POST['data_vencimento'] ?? '') ?: null;
        $carga_horaria_input = sanitizeInput($_POST['carga_horaria'] ?? '');
        $carga_horaria    = normalizarCargaHoraria($carga_horaria_input);
        $bloqueia         = 0; // Determinado no gerenciamento de vínculos do GES

        // Validações
        $erros = [];
        if (empty($matricula))        $erros[] = 'Matrícula é obrigatória.';
        if ($catalogo_id <= 0)        $erros[] = 'Selecione um treinamento do catálogo.';
        if (empty($data_treinamento)) $erros[] = 'Data é obrigatória.';
        if ($carga_horaria === null)  $erros[] = 'Carga horária inválida. Use o formato HH:MM, por exemplo 02:00.';

        if (empty($erros)) {
            $stmt_upd = $conn->prepare(
                "UPDATE seguranca_treinamentos SET
                    matricula           = ?,
                    catalogo_id         = ?,
                    data_treinamento    = ?,
                    tipo_registro       = ?,
                    instrutor           = ?,
                    local_treinamento   = ?,
                    observacoes         = ?,
                    data_vencimento     = ?,
                    carga_horaria       = ?,
                    bloqueia_credencial = ?
                 WHERE id = ?"
            );
            $stmt_upd->bind_param(
                'sisssssssii',
                $matricula, $catalogo_id, $data_treinamento, $tipo_registro,
                $instrutor, $local_trein, $observacoes, $data_vencimento,
                $carga_horaria, $bloqueia, $id
            );

            if ($stmt_upd->execute()) {
                $stmt_upd->close();
                header('Location: index.php?sucesso=treinamento_editado');
                exit;
            } else {
                $mensagem = 'Erro ao atualizar: ' . $conn->error;
                $msg_tipo = 'error';
                $stmt_upd->close();
            }
        } else {
            $mensagem = implode('<br>', $erros);
            $msg_tipo = 'error';
        }

        // Re-popula o $registro com os valores postados
        $registro['matricula']           = $matricula;
        $registro['catalogo_id']         = $catalogo_id;
        $registro['data_treinamento']    = $data_treinamento;
        $registro['tipo_registro']       = $tipo_registro;
        $registro['instrutor']           = $instrutor;
        $registro['local_treinamento']   = $local_trein;
        $registro['observacoes']         = $observacoes;
        $registro['data_vencimento']     = $data_vencimento;
        $registro['carga_horaria']       = $carga_horaria ?? $carga_horaria_input;
        $registro['bloqueia_credencial'] = $bloqueia;
    }
}

// ── CATÁLOGO ─────────────────────────────────────────────────────────────────
$catalogo = $conn->query("SELECT id, codigo_nr, nome_treinamento FROM matriz_treinamentos_catalogo WHERE ativo = 1 ORDER BY codigo_nr, nome_treinamento");

// ── DADOS DO COLABORADOR ─────────────────────────────────────────────────────
$colab = null;
if (!empty($registro['matricula'])) {
    $stmt_c = $conn->prepare("SELECT nome_completo, setor FROM usuarios WHERE matricula = ? LIMIT 1");
    $stmt_c->bind_param('s', $registro['matricula']);
    $stmt_c->execute();
    $colab = $stmt_c->get_result()->fetch_assoc();
    $stmt_c->close();
}

$csrf = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Treinamento — SIGM</title>
    <meta name="description" content="Editar registro de execução de treinamento da Matriz SSO 2025/2026.">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-primary:   #0D1117;
            --bg-secondary: #1A2233;
            --bg-card:      #1E2A3A;
            --border:       #2D3A4E;
            --gold:         #C8A96E;
            --gold-light:   #D4B97E;
            --text-primary: #CDD5E0;
            --text-muted:   #7A8CA0;
            --success:      #27C989;
            --warning:      #F5A623;
            --danger:       #E74C3C;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Barlow', sans-serif; background: var(--bg-primary); color: var(--text-primary); min-height: 100vh; }

        .topbar {
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border);
            padding: .75rem 1.5rem;
            display: flex; align-items: center; gap: 1rem;
        }
        .topbar a { color: var(--text-muted); text-decoration: none; font-size: .9rem; transition: color .2s; }
        .topbar a:hover { color: var(--gold); }
        .topbar .sep { color: var(--border); }
        .topbar .page-title { color: var(--gold); font-weight: 600; font-size: .95rem; }

        .container { max-width: 860px; margin: 2rem auto; padding: 0 1.5rem 4rem; }
        .section-header { display: flex; align-items: center; gap: .75rem; margin-bottom: 1.5rem; }
        .section-header .icon-box {
            width: 42px; height: 42px;
            background: linear-gradient(135deg, #C8A96E22, #C8A96E44);
            border: 1px solid var(--gold); border-radius: 10px;
            display: grid; place-items: center; color: var(--gold); font-size: 1.2rem;
        }
        .section-header h1 { font-size: 1.4rem; font-weight: 600; }
        .section-header p  { font-size: .85rem; color: var(--text-muted); margin-top: .15rem; }

        .card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 14px; padding: 1.75rem; margin-bottom: 1.25rem; }
        .card-title {
            font-size: .8rem; font-weight: 700; letter-spacing: .08em;
            text-transform: uppercase; color: var(--gold);
            margin-bottom: 1.25rem; padding-bottom: .6rem;
            border-bottom: 1px solid var(--border);
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .form-grid.cols-3 { grid-template-columns: 1fr 1fr 1fr; }
        .full { grid-column: 1 / -1; }
        .form-group { display: flex; flex-direction: column; gap: .4rem; }
        .form-group label { font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--text-muted); }
        .form-group label .req { color: var(--gold); margin-left: 2px; }
        .form-group input, .form-group select, .form-group textarea {
            background: var(--bg-secondary); border: 1px solid var(--border);
            border-radius: 8px; color: var(--text-primary); padding: .6rem .85rem;
            font-family: 'Barlow', sans-serif; font-size: .95rem; transition: border-color .2s, box-shadow .2s; width: 100%;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none; border-color: var(--gold); box-shadow: 0 0 0 3px #C8A96E18;
        }
        .form-group textarea { resize: vertical; min-height: 80px; }
        .form-group select option { background: var(--bg-secondary); }

        .colab-preview {
            display: flex; align-items: center; gap: .6rem;
            background: var(--bg-secondary); border: 1px solid var(--border);
            border-radius: 8px; padding: .5rem .85rem;
            margin-top: .4rem; font-size: .88rem; color: var(--text-primary);
        }
        .colab-preview .bi { color: var(--gold); }

        .checkbox-wrapper {
            display: flex; align-items: center; gap: .6rem;
            cursor: pointer; padding: .5rem;
        }
        .checkbox-wrapper input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--gold); cursor: pointer; }
        .checkbox-wrapper span { font-size: .92rem; }

        .alert { border-radius: 8px; padding: .85rem 1.1rem; margin-bottom: 1.25rem; font-size: .92rem; border: 1px solid; }
        .alert-error   { background: #E74C3C18; border-color: var(--danger); color: #F1948A; }
        .alert-success { background: #27C98918; border-color: var(--success); color: var(--success); }

        .btn-row { display: flex; gap: .75rem; justify-content: flex-end; margin-top: 1rem; }
        .btn {
            display: inline-flex; align-items: center; gap: .45rem;
            padding: .65rem 1.4rem; border-radius: 8px; border: none;
            cursor: pointer; font-family: 'Barlow', sans-serif;
            font-size: .92rem; font-weight: 600; transition: all .2s; text-decoration: none;
        }
        .btn-primary { background: linear-gradient(135deg, #C8A96E, #D4B97E); color: #0D1117; }
        .btn-primary:hover { opacity: .9; transform: translateY(-1px); box-shadow: 0 4px 15px #C8A96E44; }
        .btn-ghost { background: transparent; color: var(--text-muted); border: 1px solid var(--border); }
        .btn-ghost:hover { border-color: var(--gold); color: var(--gold); }

        @media (max-width: 640px) { .form-grid, .form-grid.cols-3 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<div class="topbar">
    <a href="../dashboard.php"><i class="bi bi-house"></i> Dashboard</a>
    <span class="sep">›</span>
    <a href="index.php">Treinamentos</a>
    <span class="sep">›</span>
    <span class="page-title">Editar Registro #<?= $id ?></span>
</div>

<div class="container">

    <div class="section-header">
        <div class="icon-box"><i class="bi bi-pencil-square"></i></div>
        <div>
            <h1>Editar Treinamento</h1>
            <p>Atualize os dados do registro de execução</p>
        </div>
    </div>

    <?php if ($mensagem): ?>
    <div class="alert alert-<?= $msg_tipo === 'error' ? 'error' : 'success' ?>">
        <i class="bi bi-<?= $msg_tipo === 'error' ? 'exclamation-triangle' : 'check-circle' ?>"></i>
        <?= $mensagem ?>
    </div>
    <?php endif; ?>

    <form method="POST" id="form-editar" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

        <!-- Colaborador -->
        <div class="card">
            <div class="card-title"><i class="bi bi-person-badge"></i> Colaborador</div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Matrícula <span class="req">*</span></label>
                    <input type="text" id="matricula" name="matricula"
                           value="<?= htmlspecialchars($registro['matricula'] ?? '') ?>"
                           placeholder="Ex: 12345" autocomplete="off" required>
                </div>
                <div class="form-group">
                    <label>Colaborador</label>
                    <div class="colab-preview" id="colab-info">
                        <?php if ($colab): ?>
                            <i class="bi bi-person-check"></i>
                            <span><strong><?= htmlspecialchars($colab['nome_completo']) ?></strong> — <?= htmlspecialchars($colab['setor']) ?></span>
                        <?php else: ?>
                            <i class="bi bi-person"></i>
                            <span style="color:var(--text-muted)">Aguardando busca...</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Treinamento -->
        <div class="card">
            <div class="card-title"><i class="bi bi-mortarboard"></i> Treinamento</div>
            <div class="form-group full" style="margin-bottom:1rem;">
                <label>Treinamento do Catálogo <span class="req">*</span></label>
                <select name="catalogo_id" required>
                    <option value="">— Selecione —</option>
                    <?php while ($cat = $catalogo->fetch_assoc()): ?>
                    <option value="<?= $cat['id'] ?>"
                        <?= ((int)$registro['catalogo_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
                        [<?= htmlspecialchars($cat['codigo_nr']) ?>] <?= htmlspecialchars($cat['nome_treinamento']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-grid cols-3">
                <div class="form-group">
                    <label>Tipo <span class="req">*</span></label>
                    <select name="tipo_registro" required>
                        <option value="P" <?= ($registro['tipo_registro'] ?? '') === 'P' ? 'selected' : '' ?>>P — Planejado</option>
                        <option value="R" <?= ($registro['tipo_registro'] ?? '') === 'R' ? 'selected' : '' ?>>R — Realizado</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Data <span class="req">*</span></label>
                    <input type="date" name="data_treinamento"
                           value="<?= htmlspecialchars($registro['data_treinamento'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Carga Horária (h)</label>
                    <input type="text" name="carga_horaria" inputmode="numeric"
                           pattern="[0-9]{1,3}(:[0-5][0-9])?" title="Use HH:MM, por exemplo 02:00."
                           maxlength="6" placeholder="02:00"
                           value="<?= htmlspecialchars(normalizarCargaHoraria((string)($registro['carga_horaria'] ?? '')) ?? (string)($registro['carga_horaria'] ?? '')) ?>">
                </div>
                <div class="form-group">
                    <label>Instrutor</label>
                    <input type="text" name="instrutor"
                           value="<?= htmlspecialchars($registro['instrutor'] ?? '') ?>"
                           placeholder="Nome do instrutor">
                </div>
                <div class="form-group">
                    <label>Local</label>
                    <input type="text" name="local_treinamento"
                           value="<?= htmlspecialchars($registro['local_treinamento'] ?? '') ?>"
                           placeholder="Ex: Sala de treinamento">
                </div>
                <div class="form-group">
                    <label>Vencimento</label>
                    <input type="date" name="data_vencimento"
                           value="<?= htmlspecialchars($registro['data_vencimento'] ?? '') ?>">
                </div>
            </div>
            <div class="form-group full" style="margin-top:1rem;">
                <label>Observações</label>
                <textarea name="observacoes" rows="3"
                          placeholder="Informações adicionais..."><?= htmlspecialchars($registro['observacoes'] ?? '') ?></textarea>
            </div>
            <div style="margin-top:.75rem;">
                <label class="checkbox-wrapper">
                </label>
            </div>
        </div>

        <div class="btn-row">
            <a href="index.php" class="btn btn-ghost">
                <i class="bi bi-x-lg"></i> Cancelar
            </a>
            <button type="submit" class="btn btn-primary" id="btn-salvar">
                <i class="bi bi-check-lg"></i> Salvar Alterações
            </button>
        </div>
    </form>
</div>

<script>
const inputMat = document.getElementById('matricula');
const colabInfo = document.getElementById('colab-info');
let timer;

function buscarColab(mat) {
    if (!mat || mat.length < 3) {
        colabInfo.innerHTML = '<i class="bi bi-person" style="color:var(--gold)"></i><span style="color:var(--text-muted)">Digite a matrícula...</span>';
        return;
    }
    colabInfo.innerHTML = '<i class="bi bi-hourglass-split" style="color:var(--gold)"></i><span style="color:var(--text-muted)">Buscando...</span>';
    fetch('../get_colaborador.php?matricula=' + encodeURIComponent(mat))
        .then(r => r.json())
        .then(d => {
            if (d && d.nome_completo) {
                colabInfo.innerHTML = `<i class="bi bi-person-check" style="color:var(--gold)"></i>
                    <span><strong>${d.nome_completo}</strong> — ${d.setor || ''}</span>`;
            } else {
                colabInfo.innerHTML = '<i class="bi bi-person-x" style="color:var(--danger)"></i><span style="color:var(--danger)">Colaborador não encontrado</span>';
            }
        })
        .catch(() => {
            colabInfo.innerHTML = '<i class="bi bi-exclamation-triangle" style="color:var(--warning)"></i><span style="color:var(--warning)">Erro na busca</span>';
        });
}

inputMat.addEventListener('input', function() {
    clearTimeout(timer);
    timer = setTimeout(() => buscarColab(this.value.trim()), 500);
});

document.getElementById('form-editar').addEventListener('submit', function() {
    const btn = document.getElementById('btn-salvar');
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Salvando...';
});
</script>
</body>
</html>
