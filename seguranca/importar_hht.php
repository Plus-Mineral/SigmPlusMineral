<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../treinamentos/matriz_helpers.php');
require_once(__DIR__ . '/../treinamentos/hht_import_helpers.php');

$gruposPermitidos = [];
foreach ([$acesso_seguranca ?? null, $acesso_administrativo ?? null, $acesso_master ?? null] as $grupo) {
    if (is_array($grupo)) {
        $gruposPermitidos = array_merge($gruposPermitidos, $grupo);
    }
}
if (!in_array($funcao_atual, $gruposPermitidos, true)) {
    http_response_code(403);
    exit('A importação de HHT é restrita aos perfis de Segurança e Administração.');
}
garantirMatrizTreinamentos($conn);

$erro = null;
$sucesso = $_SESSION['flash_importacao_hht'] ?? null;
unset($_SESSION['flash_importacao_hht']);
$anoInicial = $_POST['ano'] ?? date('Y');
$anoFormulario = is_scalar($anoInicial) ? (int)$anoInicial : (int)date('Y');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
            http_response_code(400);
            throw new HhtImportacaoException('Requisição inválida. Atualize a página e tente novamente.');
        }

        $anoValor = $_POST['ano'] ?? null;
        $ano = filter_var(is_scalar($anoValor) ? $anoValor : null, FILTER_VALIDATE_INT);
        if ($ano === false || $ano < 1990 || $ano > 2100) {
            throw new HhtImportacaoException('Informe um ano entre 1990 e 2100.');
        }
        $anoFormulario = $ano;

        $arquivo = $_FILES['arquivo_hht'] ?? null;
        if (!is_array($arquivo)) {
            throw new HhtImportacaoException('Selecione um arquivo Excel ou CSV.');
        }
        $codigoUpload = (int)($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($codigoUpload !== UPLOAD_ERR_OK) {
            $mensagensUpload = [
                UPLOAD_ERR_INI_SIZE => 'O arquivo excede o limite de upload configurado no servidor.',
                UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o limite permitido pelo formulário.',
                UPLOAD_ERR_PARTIAL => 'O arquivo foi enviado parcialmente. Tente novamente.',
                UPLOAD_ERR_NO_FILE => 'Selecione um arquivo Excel ou CSV.',
                UPLOAD_ERR_NO_TMP_DIR => 'A pasta temporária de upload não está disponível.',
                UPLOAD_ERR_CANT_WRITE => 'Não foi possível gravar o arquivo enviado.',
                UPLOAD_ERR_EXTENSION => 'O servidor interrompeu o upload do arquivo.',
            ];
            throw new HhtImportacaoException($mensagensUpload[$codigoUpload] ?? 'Falha no upload do arquivo.');
        }
        if (
            !is_string($arquivo['tmp_name'] ?? null)
            || $arquivo['tmp_name'] === ''
            || !is_uploaded_file($arquivo['tmp_name'])
        ) {
            throw new HhtImportacaoException('O arquivo enviado não pôde ser validado.');
        }
        $tamanhoArquivo = $arquivo['size'] ?? null;
        if (!is_int($tamanhoArquivo) || $tamanhoArquivo <= 0 || $tamanhoArquivo > 15 * 1024 * 1024) {
            throw new HhtImportacaoException('O arquivo deve ter entre 1 byte e 15 MB.');
        }

        $nomeArquivo = $arquivo['name'] ?? null;
        if (!is_string($nomeArquivo) || $nomeArquivo === '') {
            throw new HhtImportacaoException('O nome do arquivo enviado é inválido.');
        }
        $extensao = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));
        if (!in_array($extensao, ['xlsx', 'csv'], true)) {
            throw new HhtImportacaoException('Formato não permitido. Envie um arquivo .xlsx ou .csv.');
        }
        $hhtPorMes = $extensao === 'xlsx'
            ? lerXlsxHhtImportado($arquivo['tmp_name'])
            : lerCsvHhtImportado($arquivo['tmp_name']);

        garantirTabelaHhtImportado($conn);
        $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
        if ($usuarioId <= 0) {
            throw new RuntimeException('Não foi possível identificar o usuário que iniciou a importação.');
        }
        if (!$conn->begin_transaction()) {
            throw new RuntimeException('Não foi possível iniciar a transação de importação.');
        }

        try {
            $stmtExcluir = $conn->prepare('DELETE FROM sst_hht_mensal_importado WHERE ano = ?');
            if (!$stmtExcluir) {
                throw new RuntimeException('Não foi possível preparar a substituição do HHT: ' . $conn->error);
            }
            if (!$stmtExcluir->bind_param('i', $ano) || !$stmtExcluir->execute()) {
                $erroBanco = $stmtExcluir->error;
                $stmtExcluir->close();
                throw new RuntimeException('Não foi possível substituir os dados do ano informado: ' . $erroBanco);
            }
            $stmtExcluir->close();

            $stmtInserir = $conn->prepare(
                'INSERT INTO sst_hht_mensal_importado (ano, mes, hht_horas, importado_por)
                 VALUES (?, ?, ?, ?)'
            );
            if (!$stmtInserir) {
                throw new RuntimeException('Não foi possível preparar a gravação do HHT: ' . $conn->error);
            }
            $mes = 0;
            $horas = 0.0;
            if (!$stmtInserir->bind_param('iidi', $ano, $mes, $horas, $usuarioId)) {
                $erroBanco = $stmtInserir->error;
                $stmtInserir->close();
                throw new RuntimeException('Não foi possível vincular os dados de HHT: ' . $erroBanco);
            }
            foreach ($hhtPorMes as $mes => $horas) {
                if (!$stmtInserir->execute()) {
                    $erroBanco = $stmtInserir->error;
                    $stmtInserir->close();
                    throw new RuntimeException('Não foi possível gravar os meses importados: ' . $erroBanco);
                }
            }
            $stmtInserir->close();

            if (!$conn->commit()) {
                throw new RuntimeException('Não foi possível confirmar a importação do HHT.');
            }
        } catch (Throwable $exception) {
            $conn->rollback();
            throw $exception;
        }

        $_SESSION['flash_importacao_hht'] = "HHT do ano {$ano} importado. Os dados anteriores desse ano foram substituídos.";
        header('Location: importar_hht.php');
        exit;
    } catch (HhtImportacaoException $exception) {
        $erro = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Falha ao importar HHT: ' . $exception->getMessage());
        $erro = 'Não foi possível concluir a importação. Nenhum dado foi substituído; consulte o log do sistema.';
    }
}

