<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');



// Segurança: Apenas DP e Master acessam esta tela
if (!$is_dp && !$is_almoxarifado && !$is_master) {
    header("Location: ../dashboard.php?erro=acesso_negado");
    exit;
}

// Filtros de Busca
$filtro_nome = $_GET['nome'] ?? '';
// Iniciamos a cláusula com o status Ativo e a assinatura pendente
$where_clausula = "WHERE m.status_assinatura = 'pendente' AND u.status_conta = 'Ativo'";

if (!empty($filtro_nome)) {
    $nome_safe = $conn->real_escape_string($filtro_nome);
    $where_clausula .= " AND (u.nome_completo LIKE '%$nome_safe%' OR u.matricula LIKE '%$nome_safe%')";
}

// Consulta Detalhada Corrigida
$sql = "SELECT 
            m.id,
            m.data_movimento, -- Ajustado para bater com o DATEDIFF abaixo
            p.nome as nome_produto, -- Buscando da tabela de produtos
            m.quantidade,
            u.nome_completo,
            u.telefone,
            u.matricula,
            u.funcao,
            DATEDIFF(NOW(), m.data_movimento) as dias_atraso
        FROM almoxarifado_movimentacao m
        INNER JOIN usuarios u ON m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci
        -- Adicionamos o JOIN com a tabela de produtos para poder usar o p.nome
        INNER JOIN almoxarifado_produtos p ON m.produto_id = p.id 
        $where_clausula
        ORDER BY dias_atraso DESC";

$resultado = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Pendências de Assinatura | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        .card-atraso { border-left: 5px solid #dc3545; }
        .bg-gradient-blue { background: linear-gradient(45deg, #0d6efd, #003d99); }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="bg-light">

<div class="container-fluid py-4">
    <div class="card border-0 shadow-sm mb-4 rounded-4 bg-gradient-blue text-white">
        <div class="card-body p-4 d-flex justify-content-between align-items-center">
            <div>
                <h3 class="fw-bold mb-1"><i class="bi bi-pen-fill me-2"></i>Controle de Assinaturas Pendentes</h3>
                <p class="mb-0 opacity-75">Gestão de entregas de EPI e materiais sem confirmação digital.</p>
            </div>
            <a href="almoxarifado_dashboard.php" class="btn btn-light rounded-pill px-4 fw-bold text-primary">
                <i class="bi bi-arrow-left me-2"></i>Voltar
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4 rounded-3">
        <div class="card-body">
            <form class="row g-3">
                <div class="col-md-10">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search"></i></span>
                        <input type="text" name="nome" class="form-control border-start-0" placeholder="Buscar por nome ou matrícula..." value="<?= htmlspecialchars($filtro_nome) ?>">
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">Filtrar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th class="ps-4">Funcionário</th>
                        <th>Material/EPI</th>
                        <th>Data Retirada</th>
                        <th>Tempo Pendente</th>
                        <th class="text-center">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($resultado->num_rows > 0): ?>
                        <?php while($row = $resultado->fetch_assoc()): 
                            $classe_atraso = ($row['dias_atraso'] > 3) ? 'text-danger fw-bold' : 'text-dark';
                        ?>
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold"><?= $row['nome_completo'] ?></div>
                                <small class="text-muted"><?= $row['matricula'] ?> • <?= $row['funcao'] ?></small>
                            </td>
                            <td>
                                <span class="badge bg-info-subtle text-info border border-info-subtle px-3">
                                    <?= $row['nome_produto'] ?> (<?= $row['quantidade'] ?> un)
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($row['data_movimento'])) ?></td>
                            <td class="<?= $classe_atraso ?>">
                                <?= $row['dias_atraso'] ?> dias
                                <?php if($row['dias_atraso'] > 3): ?>
                                    <i class="bi bi-exclamation-octagon ms-1" title="Atraso Crítico"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <button class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm" 
            onclick="cobrarWhatsApp('<?= $row['telefone'] ?>', '<?= $row['nome_completo'] ?>', '<?= $row['nome_produto'] ?>', '<?= $row['dias_atraso'] ?>', '<?= $row['matricula'] ?>')"
        <i class="bi bi-whatsapp me-1"></i> Cobrar
    </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5">
                                <img src="https://cdn-icons-png.flaticon.com/512/1548/1548682.png" width="80" class="mb-3 opacity-25">
                                <h5 class="text-muted">Parabéns! Não existem assinaturas pendentes.</h5>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<script>
function cobrarWhatsApp(telefone, nome, item, dias, matricula) {
    // 1. Limpa o número e prepara o DDI
    const numeroLimpo = telefone.replace(/\D/g, '');
    const ddi = "55"; // Brasil
    
    // 2. Monta o corpo da mensagem
    const saudacao = "Olá, " + nome + "!";
    const corpoMensagem = `Identificamos no sistema SIGM que a entrega do item *${item}* realizada há ${dias} dias ainda não foi assinada digitalmente.\n\nPor favor, acesse seu perfil no sistema e realize a assinatura para regularizarmos sua cautela de EPI/Material.\n\n Site: https://www.sigmplusmineral.com.br/\n\nMatrícula: ${matricula}`;
    
    // 3. Junta tudo e codifica para URL
    const textoCompleto = encodeURIComponent(saudacao + "\n\n" + corpoMensagem);
    
    // 4. Monta a URL final com o número e o texto
    const urlFinal = `https://api.whatsapp.com/send?phone=${ddi}${numeroLimpo}&text=${textoCompleto}`;
    
    // 5. Abre em uma nova aba
    window.open(urlFinal, '_blank');
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
