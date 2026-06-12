<?php
require_once(__DIR__ . '/../cfg/config.php');

$matricula = $_GET['matricula'] ?? null;
$funcionario = null;
$assinados = [];

if ($matricula) {
    // 1. Busca dados do colaborador
    $stmt = $conn->prepare("SELECT nome_completo, matricula, funcao, setor, assinatura_imagem FROM usuarios WHERE matricula = ?");
    $stmt->bind_param("s", $matricula);
    $stmt->execute();
    $funcionario = $stmt->get_result()->fetch_assoc();

    if ($funcionario) {
        // 2. Busca itens assinados FILTRANDO PELO SETOR "Segurança do Trabalho"
        $sql = "SELECT m.data_movimento, m.data_assinatura_usuario, m.ip_assinatura, 
                       m.assinatura_digital, p.nome, p.codigo_ca 
                FROM almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON m.produto_id = p.id
                WHERE m.usuario_matricula = ? 
                AND m.status_assinatura = 'assinado'
                AND p.local_setor = 'Segurança do Trabalho' -- Filtro aplicado aqui
                ORDER BY m.data_assinatura_usuario DESC";
                
        $stmt_e = $conn->prepare($sql);
        $stmt_e->bind_param("s", $matricula);
        $stmt_e->execute();
        $res = $stmt_e->get_result();
        
        while($row = $res->fetch_assoc()) {
            $assinados[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validação de Autenticidade | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .validator-card { max-width: 500px; margin: 30px auto; background: white; border-radius: 15px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .status-header { background: #198754; color: white; padding: 20px; text-align: center; }
        .item-valid { border-left: 4px solid #198754; background: #f0fff4; margin-bottom: 10px; padding: 10px; font-size: 0.9rem; }
        .hash-text { font-family: monospace; font-size: 0.7rem; color: #666; word-break: break-all; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container">
    <div class="validator-card">
        <?php if ($funcionario && count($assinados) > 0): ?>
            <div class="status-header">
                <i class="bi bi-patch-check-fill" style="font-size: 3rem;"></i>
                <h4 class="mb-0">Documento Autêntico</h4>
                <small>Verificado pelo Sistema Interno Plus Mineral</small>
            </div>

            <div class="p-4">
                <h6>Dados do Signatário:</h6>
                <p class="mb-1"><strong>Nome:</strong> <?= $funcionario['nome_completo'] ?></p>
                <p class="mb-3"><strong>Matrícula:</strong> <?= $funcionario['matricula'] ?></p>
                
                <hr>
                
                <h6>Itens com Assinatura Digital:</h6>
<?php foreach($assinados as $item): ?>
    <div class="item-valid shadow-sm">
        <div class="d-flex justify-content-between align-items-start">
            <strong><?= htmlspecialchars($item['nome']) ?></strong>
            <span class="badge bg-success" style="font-size: 0.6rem;">AUTÊNTICO</span>
        </div>
        <small class="text-muted d-block">CA: <?= $item['codigo_ca'] ?></small>
        
        <div class="mt-2 pt-2 border-top" style="font-size: 0.75rem;">
            <div class="mb-1">
                <i class="bi bi-clock-history"></i> 
                <strong>Assinado em:</strong> <?= date('d/m/Y H:i:s', strtotime($item['data_assinatura_usuario'] ?? $item['data_movimento'])) ?>
            </div>
            <div class="mb-1">
                <i class="bi bi-pc-display"></i> 
                <strong>IP de Registro:</strong> <?= $item['ip_assinatura'] ?? '0.0.0.0' ?>
            </div>
            <div class="mt-2 p-2 bg-white border rounded text-center" style="min-height: 60px; display: flex; align-items: center; justify-content: center;">
    <?php if(!empty($funcionario['assinatura_imagem'])): ?>
        <img src="<?= $funcionario['assinatura_imagem'] ?>" 
             alt="Assinatura Digital"
             style="max-height: 50px; width: auto; object-fit: contain; filter: contrast(120%); mix-blend-mode: multiply;">
    <?php else: ?>
        <div class="hash-text">
            <span class="text-dark fw-bold">ID:</span> <?= htmlspecialchars($item['assinatura_digital']) ?>
        </div>
    <?php endif; ?>
</div>
<div class="hash-text mt-1 text-center" style="font-size: 0.6rem; opacity: 0.7;">
    Hash de Verificação: <?= substr(hash('sha256', $item['assinatura_digital']), 0, 20) ?>...
</div>
        </div>
    </div>
<?php endforeach; ?>
            </div>

        <?php else: ?>
            <div class="status-header bg-danger">
                <i class="bi bi-exclamation-triangle-fill" style="font-size: 3rem;"></i>
                <h4 class="mb-0">Documento Não Localizado</h4>
            </div>
            <div class="p-4 text-center">
                <p>Os dados desta ficha não foram encontrados ou ainda não foram assinados digitalmente.</p>
                <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm">Voltar</a>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>