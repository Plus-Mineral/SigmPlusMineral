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
$mensagem_email = $_SESSION['relatorio_pendencias_flash'] ?? null;
unset($_SESSION['relatorio_pendencias_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_cobranca_email'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }

    $movimentacao_id = is_scalar($_POST['movimentacao_id'] ?? null)
        ? filter_var($_POST['movimentacao_id'], FILTER_VALIDATE_INT)
        : false;
    $tipo_mensagem = 'danger';
    $texto_mensagem = 'Não foi possível enviar a cobrança.';

    if (!$movimentacao_id || $movimentacao_id < 1) {
        $texto_mensagem = 'A pendência selecionada é inválida.';
    } else {
        try {
            $sql_pendencia = "SELECT m.id, m.data_movimento, p.nome AS nome_produto, m.quantidade,
                                     u.nome_completo, u.email, u.matricula,
                                     DATEDIFF(NOW(), m.data_movimento) AS dias_atraso
                              FROM almoxarifado_movimentacao m
                              INNER JOIN usuarios u ON m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci
                              INNER JOIN almoxarifado_produtos p ON m.produto_id = p.id
                              WHERE m.id = ? AND m.status_assinatura = 'pendente' AND u.status_conta = 'Ativo'
                              LIMIT 1";
            $stmt_pendencia = $conn->prepare($sql_pendencia);
            if (!$stmt_pendencia) {
                throw new RuntimeException('Não foi possível consultar a pendência selecionada.');
            }
            $stmt_pendencia->bind_param('i', $movimentacao_id);
            if (!$stmt_pendencia->execute()) {
                throw new RuntimeException('Não foi possível consultar a pendência selecionada.');
            }

            $pendencia = $stmt_pendencia->get_result()->fetch_assoc();
            if (!$pendencia) {
                $texto_mensagem = 'A pendência não está mais disponível para cobrança.';
            } elseif (!filter_var($pendencia['email'], FILTER_VALIDATE_EMAIL)) {
                $texto_mensagem = 'O usuário não possui um endereço de e-mail válido cadastrado.';
            } else {
                require_once(__DIR__ . '/../helpers/funcoes_email.php');
                enviarCobrancaPendencia([
                    'email' => $pendencia['email'],
                    'nome' => $pendencia['nome_completo'],
                    'produto' => $pendencia['nome_produto'],
                    'quantidade' => $pendencia['quantidade'],
                    'data' => date('d/m/Y', strtotime($pendencia['data_movimento'])),
                    'dias' => $pendencia['dias_atraso'],
                    'matricula' => $pendencia['matricula']
                ]);
                $tipo_mensagem = 'success';
                $texto_mensagem = 'Cobrança enviada para ' . $pendencia['email'] . '.';
            }
        } catch (mysqli_sql_exception $e) {
            error_log('Erro de banco ao preparar cobrança por e-mail: ' . $e->getMessage());
            $texto_mensagem = 'Não foi possível consultar os dados da pendência.';
        } catch (RuntimeException $e) {
            error_log('Erro ao enviar cobrança por e-mail: ' . $e->getMessage());
            $texto_mensagem = $e->getMessage();
        }
    }

    $_SESSION['relatorio_pendencias_flash'] = [
        'tipo' => $tipo_mensagem,
        'texto' => $texto_mensagem
    ];
    $parametros_filtro = $filtro_nome !== '' ? '?' . http_build_query(['nome' => $filtro_nome]) : '';
    header('Location: relatorio_pendencias.php' . $parametros_filtro);
    exit;
}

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
            u.email,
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
if (!$resultado) {
    error_log('Falha ao carregar pendências de assinatura: ' . $conn->error);
    throw new RuntimeException('Não foi possível carregar as pendências de assinatura.');
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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

    <?php if (is_array($mensagem_email)): ?>
        <?php $tipo_alerta_email = in_array($mensagem_email['tipo'] ?? '', ['success', 'danger'], true) ? $mensagem_email['tipo'] : 'info'; ?>
        <div class="alert alert-<?= htmlspecialchars($tipo_alerta_email, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <?= htmlspecialchars((string)($mensagem_email['texto'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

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
                                <div class="fw-bold"><?= htmlspecialchars($row['nome_completo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                                <small class="text-muted"><?= htmlspecialchars($row['matricula'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> • <?= htmlspecialchars($row['funcao'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                                <div><small class="text-muted"><?= htmlspecialchars($row['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?: 'Sem e-mail cadastrado' ?></small></div>
                            </td>
                            <td>
                                <span class="badge bg-info-subtle text-info border border-info-subtle px-3">
                                    <?= htmlspecialchars($row['nome_produto'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> (<?= htmlspecialchars((string)$row['quantidade'], ENT_QUOTES, 'UTF-8') ?> un)
                                </span>
                            </td>
                            <td><?= htmlspecialchars(date('d/m/Y', strtotime($row['data_movimento'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="<?= $classe_atraso ?>">
                                <?= (int)$row['dias_atraso'] ?> dias
                                <?php if ((int)$row['dias_atraso'] > 3): ?>
                                    <i class="bi bi-exclamation-octagon ms-1" title="Atraso Crítico"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-2 flex-wrap">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="movimentacao_id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" name="enviar_cobranca_email" value="1" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm" <?= filter_var($row['email'], FILTER_VALIDATE_EMAIL) ? '' : 'disabled' ?> title="<?= filter_var($row['email'], FILTER_VALIDATE_EMAIL) ? 'Enviar cobrança por e-mail' : 'Usuário sem e-mail válido cadastrado' ?>" onclick="return confirm('Enviar cobrança para o e-mail cadastrado deste usuário?')">
                                            <i class="bi bi-envelope me-1"></i>E-mail
                                        </button>
                                    </form>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-success rounded-pill px-3 shadow-sm btn-whatsapp"
                                        data-telefone="<?= htmlspecialchars((string)$row['telefone'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                        data-nome="<?= htmlspecialchars($row['nome_completo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                        data-item="<?= htmlspecialchars($row['nome_produto'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                        data-dias="<?= (int)$row['dias_atraso'] ?>"
                                        data-matricula="<?= htmlspecialchars($row['matricula'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                    >
                                        <i class="bi bi-whatsapp me-1"></i>WhatsApp
                                    </button>
                                </div>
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
document.querySelectorAll('.btn-whatsapp').forEach((botao) => {
    botao.addEventListener('click', () => {
        const telefone = (botao.dataset.telefone || '').replace(/\D/g, '');
        if (!telefone) {
            alert('O usuário não possui um telefone válido cadastrado.');
            return;
        }

        const numero = telefone.startsWith('55') ? telefone : `55${telefone}`;
        const mensagem = `Olá, ${botao.dataset.nome || ''}!\n\nIdentificamos no sistema SIGM que a retirada de *${botao.dataset.item || ''}* realizada há ${botao.dataset.dias || 0} dias ainda aguarda assinatura digital.\n\nPor favor, acesse o sistema e conclua a assinatura.\n\n Site: https://www.sigmplusmineral.com.br/\n\nMatrícula: ${botao.dataset.matricula || ''}`;
        const parametros = new URLSearchParams({ phone: numero, text: mensagem });
        window.open(`https://api.whatsapp.com/send?${parametros.toString()}`, '_blank', 'noopener,noreferrer');
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
