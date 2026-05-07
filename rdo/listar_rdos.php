<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// --- INSERIR FUNÇÃO DE PROCESSAMENTO AQUI ---
function calcularIndicadoresRDO($conn, $rdo_id, $data_rdo) {
    // Define tempo calendário (720 min = 12h)
    $min_cal = 720; 
    
    // Busca paradas deste RDO específico
    $sql = "SELECT * FROM rdo_paradas WHERE rdo_id = $rdo_id";
    $res = $conn->query($sql);
    
    $p1 = 0; $p2 = 0; $hm_real = 0; $mecanica = 0; $eletrica = 0; $processo = 0;
    
    while ($row = $res->fetch_assoc()) {
        $min = (int)$row['real_min'];
        $area = mb_strtolower($row['area'] ?? '', 'UTF-8');
        
        if (strpos($area, 'itaminas') !== false) {
            $p2 += $min;
        } elseif (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false || strpos($area, 'eletrica') !== false || strpos($area, 'elétrica') !== false) {
            $hm_real += $min; // Simplificado para o listar (tempo total)
            if (strpos($area, 'mec') !== false) $mecanica += $min;
            else $eletrica += $min;
        } else {
            $p1 += $min;
            if (strpos($area, 'processo') !== false) $processo += $min;
        }
    }
    
    // Cálculos de Percentual
    $df = (($min_cal - $hm_real) / $min_cal) * 100;
    $ut = (max(0, $min_cal - ($p1 + $p2 + $hm_real)) / $min_cal) * 100;
    
    return [
        'df' => $df, 'ut' => $ut, 'p1' => $p1, 'p2' => $p2, 
        'mec' => $mecanica, 'ele' => $eletrica, 'proc' => $processo, 'cal' => $min_cal
    ];
}

$filtro_data = $_GET['data'] ?? '';
$filtro_turno = $_GET['turno'] ?? '';

// SQL atualizado: Subqueries para fotos, áreas de paradas e contagem de densidades
$sql = "SELECT r.*, 
        (SELECT COUNT(*) FROM rdo_fotos f WHERE f.rdo_id = r.id) as total_fotos,
        (SELECT COUNT(*) FROM rdo_densidades d WHERE d.rdo_id = r.id) as total_densidades,
        (SELECT GROUP_CONCAT(DISTINCT area) FROM rdo_paradas WHERE rdo_id = r.id) as areas_paradas
        FROM rdo_mineracao r 
        WHERE 1=1";

if (!empty($filtro_data)) {
    $sql .= " AND r.data_rdo = '" . $conn->real_escape_string($filtro_data) . "'";
}
if (!empty($filtro_turno)) {
    $sql .= " AND r.turno = '" . $conn->real_escape_string($filtro_turno) . "'";
}