$indicadoresHht = obterIndicadoresSst($conn);
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM | Importar HHT</title>
    <style>
    :root {
        --ink: #0D1117;
        --slate: #1A2233;
        --steel: #263248;
        --ore: #C8A96E;
        --mist: #8899AA;
        --cloud: #CDD5E0;
        --white: #F0F4F8;
        --danger: #D94F4F;
        --success: #4CAF50;
        --line: rgba(200, 169, 110, .18)
    }

    * { box-sizing: border-box }
    body {
        margin: 0;
        min-height: 100vh;
        padding: 2rem 1rem;
        color: var(--cloud);
        background: var(--ink);
        font-family: Arial, sans-serif
    }
    main {
        width: min(760px, 100%);
        margin: 0 auto;
        padding: 1.5rem;
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 8px
    }
    a { color: var(--ore) }
    h1 { margin: 1rem 0 .4rem; color: var(--white) }
    p, li { color: var(--mist); line-height: 1.55 }
    label { display: block; margin: 1rem 0 .35rem; color: var(--cloud); font-weight: 700 }
    input, button {
        min-height: 42px;
        padding: .6rem .75rem;
        border: 1px solid var(--line);
        border-radius: 4px;
        font: inherit
    }
    input { width: 100%; color: var(--white); background: var(--steel) }
    button {
        margin-top: 1.2rem;
        color: var(--ink);
        background: var(--ore);
        border-color: var(--ore);
        font-weight: 700;
        cursor: pointer
    }
    .alert { padding: .8rem 1rem; border-radius: 4px; margin: 1rem 0 }
    .alert.error { color: #ffdada; background: rgba(217, 79, 79, .15); border: 1px solid var(--danger) }
    .alert.success { color: #d7f3dc; background: rgba(76, 175, 80, .15); border: 1px solid var(--success) }
    .status { padding: .8rem 1rem; background: var(--steel); border-radius: 4px }
    .hint { font-size: .9rem }
    </style>
</head>

<body>
    <main>
        <a href="seguranca_dashboard.php">← Voltar ao Dashboard de Segurança</a>
        <h1>Importar HHT mensal</h1>
        <p>O Excel deve conter a aba <strong>Estatísticas de Segurança</strong> com os meses nas colunas (JAN a DEZ) e uma linha de HHT, como “HORAS/HOMEM DE EXPOSIÇÃO AOS RISCOS (HHT)”. Também é aceito o formato tabular com colunas Mês e HHT. Células mensais em branco na linha de HHT são importadas como zero. O CSV deve manter um desses formatos.</p>
        <p class="status">
            HHT dos KPIs de <?= (int)$indicadoresHht['ano'] ?>:
            <strong><?= $indicadoresHht['hht_origem'] === 'importado' ? 'importado' : 'estimado' ?></strong>
            <?php if ($indicadoresHht['hht_importado_em']): ?>
                · última importação em <?= htmlspecialchars(date('d/m/Y H:i', strtotime($indicadoresHht['hht_importado_em'])), ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
        </p>
        <?php if ($sucesso): ?><div class="alert success"><?= htmlspecialchars((string)$sucesso, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <?php if ($erro): ?><div class="alert error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label for="ano">Ano dos dados</label>
            <input id="ano" name="ano" type="number" min="1990" max="2100" value="<?= (int)$anoFormulario ?>" required>
            <label for="arquivo_hht">Arquivo Excel ou CSV (máximo 15 MB)</label>
            <input id="arquivo_hht" name="arquivo_hht" type="file" accept=".xlsx,.csv" required>
            <button type="submit">Substituir dados do ano</button>
        </form>
        <p class="hint">A importação substitui, em uma única transação, os dados dos 12 meses do ano selecionado. O HHI é recalculado como 2% do HHT importado. Até importar o ano atual, os KPIs continuam usando o HHT estimado.</p>
    </main>
</body>

</html>
