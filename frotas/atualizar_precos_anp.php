<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/AbastecimentoPriceHelpers.php');

$cargosAdministrativos = $acesso_administrativo ?? [];
if (!is_array($cargosAdministrativos)
    || !in_array($_SESSION['funcao'] ?? '', $cargosAdministrativos, true)) {
    http_response_code(403);
    exit('Acesso restrito ao perfil administrativo.');
}

$erro = null;
$sucesso = $_SESSION['flash_importacao_anp'] ?? null;
unset($_SESSION['flash_importacao_anp']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
        http_response_code(400);
        $erro = 'Requisição inválida. Atualize a página e tente novamente.';
    } else {
        $arquivo = $_FILES['arquivo_anp'] ?? null;
        if (!is_array($arquivo) || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $erro = 'Selecione o CSV exportado da planilha municipal da ANP.';
        } elseif ((int)($arquivo['size'] ?? 0) > 15 * 1024 * 1024) {
            $erro = 'O arquivo CSV deve ter no máximo 15 MB.';
        } else {
            $handle = fopen($arquivo['tmp_name'], 'rb');
            if ($handle === false) {
                $erro = 'Não foi possível ler o CSV enviado.';
            } else {
                $delimitador = ';';
                $encontrouCabecalho = false;
                while (($linha = fgets($handle)) !== false) {
                    $textoNormalizado = normalizarLocalidadeAbastecimento($linha);
                    if (strpos($textoNormalizado, 'DATA INICIAL') !== false
                        && strpos($textoNormalizado, 'PRODUTO') !== false) {
                        $delimitador = substr_count($linha, ';') >= substr_count($linha, ',') ? ';' : ',';
                        $encontrouCabecalho = true;
                        break;
                    }
                }

                if (!$encontrouCabecalho) {
                    fclose($handle);
                    $erro = 'Não localizei o cabeçalho da planilha municipal da ANP no CSV.';
                } else {
                    rewind($handle);
                    $indices = null;
                    $agregados = [];
                    while (($linhaCsv = fgetcsv($handle, 1000000, $delimitador, '"', '\\')) !== false) {
                        if ($indices === null) {
                            $cabecalho = array_map(
                                static function ($valor): string {
                                    return normalizarLocalidadeAbastecimento(
                                        str_replace("\xEF\xBB\xBF", '', (string)$valor)
                                    );
                                },
                                $linhaCsv
                            );
                            $aliases = [
                                'data_inicio' => ['DATA INICIAL'],
                                'data_fim' => ['DATA FINAL'],
                                'uf' => ['ESTADO', 'ESTADOS'],
                                'municipio' => ['MUNICIPIO', 'MUNICIPIOS'],
                                'produto' => ['PRODUTO'],
                                'postos' => ['NUMERO DE POSTOS PESQUISADOS'],
                                'preco' => ['PRECO MEDIO REVENDA'],
                            ];
                            $indices = [];
                            foreach ($aliases as $campo => $nomes) {
                                foreach ($nomes as $nome) {
                                    $indice = array_search($nome, $cabecalho, true);
                                    if ($indice !== false) {
                                        $indices[$campo] = $indice;
                                        break;
                                    }
                                    foreach ($cabecalho as $indiceCabecalho => $valorCabecalho) {
                                        if (strpos($valorCabecalho, $nome) === 0) {
                                            $indices[$campo] = $indiceCabecalho;
                                            break 2;
                                        }
                                    }
                                }
                            }
                            if (count($indices) !== count($aliases)) {
                                $indices = null;
                                continue;
                            }
                            continue;
                        }

                        $inicioSemana = dataAnpAbastecimentoValida($linhaCsv[$indices['data_inicio']] ?? null);
                        $fimSemana = dataAnpAbastecimentoValida($linhaCsv[$indices['data_fim']] ?? null);
                        $uf = normalizarUfAbastecimento((string)($linhaCsv[$indices['uf']] ?? ''));
                        $municipio = normalizarLocalidadeAbastecimento((string)($linhaCsv[$indices['municipio']] ?? ''));
                        $tipo = tipoAnpAbastecimento((string)($linhaCsv[$indices['produto']] ?? ''));
                        $postos = (int)($linhaCsv[$indices['postos']] ?? 0);
                        $preco = numeroAnpAbastecimento($linhaCsv[$indices['preco']] ?? null);
                        if (!$inicioSemana || !$fimSemana || !$uf || $municipio === ''
                            || !$tipo || $postos < 1 || $preco === null) {
                            continue;
                        }

                        $chave = implode('|', [$inicioSemana, $fimSemana, $municipio, $uf, $tipo]);
                        if (!isset($agregados[$chave])) {
                            $agregados[$chave] = [
                                'data_inicio' => $inicioSemana,
                                'data_fim' => $fimSemana,
                                'municipio' => $municipio,
                                'uf' => $uf,
                                'tipo' => $tipo,
                                'preco_ponderado' => 0.0,
                                'postos' => 0,
                            ];
                        }
                        $agregados[$chave]['preco_ponderado'] += $preco * $postos;
                        $agregados[$chave]['postos'] += $postos;
                    }
                    fclose($handle);

                    if (!$agregados) {
                        $erro = 'O CSV não contém linhas municipais válidas para combustível e preço médio.';
                    } else {
                        $conn->begin_transaction();
                        try {
                            $stmt = $conn->prepare(
                                'INSERT INTO anp_precos_municipais
                                    (data_inicio, data_fim, municipio, uf, tipo_combustivel, preco_medio, postos_pesquisados)
                                 VALUES (?, ?, ?, ?, ?, ?, ?)
                                 ON DUPLICATE KEY UPDATE data_inicio = VALUES(data_inicio),
                                    preco_medio = VALUES(preco_medio),
                                    postos_pesquisados = VALUES(postos_pesquisados),
                                    importado_em = CURRENT_TIMESTAMP'
                            );
                            if (!$stmt) {
                                throw new RuntimeException('Falha ao preparar gravação da tabela ANP: ' . $conn->error);
                            }
                            foreach ($agregados as $registro) {
                                $media = $registro['preco_ponderado'] / $registro['postos'];
                                $postosPesquisados = $registro['postos'];
                                $stmt->bind_param(
                                    'sssssdi',
                                    $registro['data_inicio'],
                                    $registro['data_fim'],
                                    $registro['municipio'],
                                    $registro['uf'],
                                    $registro['tipo'],
                                    $media,
                                    $postosPesquisados
                                );
                                if (!$stmt->execute()) {
                                    throw new RuntimeException('Falha ao gravar um preço municipal da ANP: ' . $stmt->error);
                                }
                            }
                            $stmt->close();
                            if (!$conn->commit()) {
                                throw new RuntimeException('Falha ao confirmar a importação dos preços ANP.');
                            }

                            $semanas = [];
                            foreach ($agregados as $registro) {
                                $semanas[$registro['data_inicio'] . '|' . $registro['data_fim']] = [
                                    $registro['data_inicio'],
                                    $registro['data_fim'],
                                ];
                            }
                            $rotulosSemana = [];
                            foreach ($semanas as $semana) {
                                $rotulosSemana[] = date('d/m/Y', strtotime($semana[0])) . ' a '
                                    . date('d/m/Y', strtotime($semana[1]));
                            }
                            $_SESSION['flash_importacao_anp'] = count($agregados)
                                . ' médias municipais importadas para ' . implode(', ', $rotulosSemana) . '.';
                            header('Location: atualizar_precos_anp.php');
                            exit;
                        } catch (Throwable $e) {
                            $conn->rollback();
                            error_log('Falha ao importar médias ANP: ' . $e->getMessage());
                            $erro = 'Não foi possível salvar as médias da ANP. Verifique a migração de preços regionais e tente novamente.';
                        }
                    }
                }
            }
        }
    }
}

