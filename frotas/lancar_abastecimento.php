<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/nfce_helpers.php');
require_once(__DIR__ . '/../helpers/AbastecimentoImagemStorage.php');
require_once(__DIR__ . '/../helpers/AbastecimentoPriceHelpers.php');

$erro = null;
$sucesso = $_SESSION['flash_abastecimento'] ?? null;
$sucessoImagemId = (int)($_SESSION['flash_abastecimento_imagem_id'] ?? 0);
unset($_SESSION['flash_abastecimento']);
unset($_SESSION['flash_abastecimento_imagem_id']);
$veiculoIdInicial = $_GET['veiculo_id'] ?? '';
$formData = [
    'veiculo_id' => is_scalar($veiculoIdInicial) ? (string)$veiculoIdInicial : '',
    'placa_nfce' => '',
    'chave_nfce' => '',
    'cnpj_consumidor' => '',
    'cnpj_posto' => '',
    'endereco_posto' => '',
    'municipio_posto' => '',
    'uf_posto' => '',
    'preco_unitario_nf' => '',
    'data' => date('Y-m-d'),
    'km' => '',
    'litros' => '',
    'valor' => '',
    'posto' => '',
    'tipo' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formData as $field => $default) {
        $postedValue = $_POST[$field] ?? $default;
        $formData[$field] = is_scalar($postedValue) ? trim((string)$postedValue) : '';
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
        http_response_code(400);
        $erro = 'Requisição inválida. Atualize a página e tente novamente.';
    } else {
        $veiculoId = filter_var($formData['veiculo_id'], FILTER_VALIDATE_INT);
        $chaveAcesso = preg_replace('/\D+/', '', $formData['chave_nfce']);
        $cnpjConsumidor = preg_replace('/\D+/', '', $formData['cnpj_consumidor']);
        $km = filter_var($formData['km'], FILTER_VALIDATE_INT);
        $litros = filter_var($formData['litros'], FILTER_VALIDATE_FLOAT);
        $valorTotal = filter_var($formData['valor'], FILTER_VALIDATE_FLOAT);
        $cnpjPosto = preg_replace('/\D+/', '', $formData['cnpj_posto']);
        $precoUnitarioNF = $formData['preco_unitario_nf'] === ''
            ? null
            : filter_var($formData['preco_unitario_nf'], FILTER_VALIDATE_FLOAT);
        $dataObj = DateTime::createFromFormat('!Y-m-d', $formData['data']);
        $dataErrors = DateTime::getLastErrors();
        $tiposCombustivel = ['Gasolina', 'Diesel', 'Etanol', 'GNV'];

        if (($_POST['confirmou_nota'] ?? '') !== '1') {
            $erro = 'Confirme que os dados da nota e do abastecimento foram conferidos.';
        } elseif (!chaveAcessoFiscalValida($chaveAcesso)) {
            $erro = 'Informe uma chave de acesso válida com 44 dígitos.';
        } elseif ($cnpjConsumidor !== '' && !cnpjValido($cnpjConsumidor)) {
            $erro = 'O CNPJ do consumidor informado é inválido.';
        } elseif ($cnpjPosto !== '' && !cnpjValido($cnpjPosto)) {
            $erro = 'O CNPJ do posto informado é inválido.';
        } elseif ($formData['preco_unitario_nf'] !== ''
            && (!is_float($precoUnitarioNF) && !is_int($precoUnitarioNF)
                || $precoUnitarioNF <= 0 || $precoUnitarioNF > 999999.9999)) {
            $erro = 'Informe um preço unitário válido conforme a nota fiscal.';
        } elseif ($veiculoId === false || $veiculoId <= 0 || $km === false || $km < 0) {
            $erro = 'Selecione um veículo e informe um hodômetro válido.';
        } elseif (!is_float($litros) && !is_int($litros)) {
            $erro = 'Informe a quantidade de litros.';
        } elseif ($litros <= 0 || $litros > 9999999.999) {
            $erro = 'A quantidade de litros deve ser maior que zero.';
        } elseif (!is_float($valorTotal) && !is_int($valorTotal)) {
            $erro = 'Informe o valor total do abastecimento.';
        } elseif ($valorTotal <= 0 || $valorTotal > 99999999.99) {
            $erro = 'O valor do abastecimento deve ser maior que zero.';
        } elseif (!$dataObj
            || $dataObj->format('Y-m-d') !== $formData['data']
            || ($dataErrors !== false && ($dataErrors['warning_count'] || $dataErrors['error_count']))) {
            $erro = 'Informe uma data válida para o abastecimento.';
        } elseif (!in_array($formData['tipo'], $tiposCombustivel, true)) {
            $erro = 'Selecione um tipo de combustível válido.';
        } elseif (normalizarPlacaAbastecimento($formData['placa_nfce']) === '') {
            $erro = 'Informe a placa exibida na nota para conferência.';
        } elseif (trim($formData['posto']) === '') {
            $erro = 'Informe o posto de combustível conforme a nota.';
        } else {
            try {
                $arquivoImagem = $_FILES['imagem_nf'] ?? ['error' => UPLOAD_ERR_NO_FILE];
                $validacaoImagem = validarImagemAbastecimento($arquivoImagem);
            } catch (DomainException $e) {
                $erro = $e->getMessage();
            }

            if ($erro === null) {
                $usuarioId = filter_var($_SESSION['usuario_id'] ?? 0, FILTER_VALIDATE_INT);
                $transacaoAberta = false;
                $imagemArmazenada = null;

                try {
                    if (!$usuarioId) {
                        throw new RuntimeException('Sessão de usuário inválida.');
                    }

                    $conn->begin_transaction();
                    $transacaoAberta = true;

                    $stmtVeiculo = $conn->prepare(
                        "SELECT placa, km_atual, status_veiculo FROM frota_alugada WHERE id = ? FOR UPDATE"
                    );
                    $stmtVeiculo->bind_param('i', $veiculoId);
                    if (!$stmtVeiculo->execute()) {
                        throw new RuntimeException('Falha ao consultar o veículo para o abastecimento.');
                    }
                    $veiculo = $stmtVeiculo->get_result()->fetch_assoc();

                    if (!$veiculo || ($veiculo['status_veiculo'] ?? '') === 'Devolvido') {
                        throw new DomainException('Veículo não encontrado ou já devolvido à locadora.');
                    }

                    if (normalizarPlacaAbastecimento((string)$veiculo['placa'])
                        !== normalizarPlacaAbastecimento($formData['placa_nfce'])) {
                        throw new DomainException('A placa da nota não confere com a placa do veículo selecionado.');
                    }

                    $stmtDuplicidade = $conn->prepare(
                        'SELECT id FROM consumo_combustivel WHERE chave_nfce = ? LIMIT 1'
                    );
                    $stmtDuplicidade->bind_param('s', $chaveAcesso);
                    if (!$stmtDuplicidade->execute()) {
                        throw new RuntimeException('Falha ao verificar duplicidade da chave de acesso.');
                    }
                    if ($stmtDuplicidade->get_result()->fetch_assoc()) {
                        throw new DomainException('Esta chave de acesso já foi lançada no sistema.');
                    }

                    $litros = (float)$litros;
                    $valorTotal = round((float)$valorTotal, 2);
                    $valorLitro = round($valorTotal / $litros, 4);
                    $precoUnitarioNF = $precoUnitarioNF === null ? null : round((float)$precoUnitarioNF, 4);
                    $posto = trim($formData['posto']);
                    $tipo = $formData['tipo'];
                    $cnpjConsumidor = $cnpjConsumidor !== '' ? $cnpjConsumidor : null;
                    $cnpjPosto = $cnpjPosto !== '' ? $cnpjPosto : null;
                    $enderecoPosto = mb_substr(trim($formData['endereco_posto']), 0, 255);
                    $municipioPosto = mb_substr(
                        normalizarLocalidadeAbastecimento($formData['municipio_posto']),
                        0,
                        100
                    );
                    $ufPosto = normalizarUfAbastecimento($formData['uf_posto']);
                    $precoReferenciaANP = null;
                    $desvioPrecoPercentual = null;
                    $dataReferenciaANP = null;
                    if ($municipioPosto !== '' && $ufPosto !== '') {
                        $stmtANP = $conn->prepare(
                            'SELECT preco_medio, data_fim
                             FROM anp_precos_municipais
                             WHERE municipio = ? AND uf = ? AND tipo_combustivel = ? AND data_fim <= ?
                             ORDER BY data_fim DESC LIMIT 1'
                        );
                        if (!$stmtANP) {
                            throw new RuntimeException('Falha ao preparar consulta de preços regionais da ANP.');
                        }
                        $stmtANP->bind_param('ssss', $municipioPosto, $ufPosto, $tipo, $formData['data']);
                        if (!$stmtANP->execute()) {
                            throw new RuntimeException('Falha ao consultar preços regionais da ANP.');
                        }
                        $referenciaEncontrada = $stmtANP->get_result()->fetch_assoc();
                        $stmtANP->close();
                        if ($referenciaEncontrada) {
                            $precoReferenciaANP = (float)$referenciaEncontrada['preco_medio'];
                            $dataReferenciaANP = $referenciaEncontrada['data_fim'];
                            $precoComparado = $precoUnitarioNF ?? $valorLitro;
                            if ($precoReferenciaANP > 0) {
                                $desvioPrecoPercentual = round(
                                    (($precoComparado - $precoReferenciaANP) / $precoReferenciaANP) * 100,
                                    2
                                );
                            }
                        }
                    }
                    $imagemArmazenada = armazenarImagemAbastecimento($arquivoImagem, $validacaoImagem);
                    $sql = "INSERT INTO consumo_combustivel
                        (veiculo_id, data_abastecimento, km_odometro, litros, valor_total, valor_litro,
                         preco_unitario_nf, preco_ref_anp, desvio_preco_percentual, data_referencia_anp,
                         posto_combustivel, tipo_combustivel, operador_id, chave_nfce, cnpj_consumidor,
                         cnpj_posto, endereco_posto, municipio_posto, uf_posto, imagem_comprovante)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmtInsert = $conn->prepare($sql);
                    if (!$stmtInsert) {
                        throw new RuntimeException('Falha ao preparar o registro do abastecimento.');
                    }
                    $stmtInsert->bind_param(
                        'isiddddddsssisssssss',
                        $veiculoId,
                        $formData['data'],
                        $km,
                        $litros,
                        $valorTotal,
                        $valorLitro,
                        $precoUnitarioNF,
                        $precoReferenciaANP,
                        $desvioPrecoPercentual,
                        $dataReferenciaANP,
                        $posto,
                        $tipo,
                        $usuarioId,
                        $chaveAcesso,
                        $cnpjConsumidor,
                        $cnpjPosto,
                        $enderecoPosto,
                        $municipioPosto,
                        $ufPosto,
                        $imagemArmazenada
                    );
                    if (!$stmtInsert->execute()) {
                        if ($stmtInsert->errno === 1062) {
                            throw new DomainException('Esta chave de acesso já foi lançada no sistema.');
                        }
                        throw new RuntimeException('Falha ao salvar o abastecimento e sua imagem.');
                    }
                    $abastecimentoId = (int)$conn->insert_id;

                    $alertasGerados = 0;
                    if ($desvioPrecoPercentual !== null && abs($desvioPrecoPercentual) > 15) {
                        $precoComparado = $precoUnitarioNF ?? $valorLitro;
                        $origemPreco = $precoUnitarioNF !== null ? 'preço unitário da nota' : 'preço calculado';
                        $descricaoAlerta = sprintf(
                            'O %s (R$ %.4f) diverge %.2f%% da média ANP de R$ %.4f em %s/%s, referência de %s.',
                            $origemPreco,
                            $precoComparado,
                            $desvioPrecoPercentual,
                            $precoReferenciaANP,
                            $municipioPosto,
                            $ufPosto,
                            date('d/m/Y', strtotime($dataReferenciaANP))
                        );
                        $stmtAlerta = $conn->prepare(
                            "INSERT INTO abastecimento_alertas
                                (abastecimento_id, tipo, descricao, valor_observado, valor_referencia, desvio_percentual)
                             VALUES (?, 'preco', ?, ?, ?, ?)"
                        );
                        if (!$stmtAlerta) {
                            throw new RuntimeException('Falha ao preparar o alerta de divergência de preço.');
                        }
                        $stmtAlerta->bind_param(
                            'isddd',
                            $abastecimentoId,
                            $descricaoAlerta,
                            $precoComparado,
                            $precoReferenciaANP,
                            $desvioPrecoPercentual
                        );
                        if (!$stmtAlerta->execute()) {
                            throw new RuntimeException('Falha ao registrar o alerta de divergência de preço.');
                        }
                        $stmtAlerta->close();
                        $alertasGerados++;
                    }

                    if ($km < (int)$veiculo['km_atual']) {
                        $descricaoAlerta = sprintf(
                            'Hodômetro lançado em %s km, abaixo do KM atual registrado (%s km). O KM atual do veículo foi preservado.',
                            number_format($km, 0, ',', '.'),
                            number_format((int)$veiculo['km_atual'], 0, ',', '.')
                        );
                        $stmtAlerta = $conn->prepare(
                            "INSERT INTO abastecimento_alertas
                                (abastecimento_id, tipo, descricao, valor_observado, valor_referencia)
                             VALUES (?, 'hodometro', ?, ?, ?)"
                        );
                        if (!$stmtAlerta) {
                            throw new RuntimeException('Falha ao preparar o alerta de hodômetro.');
                        }
                        $kmAtualAnterior = (int)$veiculo['km_atual'];
                        $stmtAlerta->bind_param('isii', $abastecimentoId, $descricaoAlerta, $km, $kmAtualAnterior);
                        if (!$stmtAlerta->execute()) {
                            throw new RuntimeException('Falha ao registrar o alerta de hodômetro.');
                        }
                        $stmtAlerta->close();
                        $alertasGerados++;
                    } elseif ($km > (int)$veiculo['km_atual']) {
                        $stmtKm = $conn->prepare('UPDATE frota_alugada SET km_atual = ? WHERE id = ?');
                        if (!$stmtKm) {
                            throw new RuntimeException('Falha ao preparar a atualização do hodômetro do veículo.');
                        }
                        $stmtKm->bind_param('ii', $km, $veiculoId);
                        if (!$stmtKm->execute()) {
                            throw new RuntimeException('Falha ao atualizar o hodômetro do veículo.');
                        }
                    }

                    if (!$conn->commit()) {
                        throw new RuntimeException('Falha ao confirmar a transação do abastecimento.');
                    }
                    $transacaoAberta = false;
                    $_SESSION['flash_abastecimento'] = 'Abastecimento registrado.'
                        . ($alertasGerados > 0 ? ' Um alerta administrativo foi gerado para conferência.' : '');
                    if ($imagemArmazenada !== null) {
                        $_SESSION['flash_abastecimento_imagem_id'] = $abastecimentoId;
                    }
                    header('Location: lancar_abastecimento.php?veiculo_id=' . (int)$veiculoId);
                    exit;
                } catch (DomainException $e) {
                    if ($transacaoAberta) {
                        $conn->rollback();
                    }
                    removerImagemAbastecimento($imagemArmazenada);
                    $erro = $e->getMessage();
                } catch (Throwable $e) {
                    if ($transacaoAberta) {
                        $conn->rollback();
                    }
                    removerImagemAbastecimento($imagemArmazenada);
                    error_log('Falha ao registrar abastecimento: ' . $e->getMessage());
                    $erro = 'Não foi possível registrar o abastecimento. Verifique se as migrações de abastecimento e imagem foram aplicadas e tente novamente.';
                }
            }
        }
    }
}

