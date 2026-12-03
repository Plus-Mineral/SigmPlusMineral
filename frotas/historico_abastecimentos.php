<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function dataAbastecimentoRelatorioValida(string $valor): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        return false;
    }
    $data = DateTime::createFromFormat('!Y-m-d', $valor);
    $erros = DateTime::getLastErrors();
    return $data !== false
        && $data->format('Y-m-d') === $valor
        && ($erros === false || (!$erros['warning_count'] && !$erros['error_count']));
}

function escaparAbastecimentoRelatorio($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function formatarCnpjRelatorio($valor): string
{
    $cnpj = preg_replace('/\D+/', '', (string)$valor);
    if (!is_string($cnpj) || strlen($cnpj) !== 14) {
        return (string)$valor;
    }
    return substr($cnpj, 0, 2) . '.' . substr($cnpj, 2, 3) . '.' . substr($cnpj, 5, 3)
        . '/' . substr($cnpj, 8, 4) . '-' . substr($cnpj, 12, 2);
}

function protegerCelulaCsvAbastecimento($valor): string
{
    $texto = (string)$valor;
    return preg_match('/^\s*[=+\-@]/', $texto) ? "'" . $texto : $texto;
}

$hoje = date('Y-m-d');
$inicioMes = date('Y-m-01');
$erros = [];
$inicio = $_GET['data_inicio'] ?? $inicioMes;
$fim = $_GET['data_fim'] ?? $hoje;
$inicio = is_scalar($inicio) ? trim((string)$inicio) : '';
$fim = is_scalar($fim) ? trim((string)$fim) : '';
if (!dataAbastecimentoRelatorioValida($inicio)) {
    $erros[] = 'A data inicial é inválida.';
    $inicio = $inicioMes;
}
if (!dataAbastecimentoRelatorioValida($fim)) {
    $erros[] = 'A data final é inválida.';
    $fim = $hoje;
}
if ($inicio > $fim) {
    $erros[] = 'A data inicial não pode ser posterior à data final.';
    $inicio = $inicioMes;
    $fim = $hoje;
}

$veiculoId = $_GET['veiculo_id'] ?? '';
$veiculoId = is_scalar($veiculoId) ? trim((string)$veiculoId) : '';
$veiculoId = $veiculoId === '' ? 0 : filter_var($veiculoId, FILTER_VALIDATE_INT);
if ($veiculoId === false || $veiculoId < 0) {
    $erros[] = 'O filtro de veículo é inválido.';
    $veiculoId = 0;
}

$tiposCombustivel = ['Gasolina', 'Diesel', 'Etanol', 'GNV'];
$tipo = $_GET['tipo'] ?? '';
$tipo = is_scalar($tipo) ? trim((string)$tipo) : '';
if ($tipo !== '' && !in_array($tipo, $tiposCombustivel, true)) {
    $erros[] = 'O filtro de combustível é inválido.';
    $tipo = '';
}

$veiculos = [];
$resultadoVeiculos = $conn->query(
    'SELECT id, prefixo, placa, modelo FROM frota_alugada ORDER BY prefixo ASC, placa ASC'
);
if (!$resultadoVeiculos) {
    error_log('Falha ao carregar veículos no histórico de abastecimentos: ' . $conn->error);
    $erros[] = 'Não foi possível carregar a lista de veículos.';
} else {
    while ($veiculo = $resultadoVeiculos->fetch_assoc()) {
        $veiculos[] = $veiculo;
    }
}

$lancamentos = [];
$totalLitros = 0.0;
$totalValor = 0.0;
$sql = "SELECT c.id, c.data_abastecimento, c.km_odometro, c.litros, c.valor_total, c.valor_litro,
               c.posto_combustivel, c.tipo_combustivel, c.chave_nfce, c.cnpj_consumidor,
               c.cnpj_posto, c.endereco_posto, c.municipio_posto, c.uf_posto,
               c.preco_unitario_nf, c.preco_ref_anp, c.desvio_preco_percentual,
               c.data_referencia_anp, c.imagem_comprovante, c.operador_id,
               f.prefixo, f.placa, f.modelo, u.nome_completo AS operador
        FROM consumo_combustivel c
        LEFT JOIN frota_alugada f ON f.id = c.veiculo_id
        LEFT JOIN usuarios u ON u.id = c.operador_id
        WHERE c.data_abastecimento BETWEEN ? AND ?
          AND (? = 0 OR c.veiculo_id = ?)
          AND (? = '' OR c.tipo_combustivel = ?)
        ORDER BY c.data_abastecimento DESC, c.id DESC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('Falha ao preparar histórico de abastecimentos: ' . $conn->error);
    $erros[] = 'Não foi possível consultar os abastecimentos. Aplique as migrações de abastecimento necessárias.';
} else {
    $stmt->bind_param('ssiiss', $inicio, $fim, $veiculoId, $veiculoId, $tipo, $tipo);
    if (!$stmt->execute()) {
        error_log('Falha ao consultar histórico de abastecimentos: ' . $stmt->error);
        $erros[] = 'Não foi possível carregar o histórico de abastecimentos.';
    } else {
        $resultado = $stmt->get_result();
        while ($registro = $resultado->fetch_assoc()) {
            $lancamentos[] = $registro;
            $totalLitros += (float)$registro['litros'];
            $totalValor += (float)$registro['valor_total'];
        }
    }
    $stmt->close();
}

