<?php
require_once(__DIR__ . '/../cfg/config.php');

$matricula = $_GET['matricula'] ?? null;
$funcionario = null;
$ferramentas = [];

if ($matricula) {
    // 1. Dados do Colaborador
    $stmt = $conn->prepare("SELECT nome_completo, matricula, funcao, setor FROM usuarios WHERE matricula = ?");
    $stmt->bind_param("s", $matricula);
    $stmt->execute();
    $funcionario = $stmt->get_result()->fetch_assoc();

    if ($funcionario) {
        // 2. Busca histórico de ferramentas (Setor 'Ferramentas')
        $sql = "SELECT m.data_movimento, m.data_devolucao, m.assinatura_digital, 
                       m.data_assinatura_usuario, m.ip_assinatura,
                       p.nome, p.codigo_patrimonio
                FROM almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON m.produto_id = p.id
                WHERE m.usuario_matricula = ? 
                AND p.local_setor = 'Ferramentas'
                AND m.status_assinatura = 'assinado'
                ORDER BY m.data_movimento DESC";
                
        $stmt_e = $conn->prepare($sql);
        $stmt_e->bind_param("s", $matricula);
        $stmt_e->execute();
        $res = $stmt_e->get_result();
        
        while($row = $res->fetch_assoc()) {
            $ferramentas[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validador de Patrimônio | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f0f2f5; }
        .validator-card { max-width: 550px; margin: 30px auto; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .header-tools { background: #0d6efd; color: white; padding: 25px; text-align: center; }
        .tool-item { border-left: 5px solid #0d6efd; background: #f8fbff; margin-bottom: 15px; padding: 15px; border-radius: 0 8px 8px 0; }
        .status-badge { font-size: 0.7rem; padding: 4px 8px; border-radius: 10px; }
        .hash-box { font-family: 'Courier New', monospace; font-size: 11px; background: #eee; padding: 5px; word-break: break-all; margin-top: 10px; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container">
    <div class="validator-card">
        <?php if ($funcionario && count($ferramentas) > 0): ?>
            <div class="header-tools">
                <i class="bi bi-tools" style="font-size: 2.5rem;"></i>
                <h4 class="mt-2 mb-0">Autenticidade de Ferramentaria</h4>
                <p class="small mb-0 opacity-75">Plus Mineral - Controle de Ativos</p>
            </div>

            <div class="p-4">
                <div class="mb-4">
                    <label class="text-muted small text-uppercase fw-bold">Responsável Atual</label>
                    <h5 class="mb-1"><?= $funcionario['nome_completo'] ?></h5>
                    <p class="text-muted small">Matrícula: <?= $funcionario['matricula'] ?> | Setor: <?= $funcionario['setor'] ?></p>
                </div>

                <hr>

                <h6 class="fw-bold mb-3"><i class="bi bi-list-check"></i> Histórico de Cautelas Digitais:</h6>
                
                <?php foreach($ferramentas as $item): ?>
                    <div class="tool-item shadow-sm">
                        <div class="d-flex justify-content-between">
                            <strong><?= htmlspecialchars($item['nome']) ?></strong>
                            <?php if(empty($item['data_devolucao']) || $item['data_devolucao'] == '0000-00-00'): ?>
                                <span class="badge bg-warning text-dark status-badge">EM POSSE</span>
                            <?php else: ?>
                                <span class="badge bg-success status-badge">DEVOLVIDO</span>
                            <?php endif; ?>
                        </div>
                        <small class="d-block text-muted">Patrimônio: <?= $item['codigo_patrimonio'] ?></small>
                        
                        <div class="row mt-3 text-center" style="font-size: 0.75rem;">
                            <div class="col-6 border-end">
                                <span class="text-muted d-block">Retirada</span>
                                <strong><?= date('d/m/Y H:i', strtotime($item['data_assinatura_usuario'])) ?></strong>
                            </div>
                            <div class="col-6">
                                <span class="text-muted d-block">Devolução Prevista/Real</span>
                                <strong><?= ($item['data_devolucao'] != '0000-00-00') ? date('d/m/Y', strtotime($item['data_devolucao'])) : '--/--/--' ?></strong>
                            </div>
                        </div>

                        <div class="hash-box">
                            <i class="bi bi-fingerprint"></i> ID Digital: <?= $item['assinatura_digital'] ?><br>
                            <i class="bi bi-geo-alt"></i> IP de Registro: <?= $item['ip_assinatura'] ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="text-center mt-4">
                    <small class="text-muted">Documento assinado eletronicamente sob política de segurança interna e rastreabilidade por IP.</small>
                </div>
            </div>

        <?php else: ?>
            <div class="header-tools bg-secondary">
                <i class="bi bi-search" style="font-size: 2.5rem;"></i>
                <h4 class="mt-2 mb-0">Nenhum Registro</h4>
            </div>
            <div class="p-5 text-center">
                <p>Não foram encontradas cautelas de ferramentas assinadas para esta matrícula.</p>
                <a href="javascript:history.back()" class="btn btn-outline-primary btn-sm">Voltar ao Sistema</a>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>