$sql .= " ORDER BY r.data_rdo DESC, r.id DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de RDOs | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; }
        .table-card { border-radius: 12px; overflow: hidden; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.05); background: white; }
        .badge-turno { width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; font-weight: bold; font-size: 0.75rem; text-transform: uppercase; }
        /* Cores dos Turnos */
        .bg-turno-a { background-color: #e0f2fe; color: #0369a1; }
        .bg-turno-b { background-color: #f1f5f9; color: #475569; }
        .bg-turno-c { background-color: #fef3c7; color: #92400e; }
        .bg-turno-d { background-color: #dcfce7; color: #166534; }
        
        .hover-row:hover { background-color: #f8fafc !important; transition: 0.2s; }
        .table thead th { background-color: #073532; color: white; font-weight: 500; border: none; padding: 15px 10px; }
        .btn-gold { background-color: #b08d57; color: white; border: none; }
        .btn-gold:hover { background-color: #8c7045; color: white; }
        .detail-row { background-color: #f1f5f9; display: none; }
        .progress { height: 8px; border-radius: 10px; }
        .card-ind { border: 1px solid #e2e8f0; background: white; border-radius: 8px; padding: 10px; }
    </style>
</head>
<body class="py-4">

<div class="container">
    <div class="row align-items-center mb-4">
        <div class="col-md-6">
            <h3 class="fw-bold text-dark mb-1"><i class="bi bi-journal-check text-success me-2"></i>Histórico de RDOs</h3>
            <p class="text-muted small">Monitoramento de Processos e Densidade | Plus Mineral</p>
        </div>
        <div class="col-md-6 text-md-end">
            <a href="dashboard.php" class="btn btn-outline-secondary me-2 shadow-sm"><i class="bi bi-speedometer2"></i> Painel</a>
            <a href="lancar_rdo.php" class="btn btn-success shadow-sm px-4"><i class="bi bi-plus-lg"></i> Novo RDO</a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4 rounded-4">
        <div class="card-body p-3">
            <form class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Data do Relatório</label>
                    <input type="date" name="data" class="form-control form-control-sm" value="<?= htmlspecialchars($filtro_data) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Turno</label>
                    <select name="turno" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="A" <?= $filtro_turno == 'A' ? 'selected' : '' ?>>Turno A</option>
                        <option value="B" <?= $filtro_turno == 'B' ? 'selected' : '' ?>>Turno B</option>
                        <option value="C" <?= $filtro_turno == 'C' ? 'selected' : '' ?>>Turno C</option>
                        <option value="D" <?= $filtro_turno == 'D' ? 'selected' : '' ?>>Turno D</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 shadow-sm"><i class="bi bi-funnel"></i> Filtrar</button>
                </div>
                <div class="col-md-1">
                    <a href="listar_rdos.php" class="btn btn-light btn-sm w-100 border shadow-sm" title="Limpar Filtros"><i class="bi bi-eraser"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="container">
    <div class="card table-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="ps-4">Data</th>
                        <th class="text-center">Turno</th>
                        <th>Líder</th>
                        <th>UT %</th> <th class="text-center">Status</th>
                        <th class="text-end pe-4">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($result && $result->num_rows > 0): ?>
                        <?php while($r = $result->fetch_assoc()): 
                            $ind = calcularIndicadoresRDO($conn, $r['id'], $r['data_rdo']);
                            $cor_ut = ($ind['ut'] >= 80) ? 'success' : 'danger';
                        ?>
                        <tr class="hover-row" style="cursor: pointer;" onclick="toggleDetails(<?= $r['id'] ?>)">
                            <td class="ps-4 fw-bold"><?= date('d/m/Y', strtotime($r['data_rdo'])) ?></td>
                            <td class="text-center"><span class="badge-turno bg-turno-<?= strtolower($r['turno']) ?>"><?= $r['turno'] ?></span></td>
                            <td class="small fw-bold text-uppercase"><?= htmlspecialchars($r['lider_turno']) ?></td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <span class="me-2 fw-bold text-<?= $cor_ut ?>"><?= number_format($ind['ut'], 1) ?>%</span>
                                    <div class="progress w-50">
                                        <div class="progress-bar bg-<?= $cor_ut ?>" style="width: <?= $ind['ut'] ?>%"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <i class="bi bi-chevron-down text-muted"></i>
                            </td>
                            <td class="text-end pe-4">
                                <a href="ver_rdo.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-dark"><i class="bi bi-eye"></i></a>
                                <a href="editar_rdo.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-warning border-0 fw-bold" title="Editar">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                            </td>
                        </tr>
                        
                        <tr id="details-<?= $r['id'] ?>" class="detail-row">
                            <td colspan="6" class="p-4">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <div class="card-ind">
                                            <small class="text-muted d-block uppercase mb-1" style="font-size: 0.6rem;">DISPONIBILIDADE (DF)</small>
                                            <h5 class="mb-0"><?= number_format($ind['df'], 1) ?>%</h5>
                                            <div class="progress mt-2"><div class="progress-bar bg-info" style="width: <?= $ind['df'] ?>%"></div></div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-3">
                                        <div class="card-ind">
                                            <small class="text-muted d-block mb-1" style="font-size: 0.6rem;">PARADAS Pi / Pe</small>
                                            <div class="d-flex justify-content-between">
                                                <span><i class="fas fa-circle text-primary me-1"></i> <?= round($ind['p1']/60, 1) ?>h</span>
                                                <span><i class="fas fa-circle text-warning me-1"></i> <?= round($ind['p2']/60, 1) ?>h</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="card-ind">
                                            <small class="text-muted d-block mb-1" style="font-size: 0.6rem;">MANUTENÇÃO DETALHADA (HM)</small>
                                            <div class="row text-center">
                                                <div class="col border-end"><strong>MEC:</strong> <?= round($ind['mec']/60, 1) ?>h</div>
                                                <div class="col border-end"><strong>ELE:</strong> <?= round($ind['ele']/60, 1) ?>h</div>
                                                <div class="col"><strong>PROC:</strong> <?= round($ind['proc']/60, 1) ?>h</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
function toggleDetails(id) {
    const row = document.getElementById('details-' + id);
    if (row.style.display === 'table-row') {
        row.style.display = 'none';
    } else {
        // Opcional: fechar outros abertos
        document.querySelectorAll('.detail-row').forEach(r => r.style.display = 'none');
        row.style.display = 'table-row';
    }
}
</script>

</body>
</html>