$exportarCsv = isset($_GET['exportar']) && $_GET['exportar'] === 'csv';
if ($exportarCsv && !$erros) {
    $nomeArquivo = 'abastecimentos-' . $inicio . '-a-' . $fim . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
    header('Cache-Control: no-store');
    $saida = fopen('php://output', 'wb');
    if ($saida === false) {
        error_log('Falha ao iniciar exportação CSV do histórico de abastecimentos.');
        http_response_code(500);
        exit('Não foi possível gerar o relatório.');
    }

    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, [
        'ID',
        'Data',
        'Prefixo',
        'Placa',
        'Veículo',
        'Hodômetro (km)',
        'Combustível',
        'Quantidade (unidade)',
        'Preço unitário calculado (R$)',
        'Valor total (R$)',
        'Posto',
        'Chave de acesso',
        'CNPJ do consumidor',
        'CNPJ do posto',
        'Endereço do posto',
        'Município',
        'UF',
        'Preço unitário na NF (R$)',
        'Referência ANP (R$)',
        'Semana de referência ANP',
        'Desvio da referência (%)',
        'Imagem anexada',
        'Operador',
    ], ';', '"', '\\');

    foreach ($lancamentos as $registro) {
        fputcsv($saida, [
            protegerCelulaCsvAbastecimento($registro['id']),
            protegerCelulaCsvAbastecimento($registro['data_abastecimento']),
            protegerCelulaCsvAbastecimento($registro['prefixo']),
            protegerCelulaCsvAbastecimento($registro['placa']),
            protegerCelulaCsvAbastecimento($registro['modelo']),
            protegerCelulaCsvAbastecimento($registro['km_odometro']),
            protegerCelulaCsvAbastecimento($registro['tipo_combustivel']),
            number_format((float)$registro['litros'], 3, ',', ''),
            number_format((float)$registro['valor_litro'], 4, ',', ''),
            number_format((float)$registro['valor_total'], 2, ',', ''),
            protegerCelulaCsvAbastecimento($registro['posto_combustivel']),
            protegerCelulaCsvAbastecimento($registro['chave_nfce']),
            protegerCelulaCsvAbastecimento(formatarCnpjRelatorio($registro['cnpj_consumidor'])),
            protegerCelulaCsvAbastecimento(formatarCnpjRelatorio($registro['cnpj_posto'])),
            protegerCelulaCsvAbastecimento($registro['endereco_posto']),
            protegerCelulaCsvAbastecimento($registro['municipio_posto']),
            protegerCelulaCsvAbastecimento($registro['uf_posto']),
            $registro['preco_unitario_nf'] === null ? '' : number_format((float)$registro['preco_unitario_nf'], 4, ',', ''),
            $registro['preco_ref_anp'] === null ? '' : number_format((float)$registro['preco_ref_anp'], 4, ',', ''),
            protegerCelulaCsvAbastecimento($registro['data_referencia_anp']),
            $registro['desvio_preco_percentual'] === null ? '' : number_format((float)$registro['desvio_preco_percentual'], 2, ',', ''),
            !empty($registro['imagem_comprovante']) ? 'Sim' : 'Não',
            protegerCelulaCsvAbastecimento($registro['operador']),
        ], ';', '"', '\\');
    }

    $linhaTotal = [
        'TOTAL',
        '',
        '',
        '',
        '',
        '',
        '',
        number_format($totalLitros, 3, ',', ''),
        $tipo !== '' && $totalLitros > 0 ? number_format($totalValor / $totalLitros, 4, ',', '') : '',
        number_format($totalValor, 2, ',', ''),
    ];
    fputcsv($saida, array_pad($linhaTotal, 23, ''), ';', '"', '\\');
    fclose($saida);
    exit;
}