$ultimaImportacao = null;
$resultadoImportacao = $conn->query(
    'SELECT MAX(importado_em) AS ultima_importacao, MAX(data_fim) AS semana_mais_recente
     FROM anp_precos_municipais'
);
if ($resultadoImportacao) {
    $ultimaImportacao = $resultadoImportacao->fetch_assoc();
} else {
    error_log('Falha ao consultar o estado da tabela de preços ANP: ' . $conn->error);
    $erro = $erro ?: 'Não foi possível consultar os preços ANP. Verifique se a migração de preços regionais foi aplicada.';
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Atualizar preços ANP | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #111827; color: var(--cloud); min-height: 100vh; padding: 1.5rem; }
        .wrap { max-width: 760px; margin: 0 auto; position: relative; z-index: 1; }
        .card { background: var(--slate); border: 1px solid rgba(200,169,110,.12); border-radius: var(--radius-lg); padding: 1.25rem; }
        h1 { color: var(--white); font: 700 1.55rem 'Barlow Condensed', sans-serif; margin-bottom: .35rem; }
        h1 span { color: var(--ore); }
        p, li { color: var(--cloud); line-height: 1.55; }
        .muted { color: var(--mist); font-size: .82rem; }
        .field { display: flex; flex-direction: column; gap: .45rem; margin: 1rem 0; }
        .field label { color: var(--mist); font-size: .7rem; font-weight: 700; text-transform: uppercase; }
        .field input { color: var(--white); background: var(--steel); border: 1px solid rgba(200,169,110,.25); border-radius: var(--radius); padding: .65rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1rem; }
        .btn { display: inline-flex; gap: .4rem; align-items: center; padding: .6rem .9rem; border: 1px solid rgba(200,169,110,.25); border-radius: var(--radius); background: transparent; color: var(--mist); text-decoration: none; font-weight: 600; }
        .btn:hover { border-color: var(--ore); color: var(--ore); }
        .btn-primary { background: var(--ore); border-color: var(--ore); color: var(--ink); }
        .btn-primary:hover { background: var(--ore-dk); color: var(--ink); }
        .message { border-radius: var(--radius); padding: .8rem 1rem; margin-bottom: 1rem; }
        .message.success { background: rgba(61,171,106,.1); border: 1px solid rgba(61,171,106,.3); color: #9be0b4; }
        .message.error { background: rgba(217,79,79,.1); border: 1px solid rgba(217,79,79,.3); color: #f4a0a0; }
    </style>
</head>
<body>
<main class="wrap">
    <section class="card">
        <h1><i class="bi bi-fuel-pump" aria-hidden="true"></i> Atualizar preços <span>ANP</span></h1>
        <p class="muted">
            A média municipal é comparada com o município/UF identificado no endereço do posto impresso na nota.
            A fonte é a pesquisa semanal da ANP; municípios sem amostra não geram comparação automática.
        </p>

        <?php if ($sucesso): ?>
            <div class="message success" role="status"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($erro): ?>
            <div class="message error" role="alert"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <p>
            Última semana disponível no SIGM:
            <strong><?= !empty($ultimaImportacao['semana_mais_recente']) ? date('d/m/Y', strtotime($ultimaImportacao['semana_mais_recente'])) : 'nenhuma importação' ?></strong>
            <?php if (!empty($ultimaImportacao['ultima_importacao'])): ?>
                <span class="muted">(importada em <?= date('d/m/Y H:i', strtotime($ultimaImportacao['ultima_importacao'])) ?>)</span>
            <?php endif; ?>
        </p>

        <ol>
            <li>Acesse a página oficial da ANP e baixe o levantamento semanal mais recente.</li>
            <li>No arquivo, selecione a planilha <strong>MUNICIPIOS</strong> e salve/exporte somente essa planilha como CSV.</li>
            <li>Envie o CSV abaixo. O SIGM consolida gasolina comum/aditivada e diesel por média ponderada pelo número de postos pesquisados.</li>
        </ol>
        <p><a href="https://www.gov.br/anp/pt-br/assuntos/precos-e-defesa-da-concorrencia/arquivos-precos/levantamento-de-precos-de-combustiveis-ultimas-semanas-pesquisadas" target="_blank" rel="noopener noreferrer">Abrir dados semanais oficiais da ANP</a></p>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="field">
                <label for="arquivo_anp">CSV da planilha MUNICIPIOS</label>
                <input type="file" id="arquivo_anp" name="arquivo_anp" accept=".csv,text/csv" required>
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary"><i class="bi bi-cloud-arrow-up"></i> Importar médias</button>
                <a href="alertas_abastecimento.php" class="btn"><i class="bi bi-bell"></i> Alertas</a>
                <a href="frota.php" class="btn"><i class="bi bi-arrow-left"></i> Frota</a>
            </div>
        </form>
    </section>
</main>
</body>
</html>
