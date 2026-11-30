<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/qualidade.php');

$hoje = date('Y-m-d');
$data_filtro = isset($_GET['data']) ? $_GET['data'] : $hoje;

$sql = "SELECT * FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $data_filtro);
$stmt->execute();
$amostras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$msg_map = [
    'success'  => ['success', 'Amostra atualizada com sucesso.'],
    'notfound' => ['error',   'Amostra não encontrada.'],
];
$flash = isset($_GET['msg']) && isset($msg_map[$_GET['msg']]) ? $msg_map[$_GET['msg']] : null;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Amostras | Plus Mineral</title>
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
        .btn-nav-outline { color: var(--ore); border-color: var(--border); }
        .btn-nav-outline:hover { background: var(--ore-lt); border-color: var(--ore); }

        /* MAIN */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 1200px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header {
            display: flex; align-items: flex-start; justify-content: space-between;
            flex-wrap: wrap; gap: 1rem;
            margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border);
            animation: fadeUp 0.5s ease both;
        }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* FILTER BAR */
        .filter-bar {
            display: flex; align-items: center; gap: 0.5rem;
        }
        .filter-input-wrap {
            display: flex; align-items: center;
            background: var(--steel); border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden; transition: border-color 0.2s;
        }
        .filter-input-wrap:focus-within { border-color: var(--ore); }
        .filter-input-wrap input {
            background: transparent; border: none; outline: none;
            padding: 0.5rem 0.75rem;
            font-family: 'Barlow', sans-serif; font-size: 0.88rem; color: var(--white);
        }
        .filter-input-wrap input::-webkit-calendar-picker-indicator { filter: invert(0.7); }

        /* FLASH */
        .flash {
            border-radius: 4px; padding: 0.7rem 1rem;
            font-size: 0.85rem; margin-bottom: 1.5rem;
            display: flex; align-items: center; gap: 0.5rem;
            animation: fadeUp 0.4s ease both;
        }
        .flash.success { background: var(--success-bg); border: 1px solid rgba(78,158,110,0.3); color: #7ecf9a; }
        .flash.error   { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.3);  color: #f09090; }

        /* PANEL */
        .panel { background: var(--slate); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; animation: fadeUp 0.5s 0.05s ease both; }

        .panel-topbar {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.85rem 1.25rem;
            border-bottom: 1px solid var(--border-soft);
        }
        .panel-date {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.12em; text-transform: uppercase;
            color: var(--mist);
            display: flex; align-items: center; gap: 0.4rem;
        }

        /* TABLE */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }

        thead th {
            padding: 0.7rem 1rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 600;
            letter-spacing: 0.15em; text-transform: uppercase; color: var(--mist);
            background: var(--steel); border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        tbody tr { border-bottom: 1px solid var(--border-soft); transition: background 0.15s; }
        tbody tr:hover { background: rgba(255,255,255,0.03); }
        tbody td { padding: 0.75rem 1rem; color: var(--cloud); vertical-align: middle; }
        .chem-values { min-width:190px; display:grid; gap:.18rem; font-size:.75rem; }
        .chem-values span { white-space:nowrap; }
        .chem-values b { color:var(--mist); font-weight:500; margin-right:.2rem; }

        .time-cell {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.1rem; font-weight: 700;
            color: var(--white); letter-spacing: 0.04em;
        }

        .grade-pill {
            display: inline-flex; align-items: center;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.72rem; font-weight: 700;
            letter-spacing: 0.1em; text-transform: uppercase;
            padding: 0.2rem 0.65rem; border-radius: 20px; white-space: nowrap;
        }
        .grade-high { background: rgba(78,158,110,0.1);  border: 1px solid rgba(78,158,110,0.3);  color: #7ecf9a; }
        .grade-std  { background: rgba(200,145,62,0.1);  border: 1px solid rgba(200,145,62,0.3);  color: #dba96a; }
        .grade-low  { background: rgba(217,79,79,0.1);   border: 1px solid rgba(217,79,79,0.3);   color: #f09090; }

        .val-cell { font-weight: 600; color: var(--white); }
        .val-danger { color: #f09090; font-weight: 600; }

        .empty-state { text-align: center; padding: 4rem 1rem; color: var(--mist); }
        .empty-state i { display: block; font-size: 2rem; margin-bottom: 0.75rem; opacity: 0.3; }

        /* ACTIONS DROPDOWN */
        .action-btn {
            background: var(--steel); border: 1px solid var(--border-soft); color: var(--mist);
            border-radius: 4px; padding: 0.3rem 0.6rem; cursor: pointer;
            font-size: 0.85rem; transition: all 0.15s; position: relative;
        }
        .action-btn:hover { background: var(--steel-lt); border-color: var(--border); color: var(--white); }

        /* Dropdown via BS5 - styled */
        .dropdown-menu {
            background: var(--slate) !important;
            border: 1px solid var(--border) !important;
            border-radius: 4px !important;
            padding: 0.4rem 0 !important;
            box-shadow: 0 8px 24px rgba(0,0,0,0.4) !important;
            min-width: 160px !important;
        }
        .dropdown-item {
            color: var(--cloud) !important;
            font-size: 0.85rem !important;
            padding: 0.5rem 1rem !important;
            display: flex !important;
            align-items: center !important;
            gap: 0.5rem !important;
            transition: background 0.15s !important;
        }
        .dropdown-item:hover { background: rgba(255,255,255,0.05) !important; color: var(--white) !important; }
        .dropdown-item.text-danger { color: #f09090 !important; }
        .dropdown-item.text-danger:hover { background: var(--danger-bg) !important; }
        .dropdown-divider { border-color: var(--border-soft) !important; }

        /* BOTTOM ACTIONS */
        .bottom-row { display: flex; gap: 0.75rem; margin-top: 1.5rem; animation: fadeUp 0.5s 0.1s ease both; }

        /* PRINT */
        @media print {
            .topbar, .filter-bar, .bottom-row, .action-btn, .dropdown { display: none !important; }
            body { background: white; color: black; }
            .panel { border: 1px solid #ccc; }
            thead th { background: #f0f0f0; color: black; }
            tbody td { color: black; }
        }

        /* ANIMATION */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .main { padding: 1rem; }
            .topbar { padding: 0 1rem; }
            .topbar-nav .btn-nav span { display: none; }
            .page-header { flex-direction: column; }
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
        <a href="cadastrar_qualidade.php" class="btn-nav btn-nav-ore">
            <i class="bi bi-plus-circle"></i> <span>Nova Análise</span>
        </a>
        <a href="../rdo/configuracao_equipamento.php?data=<?= urlencode($data_filtro) ?>" class="btn-nav btn-nav-outline">
            <i class="bi bi-sliders"></i> <span>Parâmetros do Equipamento</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Qualidade</p>
            <div class="ore-rule"></div>
            <h1>Histórico de Amostras</h1>
            <p>Análises químicas por turno</p>
        </div>
        <form method="GET" class="filter-bar">
            <div class="filter-input-wrap">
                <input type="date" name="data" value="<?= htmlspecialchars($data_filtro) ?>">
            </div>
            <button type="submit" class="btn-nav btn-nav-outline">
                <i class="bi bi-funnel"></i> Filtrar
            </button>
        </form>
    </div>

    <!-- FLASH -->
    <?php if ($flash): ?>
    <div class="flash <?= $flash[0] ?>">
        <i class="bi bi-<?= $flash[0] === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
        <?= htmlspecialchars($flash[1]) ?>
    </div>
    <?php endif; ?>

    <!-- PANEL -->
    <div class="panel">
        <div class="panel-topbar">
            <div class="panel-date">
                <i class="bi bi-calendar3"></i>
                <?= date('d/m/Y', strtotime($data_filtro)) ?>
                <span style="margin-left:0.5rem;color:var(--ore);font-weight:700"><?= count($amostras) ?> amostra<?= count($amostras) !== 1 ? 's' : '' ?></span>
            </div>
            <a href="cadastrar_qualidade.php" class="btn-nav btn-nav-ghost" style="font-size:0.75rem;padding:0.3rem 0.75rem">
                <i class="bi bi-plus"></i> Nova
            </a>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th style="padding-left:1.5rem">Hora</th>
                        <th>Classificação</th>
                        <th>Alimentação</th>
                        <th>Concentrado</th>
                        <th>Rejeito</th>
                        <th style="text-align:center">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($amostras)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-search"></i>
                                    Nenhuma amostra encontrada para esta data.
                                </div>
                            </td>
                        </tr>
                    <?php else:
                        foreach ($amostras as $am):
                            if ($am['concentrado_fe'] >= 62) {
                                $grade_class = 'grade-high'; $grade_label = 'HIGH';
                            } elseif ($am['concentrado_fe'] >= 60) {
                                $grade_class = 'grade-std';  $grade_label = 'STD';
                            } else {
                                $grade_class = 'grade-low';  $grade_label = 'LOW';
                            }
                    ?>
                        <tr>
                            <td style="padding-left:1.5rem">
                                <span class="time-cell"><?= date('H:i', strtotime($am['hora_amostra'])) ?></span>
                            </td>
                            <td>
                                <span class="grade-pill <?= $grade_class ?>"><?= $grade_label ?></span>
                            </td>
                            <?php foreach (camposQualidadePorFluxo() as $fluxo): ?>
                                <td>
                                    <div class="chem-values">
                                        <?php foreach ($fluxo['fields'] as $campo => $definicao): ?>
                                            <span><b><?= htmlspecialchars(str_replace(' (%)', '', $definicao['label'])) ?></b>
                                                <?= $am[$campo] !== null ? number_format((float)$am[$campo], 3, ',', '.') . '%' : '—' ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            <?php endforeach; ?>
                            <td style="text-align:center">
                                <div class="dropdown">
                                    <button class="action-btn" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a class="dropdown-item" href="editar_amostra.php?id=<?= $am['id'] ?>">
                                                <i class="bi bi-pencil"></i> Editar
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <a class="dropdown-item text-danger"
                                               href="excluir_amostra.php?id=<?= $am['id'] ?>"
                                               onclick="return confirm('Excluir esta amostra permanentemente?')">
                                                <i class="bi bi-trash"></i> Excluir
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BOTTOM -->
    <div class="bottom-row">
        <a href="dashboard_qualidade.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-arrow-left"></i> Painel
        </a>
        <button onclick="window.print()" class="btn-nav btn-nav-ghost">
            <i class="bi bi-printer"></i> Imprimir
        </button>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>