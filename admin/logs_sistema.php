<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
checkPageAccess($acesso_master); // Segurança Máxima

// Busca os logs e traz o nome e a função da tabela de usuários associada
$sql = "SELECT l.*, u.nome_completo, u.funcao 
        FROM logs_sistema l 
        LEFT JOIN usuarios u ON l.usuario_id = u.id 
        ORDER BY l.data_hora DESC LIMIT 100";

$logs = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Logs de Auditoria | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #f8f9fa; font-size: 0.9rem; }
        .log-card { border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .badge-cargo { font-size: 0.7rem; background: #e9ecef; color: #495057; }
        .table-hover tbody tr:hover { background-color: #f1f4f9; }
    </style>
</head>
<body>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="bi bi-terminal-fill me-2"></i>Logs de Auditoria</h4>
            <small class="text-muted">Monitoramento em tempo real das ações de usuários</small>
        </div>
        <a href="dashboard.php" class="btn btn-sm btn-outline-secondary">Voltar ao Painel</a>
    </div>

    <div class="card log-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-dark text-white">
                    <tr>
                        <th class="ps-3">Data/Hora</th>
                        <th>Usuário</th>
                        <th>Ação</th>
                        <th>Detalhes</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                   <?php while($l = $logs->fetch_assoc()): ?>
<tr>
    <td class="ps-3 text-muted">
        <?= date('d/m H:i:s', strtotime($l['data_hora'])) ?>
    </td>
    <td>
        <div class="fw-bold"><?= $l['nome_completo'] ?? 'Sistema/Removido' ?></div>
        <span class="badge bg-light text-dark border text-uppercase" style="font-size: 0.7rem;">
            <?= $l['funcao'] ?? 'N/A' ?>
        </span>
    </td>
    <td>
        <span class="badge <?= str_contains($l['acao'], 'Excl') ? 'bg-danger' : 'bg-primary' ?>">
            <?= $l['acao'] ?>
        </span>
    </td>
    <td class="small text-secondary">
        Tabela Afetada: <strong><?= $l['tabela_afetada'] ?></strong>
    </td>
</tr>
<?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>