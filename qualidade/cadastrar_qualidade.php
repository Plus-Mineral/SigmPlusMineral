<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade); 
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/qualidade.php');

$mensagem = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "error:Requisição inválida. Atualize a página e tente novamente.";
    } else {
        $data = is_string($_POST['data_amostra'] ?? null) ? trim($_POST['data_amostra']) : '';
        $hora = is_string($_POST['hora_amostra'] ?? null) ? trim($_POST['hora_amostra']) : '';
        $dataPartes = explode('-', $data);
        $dataValida = count($dataPartes) === 3
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1
            && checkdate((int)$dataPartes[1], (int)$dataPartes[2], (int)$dataPartes[0]);
        $horaValida = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora) === 1;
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
        $operador_id = $_SESSION['usuario_id'] ?? 0;
        if (!$dadosValidos) {
            $mensagem = 'error:Informe data, horário e os teores obrigatórios com valores entre 0 e 100%.';
        } else {
            $colunas = array_keys($valores);
            $sql = 'INSERT INTO qualidade (`data_amostra`, `hora_amostra`, `operador_id`, `'
                . implode('`, `', $colunas) . '`) VALUES ('
                . implode(', ', array_fill(0, count($colunas) + 3, '?')) . ')';
            $stmt = $conn->prepare($sql);
            $parametros = [$data, $hora, (int)$operador_id];
            foreach ($valores as $valor) {
                $parametros[] = $valor;
            }
            ligarParametrosQualidade($stmt, 'ssi' . str_repeat('s', count($colunas)), $parametros);

            if ($stmt->execute()) {
                $mensagem = "success:Análise registrada com sucesso! (Teor Fe: {$valores['concentrado_fe']}%)";
            } else {
                $mensagem = "error:Erro ao salvar: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

$msg_type = '';
$msg_text = '';
if ($mensagem) {
    [$msg_type, $msg_text] = explode(':', $mensagem, 2);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nova Análise | Plus Mineral</title>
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

        body {
            font-family: 'Barlow', sans-serif;
            background-color: var(--ink);
            color: var(--cloud);
            min-height: 100vh;
        }

        body::before {
            content: '';
            position: fixed; inset: 0;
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
        .btn-nav-ghost { color: var(--mist); border-color: var(--border-soft); }
        .btn-nav-ghost:hover { color: var(--white); border-color: var(--border); background: rgba(255,255,255,0.04); }
        .btn-nav-ore { color: var(--ink); background: var(--ore); border-color: var(--ore); }
        .btn-nav-ore:hover { background: var(--ore-dk); border-color: var(--ore-dk); color: var(--ink); }

        /* MAIN */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 860px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header { margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border); animation: fadeUp 0.5s ease both; }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* PANEL */
        .panel { background: var(--slate); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; animation: fadeUp 0.5s 0.05s ease both; }
        .panel-header { padding: 0.9rem 1.25rem; border-bottom: 1px solid var(--border-soft); font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 600; letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist); }
        .panel-body { padding: 1.75rem; }

        /* FORM */
        .form-section { margin-bottom: 1.75rem; }
        .form-section-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.72rem; font-weight: 600;
            letter-spacing: 0.18em; text-transform: uppercase;
            color: var(--ore); margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--border-soft);
        }
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .form-grid-2x2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }

        .field { display: flex; flex-direction: column; gap: 0.4rem; }

        label {
            font-size: 0.7rem; font-weight: 600;
            letter-spacing: 0.12em; text-transform: uppercase;
            color: var(--mist);
        }

        .input-wrap {
            display: flex; align-items: center;
            background: var(--steel);
            border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden;
            transition: border-color 0.2s;
        }
        .input-wrap:focus-within { border-color: var(--ore); background: rgba(200,169,110,0.04); }

        .input-icon {
            padding: 0 0.75rem;
            color: var(--mist); font-size: 0.9rem;
            flex-shrink: 0;
        }

        .input-wrap input {
            flex: 1; background: transparent; border: none; outline: none;
            padding: 0.65rem 0.75rem 0.65rem 0;
            font-family: 'Barlow', sans-serif; font-size: 0.9rem; color: var(--white);
        }
        .input-wrap input::placeholder { color: rgba(136,153,170,0.45); }

        .form-divider { height: 1px; background: var(--border-soft); margin: 0.5rem 0 1.5rem; }

        /* ALERT */
        .form-alert {
            border-radius: 4px; padding: 0.75rem 1rem;
            font-size: 0.85rem; margin-bottom: 1.5rem;
            display: flex; align-items: flex-start; gap: 0.5rem;
        }
        .form-alert.success { background: var(--success-bg); border: 1px solid rgba(78,158,110,0.3); color: #7ecf9a; }
        .form-alert.error   { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.3);  color: #f09090; }

        /* SUBMIT */
        .submit-btn {
            width: 100%; padding: 0.85rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700;
            letter-spacing: 0.14em; text-transform: uppercase;
            background: var(--ore); color: var(--ink);
            border: none; border-radius: 4px; cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .submit-btn:hover { background: var(--ore-dk); }
        .submit-btn:active { transform: scale(0.99); }

        /* META CHIPS */
        .meta-chips { display: flex; gap: 0.75rem; margin-top: 1.5rem; flex-wrap: wrap; }
        .meta-chip {
            flex: 1; min-width: 100px;
            background: var(--steel); border: 1px solid var(--border-soft);
            border-radius: 4px; padding: 0.6rem 1rem;
            display: flex; flex-direction: column; align-items: center; gap: 0.15rem;
        }
        .meta-chip-label { font-size: 0.65rem; letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist); }
        .meta-chip-val { font-family: 'Barlow Condensed', sans-serif; font-size: 1.1rem; font-weight: 700; }
        .meta-chip-val.ok { color: #7ecf9a; }
        .meta-chip-val.warn { color: #dba96a; }
        .meta-chip-val.bad { color: #f09090; }

        /* ANIMATION */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 600px) {
            .main { padding: 1rem; }
            .form-grid-2, .form-grid-2x2 { grid-template-columns: 1fr; }
            .topbar { padding: 0 1rem; }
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
        <a href="dashboard_qualidade.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-arrow-left"></i> <span>Painel</span>
        </a>
        <a href="listar_amostras.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-list-check"></i> <span>Histórico</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Qualidade</p>
        <div class="ore-rule"></div>
        <h1>Nova Análise</h1>
        <p>Inserir dados laboratoriais do turno</p>
    </div>

    <!-- ALERT -->
    <?php if ($msg_text): ?>
    <div class="form-alert <?= $msg_type ?>">
        <i class="bi bi-<?= $msg_type === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
        <?= htmlspecialchars($msg_text) ?>
    </div>
    <?php endif; ?>

    <!-- PANEL -->
    <div class="panel">
        <div class="panel-header">
            <i class="bi bi-clipboard-data" style="margin-right:0.4rem"></i>Formulário de Coleta
        </div>
        <div class="panel-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

                <!-- DATA / HORA -->
                <div class="form-section">
                    <div class="form-section-title">Identificação da Amostra</div>
                    <div class="form-grid-2">
                        <div class="field">
                            <label>Data da Amostra</label>
                            <div class="input-wrap">
                                <span class="input-icon"><i class="bi bi-calendar-event"></i></span>
                                <input type="date" name="data_amostra" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                        <div class="field">
                            <label>Hora da Coleta</label>
                            <div class="input-wrap">
                                <span class="input-icon"><i class="bi bi-clock"></i></span>
                                <input type="time" name="hora_amostra" value="<?= date('H:i') ?>" required>
                            </div>
                        </div>
                    </div>
                </div>

                <?php foreach (camposQualidadePorFluxo() as $fluxo): ?>
                    <div class="form-section">
                        <div class="form-section-title"><?= htmlspecialchars($fluxo['label']) ?></div>
                        <div class="form-grid-2x2">
                            <?php foreach ($fluxo['fields'] as $campo => $definicao): ?>
                                <div class="field">
                                    <label for="<?= htmlspecialchars($campo) ?>"><?= htmlspecialchars($definicao['label']) ?></label>
                                    <div class="input-wrap">
                                        <input id="<?= htmlspecialchars($campo) ?>" type="text" inputmode="decimal"
                                               name="<?= htmlspecialchars($campo) ?>" class="mask-decimal"
                                               placeholder="Ex.: 1,25" <?= $definicao['required'] ? 'required' : '' ?>>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <button type="submit" class="submit-btn">
                    <i class="bi bi-check-lg"></i> Finalizar e Salvar Análise
                </button>
            </form>

            <!-- META CHIPS -->
            <div class="meta-chips">
                <div class="meta-chip">
                    <span class="meta-chip-label">Meta Fe</span>
                    <span class="meta-chip-val ok">&gt; 62%</span>
                </div>
                <div class="meta-chip">
                    <span class="meta-chip-label">Meta Si</span>
                    <span class="meta-chip-val warn">&lt; 2.0%</span>
                </div>
                <div class="meta-chip">
                    <span class="meta-chip-label">Perda Máx</span>
                    <span class="meta-chip-val bad">&lt; 15%</span>
                </div>
            </div>
        </div>
    </div>

</main>

<script>
document.querySelectorAll('.mask-decimal').forEach(function(el) {
    el.addEventListener('input', function(e) {
        let value = e.target.value.replace(/[^0-9,]/g, '');
        const parts = value.split(',');
        if (parts.length > 2) value = parts[0] + ',' + parts.slice(1).join('');
        e.target.value = value;
    });
});
</script>
</body>
</html>