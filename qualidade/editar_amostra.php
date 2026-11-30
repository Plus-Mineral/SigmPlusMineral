<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/qualidade.php');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// 1. BUSCA OS DADOS ATUAIS
$sql = "SELECT * FROM qualidade WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$amostra = $stmt->get_result()->fetch_assoc();

if (!$amostra) {
    header("Location: listar_amostras.php?msg=notfound");
    exit;
}

// 2. PROCESSA ATUALIZAÇÃO
$mensagem = '';
$msg_type = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = 'Requisição inválida. Atualize a página e tente novamente.';
        $msg_type = 'error';
    } else {
        $data_amostra = is_string($_POST['data_amostra'] ?? null) ? trim($_POST['data_amostra']) : '';
        $hora_amostra = is_string($_POST['hora_amostra'] ?? null) ? trim($_POST['hora_amostra']) : '';
        $dataPartes = explode('-', $data_amostra);
        $dataValida = count($dataPartes) === 3
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_amostra) === 1
            && checkdate((int)$dataPartes[1], (int)$dataPartes[2], (int)$dataPartes[0]);
        $horaValida = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora_amostra) === 1;
        $campos = camposQualidadePlanos();
        $valores = [];
        $dadosValidos = $dataValida && $horaValida;
        foreach ($campos as $campo => $definicao) {
            $valor = interpretarPercentualQualidade($_POST[$campo] ?? '');
            if ($valor === false || ($definicao['required'] && $valor === null)) {
                $dadosValidos = false;
            }
            $valores[$campo] = $valor === null || $valor === false
                ? null
                : number_format($valor, 3, '.', '');
        }

        if ($dadosValidos) {
            $setters = array_map(static fn(string $campo): string => "`{$campo}` = ?", array_keys($valores));
            $sql_update = 'UPDATE qualidade SET `data_amostra` = ?, `hora_amostra` = ?, '
                . implode(', ', $setters) . ' WHERE `id` = ?';
            $stmt_up = $conn->prepare($sql_update);
            $parametros = [$data_amostra, $hora_amostra];
            foreach ($valores as $valor) {
                $parametros[] = $valor;
            }
            $parametros[] = $id;
            ligarParametrosQualidade($stmt_up, 'ss' . str_repeat('s', count($valores)) . 'i', $parametros);
            if ($stmt_up->execute()) {
                header("Location: listar_amostras.php?msg=success");
                exit;
            } else {
                $mensagem = 'Erro ao atualizar: ' . $conn->error;
                $msg_type = 'error';
            }
            $stmt_up->close();
        } else {
            $mensagem = 'Dados inválidos. Informe os teores obrigatórios e use valores entre 0 e 100%.';
            $msg_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Análise | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:        #C8A96E;
            --ore-dk:     #A07840;
            --ore-lt:     rgba(200,169,110,0.12);
            --ink:        #0D1117;
            --slate:      #1A2233;
            --steel:      #263248;
            --steel-lt:   #2e3d56;
            --mist:       #8899AA;
            --cloud:      #CDD5E0;
            --white:      #F0F4F8;
            --border:     rgba(200,169,110,0.15);
            --border-soft: rgba(255,255,255,0.05);
            --success-bg: rgba(78,158,110,0.10);
            --danger-bg:  rgba(217,79,79,0.10);
        }

        html { scroll-behavior: smooth; }
        body { font-family: 'Barlow', sans-serif; background-color: var(--ink); color: var(--cloud); min-height: 100vh; }
        body::before {
            content: ''; position: fixed; inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px);
            pointer-events: none; z-index: 0;
        }

        /* TOPBAR */
        .topbar {
            position: sticky; top: 0; z-index: 100;
            background: var(--slate); border-bottom: 1px solid var(--border);
            padding: 0 2rem; height: 60px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-brand { display: flex; align-items: center; gap: 0.75rem; }
        .topbar-brand .sigm { font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; color: var(--ore); }
        .topbar-brand .divider-v { width: 1px; height: 24px; background: var(--border); }
        .topbar-brand .module-name { font-family: 'Barlow Condensed', sans-serif; font-size: 0.8rem; font-weight: 600; letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist); }
        .topbar-nav { display: flex; align-items: center; gap: 0.5rem; }

        .btn-nav {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.4rem 0.9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.1em; text-transform: uppercase; text-decoration: none;
            border-radius: 4px; border: 1px solid transparent; transition: all 0.2s; cursor: pointer; background: transparent;
        }
        .btn-nav-ghost   { color: var(--mist); border-color: var(--border-soft); }
        .btn-nav-ghost:hover { color: var(--white); border-color: var(--border); background: rgba(255,255,255,0.04); }
        .btn-nav-ore     { color: var(--ink); background: var(--ore); border-color: var(--ore); }
        .btn-nav-ore:hover { background: var(--ore-dk); color: var(--ink); }

        /* MAIN */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 860px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header { margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border); animation: fadeUp 0.5s ease both; }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* PANEL */
        .panel { background: var(--slate); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; animation: fadeUp 0.5s 0.05s ease both; }
        .panel-header {
            padding: 0.9rem 1.25rem; border-bottom: 1px solid var(--border-soft);
            display: flex; align-items: center; justify-content: space-between;
        }
        .panel-header-left {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 600;
            letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist);
        }
        .id-badge {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.75rem; font-weight: 700;
            letter-spacing: 0.1em;
            background: var(--steel); border: 1px solid var(--border-soft);
            color: var(--ore); padding: 0.2rem 0.6rem; border-radius: 3px;
        }
        .panel-body { padding: 1.75rem; }

        /* FORM */
        .form-section { margin-bottom: 1.75rem; }
        .form-section-title {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 600;
            letter-spacing: 0.18em; text-transform: uppercase; color: var(--ore);
            margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--border-soft);
        }
        .form-grid-2   { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .form-grid-2x2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .field { display: flex; flex-direction: column; gap: 0.4rem; }

        label {
            font-size: 0.7rem; font-weight: 600;
            letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
        }
        .input-wrap {
            display: flex; align-items: center;
            background: var(--steel); border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden; transition: border-color 0.2s;
        }
        .input-wrap:focus-within { border-color: var(--ore); background: rgba(200,169,110,0.04); }
        .input-icon { padding: 0 0.75rem; color: var(--mist); font-size: 0.9rem; flex-shrink: 0; }
        .input-wrap input {
            flex: 1; background: transparent; border: none; outline: none;
            padding: 0.65rem 0.75rem 0.65rem 0;
            font-family: 'Barlow', sans-serif; font-size: 0.9rem; color: var(--white);
        }
        .input-wrap input::-webkit-calendar-picker-indicator { filter: invert(0.7); }
        .input-wrap input::-webkit-inner-spin-button,
        .input-wrap input::-webkit-outer-spin-button { -webkit-appearance: none; }

        /* ALERT */
        .form-alert {
            border-radius: 4px; padding: 0.75rem 1rem; font-size: 0.85rem; margin-bottom: 1.5rem;
            display: flex; align-items: center; gap: 0.5rem; animation: fadeUp 0.4s ease both;
        }
        .form-alert.error { background: var(--danger-bg); border: 1px solid rgba(217,79,79,0.3); color: #f09090; }

        /* FORM ACTIONS */
        .form-actions { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 0.5rem; }

        .submit-btn {
            padding: 0.75rem 2rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.95rem; font-weight: 700;
            letter-spacing: 0.14em; text-transform: uppercase;
            background: var(--ore); color: var(--ink);
            border: none; border-radius: 4px; cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            display: flex; align-items: center; gap: 0.5rem;
        }
        .submit-btn:hover { background: var(--ore-dk); }
        .submit-btn:active { transform: scale(0.99); }

        /* INFO NOTE */
        .info-note {
            margin-top: 1.25rem;
            padding: 0.75rem 1rem;
            background: var(--steel);
            border: 1px solid var(--border-soft);
            border-radius: 4px;
            font-size: 0.78rem;
            color: var(--mist);
            display: flex; align-items: flex-start; gap: 0.5rem;
            animation: fadeUp 0.5s 0.1s ease both;
        }
        .info-note i { color: var(--ore); flex-shrink: 0; margin-top: 0.05rem; }

        /* ANIMATION */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 600px) {
            .main { padding: 1rem; }
            .topbar { padding: 0 1rem; }
            .form-grid-2, .form-grid-2x2 { grid-template-columns: 1fr; }
            .form-actions { flex-direction: column; }
            .submit-btn { width: 100%; justify-content: center; }
            .topbar-nav .btn-nav span { display: none; }
        }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-brand">
        <span class="sigm">PLUS</span>
        <div class="divider-v"></div>
        <span class="module-name">Qualidade</span>
    </div>
    <nav class="topbar-nav">
        <a href="listar_amostras.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-arrow-left"></i> <span>Histórico</span>
        </a>
        <a href="dashboard_qualidade.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-speedometer2"></i> <span>Painel</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Qualidade</p>
        <div class="ore-rule"></div>
        <h1>Editar Análise</h1>
        <p>Amostra coletada em <?= date('d/m/Y', strtotime($amostra['data_amostra'])) ?> às <?= date('H:i', strtotime($amostra['hora_amostra'])) ?></p>
    </div>

    <!-- ALERT -->
    <?php if ($mensagem): ?>
    <div class="form-alert <?= $msg_type ?>">
        <i class="bi bi-exclamation-triangle"></i>
        <?= htmlspecialchars($mensagem) ?>
    </div>
    <?php endif; ?>

    <!-- PANEL -->
    <div class="panel">
        <div class="panel-header">
            <div class="panel-header-left">
                <i class="bi bi-pencil-square" style="margin-right:0.4rem"></i>Editar Dados Laboratoriais
            </div>
            <span class="id-badge">ID #<?= $id ?></span>
        </div>
        <div class="panel-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                <!-- IDENTIFICAÇÃO -->
                <div class="form-section">
                    <div class="form-section-title">Identificação da Amostra</div>
                    <div class="form-grid-2">
                        <div class="field">
                            <label>Data da Amostra</label>
                            <div class="input-wrap">
                                <span class="input-icon"><i class="bi bi-calendar-event"></i></span>
                                <input type="date" name="data_amostra" value="<?= htmlspecialchars($amostra['data_amostra']) ?>" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Hora da Coleta</label>
                            <div class="input-wrap">
                                <span class="input-icon"><i class="bi bi-clock"></i></span>
                                <input type="time" name="hora_amostra" value="<?= htmlspecialchars($amostra['hora_amostra']) ?>" required>
                            </div>
                        </div>
                    </div>
                </div>

                <?php foreach (camposQualidadePorFluxo() as $fluxo): ?>
                    <div class="form-section">
                        <div class="form-section-title"><?= htmlspecialchars($fluxo['label']) ?></div>
                        <div class="form-grid-2x2">
                            <?php foreach ($fluxo['fields'] as $campo => $definicao):
                                $valorCampo = $_SERVER['REQUEST_METHOD'] === 'POST' && is_string($_POST[$campo] ?? null)
                                    ? $_POST[$campo]
                                    : ($amostra[$campo] ?? '');
                            ?>
                                <div class="field">
                                    <label for="<?= htmlspecialchars($campo) ?>"><?= htmlspecialchars($definicao['label']) ?></label>
                                    <div class="input-wrap">
                                        <input id="<?= htmlspecialchars($campo) ?>" type="text" inputmode="decimal"
                                               name="<?= htmlspecialchars($campo) ?>" value="<?= htmlspecialchars((string)$valorCampo) ?>"
                                               placeholder="Ex.: 1,25" <?= $definicao['required'] ? 'required' : '' ?>>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- ACTIONS -->
                <div class="form-actions">
                    <a href="listar_amostras.php" class="btn-nav btn-nav-ghost" style="padding:0.7rem 1.25rem">
                        Cancelar
                    </a>
                    <button type="submit" class="submit-btn">
                        <i class="bi bi-save"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- INFO NOTE -->
    <div class="info-note">
        <i class="bi bi-info-circle"></i>
        Alterar estes dados afetará imediatamente o cálculo do Mix de Qualidade do dia no painel.
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>