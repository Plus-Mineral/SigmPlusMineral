<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');

$sql = "SELECT id, candidato_nome, vaga_pretendida, match_score, arquivo_path, data_analise
        FROM rh_analises_curriculos
        ORDER BY match_score DESC, data_analise DESC";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plus Mineral | Ranking de Candidatos</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --plus-primary: #004d4d; --plus-bg: #f4f7f6; }
        body { background-color: var(--plus-bg); font-family: 'Inter', sans-serif; }
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .badge-score { font-size: 0.95rem; padding: 0.6em 1.2em; border-radius: 50px; }
        .btn-action { width: 35px; height: 35px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold text-dark mb-1">Ranking de <span class="text-primary">Candidatos</span></h2>
            <p class="text-muted mb-0">Análises realizadas por Inteligência Artificial</p>
        </div>
        <div class="d-flex gap-2">
            <a href="gestao_dp.php" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
            <a href="rh_gestao_cargos.php" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="bi bi-gear-fill me-2"></i> Matriz de Cargos
            </a>
            <a href="rh_analise_ia.php" class="btn btn-primary rounded-pill px-4">
                <i class="bi bi-robot me-2"></i> Nova Análise
            </a>
        </div>
    </div>

    <div class="card p-4">
        <div class="mb-4">
            <input type="text" id="filterInput" class="form-control rounded-pill" placeholder="Buscar candidato ou vaga...">
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead class="table-light">
                    <tr>
                        <th>Candidato</th>
                        <th>Vaga</th>
                        <th class="text-center">Score</th>
                        <th>Data</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody id="rankingTable">
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while($row = $result->fetch_assoc()):
                            $score = intval($row['match_score']);
                            $cls = ($score >= 80) ? 'bg-success' : (($score >= 50) ? 'bg-warning text-dark' : 'bg-danger');
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($row['candidato_nome']); ?></strong></td>
                            <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($row['vaga_pretendida']); ?></span></td>
                            <td class="text-center"><span class="badge <?php echo $cls; ?> badge-score"><?php echo $score; ?>%</span></td>
                            <td><?php echo date('d/m/Y', strtotime($row['data_analise'])); ?></td>
                            <td class="text-end">
                                <button class="btn btn-outline-primary btn-action" onclick="abrirParecer(<?php echo $row['id']; ?>)">
                                    <i class="bi bi-file-text"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                <i class="bi bi-inbox display-1 opacity-25 mb-3"></i>
                                <h5>Nenhuma análise encontrada</h5>
                                <p>Realize análises de currículos para visualizar o ranking.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalParecer" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Parecer da Análise IA</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="iframeParecer" style="width:100%; height:70vh; border:none;"></iframe>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('filterInput').addEventListener('keyup', function() {
        let val = this.value.toLowerCase();
        document.querySelectorAll('#rankingTable tr').forEach(tr => {
            tr.style.display = tr.innerText.toLowerCase().includes(val) ? "" : "none";
        });
    });

    function abrirParecer(id) {
        document.getElementById('iframeParecer').src = 'get_parecer.php?id=' + id;
        new bootstrap.Modal(document.getElementById('modalParecer')).show();
    }
</script>
</body>
</html>
<?php $conn->close(); ?>