$queryExportacao = http_build_query([
    'data_inicio' => $inicio,
    'data_fim' => $fim,
    'veiculo_id' => $veiculoId ?: '',
    'tipo' => $tipo,
    'exportar' => 'csv',
]);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Histórico de Abastecimentos | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #111827; color: var(--cloud); min-height: 100vh; padding: 1.5rem; font-size: 14px; }
        .wrap { max-width: 1400px; margin: 0 auto; position: relative; z-index: 1; }
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; flex-wrap: wrap; }
        .page-title { color: var(--white); font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; }
        .page-title span { color: var(--ore); }
        .page-sub { color: var(--mist); font-size: .78rem; margin-top: .2rem; }
        .actions { display: flex; gap: .5rem; flex-wrap: wrap; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            padding: .55rem .85rem; border: 1px solid; border-radius: var(--radius);
            font: 600 .72rem 'Barlow', sans-serif; letter-spacing: .04em; text-transform: uppercase;
            text-decoration: none; cursor: pointer; transition: .15s;
        }
        .btn-ghost { background: transparent; border-color: rgba(200,169,110,.25); color: var(--mist); }
        .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
        .btn-ore { background: var(--ore); border-color: var(--ore); color: var(--ink); }
        .btn-ore:hover { background: var(--ore-dk); border-color: var(--ore-dk); color: var(--ink); }
        .filter-card, .summary-card, .table-card {
            background: var(--slate); border: 1px solid rgba(200,169,110,.12); border-radius: var(--radius-lg);
        }
        .filter-card { padding: 1rem 1.2rem; margin-bottom: 1rem; }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .8rem; align-items: end; }
        .field { display: flex; flex-direction: column; gap: .35rem; }
        .field label { color: var(--mist); font-size: .65rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .field input, .field select {
            width: 100%; padding: .55rem .65rem; border: 1px solid rgba(200,169,110,.2);
            border-radius: var(--radius); background: var(--steel); color: var(--white); font: inherit;
        }
        .field input:focus, .field select:focus { outline: none; border-color: var(--ore); box-shadow: 0 0 0 .15rem rgba(200,169,110,.12); }
        .field option { background: var(--slate); }
        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: .8rem; margin-bottom: 1rem; }
        .summary-card { padding: .9rem 1.1rem; }
        .summary-label { color: var(--mist); font-size: .65rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .summary-value { color: var(--white); font-family: 'Barlow Condensed', sans-serif; font-size: 1.5rem; font-weight: 700; margin-top: .2rem; }
        .table-card { overflow: hidden; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; min-width: 1700px; border-collapse: collapse; }
        thead th {
            padding: .7rem .75rem; background: rgba(200,169,110,.05); border-bottom: 1px solid rgba(200,169,110,.15);
            color: var(--mist); font-size: .62rem; letter-spacing: .06em; text-align: left; text-transform: uppercase; white-space: nowrap;
        }
        tbody td { padding: .65rem .75rem; border-bottom: 1px solid rgba(255,255,255,.05); color: var(--cloud); font-size: .78rem; vertical-align: middle; }
        tbody tr:hover { background: rgba(200,169,110,.035); }
        .number { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .key-cell { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: .7rem; }
        .empty-row { color: var(--mist); padding: 2rem; text-align: center; }
        .alert-error { background: rgba(217,79,79,.1); border: 1px solid rgba(217,79,79,.3); border-radius: var(--radius); color: #f4a0a0; margin-bottom: 1rem; padding: .75rem 1rem; }
        .report-note { color: var(--mist); font-size: .72rem; margin: .75rem 0; }
        @media (max-width: 600px) {
            body { padding: .85rem; }
            .page-title { font-size: 1.35rem; }
            .filter-grid { grid-template-columns: 1fr 1fr; }
            .filter-actions { grid-column: 1 / -1; display: flex; }
            .filter-actions .btn { flex: 1; }
        }
    </style>
</head>
<body>
<main class="wrap">
    <header class="page-header">
        <div>
            <h1 class="page-title"><i class="bi bi-fuel-pump" aria-hidden="true"></i> Histórico de <span>abastecimentos</span></h1>
            <p class="page-sub">Consulta e exportação para conferência contábil.</p>
        </div>
        <nav class="actions" aria-label="Navegação do módulo">
            <a href="lancar_abastecimento.php" class="btn btn-ore"><i class="bi bi-plus-lg"></i> Lançar abastecimento</a>
            <?php if (!empty($is_admin)): ?>
                <a href="alertas_abastecimento.php" class="btn btn-ghost"><i class="bi bi-bell"></i> Alertas</a>
                <a href="atualizar_precos_anp.php" class="btn btn-ghost"><i class="bi bi-fuel-pump"></i> Preços ANP</a>
            <?php endif; ?>
            <a href="frota.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Frota</a>
        </nav>
    </header>

    <?php if ($erros): ?>
        <div class="alert-error" role="alert">
            <?php foreach ($erros as $mensagemErro): ?>
                <div><?= escaparAbastecimentoRelatorio($mensagemErro) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="filter-card">
        <div class="filter-grid">
            <div class="field">
                <label for="data_inicio">Data inicial</label>
                <input type="date" id="data_inicio" name="data_inicio" value="<?= escaparAbastecimentoRelatorio($inicio) ?>" required>
            </div>
            <div class="field">
                <label for="data_fim">Data final</label>
                <input type="date" id="data_fim" name="data_fim" value="<?= escaparAbastecimentoRelatorio($fim) ?>" required>
            </div>
            <div class="field">
                <label for="veiculo_id">Veículo</label>
                <select id="veiculo_id" name="veiculo_id">
                    <option value="">Todos</option>
                    <?php foreach ($veiculos as $veiculo): ?>
                        <option value="<?= (int)$veiculo['id'] ?>" <?= (int)$veiculoId === (int)$veiculo['id'] ? 'selected' : '' ?>>
                            <?= escaparAbastecimentoRelatorio($veiculo['prefixo'] . ' · ' . $veiculo['placa'] . ' · ' . $veiculo['modelo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="tipo">Combustível</label>
                <select id="tipo" name="tipo">
                    <option value="">Todos</option>
                    <?php foreach ($tiposCombustivel as $combustivel): ?>
                        <option value="<?= escaparAbastecimentoRelatorio($combustivel) ?>" <?= $tipo === $combustivel ? 'selected' : '' ?>>
                            <?= escaparAbastecimentoRelatorio($combustivel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions actions">
                <button type="submit" class="btn btn-ore"><i class="bi bi-funnel"></i> Filtrar</button>
                <a href="historico_abastecimentos.php" class="btn btn-ghost">Limpar</a>
            </div>
        </div>
    </form>

    <section class="summary-grid" aria-label="Totais do período filtrado">
        <div class="summary-card">
            <div class="summary-label">Lançamentos</div>
            <div class="summary-value"><?= number_format(count($lancamentos), 0, ',', '.') ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Quantidade abastecida</div>
            <div class="summary-value"><?= number_format($totalLitros, 3, ',', '.') ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Valor total</div>
            <div class="summary-value">R$ <?= number_format($totalValor, 2, ',', '.') ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Preço médio ponderado por unidade</div>
            <div class="summary-value">
                <?= $tipo !== '' && $totalLitros > 0 ? 'R$ ' . number_format($totalValor / $totalLitros, 4, ',', '.') : 'Filtre combustível' ?>
            </div>
        </div>
    </section>

    <div class="actions" style="justify-content:flex-end;margin-bottom:.6rem;">
        <a href="historico_abastecimentos.php?<?= escaparAbastecimentoRelatorio($queryExportacao) ?>" class="btn btn-ghost">
            <i class="bi bi-file-earmark-spreadsheet"></i> Exportar CSV
        </a>
    </div>
    <p class="report-note">Quantidade e preço usam a unidade do combustível (GNV em m³); sem filtro de combustível, os totais podem combinar unidades distintas. O CSV inclui dados fiscais, referência ANP e indicação de imagem anexada. A imagem permanece privada no SIGM.</p>

    <section class="table-card" aria-label="Registros de abastecimento">
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Data</th>
                        <th>Veículo</th>
                        <th>Hodômetro</th>
                        <th>Combustível</th>
                        <th class="number">Quantidade</th>
                        <th class="number">Preço unit.</th>
                        <th class="number">Total</th>
                        <th>Posto</th>
                        <th>CNPJ posto</th>
                        <th>Município/UF</th>
                        <th>Chave de acesso</th>
                        <th>CNPJ consumidor</th>
                        <th class="number">Preço NF</th>
                        <th class="number">Ref. ANP</th>
                        <th class="number">Desvio</th>
                        <th>Imagem NF</th>
                        <th>Operador</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$lancamentos): ?>
                        <tr><td colspan="18" class="empty-row">Nenhum abastecimento encontrado para os filtros selecionados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lancamentos as $registro): ?>
                            <tr>
                                <td><?= (int)$registro['id'] ?></td>
                                <td><?= date('d/m/Y', strtotime($registro['data_abastecimento'])) ?></td>
                                <td>
                                    <?= escaparAbastecimentoRelatorio($registro['prefixo']) ?>
                                    · <?= escaparAbastecimentoRelatorio($registro['placa']) ?>
                                    · <?= escaparAbastecimentoRelatorio($registro['modelo']) ?>
                                </td>
                                <td class="number"><?= number_format((int)$registro['km_odometro'], 0, ',', '.') ?></td>
                                <td><?= escaparAbastecimentoRelatorio($registro['tipo_combustivel']) ?></td>
                                <td class="number"><?= number_format((float)$registro['litros'], 3, ',', '.') ?></td>
                                <td class="number"><?= number_format((float)$registro['valor_litro'], 4, ',', '.') ?></td>
                                <td class="number"><?= number_format((float)$registro['valor_total'], 2, ',', '.') ?></td>
                                <td><?= escaparAbastecimentoRelatorio($registro['posto_combustivel']) ?></td>
                                <td><?= escaparAbastecimentoRelatorio(formatarCnpjRelatorio($registro['cnpj_posto'])) ?></td>
                                <td title="<?= escaparAbastecimentoRelatorio($registro['endereco_posto']) ?>">
                                    <?= escaparAbastecimentoRelatorio(trim($registro['municipio_posto'] . ' / ' . $registro['uf_posto'], ' /')) ?>
                                </td>
                                <td class="key-cell"><?= escaparAbastecimentoRelatorio($registro['chave_nfce']) ?></td>
                                <td><?= escaparAbastecimentoRelatorio(formatarCnpjRelatorio($registro['cnpj_consumidor'])) ?></td>
                                <td class="number"><?= $registro['preco_unitario_nf'] === null ? '—' : number_format((float)$registro['preco_unitario_nf'], 4, ',', '.') ?></td>
                                <td class="number">
                                    <?= $registro['preco_ref_anp'] === null ? '—' : 'R$ ' . number_format((float)$registro['preco_ref_anp'], 4, ',', '.') ?>
                                    <?php if ($registro['data_referencia_anp']): ?>
                                        <span class="report-note"><?= date('d/m/Y', strtotime($registro['data_referencia_anp'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="number"><?= $registro['desvio_preco_percentual'] === null ? '—' : number_format((float)$registro['desvio_preco_percentual'], 2, ',', '.') . '%' ?></td>
                                <td>
                                    <?php
                                    $podeVerImagem = !empty($is_admin)
                                        || (int)$registro['operador_id'] === (int)($_SESSION['usuario_id'] ?? 0);
                                    ?>
                                    <?php if (!empty($registro['imagem_comprovante']) && $podeVerImagem): ?>
                                        <a href="ver_imagem_abastecimento.php?id=<?= (int)$registro['id'] ?>" target="_blank" rel="noopener noreferrer">Ver NF</a>
                                    <?php elseif (!empty($registro['imagem_comprovante'])): ?>
                                        <span class="muted">Restrito</span>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td><?= escaparAbastecimentoRelatorio($registro['operador']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