$veiculos = [];
$resultadoVeiculos = $conn->query(
    "SELECT id, placa, modelo, km_atual FROM frota_alugada
     WHERE COALESCE(status_veiculo, '') <> 'Devolvido' ORDER BY placa ASC"
);
if (!$resultadoVeiculos) {
    error_log('Falha ao carregar veículos para abastecimento: ' . $conn->error);
    $erro = $erro ?: 'Não foi possível carregar a lista de veículos.';
} else {
    while ($veiculo = $resultadoVeiculos->fetch_assoc()) {
        $veiculos[] = $veiculo;
    }
}

function valorCampoAbastecimento(array $formData, string $campo): string
{
    return htmlspecialchars((string)($formData[$campo] ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatarCnpjAbastecimento(string $valor): string
{
    $cnpj = preg_replace('/\D+/', '', $valor);
    if (!is_string($cnpj) || strlen($cnpj) !== 14) {
        return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
    }

    return substr($cnpj, 0, 2) . '.' . substr($cnpj, 2, 3) . '.' . substr($cnpj, 5, 3)
        . '/' . substr($cnpj, 8, 4) . '-' . substr($cnpj, 12, 2);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lançar Abastecimento | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        body { background: #111827; color: var(--cloud); min-height: 100vh; }
        .page-wrap { max-width: 860px; position: relative; z-index: 1; }
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; }
        .page-title { color: var(--white); font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; }
        .page-title span { color: var(--ore); }
        .page-sub, .form-text { color: var(--mist) !important; }
        .form-text.text-danger { color: #f4a0a0 !important; }
        .form-text.text-success { color: #8fd493 !important; }
        .form-text.text-warning { color: #f0c874 !important; }
        .step-card { background: var(--slate); color: var(--cloud); border: 1px solid rgba(200,169,110,.12); border-radius: var(--radius-lg); }
        .step-card .card-body { padding: clamp(1rem, 3vw, 1.5rem); }
        .step-title { color: var(--ore); font-family: 'Barlow Condensed', sans-serif; font-size: 1.1rem; font-weight: 700; }
        .form-label { color: var(--mist); font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .form-control, .form-select {
            background-color: var(--steel);
            border: 1px solid rgba(200,169,110,.2);
            color: var(--white);
        }
        .form-control:focus, .form-select:focus {
            background-color: var(--steel);
            border-color: var(--ore);
            color: var(--white);
            box-shadow: 0 0 0 .2rem rgba(200,169,110,.15);
        }
        .form-control::placeholder { color: var(--mist); }
        .form-select option { background: var(--slate); color: var(--white); }
        .form-check-input { background-color: var(--steel); border-color: var(--mist); }
        .form-check-input:checked { background-color: var(--ore); border-color: var(--ore); }
        .form-check-label { color: var(--cloud); }
        .btn-ore { background: var(--ore); border-color: var(--ore); color: var(--ink); font-weight: 700; }
        .btn-ore:hover, .btn-ore:focus { background: var(--ore-dk); border-color: var(--ore-dk); color: var(--ink); }
        .btn-ghost { background: transparent; border-color: rgba(200,169,110,.25); color: var(--mist); }
        .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
        .alert { border-radius: var(--radius); }
        .alert-info { background: rgba(74,144,217,.1); border-color: rgba(74,144,217,.25); color: var(--cloud); }
        .alert-success { background: rgba(61,171,106,.1); border-color: rgba(61,171,106,.25); color: #9be0b4; }
        .alert-danger { background: var(--danger-bg); border-color: rgba(217,79,79,.3); color: #f4a0a0; }
        .alert-link { color: inherit; }
        @media (max-width: 575.98px) {
            .page-header { align-items: flex-start; }
            .page-header .btn { flex: 0 0 auto; }
        }
    </style>
</head>
<body>
<main class="container py-4 py-md-5 page-wrap">
    <div class="page-header">
        <div>
            <h1 class="page-title mb-1"><i class="bi bi-fuel-pump" aria-hidden="true"></i> Lançar <span>abastecimento</span></h1>
            <!-- <p class="page-sub mb-0">Envie uma foto da nota para leitura e revise os dados antes de salvar.</p> -->
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="historico_abastecimentos.php" class="btn btn-ghost"><i class="bi bi-clock-history"></i> Histórico</a>
            <a href="frota.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Frota</a>
        </div>
    </div>

    <?php if ($sucesso): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?>
            <?php if ($sucessoImagemId > 0): ?>
                <a class="alert-link ms-2" href="ver_imagem_abastecimento.php?id=<?= $sucessoImagemId ?>" target="_blank" rel="noopener noreferrer">Ver imagem armazenada</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <!-- <div class="alert alert-info">
        Selecione ou fotografe a nota fiscal. A Groq sugere a chave de acesso, os CNPJs, o endereço do posto,
        o preço unitário e os dados do abastecimento; confira e corrija antes de registrar. A imagem é enviada à Groq para
        interpretação e, ao salvar, fica armazenada como comprovante privado no SIGM.
    </div> -->

    <!-- <section class="card shadow-sm step-card mb-3">
        <div class="card-body">
            <h2 class="step-title mb-3">1. Analisar imagem da nota</h2>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <label for="imagem-nf" class="btn btn-ghost mb-0">
                    <i class="bi bi-image"></i> Selecionar/fotografar NF
                </label>
                <input type="file" id="imagem-nf" name="imagem_nf" form="abastecimento-form" class="visually-hidden"
                       accept="image/jpeg,image/png,image/webp" capture="environment">
                <button type="button" id="interpretar-imagem" class="btn btn-ore" disabled>
                    <i class="bi bi-stars"></i> Ler dados com Groq
                </button>
            </div>
            <div id="groq-feedback" class="form-text mb-2" aria-live="polite">
                Use uma imagem JPG, PNG ou WEBP de até 6 MB. Revise os dados fiscais, o endereço do posto e os preços.
            </div>
        </div>
    </section> -->

    <form method="POST" enctype="multipart/form-data" id="abastecimento-form" class="card shadow-sm step-card">
        <div class="card-body">
            <h2 class="step-title mb-3">2. Conferir os dados e registrar</h2>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <!-- <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="confirmou_nota" id="confirmou_nota" value="1" required
                       <?= ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['confirmou_nota'] ?? '') === '1') ? 'checked' : '' ?>>
                <label class="form-check-label" for="confirmou_nota">
                    Conferi na imagem a chave de acesso, os CNPJs, o posto, o preço unitário, a placa e os dados do abastecimento.
                </label>
            </div> -->

            <div class="row">
                <div class="col-md-7 mb-3">
                    <label for="chave_nfce" class="form-label">Chave de acesso da nota</label>
                    <input type="text" name="chave_nfce" id="chave_nfce" class="form-control font-monospace"
                           value="<?= valorCampoAbastecimento($formData, 'chave_nfce') ?>" inputmode="numeric"
                           autocomplete="off" maxlength="44" pattern="[0-9]{44}" required>
                    <div id="chave-feedback" class="form-text" aria-live="polite">A chave deve conter 44 dígitos válidos; confira com a nota.</div>
                </div>
                <div class="col-md-5 mb-3">
                    <label for="cnpj_consumidor" class="form-label">CNPJ do consumidor</label>
                    <input type="text" name="cnpj_consumidor" id="cnpj_consumidor" class="form-control"
                           value="<?= formatarCnpjAbastecimento($formData['cnpj_consumidor']) ?>" inputmode="numeric"
                           autocomplete="off" maxlength="18" placeholder="00.000.000/0000-00">
                    <div id="cnpj-feedback" class="form-text" aria-live="polite">Opcional se a nota não identificar o consumidor por CNPJ.</div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-5 mb-3">
                    <label for="cnpj_posto" class="form-label">CNPJ do posto/emitente</label>
                    <input type="text" name="cnpj_posto" id="cnpj_posto" class="form-control"
                           value="<?= formatarCnpjAbastecimento($formData['cnpj_posto']) ?>" inputmode="numeric"
                           autocomplete="off" maxlength="18">
                    <div id="cnpj-posto-feedback" class="form-text">Confira o CNPJ do emitente na nota.</div>
                </div>
                <div class="col-md-7 mb-3">
                    <label for="endereco_posto" class="form-label">Endereço do posto na NF</label>
                    <input type="text" name="endereco_posto" id="endereco_posto" class="form-control"
                           value="<?= valorCampoAbastecimento($formData, 'endereco_posto') ?>" maxlength="255">
                </div>
            </div>
            <div class="row">
                <div class="col-md-7 mb-3">
                    <label for="municipio_posto" class="form-label">Município do posto</label>
                    <input type="text" name="municipio_posto" id="municipio_posto" class="form-control"
                           value="<?= valorCampoAbastecimento($formData, 'municipio_posto') ?>" maxlength="100">
                </div>
                <div class="col-md-2 mb-3">
                    <label for="uf_posto" class="form-label">UF</label>
                    <input type="text" name="uf_posto" id="uf_posto" class="form-control text-uppercase"
                           value="<?= valorCampoAbastecimento($formData, 'uf_posto') ?>" maxlength="2">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="preco_unitario_nf" class="form-label">Preço unitário na NF</label>
                    <input type="number" name="preco_unitario_nf" id="preco_unitario_nf" class="form-control"
                           value="<?= valorCampoAbastecimento($formData, 'preco_unitario_nf') ?>" min="0.0001" step="0.0001">
                    <div class="form-text">R$/L ou R$/m³ no GNV.</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="veiculo_id" class="form-label">Veículo</label>
                <select name="veiculo_id" id="veiculo_id" class="form-select" required>
                    <option value="">Selecione</option>
                    <?php foreach ($veiculos as $veiculo): ?>
                        <option value="<?= (int)$veiculo['id'] ?>"
                                data-placa="<?= htmlspecialchars($veiculo['placa'], ENT_QUOTES, 'UTF-8') ?>"
                                data-km="<?= (int)$veiculo['km_atual'] ?>"
                            <?= (string)$veiculo['id'] === $formData['veiculo_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($veiculo['placa'] . ' - ' . $veiculo['modelo'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="vehicle-current" class="form-text"></div>
            </div>

            <div class="mb-3">
                <label for="placa_nfce" class="form-label">Placa informada na nota</label>
                <input type="text" name="placa_nfce" id="placa_nfce" class="form-control text-uppercase"
                       value="<?= valorCampoAbastecimento($formData, 'placa_nfce') ?>" maxlength="10" required>
                <div id="plate-feedback" class="form-text">Confira a placa da nota com o veículo selecionado.</div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="data" class="form-label">Data do abastecimento</label>
                    <input type="date" name="data" id="data" class="form-control"
                           value="<?= valorCampoAbastecimento($formData, 'data') ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="km" class="form-label">Hodômetro (km)</label>
                    <input type="number" name="km" id="km" class="form-control" min="0" step="1"
                           value="<?= valorCampoAbastecimento($formData, 'km') ?>" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="litros" class="form-label">Quantidade abastecida</label>
                    <input type="number" name="litros" id="litros" class="form-control" min="0.001" step="0.001"
                           value="<?= valorCampoAbastecimento($formData, 'litros') ?>" required>
                    <div class="form-text">Unidade em litros; GNV é informado em m³.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="valor" class="form-label">Valor do abastecimento (R$)</label>
                    <input type="number" name="valor" id="valor" class="form-control" min="0.01" step="0.01"
                           value="<?= valorCampoAbastecimento($formData, 'valor') ?>" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="valor_litro" class="form-label">Valor por litro (R$)</label>
                    <input type="text" id="valor_litro" class="form-control" value="" readonly>
                    <div class="form-text">Calculado pelo valor total dividido pelos litros.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="tipo" class="form-label">Tipo de combustível</label>
                    <select name="tipo" id="tipo" class="form-select" required>
                        <option value="">Selecione</option>
                        <?php foreach (['Diesel', 'Gasolina', 'Etanol', 'GNV'] as $tipo): ?>
                            <option value="<?= $tipo ?>" <?= $formData['tipo'] === $tipo ? 'selected' : '' ?>><?= $tipo ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label for="posto" class="form-label">Posto de combustível</label>
                <input type="text" name="posto" id="posto" class="form-control"
                       value="<?= valorCampoAbastecimento($formData, 'posto') ?>" maxlength="100" required>
                <div class="form-text">Confira o nome do posto identificado na imagem.</div>
            </div>

            <button type="submit" class="btn btn-ore w-100">
                <i class="bi bi-fuel-pump"></i> Confirmar e registrar abastecimento
            </button>
        </div>
    </form>
</main>

<script>
(() => {
    const form = document.getElementById('abastecimento-form');
    const vehicleSelect = document.getElementById('veiculo_id');
    const plateInput = document.getElementById('placa_nfce');
    const plateFeedback = document.getElementById('plate-feedback');
    const accessKeyInput = document.getElementById('chave_nfce');
    const accessKeyFeedback = document.getElementById('chave-feedback');
    const consumerCnpjInput = document.getElementById('cnpj_consumidor');
    const consumerCnpjFeedback = document.getElementById('cnpj-feedback');
    const stationCnpjInput = document.getElementById('cnpj_posto');
    const stationCnpjFeedback = document.getElementById('cnpj-posto-feedback');
    const currentKm = document.getElementById('vehicle-current');
    const unitPrice = document.getElementById('valor_litro');
    const postoInput = document.getElementById('posto');
    const stationAddressInput = document.getElementById('endereco_posto');
    const stationCityInput = document.getElementById('municipio_posto');
    const stationStateInput = document.getElementById('uf_posto');
    const invoiceUnitPriceInput = document.getElementById('preco_unitario_nf');
    const dataInput = document.getElementById('data');
    const imagemInput = document.getElementById('imagem-nf');
    const interpretarBtn = document.getElementById('interpretar-imagem');
    const groqFeedback = document.getElementById('groq-feedback');
    const csrfToken = form.querySelector('input[name="csrf_token"]').value;

    let imagemSelecionada = null;

    function setFeedback(el, text, cls) {
        el.textContent = text;
        el.className = 'form-text ' + cls;
    }

    function validarChaveAcesso(chave) {
        if (!/^\d{44}$/.test(chave)) {
            return false;
        }
        let soma = 0;
        let peso = 2;
        for (let indice = 42; indice >= 0; indice--) {
            soma += Number(chave[indice]) * peso;
            peso = peso === 9 ? 2 : peso + 1;
        }
        const resto = soma % 11;
        const digito = resto < 2 ? 0 : 11 - resto;
        return digito === Number(chave[43]);
    }

    function formatarCnpj(valor) {
        const digitos = valor.replace(/\D/g, '').slice(0, 14);
        return digitos
            .replace(/^(\d{2})(\d)/, '$1.$2')
            .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2')
            .replace(/(\d{4})(\d)/, '$1-$2');
    }

    function validarCnpj(valor) {
        const cnpj = valor.replace(/\D/g, '');
        if (!/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) {
            return false;
        }
        const pesos = [
            [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
            [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
        ];
        for (let etapa = 0; etapa < pesos.length; etapa++) {
            const soma = pesos[etapa].reduce(
                (total, peso, indice) => total + Number(cnpj[indice]) * peso,
                0
            );
            const resto = soma % 11;
            const digito = resto < 2 ? 0 : 11 - resto;
            if (digito !== Number(cnpj[12 + etapa])) {
                return false;
            }
        }
        return true;
    }

    function validarDadosFiscais() {
        const chave = accessKeyInput.value.replace(/\D/g, '');
        accessKeyInput.value = chave;
        const chaveValida = validarChaveAcesso(chave);
        accessKeyInput.setCustomValidity(chaveValida ? '' : 'Informe uma chave de acesso válida com 44 dígitos.');
        setFeedback(
            accessKeyFeedback,
            chaveValida
                ? 'Chave de acesso válida. Confira os 44 dígitos com a nota.'
                : 'Informe a chave completa de 44 dígitos e confira o dígito verificador.',
            chaveValida ? 'text-success' : (chave ? 'text-danger' : 'text-secondary')
        );

        const cnpj = consumerCnpjInput.value.replace(/\D/g, '');
        consumerCnpjInput.setCustomValidity(!cnpj || validarCnpj(cnpj) ? '' : 'Informe um CNPJ válido.');
        setFeedback(
            consumerCnpjFeedback,
            !cnpj
                ? 'Opcional se a nota não identificar o consumidor por CNPJ.'
                : (validarCnpj(cnpj) ? 'CNPJ válido. Confira se pertence ao consumidor.' : 'Confira os dígitos do CNPJ do consumidor.'),
            !cnpj ? 'text-secondary' : (validarCnpj(cnpj) ? 'text-success' : 'text-danger')
        );

        const cnpjPosto = stationCnpjInput.value.replace(/\D/g, '');
        const cnpjPostoValido = !cnpjPosto || validarCnpj(cnpjPosto);
        stationCnpjInput.setCustomValidity(cnpjPostoValido ? '' : 'Informe um CNPJ válido para o posto.');
        setFeedback(
            stationCnpjFeedback,
            !cnpjPosto
                ? 'Opcional, mas confira o CNPJ do emitente se estiver na nota.'
                : (cnpjPostoValido ? 'CNPJ do posto válido.' : 'Confira os dígitos do CNPJ do posto.'),
            !cnpjPosto ? 'text-secondary' : (cnpjPostoValido ? 'text-success' : 'text-danger')
        );
        return chaveValida && (!cnpj || validarCnpj(cnpj)) && cnpjPostoValido;
    }

    // ---------- Placa / veículo / preço ----------
    function normalizePlate(value) {
        return value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    }

    function validatePlate() {
        const option = vehicleSelect.options[vehicleSelect.selectedIndex];
        const vehiclePlate = option ? option.dataset.placa || '' : '';
        const matches = vehiclePlate && normalizePlate(plateInput.value) === normalizePlate(vehiclePlate);
        if (!vehiclePlate) {
            setFeedback(plateFeedback, 'Selecione um veículo para comparar a placa.', 'text-secondary');
        } else if (matches) {
            setFeedback(plateFeedback, 'Placa conferida com o veículo selecionado.', 'text-success');
        } else {
            setFeedback(plateFeedback, 'A placa informada não confere com o veículo selecionado.', 'text-danger');
        }
        plateInput.setCustomValidity(matches ? '' : 'A placa da nota deve corresponder ao veículo selecionado.');
        return matches;
    }

    function updateVehicle() {
        const option = vehicleSelect.options[vehicleSelect.selectedIndex];
        currentKm.textContent = option && option.dataset.placa
            ? `Placa: ${option.dataset.placa} · KM atual: ${option.dataset.km}`
            : '';
        validatePlate();
    }

    function updateUnitPrice() {
        const liters = Number(document.getElementById('litros').value);
        const total = Number(document.getElementById('valor').value);
        unitPrice.value = liters > 0 && total > 0
            ? (total / liters).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 4})
            : '';
    }

    function setGroqFeedback(text, cls) {
        setFeedback(groqFeedback, text, cls);
    }

    function aplicarDadosInterpretados(dados) {
        if (dados.chave_acesso) {
            accessKeyInput.value = dados.chave_acesso;
        }
        if (dados.cnpj_consumidor) {
            consumerCnpjInput.value = formatarCnpj(dados.cnpj_consumidor);
        }
        if (dados.cnpj_posto) {
            stationCnpjInput.value = formatarCnpj(dados.cnpj_posto);
        }
        if (dados.endereco_posto) {
            stationAddressInput.value = dados.endereco_posto;
        }
        if (dados.municipio_posto) {
            stationCityInput.value = dados.municipio_posto;
        }
        if (dados.uf_posto) {
            stationStateInput.value = dados.uf_posto;
        }
        if (dados.preco_unitario_nf !== null && dados.preco_unitario_nf !== undefined) {
            invoiceUnitPriceInput.value = dados.preco_unitario_nf;
        }
        validarDadosFiscais();
        if (dados.placa) {
            plateInput.value = dados.placa;
            validatePlate();
        }
        if (dados.data) {
            dataInput.value = dados.data;
        }
        if (dados.hodometro_km) {
            document.getElementById('km').value = dados.hodometro_km;
        }
        if (dados.litros !== null && dados.litros !== undefined) {
            document.getElementById('litros').value = dados.litros;
        }
        if (dados.valor_total !== null && dados.valor_total !== undefined) {
            document.getElementById('valor').value = dados.valor_total;
        }
        if (dados.tipo) {
            document.getElementById('tipo').value = dados.tipo;
        }
        if (dados.posto && !postoInput.value.trim()) {
            postoInput.value = dados.posto;
        }

        updateUnitPrice();
        const ausentes = [];
        if (!dados.chave_acesso_valida) ausentes.push('chave de acesso');
        if (!dados.cnpj_consumidor) ausentes.push('CNPJ do consumidor (se informado na nota)');
        if (dados.cnpj_posto && !dados.cnpj_posto_valido) ausentes.push('conferir o CNPJ do posto');
        if (!dados.municipio_posto || !dados.uf_posto) ausentes.push('município/UF do posto');
        if (!dados.preco_unitario_nf) ausentes.push('preço unitário na nota, se legível');
        if (!dados.placa) ausentes.push('placa');
        if (!dados.litros) ausentes.push('litros');
        if (!dados.valor_total) ausentes.push('valor');
        if (!dados.tipo) ausentes.push('combustível');
        if (!dados.hodometro_km) ausentes.push('hodômetro');
        const mensagem = ausentes.length
            ? `Leitura concluída. Confira os campos preenchidos e informe manualmente: ${ausentes.join(', ')}.`
            : 'Leitura concluída. Confira todos os dados identificados antes de registrar.';
        setGroqFeedback(mensagem, 'text-success');
    }

    async function interpretarImagem() {
        if (!imagemSelecionada) {
            setGroqFeedback('Selecione ou fotografe a nota fiscal primeiro.', 'text-danger');
            return;
        }
        interpretarBtn.disabled = true;
        setGroqFeedback('Enviando a imagem para interpretação pela Groq...', 'text-secondary');

        try {
            const body = new FormData();
            body.append('csrf_token', csrfToken);
            body.append('imagem_nf', imagemSelecionada);
            const response = await fetch('interpretar_abastecimento_groq.php', {
                method: 'POST',
                body,
                credentials: 'same-origin'
            });
            let result;
            try {
                result = await response.json();
            } catch (error) {
                throw new Error('O servidor retornou uma resposta inválida. Tente novamente.');
            }
            if (!response.ok || !result.ok) {
                throw new Error(result.erro || 'Não foi possível interpretar a imagem.');
            }
            aplicarDadosInterpretados(result.dados);
        } catch (error) {
            setGroqFeedback(error.message || 'Falha ao interpretar a imagem. Tente novamente.', 'text-danger');
        } finally {
            interpretarBtn.disabled = false;
        }
    }

    // ---------- Eventos ----------
    vehicleSelect.addEventListener('change', updateVehicle);
    plateInput.addEventListener('input', validatePlate);
    accessKeyInput.addEventListener('input', validarDadosFiscais);
    consumerCnpjInput.addEventListener('input', () => {
        consumerCnpjInput.value = formatarCnpj(consumerCnpjInput.value);
        validarDadosFiscais();
    });
    stationCnpjInput.addEventListener('input', () => {
        stationCnpjInput.value = formatarCnpj(stationCnpjInput.value);
        validarDadosFiscais();
    });
    document.getElementById('litros').addEventListener('input', updateUnitPrice);
    document.getElementById('valor').addEventListener('input', updateUnitPrice);
    imagemInput.addEventListener('change', () => {
        imagemSelecionada = imagemInput.files && imagemInput.files[0] ? imagemInput.files[0] : null;
        if (imagemSelecionada && imagemSelecionada.size > 6 * 1024 * 1024) {
            imagemInput.value = '';
            imagemSelecionada = null;
            interpretarBtn.disabled = true;
            setGroqFeedback('A imagem precisa ter até 6 MB. Reduza o tamanho ou tire uma foto com resolução menor.', 'text-danger');
            return;
        }
        if (imagemSelecionada && !['image/jpeg', 'image/png', 'image/webp'].includes(imagemSelecionada.type)) {
            imagemInput.value = '';
            imagemSelecionada = null;
            interpretarBtn.disabled = true;
            setGroqFeedback('Formato não suportado. Use uma imagem JPG, PNG ou WEBP.', 'text-danger');
            return;
        }
        if (imagemSelecionada) {
            accessKeyInput.value = '';
            consumerCnpjInput.value = '';
            stationCnpjInput.value = '';
            stationAddressInput.value = '';
            stationCityInput.value = '';
            stationStateInput.value = '';
            invoiceUnitPriceInput.value = '';
            validarDadosFiscais();
        }
        interpretarBtn.disabled = !imagemSelecionada;
        if (imagemSelecionada) {
            setGroqFeedback(`${imagemSelecionada.name} selecionada. Clique em “Ler dados com Groq”.`, 'text-secondary');
        }
    });
    interpretarBtn.addEventListener('click', interpretarImagem);

    form.addEventListener('submit', (event) => {
        if (!validatePlate() || !validarDadosFiscais()) {
            event.preventDefault();
        }
    });

    updateVehicle();
    updateUnitPrice();
    validarDadosFiscais();
})();
</script>
</body>
</html>
