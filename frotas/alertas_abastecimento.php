<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if (empty($is_admin)) {
    http_response_code(403);
    exit('Acesso restrito ao perfil administrativo.');
}

$erro = null;
$sucesso = $_SESSION['flash_alertas_abastecimento'] ?? null;
unset($_SESSION['flash_alertas_abastecimento']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $alertaIdInput = $_POST['alerta_id'] ?? null;
    $alertaId = is_scalar($alertaIdInput)
        ? filter_var($alertaIdInput, FILTER_VALIDATE_INT)
        : false;
    $usuarioIdInput = $_SESSION['usuario_id'] ?? null;
    $usuarioId = is_scalar($usuarioIdInput)
        ? filter_var($usuarioIdInput, FILTER_VALIDATE_INT)
        : false;
    if (!is_string($csrfToken) || !validateCsrfToken($csrfToken) || !$alertaId || !$usuarioId) {
        http_response_code(400);
        $erro = 'Requisição inválida. Atualize a página e tente novamente.';
    } else {
        $stmtRevisao = $conn->prepare(
            'UPDATE abastecimento_alertas
             SET revisado_por = ?, revisado_em = CURRENT_TIMESTAMP
             WHERE id = ? AND revisado_em IS NULL'
        );
        if (!$stmtRevisao) {
            error_log('Falha ao preparar revisão de alerta de abastecimento: ' . $conn->error);
            $erro = 'Não foi possível atualizar o alerta.';
        } else {
            $stmtRevisao->bind_param('ii', $usuarioId, $alertaId);
            if (!$stmtRevisao->execute()) {
                error_log('Falha ao revisar alerta de abastecimento: ' . $stmtRevisao->error);
                $erro = 'Não foi possível atualizar o alerta.';
            } elseif ($stmtRevisao->affected_rows > 0) {
                $_SESSION['flash_alertas_abastecimento'] = 'Alerta marcado como revisado.';
                header('Location: alertas_abastecimento.php');
                exit;
            } else {
                $erro = 'O alerta não existe ou já foi revisado.';
            }
            $stmtRevisao->close();
        }
    }
}

$estado = $_GET['estado'] ?? 'pendentes';
$estado = is_scalar($estado) ? (string)$estado : 'pendentes';
if (!in_array($estado, ['pendentes', 'revisados', 'todos'], true)) {
    $estado = 'pendentes';
}

$totalPendentes = 0;
$resultadoPendentes = $conn->query(
    'SELECT COUNT(*) AS total FROM abastecimento_alertas WHERE revisado_em IS NULL'
);
if ($resultadoPendentes) {
    $totalPendentes = (int)$resultadoPendentes->fetch_assoc()['total'];
} else {
    error_log('Falha ao contar alertas pendentes de abastecimento: ' . $conn->error);
    $erro = $erro ?: 'Não foi possível consultar os alertas. Verifique se a migração de alertas foi aplicada.';
}

$condicaoEstado = $estado === 'pendentes'
    ? 'a.revisado_em IS NULL'
    : ($estado === 'revisados' ? 'a.revisado_em IS NOT NULL' : '1 = 1');
