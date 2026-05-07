<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$hoje = date('Y-m-d');
$data_filtro = isset($_GET['data']) ? $_GET['data'] : $hoje;

// Busca todas as amostras da data selecionada
$sql = "SELECT * FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $data_filtro);
$stmt->execute();
$amostras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lista de Amostras | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-green: #073532; --plus-gold: #b08d57; --plus-light: #f4f7f6; }
        body { background-color: var(--plus-light); font-family: 'Segoe UI', sans-serif; }
        
        .card { border: none; border-radius: 12px; }
        .header-list { background: var(--plus-green); color: white; border-radius: 12px 12px 0 0; }
        .badge-teor { width: 70px; padding: 6px; font-size: 0.8rem; }
        .btn-plus { background: var(--plus-green); color: white; border: none; }
        .btn-plus:hover { background: #0a4a46; color: white; }
        
        .table-container { background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); overflow: hidden; }

        /* Estilo para Mobile (Cards) */
        @media (max-width: 768px) {
            .table-responsive thead { display: none; } /* Esconde o cabeçalho da tabela */
            .table-responsive border-0 { border: 0; }
            .table-responsive tr { 
                display: block; 
                border-bottom: 2px solid #eee; 
                padding: 105px 20px; 
                position: relative;
            }
            .table-responsive td { 
                display: flex; 
                justify-content: space-between; 
                align-items: center; 
                border: none; 
                padding: 5px 10px !important;
                text-align: right;
            }
            /* Adiciona o rótulo antes do valor no mobile */
            .table-responsive td::before { 
                content: attr(data-label); 
                font-weight: bold; 
                text-transform: uppercase; 
                font-size: 0.75rem; 
                color: #666; 
                text-align: left;
            }
            .table-responsive td:last-child { 
                position: absolute; 
                top: 15px; 
                right: 10px; 
                width: auto;
            }
            .badge-teor { width: 60px; }
            .mobile-full-width { width: 100%; }
        }

        /* Ajuste de impressão */
        @media print {
            .btn, .form-control, .dropdown { display: none !important; }
            body { padding: 0 !important; background: white; }
            .table-container { box-shadow: none; border: 1px solid #ccc; }
        }
    </style>
</head>
<body class="p-2 p-md-4">

<div class="container-fluid">
    <div class="row mb-3 align-items-center g-3">
        <div class="col-12 col-md-6">
            <h4 class="fw-bold mb-1" style="color: var(--plus-green);">
                <i class="bi bi-funnel me-2"></i>Histórico
            </h4>
            <p class="text-muted small mb-0">Análises químicas por turno.</p>
        </div>
        <div class="col-12 col-md-6">
            <form method="GET" class="row g-2 justify-content-md-end">
                <div class="col-8 col-md-auto">
                    <input type="date" name="data" class="form-control shadow-sm rounded-pill" value="<?= $data_filtro ?>">
                </div>
                <div class="col-4 col-md-auto">
                    <button type="submit" class="btn btn-plus rounded-pill w-100 px-4">Filtrar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-container">
        <div class="header-list p-3 d-flex justify-content-between align-items-center">
            <span class="small fw-bold"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y', strtotime($data_filtro)) ?></span>
            <a href="cadastrar_qualidade.php" class="btn btn-light btn-sm fw-bold text-success rounded-pill px-3 shadow-sm">
                <i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline">Novo</span>
            </a>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light text-muted small text-uppercase">
                    <tr>
                        <th class="ps-4">Hora</th>
                        <th>Status</th>
                        <th>Teor Fe</th>
                        <th>Sílica</th>
                        <th>Alim.</th>
                        <th>Rejeito</th>
                        <th class="text-center">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($amostras)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-search fs-1 d-block mb-2"></i>
                                Nenhuma amostra encontrada.
                            </td>
                        </tr>
                    <?php else: foreach ($amostras as $am): 
                        $cor = ($am['concentrado_fe'] >= 62) ? 'success' : (($am['concentrado_fe'] >= 60) ? 'warning text-dark' : 'danger');
                        $label = ($am['concentrado_fe'] >= 62) ? 'HIGH' : (($am['concentrado_fe'] >= 60) ? 'STD' : 'LOW');
                    ?>
                        <tr>
                            <td class="ps-4 fw-bold" data-label="Hora"><?= date('H:i', strtotime($am['hora_amostra'])) ?></td>
                            <td data-label="Status"><span class="badge bg-<?= $cor ?> badge-teor rounded-pill"><?= $label ?></span></td>
                            <td class="fw-bold" data-label="Teor Fe"><?= number_format($am['concentrado_fe'], 2, ',', '.') ?>%</td>
                            <td data-label="Sílica"><?= number_format($am['concentrado_si'], 2, ',', '.') ?>%</td>
                            <td data-label="Alimentação"><?= number_format($am['alimentacao_fe'], 2, ',', '.') ?>%</td>
                            <td class="text-danger" data-label="Rejeito"><?= number_format($am['rejeito_fe'], 2, ',', '.') ?>%</td>
                            <td class="text-center">
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm rounded-circle shadow-sm" data-bs-toggle="dropdown">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                        <li><a class="dropdown-item" href="editar_amostra.php?id=<?= $am['id'] ?>"><i class="bi bi-pencil me-2"></i> Editar</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="excluir_amostra.php?id=<?= $am['id'] ?>" onclick="return confirm('Excluir amostra permanentemente?')"><i class="bi bi-trash me-2"></i> Excluir</a></li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4 row g-2">
        <div class="col-6 col-md-auto">
            <a href="dashboard_qualidade.php" class="btn btn-outline-dark rounded-pill px-4 w-100">
                <i class="bi bi-arrow-left me-2"></i>Painel
            </a>
        </div>
        <div class="col-6 col-md-auto">
            <button onclick="window.print()" class="btn btn-outline-secondary rounded-pill px-4 w-100">
                <i class="bi bi-printer me-2"></i>Imprimir
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>