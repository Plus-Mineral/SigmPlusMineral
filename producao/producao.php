<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$msg_type = '';
$msg_text = '';
$operador_id = $_SESSION['usuario_id'] ?? 0;
$turno = 'A';
$hora_inicio_turno = '08:00';
$hora_fim_turno = '20:00';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $data_registro        = $_POST['data_registro'];
    $horario_amostragem   = date('H:i');
    $turno                = is_string($_POST['turno'] ?? null) ? $_POST['turno'] : 'A';
    $entrada_m3           = $_POST['entrada_m3'] ?? 0;
    $densidade            = $_POST['densidade'] ?? 0;
    $ba_01_rpm            = $_POST['ba_01_rpm'] ?? 0;
    $bp_01_rpm            = $_POST['bp_01_rpm'] ?? 0;
    $bp_02_rpm            = $_POST['bp_02_rpm'] ?? 0;
    $bp_03_rpm            = $_POST['bp_03_rpm'] ?? 0;
    $correia_rpm          = $_POST['correia_rpm'] ?? 0;
    $vibratorio_rpm       = $_POST['vibratorio_rpm'] ?? 0;
    $amplitude_vibratorio = $_POST['amplitude_vibratorio'] ?? 0;
    $rejeito_global_m3    = $_POST['rejeito_global_m3'] ?? 0;
    $concentrado_m3       = $_POST['concentrado_m3'] ?? 0;
    $hora_inicio_turno    = is_string($_POST['hora_inicio_turno'] ?? null) ? trim($_POST['hora_inicio_turno']) : '';
    $hora_fim_turno       = is_string($_POST['hora_fim_turno'] ?? null) ? trim($_POST['hora_fim_turno']) : '';

    if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $hora_inicio_turno) !== 1
        || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $hora_fim_turno) !== 1) {
        $msg_type = 'error';
        $msg_text = 'Informe horários válidos para o início e o término do turno.';
    } else {
        $inicio = DateTimeImmutable::createFromFormat('!H:i', $hora_inicio_turno);
        $fim = DateTimeImmutable::createFromFormat('!H:i', $hora_fim_turno);
        if ($fim < $inicio) {
            $fim = $fim->modify('+1 day');
        }
        $horas_turno = ($fim->getTimestamp() - $inicio->getTimestamp()) / 3600;
        if ($horas_turno <= 0) {
            $msg_type = 'error';
            $msg_text = 'O término do turno deve ser posterior ao início.';
        }
    }

    if ($msg_type === '') {
        $query = "INSERT INTO producao_mineracao
                  (data_registro, horario_amostragem, hora_inicio_turno, hora_fim_turno, turno, operador_id, entrada_m3, densidade,
                   ba_01_rpm, bp_01_rpm, bp_02_rpm, bp_03_rpm, correia_rpm, vibratorio_rpm,
                   amplitude_vibratorio, rejeito_global_m3, concentrado_m3, horas_totais_turno)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param("sssssidddddddddddd",
            $data_registro, $horario_amostragem, $hora_inicio_turno, $hora_fim_turno, $turno, $operador_id,
            $entrada_m3, $densidade, $ba_01_rpm, $bp_01_rpm, $bp_02_rpm,
            $bp_03_rpm, $correia_rpm, $vibratorio_rpm, $amplitude_vibratorio,
            $rejeito_global_m3, $concentrado_m3, $horas_turno
            );
            if ($stmt->execute()) {
                $msg_type = 'success';
                $msg_text = 'Produção registrada com sucesso!';
            } else {
                $msg_type = 'error';
                $msg_text = 'Erro ao salvar: ' . $stmt->error;
            }
        } else {
            $msg_type = 'error';
            $msg_text = 'Não foi possível preparar o registro de produção.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Boletim de Produção | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:         #C8A96E;
            --ore-dk:      #A07840;
            --ore-lt:      rgba(200,169,110,0.12);
            --ink:         #0D1117;
            --slate:       #1A2233;
            --steel:       #263248;
            --steel-lt:    #2e3d56;
            --mist:        #8899AA;
            --cloud:       #CDD5E0;
            --white:       #F0F4F8;
            --border:      rgba(200,169,110,0.15);
            --border-soft: rgba(255,255,255,0.05);
            --success-bg:  rgba(78,158,110,0.10);
            --danger-bg:   rgba(217,79,79,0.10);
            --auto-color:  #7eb8f0;   /* azul para indicadores de automação */
            --auto-bg:     rgba(126,184,240,0.08);
            --auto-border: rgba(126,184,240,0.25);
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

        /* ---- TOPBAR ---- */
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
        .btn-nav-ore { color: var(--ink); background: var(--ore); border-color: var(--ore); }
        .btn-nav-ore:hover { background: var(--ore-dk); color: var(--ink); }

        /* ---- MAIN ---- */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 960px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header { margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border); animation: fadeUp 0.5s ease both; }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* ALERT */
        .form-alert {
            border-radius: 4px; padding: 0.75rem 1rem; font-size: 0.88rem; margin-bottom: 1.5rem;
            display: flex; align-items: center; gap: 0.5rem; animation: fadeUp 0.4s ease both;
        }
        .form-alert.success { background: var(--success-bg); border: 1px solid rgba(78,158,110,0.3); color: #7ecf9a; }
        .form-alert.error   { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.3);  color: #f09090; }

        /* PANEL */
        .panel { background: var(--slate); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; margin-bottom: 1.25rem; animation: fadeUp 0.5s ease both; }
        .panel + .panel { animation-delay: 0.04s; }
        .panel-header {
            padding: 0.85rem 1.25rem;
            border-bottom: 1px solid var(--border-soft);
            display: flex; align-items: center; justify-content: space-between;
        }
        .panel-header-title {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 600;
            letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist);
            display: flex; align-items: center; gap: 0.5rem;
        }
        .panel-header-title .step-num {
            width: 20px; height: 20px; border-radius: 50%;
            background: var(--ore-lt); border: 1px solid var(--border);
            color: var(--ore); font-size: 0.65rem; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
        }
        .panel-body { padding: 1.25rem 1.5rem; }

        /* GRID HELPERS */
        .grid-2   { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .grid-3   { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; }
        .grid-4   { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; }
        .grid-auto { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 1rem; }
        .grid-header { display: grid; grid-template-columns: 3fr 1.5fr 1.5fr 1fr; gap: 1rem; }

        /* FIELD */
        .field { display: flex; flex-direction: column; gap: 0.4rem; }
        label {
            font-size: 0.7rem; font-weight: 600; letter-spacing: 0.12em;
            text-transform: uppercase; color: var(--mist);
        }
        .input-wrap {
            display: flex; align-items: center;
            background: var(--steel); border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden; transition: border-color 0.2s;
        }
        .input-wrap:focus-within { border-color: var(--ore); background: rgba(200,169,110,0.04); }
        .input-icon { padding: 0 0.75rem; color: var(--mist); font-size: 0.9rem; flex-shrink: 0; }
        .input-wrap input,
        .input-wrap select {
            flex: 1; background: transparent; border: none; outline: none;
            padding: 0.65rem 0.75rem 0.65rem 0;
            font-family: 'Barlow', sans-serif; font-size: 0.9rem; color: var(--white);
            -webkit-appearance: none;
        }
        .input-wrap select { padding-right: 0.5rem; }
        .input-wrap input::placeholder { color: rgba(136,153,170,0.45); }
        .input-wrap input::-webkit-calendar-picker-indicator { filter: invert(0.7); }
        .input-wrap input::-webkit-inner-spin-button,
        .input-wrap input::-webkit-outer-spin-button { -webkit-appearance: none; }

        /* Concentrado highlight */
        .input-wrap.highlight { border-color: rgba(200,169,110,0.4); }
        .input-wrap.highlight:focus-within { border-color: var(--ore); }
        .input-wrap.highlight .input-icon { color: var(--ore); }
        .input-wrap.highlight input { color: var(--ore); font-weight: 600; font-size: 1rem; font-family: 'Barlow Condensed', sans-serif; }

        /* ---- AUTOMAÇÃO ---- */
        /* Banner de status da conexão */
        .auto-banner {
            background: var(--auto-bg);
            border: 1px solid var(--auto-border);
            border-radius: 4px;
            padding: 0.65rem 1rem;
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 0.5rem;
        }
        .auto-banner-left { display: flex; align-items: center; gap: 0.6rem; }
        .auto-status-dot {
            width: 8px; height: 8px; border-radius: 50%;
            background: var(--mist);
            flex-shrink: 0;
        }
        .auto-status-dot.connected    { background: #7ecf9a; box-shadow: 0 0 6px rgba(126,207,154,0.5); animation: pulse 2s infinite; }
        .auto-status-dot.disconnected { background: #f09090; }
        .auto-status-dot.waiting      { background: var(--ore); animation: pulse 1.5s infinite; }

        .auto-status-label {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem;
            font-weight: 600; letter-spacing: 0.1em; text-transform: uppercase;
            color: var(--auto-color);
        }
        .auto-status-sub { font-size: 0.72rem; color: var(--mist); }

        .auto-btn {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.75rem;
            font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase;
            background: transparent; border: 1px solid var(--auto-border);
            color: var(--auto-color); border-radius: 3px;
            padding: 0.3rem 0.75rem; cursor: pointer; transition: all 0.2s;
        }
        .auto-btn:hover { background: var(--auto-bg); border-color: var(--auto-color); }

        /* Campo com leitura automática */
        .field-auto .input-wrap { border-color: var(--auto-border); }
        .field-auto .input-wrap:focus-within { border-color: var(--auto-color); }
        .field-auto label { color: var(--auto-color); }
        .field-auto .auto-tag {
            font-size: 0.62rem; letter-spacing: 0.08em; text-transform: uppercase;
            color: var(--auto-color); opacity: 0.7; margin-top: 0.1rem;
            display: flex; align-items: center; gap: 0.25rem;
        }
        .field-auto .auto-tag i { font-size: 0.6rem; }

        /* Bloco de leituras ao vivo */
        .live-readings {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            gap: 0.75rem;
        }
        .live-card {
            background: var(--steel);
            border: 1px solid var(--border-soft);
            border-radius: 4px;
            padding: 0.7rem 0.9rem;
            transition: border-color 0.2s;
        }
        .live-card.has-signal { border-color: var(--auto-border); }
        .live-card-label {
            font-size: 0.65rem; font-weight: 600; letter-spacing: 0.14em;
            text-transform: uppercase; color: var(--mist); margin-bottom: 0.35rem;
            display: flex; align-items: center; gap: 0.3rem;
        }
        .live-card-label .dot { width: 5px; height: 5px; border-radius: 50%; background: var(--mist); flex-shrink: 0; }
        .live-card.has-signal .live-card-label .dot { background: var(--auto-color); }
        .live-card-val {
            font-family: 'Barlow Condensed', sans-serif; font-size: 1.4rem;
            font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1;
        }
        .live-card-val.no-signal { color: var(--mist); font-size: 1rem; }
        .live-card-unit { font-size: 0.72rem; color: var(--mist); margin-top: 0.15rem; }

        /* Nota de automação no rodapé do painel */
        .auto-note {
            margin-top: 1rem; padding: 0.65rem 1rem;
            background: var(--auto-bg); border: 1px solid var(--auto-border);
            border-radius: 4px; font-size: 0.75rem; color: var(--mist);
            display: flex; align-items: flex-start; gap: 0.5rem;
        }
        .auto-note i { color: var(--auto-color); flex-shrink: 0; margin-top: 0.05rem; }

        /* ---- SUBMIT ---- */
        .submit-section { margin-top: 1.5rem; animation: fadeUp 0.5s 0.2s ease both; }
        .submit-btn {
            width: 100%; padding: 0.9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700;
            letter-spacing: 0.16em; text-transform: uppercase;
            background: var(--ore); color: var(--ink);
            border: none; border-radius: 4px; cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .submit-btn:hover  { background: var(--ore-dk); }
        .submit-btn:active { transform: scale(0.99); }

        .rdo-note {
            margin-top: 1rem; padding: 0.65rem 1rem;
            background: var(--steel); border: 1px solid var(--border-soft);
            border-radius: 4px; font-size: 0.78rem; color: var(--mist);
            display: flex; align-items: center; gap: 0.5rem;
        }
        .rdo-note i { color: var(--ore); }
        .rdo-note a { color: var(--ore); text-decoration: none; }
        .rdo-note a:hover { text-decoration: underline; }

        /* ANIMATIONS */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50%       { opacity: 0.4; }
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            .main { padding: 1rem; }
            .topbar { padding: 0 1rem; }
            .topbar-nav .btn-nav span { display: none; }
            .grid-2, .grid-3, .grid-4, .grid-header { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .grid-2, .grid-3, .grid-4, .grid-header { grid-template-columns: 1fr; }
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
        <span class="module-name">Produção</span>
    </div>
    <nav class="topbar-nav">
        <a href="../dashboard.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-house-door"></i> <span>Início</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Mineração</p>
        <div class="ore-rule"></div>
        <h1>Boletim de Produção</h1>
        <p>Controle de processos · <?= date('d/m/Y') ?></p>
    </div>

    <?php if ($msg_text): ?>
    <div class="form-alert <?= $msg_type ?>">
        <i class="bi bi-<?= $msg_type === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
        <?= htmlspecialchars($msg_text) ?>
    </div>
    <?php endif; ?>

    <form method="POST" id="formProducao">

        <!-- ========== PAINEL 0: IDENTIFICAÇÃO DO TURNO ========== -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-header-title">
                    <span class="step-num">0</span>
                    Identificação do Turno
                </div>
            </div>
            <div class="panel-body">
                <div class="grid-header">
                    <div class="field">
                        <label>Data do Registro</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-calendar-event"></i></span>
                            <input type="date" name="data_registro" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Início</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-play-circle"></i></span>
                            <input type="time" name="hora_inicio_turno" id="hora_inicio_turno" value="<?= htmlspecialchars($hora_inicio_turno) ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Término</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-stop-circle"></i></span>
                            <input type="time" name="hora_fim_turno" id="hora_fim_turno" value="<?= htmlspecialchars($hora_fim_turno) ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Turno</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-person-badge"></i></span>
                            <select name="turno" id="turno">
                                <?php foreach (['A', 'B', 'C', 'D'] as $opcaoTurno): ?>
                                    <option value="<?= $opcaoTurno ?>" <?= $turno === $opcaoTurno ? 'selected' : '' ?>><?= $opcaoTurno ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========== PAINEL 1: ALIMENTAÇÃO E POLPA ========== -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-header-title">
                    <span class="step-num">1</span>
                    Alimentação e Polpa
                </div>
                <!-- STATUS DA CONEXÃO COM EQUIPAMENTO -->
                <div class="auto-banner" id="autoBanner" style="padding:0.4rem 0.75rem;font-size:0.75rem">
                    <div class="auto-banner-left">
                        <span class="auto-status-dot" id="autoStatusDot"></span>
                        <span class="auto-status-label" id="autoStatusLabel">Sem sinal</span>
                        <span class="auto-status-sub" id="autoStatusSub">—</span>
                    </div>
                    <button type="button" class="auto-btn" id="btnAutoConnect" onclick="toggleAutoConnect()">
                        <i class="bi bi-plug"></i> Conectar
                    </button>
                </div>
            </div>
            <div class="panel-body" style="display:flex;flex-direction:column;gap:1.25rem">

                <!-- LEITURAS AO VIVO DO EQUIPAMENTO -->
                <div>
                    <div style="font-size:0.68rem;letter-spacing:0.14em;text-transform:uppercase;color:var(--auto-color);margin-bottom:0.6rem;display:flex;align-items:center;gap:0.4rem">
                        <i class="bi bi-activity"></i> Leituras em tempo real
                    </div>
                    <div class="live-readings" id="liveReadings">
                        <!-- Os cards são gerados pelo JS via definição abaixo -->
                    </div>
                </div>

                <!-- CAMPOS MANUAIS / PREENCHÍVEIS POR AUTOMAÇÃO -->
                <div class="grid-2">
                    <div class="field field-auto">
                        <label>Entrada de Polpa (m³/h)</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-funnel-fill"></i></span>
                            <input type="number" step="0.01" name="entrada_m3" id="field_entrada_m3"
                                   placeholder="Aguardando..." required>
                        </div>
                        <span class="auto-tag"><i class="bi bi-wifi"></i> Canal: FLOW_FEED</span>
                    </div>
                    <div class="field field-auto">
                        <label>Densidade da Polpa</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-speedometer"></i></span>
                            <input type="number" step="0.001" name="densidade" id="field_densidade"
                                   placeholder="Ex: 1.250">
                        </div>
                        <span class="auto-tag"><i class="bi bi-wifi"></i> Canal: DENSITY_FEED</span>
                    </div>
                </div>

                <!-- NOTA DE INTEGRAÇÃO -->
                <div class="auto-note">
                    <i class="bi bi-cpu"></i>
                    <span>
                        <strong style="color:var(--auto-color)">Automação:</strong>
                        campos marcados com <i class="bi bi-wifi" style="color:var(--auto-color)"></i> serão
                        preenchidos automaticamente via protocolo
                        <strong>Modbus TCP / OPC-UA</strong> quando o equipamento estiver conectado.
                        A edição manual continua disponível como fallback.
                    </span>
                </div>
            </div>
        </div>

        <!-- ========== PAINEL 2: PARÂMETROS TÉCNICOS ========== -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-header-title">
                    <span class="step-num">2</span>
                    Parâmetros Técnicos — RPM / mm
                </div>
                <span style="font-size:0.68rem;color:var(--mist);letter-spacing:0.08em">7 variáveis</span>
            </div>
            <div class="panel-body">
                <div class="grid-auto" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr))">

                    <?php
                    $campos_rpm = [
                        ['name' => 'ba_01_rpm',            'label' => 'BA 01',          'icon' => 'bi-gear-wide-connected', 'canal' => 'RPM_BA01',   'unit' => 'RPM'],
                        ['name' => 'bp_01_rpm',            'label' => 'BP 01',          'icon' => 'bi-gear-wide-connected', 'canal' => 'RPM_BP01',   'unit' => 'RPM'],
                        ['name' => 'bp_02_rpm',            'label' => 'BP 02',          'icon' => 'bi-gear-wide-connected', 'canal' => 'RPM_BP02',   'unit' => 'RPM'],
                        ['name' => 'bp_03_rpm',            'label' => 'BP 03',          'icon' => 'bi-gear-wide-connected', 'canal' => 'RPM_BP03',   'unit' => 'RPM'],
                        ['name' => 'correia_rpm',          'label' => 'Correia',        'icon' => 'bi-arrow-repeat',        'canal' => 'RPM_BELT',   'unit' => 'RPM'],
                        ['name' => 'vibratorio_rpm',       'label' => 'Vibratório',     'icon' => 'bi-soundwave',           'canal' => 'RPM_VIB',    'unit' => 'RPM'],
                        ['name' => 'amplitude_vibratorio', 'label' => 'Amplitude',      'icon' => 'bi-bar-chart-steps',     'canal' => 'AMP_VIB',    'unit' => 'mm'],
                    ];
                    foreach ($campos_rpm as $c): ?>
                    <div class="field field-auto">
                        <label><?= $c['label'] ?> <span style="color:var(--mist);font-weight:400">(<?= $c['unit'] ?>)</span></label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi <?= $c['icon'] ?>"></i></span>
                            <input type="number" step="<?= $c['unit'] === 'mm' ? '0.01' : '1' ?>"
                                   name="<?= $c['name'] ?>"
                                   id="field_<?= $c['name'] ?>"
                                   placeholder="—">
                        </div>
                        <span class="auto-tag"><i class="bi bi-wifi"></i> <?= $c['canal'] ?></span>
                    </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>

        <!-- ========== PAINEL 3: RESULTADO FINAL ========== -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-header-title">
                    <span class="step-num">3</span>
                    Resultado Final da Amostragem
                </div>
            </div>
            <div class="panel-body">
                <div class="grid-2">
                    <div class="field">
                        <label>Produção — Concentrado (m³/h)</label>
                        <div class="input-wrap highlight">
                            <span class="input-icon"><i class="bi bi-trophy-fill"></i></span>
                            <input type="number" step="0.01" name="concentrado_m3" id="field_concentrado_m3"
                                   placeholder="0,00" required>
                        </div>
                        <span class="auto-tag" style="color:var(--ore);opacity:0.8">
                            <i class="bi bi-wifi"></i> Canal: FLOW_CONC
                        </span>
                    </div>
                    <div class="field">
                        <label>Rejeito Global (m³/h)</label>
                        <div class="input-wrap">
                            <span class="input-icon" style="color:#f09090"><i class="bi bi-trash3"></i></span>
                            <input type="number" step="0.01" name="rejeito_global_m3" id="field_rejeito_global_m3"
                                   placeholder="0,00">
                        </div>
                        <span class="auto-tag"><i class="bi bi-wifi"></i> Canal: FLOW_REJ</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========== SUBMIT ========== -->
        <div class="submit-section">
            <button type="submit" class="submit-btn">
                <i class="bi bi-cloud-check"></i> Finalizar Registro de Produção
            </button>
            <div class="rdo-note">
                <i class="bi bi-info-circle"></i>
                Paradas e indisponibilidade devem ser registradas no
                <a href="../rdo/rdo_digital.php">RDO Digital</a>.
            </div>
        </div>

    </form>
</main>

<script>
/* ================================================================
   MÓDULO DE AUTOMAÇÃO — INTEGRAÇÃO COM EQUIPAMENTO
   ================================================================
   Este bloco é a preparação para leitura de dados em tempo real
   via AJAX/WebSocket a partir de um gateway Modbus TCP ou OPC-UA.

   COMO EXPANDIR:
   1. Configure o endpoint do gateway no objeto CONFIG abaixo.
   2. Mapeie os canais em CHANNEL_MAP (nome do campo → tag do PLC).
   3. Substitua `mockEquipmentData()` por uma chamada real ao endpoint.
   4. Use `applyReading(channel, value)` para preencher os campos.
   ================================================================ */

const CONFIG = {
    // Endpoint do gateway de dados do equipamento
    // Ex: "http://192.168.1.100/api/readings" (REST) ou "ws://192.168.1.100/ws" (WebSocket)
    endpoint:      null,                  // <<< preencha com o IP/URL do equipamento
    protocol:      'modbus',             // 'modbus' | 'opcua' | 'websocket' | 'rest'
    pollIntervalMs: 3000,                 // Intervalo de polling em ms
    timeout:        5000,                 // Timeout de conexão em ms
    unitId:         1,                    // Modbus Unit ID
    // Credenciais OPC-UA (se aplicável)
    opcua: { username: null, password: null }
};

// Mapa de canais: { id_do_campo: { channel: 'TAG_NO_PLC', unit: 'RPM', decimals: 0 } }
const CHANNEL_MAP = {
    field_entrada_m3:           { channel: 'FLOW_FEED',  unit: 'm³/h', decimals: 2 },
    field_densidade:            { channel: 'DENSITY_FEED', unit: 'g/cm³', decimals: 3 },
    field_ba_01_rpm:            { channel: 'RPM_BA01',   unit: 'RPM',  decimals: 0 },
    field_bp_01_rpm:            { channel: 'RPM_BP01',   unit: 'RPM',  decimals: 0 },
    field_bp_02_rpm:            { channel: 'RPM_BP02',   unit: 'RPM',  decimals: 0 },
    field_bp_03_rpm:            { channel: 'RPM_BP03',   unit: 'RPM',  decimals: 0 },
    field_correia_rpm:          { channel: 'RPM_BELT',   unit: 'RPM',  decimals: 0 },
    field_vibratorio_rpm:       { channel: 'RPM_VIB',    unit: 'RPM',  decimals: 0 },
    field_amplitude_vibratorio: { channel: 'AMP_VIB',    unit: 'mm',   decimals: 2 },
    field_concentrado_m3:       { channel: 'FLOW_CONC',  unit: 'm³/h', decimals: 2 },
    field_rejeito_global_m3:    { channel: 'FLOW_REJ',   unit: 'm³/h', decimals: 2 },
};

let autoConnected = false;
let pollTimer     = null;

/* ------ Renderiza os live cards ------ */
function buildLiveCards() {
    const container = document.getElementById('liveReadings');
    container.innerHTML = '';
    Object.entries(CHANNEL_MAP).forEach(([fieldId, meta]) => {
        const card = document.createElement('div');
        card.className  = 'live-card';
        card.id         = 'live_' + fieldId;
        card.innerHTML  = `
            <div class="live-card-label">
                <span class="dot"></span>
                ${meta.channel}
            </div>
            <div class="live-card-val no-signal" id="lval_${fieldId}">—</div>
            <div class="live-card-unit">${meta.unit}</div>`;
        container.appendChild(card);
    });
}

/* ------ Aplica uma leitura no campo e no live card ------ */
function applyReading(fieldId, value) {
    const meta  = CHANNEL_MAP[fieldId];
    if (!meta) return;

    const input = document.getElementById(fieldId);
    const lval  = document.getElementById('lval_' + fieldId);
    const card  = document.getElementById('live_' + fieldId);

    const formatted = parseFloat(value).toFixed(meta.decimals);

    if (input && input.value === '') input.value = formatted; // só preenche se vazio
    if (lval) {
        lval.textContent = formatted;
        lval.classList.remove('no-signal');
    }
    if (card) card.classList.add('has-signal');
}

/* ------ Simula dados do equipamento (REMOVER em produção) ------ */
function mockEquipmentData() {
    /*
     * SUBSTITUA esta função por uma chamada real:
     *
     * --- REST (polling) ---
     * fetch(CONFIG.endpoint, { signal: AbortSignal.timeout(CONFIG.timeout) })
     *   .then(r => r.json())
     *   .then(data => {
     *       // data deve ser: { "FLOW_FEED": 12.5, "RPM_BA01": 1450, ... }
     *       Object.entries(CHANNEL_MAP).forEach(([fieldId, meta]) => {
     *           if (data[meta.channel] !== undefined) applyReading(fieldId, data[meta.channel]);
     *       });
     *   });
     *
     * --- WebSocket (streaming) ---
     * const ws = new WebSocket(CONFIG.endpoint);
     * ws.onmessage = (e) => {
     *     const data = JSON.parse(e.data);
     *     Object.entries(CHANNEL_MAP).forEach(([fieldId, meta]) => {
     *         if (data[meta.channel] !== undefined) applyReading(fieldId, data[meta.channel]);
     *     });
     * };
     */

    // Dados simulados para demonstração da UI
    const mock = {
        FLOW_FEED:    (10 + Math.random() * 5).toFixed(2),
        DENSITY_FEED: (1.2 + Math.random() * 0.1).toFixed(3),
        RPM_BA01:     Math.round(1400 + Math.random() * 100),
        RPM_BP01:     Math.round(1430 + Math.random() * 80),
        RPM_BP02:     Math.round(1420 + Math.random() * 90),
        RPM_BP03:     Math.round(1410 + Math.random() * 70),
        RPM_BELT:     Math.round(900  + Math.random() * 50),
        RPM_VIB:      Math.round(1800 + Math.random() * 200),
        AMP_VIB:      (3.5  + Math.random() * 0.5).toFixed(2),
        FLOW_CONC:    (6 + Math.random() * 2).toFixed(2),
        FLOW_REJ:     (3 + Math.random() * 1).toFixed(2),
    };

    Object.entries(CHANNEL_MAP).forEach(([fieldId, meta]) => {
        if (mock[meta.channel] !== undefined) applyReading(fieldId, mock[meta.channel]);
    });
}

/* ------ Inicia/para conexão automática ------ */
function toggleAutoConnect() {
    if (autoConnected) {
        disconnectAuto();
    } else {
        connectAuto();
    }
}

function connectAuto() {
    setStatus('waiting', 'Conectando...', CONFIG.endpoint || 'endpoint não configurado');
    document.getElementById('btnAutoConnect').innerHTML = '<i class="bi bi-x-lg"></i> Cancelar';

    // Se não há endpoint configurado, usa mock após 1s
    setTimeout(() => {
        if (!CONFIG.endpoint) {
            setStatus('connected', 'Simulação ativa', 'Dados sintéticos — configure CONFIG.endpoint');
        } else {
            setStatus('connected', 'Conectado', CONFIG.endpoint);
        }
        autoConnected = true;
        document.getElementById('btnAutoConnect').innerHTML = '<i class="bi bi-plug-fill"></i> Desconectar';
        pollTimer = setInterval(mockEquipmentData, CONFIG.pollIntervalMs);
        mockEquipmentData(); // leitura imediata
    }, 1000);
}

function disconnectAuto() {
    clearInterval(pollTimer);
    autoConnected = false;
    setStatus('', 'Sem sinal', '—');
    document.getElementById('btnAutoConnect').innerHTML = '<i class="bi bi-plug"></i> Conectar';

    // Limpa live cards
    document.querySelectorAll('.live-card').forEach(c => c.classList.remove('has-signal'));
    document.querySelectorAll('[id^="lval_"]').forEach(v => {
        v.textContent = '—';
        v.classList.add('no-signal');
    });
}

function setStatus(state, label, sub) {
    const dot = document.getElementById('autoStatusDot');
    const lbl = document.getElementById('autoStatusLabel');
    const sbj = document.getElementById('autoStatusSub');
    dot.className = 'auto-status-dot ' + state;
    lbl.textContent = label;
    sbj.textContent = sub;
}

/* ------ Init ------ */
document.addEventListener('DOMContentLoaded', () => {
    buildLiveCards();
    setStatus('', 'Sem sinal', 'Clique em Conectar para iniciar');
    const turnoSelect = document.getElementById('turno');
    const inicioTurnoInput = document.getElementById('hora_inicio_turno');
    const fimTurnoInput = document.getElementById('hora_fim_turno');
    turnoSelect.addEventListener('change', () => {
        const noturno = ['C', 'D'].includes(turnoSelect.value);
        inicioTurnoInput.value = noturno ? '20:00' : '08:00';
        fimTurnoInput.value = noturno ? '08:00' : '20:00';
    });
});
</script>
</body>
</html>