$totalAlertas = 0;
$resultadoTotal = $conn->query(
    'SELECT COUNT(*) AS total FROM abastecimento_alertas a WHERE ' . $condicaoEstado
);
if ($resultadoTotal) {
    $totalAlertas = (int)$resultadoTotal->fetch_assoc()['total'];
} else {
    error_log('Falha ao contar alertas filtrados de abastecimento: ' . $conn->error);
    $erro = $erro ?: 'Não foi possível contar os alertas de abastecimento.';
}
$porPagina = 100;
$paginaInput = $_GET['pagina'] ?? 1;
$pagina = is_scalar($paginaInput) ? filter_var($paginaInput, FILTER_VALIDATE_INT) : false;
$pagina = $pagina && $pagina > 0 ? $pagina : 1;
$totalPaginas = max(1, (int)ceil($totalAlertas / $porPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $porPagina;
$sqlAlertas = "SELECT a.id, a.abastecimento_id, a.tipo, a.descricao, a.valor_observado,
                      a.valor_referencia, a.desvio_percentual, a.criado_em, a.revisado_em,
                      revisor.nome_completo AS revisor,
                      c.data_abastecimento, c.km_odometro, c.tipo_combustivel, c.litros,
                      c.valor_total, c.valor_litro, c.preco_unitario_nf, c.posto_combustivel,
                      c.cnpj_posto, c.municipio_posto, c.uf_posto, c.imagem_comprovante,
                      f.prefixo, f.placa
               FROM abastecimento_alertas a
               JOIN consumo_combustivel c ON c.id = a.abastecimento_id
               LEFT JOIN frota_alugada f ON f.id = c.veiculo_id
               LEFT JOIN usuarios revisor ON revisor.id = a.revisado_por
               WHERE $condicaoEstado
               ORDER BY a.revisado_em IS NULL DESC, a.criado_em DESC, a.id DESC
               LIMIT ? OFFSET ?";
$alertas = [];
$stmtAlertas = $conn->prepare($sqlAlertas);
if (!$stmtAlertas) {
    error_log('Falha ao preparar consulta de alertas de abastecimento: ' . $conn->error);
    $erro = $erro ?: 'Não foi possível carregar os alertas de abastecimento.';
} else {
    $stmtAlertas->bind_param('ii', $porPagina, $offset);
    if (!$stmtAlertas->execute()) {
        error_log('Falha ao consultar alertas de abastecimento: ' . $stmtAlertas->error);
        $erro = $erro ?: 'Não foi possível carregar os alertas de abastecimento.';
    } else {
        $resultadoAlertas = $stmtAlertas->get_result();
        while ($alerta = $resultadoAlertas->fetch_assoc()) {
            $alertas[] = $alerta;
        }
    }
    $stmtAlertas->close();
}

function escaparAlertaAbastecimento($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alertas de Abastecimento | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #111827; color: var(--cloud); min-height: 100vh; padding: 1.5rem; font-size: 14px; }
        .wrap { max-width: 1200px; margin: 0 auto; position: relative; z-index: 1; }
        .header, .actions, .filters { display: flex; align-items: center; justify-content: space-between; gap: .65rem; flex-wrap: wrap; }
        .header { margin-bottom: 1rem; }
        h1 { color: var(--white); font: 700 1.6rem 'Barlow Condensed', sans-serif; margin: 0; }
        h1 span { color: var(--ore); }
        .subtitle, .muted { color: var(--mist); font-size: .78rem; }
        .card { background: var(--slate); border: 1px solid rgba(200,169,110,.12); border-radius: var(--radius-lg); padding: 1rem; margin-bottom: .75rem; }
        .card h2 { color: var(--white); font-size: 1rem; margin: 0 0 .4rem; }
        .alert-top { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
        .badge { display: inline-block; border-radius: 999px; padding: .2rem .55rem; background: rgba(217,79,79,.14); color: #f4a0a0; font-size: .68rem; text-transform: uppercase; }
        .badge.reviewed { background: rgba(61,171,106,.12); color: #9be0b4; }
        .facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: .7rem; margin: .8rem 0; }
        .fact { border-left: 2px solid rgba(200,169,110,.35); padding-left: .55rem; }
        .fact label { color: var(--mist); display: block; font-size: .62rem; text-transform: uppercase; }
        .fact strong { color: var(--cloud); font-size: .82rem; overflow-wrap: anywhere; }
        .btn { display: inline-flex; align-items: center; gap: .35rem; padding: .5rem .75rem; border: 1px solid rgba(200,169,110,.25); border-radius: var(--radius); background: transparent; color: var(--mist); text-decoration: none; font-weight: 600; cursor: pointer; }
        .btn:hover { border-color: var(--ore); color: var(--ore); }
        .btn-primary { background: var(--ore); border-color: var(--ore); color: var(--ink); }
        .btn-primary:hover { background: var(--ore-dk); color: var(--ink); }
        select { background: var(--steel); border: 1px solid rgba(200,169,110,.25); border-radius: var(--radius); color: var(--white); padding: .5rem; }
        .message { border-radius: var(--radius); padding: .75rem 1rem; margin-bottom: .8rem; }
        .success { background: rgba(61,171,106,.1); border: 1px solid rgba(61,171,106,.3); color: #9be0b4; }
        .error { background: rgba(217,79,79,.1); border: 1px solid rgba(217,79,79,.3); color: #f4a0a0; }
        .empty { color: var(--mist); text-align: center; padding: 2rem; }
        @media (max-width: 600px) { body { padding: .85rem; } }
    </style>
</head>
<body>
<main class="wrap">
    <header class="header">
        <div>
            <h1><i class="bi bi-bell"></i> Alertas de <span>abastecimento</span></h1>
            <p class="subtitle">Pendentes: <?= number_format($totalPendentes, 0, ',', '.') ?> · Preço acima/abaixo da referência ANP em mais de 15% ou hodômetro regressivo.</p>
        </div>
        <nav class="actions" aria-label="Navegação do módulo">
            <a class="btn" href="atualizar_precos_anp.php"><i class="bi bi-fuel-pump"></i> Atualizar ANP</a>
            <a class="btn" href="historico_abastecimentos.php"><i class="bi bi-clock-history"></i> Histórico</a>
            <a class="btn" href="frota.php"><i class="bi bi-arrow-left"></i> Frota</a>
        </nav>
    </header>

    <?php if ($sucesso): ?><div class="message success" role="status"><?= escaparAlertaAbastecimento($sucesso) ?></div><?php endif; ?>
    <?php if ($erro): ?><div class="message error" role="alert"><?= escaparAlertaAbastecimento($erro) ?></div><?php endif; ?>

    <form method="GET" class="filters card">
        <label for="estado">Exibir alertas</label>
        <select id="estado" name="estado">
            <option value="pendentes" <?= $estado === 'pendentes' ? 'selected' : '' ?>>Pendentes</option>
            <option value="revisados" <?= $estado === 'revisados' ? 'selected' : '' ?>>Revisados</option>
            <option value="todos" <?= $estado === 'todos' ? 'selected' : '' ?>>Todos</option>
        </select>
        <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Filtrar</button>
    </form>

    <?php if (!$alertas): ?>
        <div class="card empty">Nenhum alerta encontrado para esse filtro.</div>
    <?php else: ?>
        <?php foreach ($alertas as $alerta): ?>
            <article class="card">
                <div class="alert-top">
                    <div>
                        <h2><?= $alerta['tipo'] === 'preco' ? 'Divergência de preço' : 'Hodômetro regressivo' ?> · Abastecimento #<?= (int)$alerta['abastecimento_id'] ?></h2>
                        <span class="muted"><?= date('d/m/Y H:i', strtotime($alerta['criado_em'])) ?></span>
                    </div>
                    <span class="badge <?= $alerta['revisado_em'] ? 'reviewed' : '' ?>">
                        <?= $alerta['revisado_em'] ? 'Revisado' : 'Pendente' ?>
                    </span>
                </div>
                <p><?= escaparAlertaAbastecimento($alerta['descricao']) ?></p>
                <div class="facts">
                    <div class="fact"><label>Veículo</label><strong><?= escaparAlertaAbastecimento($alerta['prefixo'] . ' · ' . $alerta['placa']) ?></strong></div>
                    <div class="fact"><label>Data</label><strong><?= date('d/m/Y', strtotime($alerta['data_abastecimento'])) ?></strong></div>
                    <div class="fact"><label>Combustível / posto</label><strong><?= escaparAlertaAbastecimento($alerta['tipo_combustivel'] . ' · ' . $alerta['posto_combustivel']) ?></strong></div>
                    <div class="fact"><label>Hodômetro da nota</label><strong><?= number_format((int)$alerta['km_odometro'], 0, ',', '.') ?> km</strong></div>
                    <?php if ($alerta['tipo'] === 'preco'): ?>
                        <div class="fact"><label>Preço observado / referência</label><strong>R$ <?= number_format((float)$alerta['valor_observado'], 4, ',', '.') ?> / R$ <?= number_format((float)$alerta['valor_referencia'], 4, ',', '.') ?></strong></div>
                        <div class="fact"><label>Desvio</label><strong><?= number_format((float)$alerta['desvio_percentual'], 2, ',', '.') ?>%</strong></div>
                        <div class="fact"><label>Município / UF</label><strong><?= escaparAlertaAbastecimento($alerta['municipio_posto'] . ' / ' . $alerta['uf_posto']) ?></strong></div>
                    <?php endif; ?>
                </div>
                <div class="actions">
                    <?php if (!empty($alerta['imagem_comprovante'])): ?>
                        <a class="btn" href="ver_imagem_abastecimento.php?id=<?= (int)$alerta['abastecimento_id'] ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-image"></i> Ver nota</a>
                    <?php endif; ?>
                    <?php if (!$alerta['revisado_em']): ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= escaparAlertaAbastecimento(generateCsrfToken()) ?>">
                            <input type="hidden" name="alerta_id" value="<?= (int)$alerta['id'] ?>">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Marcar revisado</button>
                        </form>
                    <?php else: ?>
                        <span class="muted">Revisado em <?= date('d/m/Y H:i', strtotime($alerta['revisado_em'])) ?><?= $alerta['revisor'] ? ' por ' . escaparAlertaAbastecimento($alerta['revisor']) : '' ?></span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if ($totalPaginas > 1): ?>
            <nav class="actions" aria-label="Paginação dos alertas">
                <?php if ($pagina > 1): ?>
                    <a class="btn" href="?estado=<?= urlencode($estado) ?>&pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i> Anterior</a>
                <?php endif; ?>
                <span class="muted">Página <?= $pagina ?> de <?= $totalPaginas ?> · <?= number_format($totalAlertas, 0, ',', '.') ?> alertas</span>
                <?php if ($pagina < $totalPaginas): ?>
                    <a class="btn" href="?estado=<?= urlencode($estado) ?>&pagina=<?= $pagina + 1 ?>">Próxima <i class="bi bi-chevron-right"></i></a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
