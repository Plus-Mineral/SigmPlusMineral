<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../helpers/relatorio_diario.php');

$cargoUsuario = (string)($_SESSION['funcao'] ?? '');
$cargosPermitidos = array_merge(
    $acesso_operacional ?? [],
    $acesso_logistico ?? [],
    $acesso_gerencial ?? [],
    $acesso_supervisao ?? []
);
if (!in_array($cargoUsuario, $cargosPermitidos, true)) {
    http_response_code(403);
    exit('Acesso não autorizado ao Relatório Diário.');
}

function rdTexto($valor, int $limite = 2000): string
{
    if (!is_string($valor) && !is_numeric($valor)) {
        return '';
    }

    $texto = trim(strip_tags((string)$valor));
    if (function_exists('mb_substr')) {
        return mb_substr($texto, 0, $limite, 'UTF-8');
    }
    return substr($texto, 0, $limite);
}

function rdInteiro($valor, int $padrao = 0): int
{
    if ($valor === null || $valor === '') {
        return $padrao;
    }
    $inteiro = filter_var($valor, FILTER_VALIDATE_INT);
    if ($inteiro === false || $inteiro < 0 || $inteiro > 999) {
        throw new InvalidArgumentException('Informe quantidades inteiras entre 0 e 999.');
    }
    return $inteiro;
}

function rdInteiroExibicao($valor, int $padrao = 0): int
{
    $inteiro = filter_var($valor, FILTER_VALIDATE_INT);
    return $inteiro !== false && $inteiro >= 0 && $inteiro <= 999 ? $inteiro : $padrao;
}

function rdCheckboxValor($valor): int
{
    if ($valor === 1 || $valor === '1' || $valor === true) {
        return 1;
    }
    if ($valor === 0 || $valor === '0' || $valor === false || $valor === null || $valor === '') {
        return 0;
    }
    throw new InvalidArgumentException('Valor de presença inválido.');
}

function rdCheckboxExibicao($valor): int
{
    $inteiro = filter_var($valor, FILTER_VALIDATE_INT);
    return $inteiro !== false && $inteiro > 0 ? 1 : 0;
}

function rdLinhasTexto($linhas, int $maximo, bool $validar = true): array
{
    if (!is_array($linhas)) {
        if ($validar && $linhas !== null) {
            throw new InvalidArgumentException('A lista de linhas do relatório é inválida.');
        }
        return [];
    }
    if ($validar && count($linhas) > $maximo) {
        throw new InvalidArgumentException('A seção excede o número máximo de linhas do modelo.');
    }

    $resultado = [];
    foreach (array_slice($linhas, 0, $maximo, true) as $linha) {
        if (!is_array($linha)) {
            continue;
        }
        $descricao = rdTexto($linha['descricao'] ?? '');
        if ($descricao !== '') {
            $resultado[] = ['descricao' => $descricao];
        }
    }
    return $resultado;
}

function rdLinhasSubempreiteiros($linhas, bool $validar = true): array
{
    if (!is_array($linhas)) {
        if ($validar && $linhas !== null) {
            throw new InvalidArgumentException('A lista de subempreiteiros é inválida.');
        }
        return [];
    }
    if ($validar && count($linhas) > 13) {
        throw new InvalidArgumentException('A seção de subempreiteiros aceita até 13 linhas.');
    }

    $resultado = [];
    foreach (array_slice($linhas, 0, 13, true) as $linha) {
        if (!is_array($linha)) {
            continue;
        }
        $descricao = rdTexto($linha['descricao'] ?? '');
        $leitorInteiro = $validar ? 'rdInteiro' : 'rdInteiroExibicao';
        $prevista = $leitorInteiro($linha['prevista'] ?? 0);
        $diurno = $leitorInteiro($linha['diurno'] ?? 0);
        $noturno = $leitorInteiro($linha['noturno'] ?? 0);

        if ($descricao === '') {
            if ($validar && ($prevista > 0 || $diurno > 0 || $noturno > 0)) {
                throw new InvalidArgumentException('Informe a descrição da equipe terceirizada.');
            }
            continue;
        }
        if ($validar && $diurno + $noturno > $prevista) {
            throw new InvalidArgumentException('A quantidade presente de subempreiteiros não pode exceder a prevista.');
        }

        $resultado[] = [
            'descricao' => $descricao,
            'prevista' => $prevista,
            'diurno' => $diurno,
            'noturno' => $noturno,
        ];
    }
    return $resultado;
}

function rdSalvarFotos(array $fotosAnteriores, array $arquivos, array &$novosArquivos): array
{
    $fotos = $fotosAnteriores;
    if (!isset($arquivos['error']) || !is_array($arquivos['error'])) {
        return $fotos;
    }
    foreach (array_keys($arquivos['error']) as $indiceEnviado) {
        $indiceValidado = filter_var((string)$indiceEnviado, FILTER_VALIDATE_INT);
        if ($indiceValidado === false || $indiceValidado < 1 || $indiceValidado > 8) {
            throw new InvalidArgumentException('O relatório aceita até oito fotos.');
        }
    }

    $diretorio = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($diretorio) && !mkdir($diretorio, 0750, true) && !is_dir($diretorio)) {
        throw new RuntimeException('Não foi possível preparar a pasta das fotos.');
    }

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    for ($indice = 1; $indice <= 8; $indice++) {
        $erro = $arquivos['error'][$indice] ?? UPLOAD_ERR_NO_FILE;
        if ($erro === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($erro !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Uma das fotos não foi enviada corretamente.');
        }

        $temporario = $arquivos['tmp_name'][$indice] ?? '';
        $tamanho = (int)($arquivos['size'][$indice] ?? 0);
        if ($tamanho <= 0 || $tamanho > 10 * 1024 * 1024 || !is_uploaded_file($temporario)) {
            throw new InvalidArgumentException('Cada foto deve ter até 10 MB.');
        }

        $mime = $finfo->file($temporario);
        if (!isset($tiposPermitidos[$mime]) || @getimagesize($temporario) === false) {
            throw new InvalidArgumentException('Envie fotos nos formatos JPG, PNG ou WEBP.');
        }

        $nome = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$mime];
        $destino = $diretorio . DIRECTORY_SEPARATOR . $nome;
        if (!move_uploaded_file($temporario, $destino)) {
            throw new RuntimeException('Não foi possível gravar uma das fotos enviadas.');
        }
        $novosArquivos[] = $destino;
        $fotos[(string)$indice] = 'uploads/' . $nome;
    }

    return $fotos;
}

$mensagemErro = '';
$mensagemSucesso = isset($_GET['salvo']) ? 'Relatório salvo com sucesso.' : '';
$imprimirAposSalvar = isset($_GET['imprimir']) && $_GET['imprimir'] === '1';
$hojeRelatorio = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$dataInformada = $_GET['data'] ?? $hojeRelatorio;
$dataRelatorio = is_string($dataInformada) ? $dataInformada : '';
if (!dataRelatorioDiarioValida($dataRelatorio) || $dataRelatorio < RELATORIO_DIARIO_INICIO_CONTRATO || $dataRelatorio > $hojeRelatorio) {
    $dataRelatorio = $hojeRelatorio < RELATORIO_DIARIO_INICIO_CONTRATO
        ? RELATORIO_DIARIO_INICIO_CONTRATO
        : $hojeRelatorio;
    $mensagemErro = 'A data selecionada é inválida. Escolha uma data entre o início do contrato e hoje.';
}

try {
    garantirTabelaRelatorioDiario($conn);
    $relatorioSalvo = buscarRelatorioDiario($conn, $dataRelatorio);
    $funcionariosAtivos = buscarFuncionariosRelatorioDiario($conn, $dataRelatorio);
    $veiculosAtivos = buscarVeiculosRelatorioDiario($conn, $dataRelatorio);
    $relatoriosRecentes = listarRelatoriosDiarios($conn);
} catch (RuntimeException $exception) {
    error_log('Relatório Diário: ' . $exception->getMessage());
    http_response_code(500);
    exit(escaparRelatorioDiario($exception->getMessage()));
}

$numeroControleRelatorio = $relatorioSalvo['numero_controle'] ?? null;
$modoEdicao = $relatorioSalvo !== null && ($_GET['editar'] ?? '') === '1';
$somenteLeitura = $relatorioSalvo !== null && !$modoEdicao;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $relatorioSalvo !== null && !$modoEdicao) {
    http_response_code(403);
    exit('Relatório salvo em modo somente leitura. Use a opção Editar para alterá-lo.');
}

$tiposEquipamentosUtilizados = [
    'pta' => 'PTA',
    'munck' => 'Munck',
    'guindaste' => 'Guindaste',
];
$dadosPadrao = [
    'clima' => ['manha' => 'Bom', 'tarde' => 'Bom', 'noite' => 'Bom', 'chuva_mm' => ''],
    'seguranca' => ['acidentes_com_perda_tempo' => 0, 'acumulado_com_perda_tempo' => 0, 'acidentes_sem_perda_tempo' => 0, 'acumulado_sem_perda_tempo' => 0],
    'funcionarios' => [],
    'subempreiteiros' => [],
    'veiculos' => [],
    'equipamentos_utilizados' => ['pta' => 0, 'munck' => 0, 'guindaste' => 0],
    'atividades' => [],
    'desvios' => [],
    'relato_seguranca' => [],
    'fiscalizacao' => [],
    'fotos' => [],
];

if ($relatorioSalvo !== null) {
    $dados = array_replace_recursive($dadosPadrao, $relatorioSalvo['dados']);
} else {
    $dados = $dadosPadrao;
    foreach ($funcionariosAtivos as $funcionario) {
        $dados['funcionarios'][] = [
            'id' => (int)$funcionario['id'],
            'matricula' => $funcionario['matricula'],
            'nome' => $funcionario['nome_completo'],
            'funcao' => $funcionario['funcao'],
            'categoria' => '',
            'prevista' => 1,
            'diurno' => 0,
            'noturno' => 0,
        ];
    }
    foreach ($veiculosAtivos as $veiculo) {
        $dados['veiculos'][] = [
            'id' => (int)$veiculo['id'],
            'prefixo' => $veiculo['prefixo'] ?? '',
            'modelo' => $veiculo['modelo'],
            'placa' => $veiculo['placa'],
            'prevista' => 1,
            'presente' => 0,
        ];
    }
}

foreach ($dados['funcionarios'] as &$funcionario) {
    $funcionario['prevista'] = rdCheckboxExibicao($funcionario['prevista'] ?? 0);
    $funcionario['diurno'] = rdCheckboxExibicao($funcionario['diurno'] ?? 0);
    $funcionario['noturno'] = rdCheckboxExibicao($funcionario['noturno'] ?? 0);
    if (!$funcionario['prevista']) {
        $funcionario['categoria'] = '';
        $funcionario['diurno'] = 0;
        $funcionario['noturno'] = 0;
    }
}
unset($funcionario);
foreach ($dados['veiculos'] as &$veiculo) {
    $veiculo['prevista'] = rdCheckboxExibicao($veiculo['prevista'] ?? 0);
    $veiculo['presente'] = rdCheckboxExibicao($veiculo['presente'] ?? 0);
    if (!$veiculo['prevista']) {
        $veiculo['presente'] = 0;
    }
}
unset($veiculo);
foreach (array_keys($tiposEquipamentosUtilizados) as $chave) {
    $dados['equipamentos_utilizados'][$chave] = rdCheckboxExibicao($dados['equipamentos_utilizados'][$chave] ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagemErro === '') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagemErro = 'A sessão expirou ou o formulário é inválido. Atualize a página e tente novamente.';
    } else {
        $novosArquivos = [];
        try {
            $idsFuncionariosPermitidos = array_fill_keys(array_map(
                static fn($funcionario) => (int)$funcionario['id'],
                $funcionariosAtivos
            ), true);
            foreach (($relatorioSalvo['dados']['funcionarios'] ?? []) as $funcionarioSalvo) {
                if (isset($funcionarioSalvo['id'])) {
                    $idsFuncionariosPermitidos[(int)$funcionarioSalvo['id']] = true;
                }
            }

            $categoriasPermitidas = ['MOI', 'MOD'];
            $funcionariosFormulario = $_POST['funcionarios'] ?? [];
            if (!is_array($funcionariosFormulario)) {
                throw new InvalidArgumentException('A lista de funcionários enviada é inválida.');
            }
            foreach (array_keys($funcionariosFormulario) as $idEnviado) {
                $idValidado = filter_var((string)$idEnviado, FILTER_VALIDATE_INT);
                if ($idValidado === false || !isset($idsFuncionariosPermitidos[$idValidado])) {
                    throw new InvalidArgumentException('A lista de funcionários mudou. Recarregue o relatório e tente novamente.');
                }
            }
            $funcionariosRelatorio = [];
            foreach ($dados['funcionarios'] as $funcionario) {
                $id = (int)$funcionario['id'];
                if (!isset($idsFuncionariosPermitidos[$id])) {
                    continue;
                }
                $linha = is_array($funcionariosFormulario[$id] ?? null) ? $funcionariosFormulario[$id] : [];
                $prevista = rdCheckboxValor($linha['prevista'] ?? $funcionario['prevista'] ?? 1);
                $categoria = rdTexto($linha['categoria'] ?? $funcionario['categoria'] ?? '', 3);
                if ($prevista > 0 && !in_array($categoria, $categoriasPermitidas, true)) {
                    throw new InvalidArgumentException('Classifique todos os funcionários como MOI ou MOD antes de salvar.');
                }
                if ($prevista === 0) {
                    $categoria = '';
                }

                $diurno = rdCheckboxValor($linha['diurno'] ?? 0);
                $noturno = rdCheckboxValor($linha['noturno'] ?? 0);
                if ($prevista === 0 && ($diurno || $noturno)) {
                    throw new InvalidArgumentException('Não marque presença para funcionário sem quantidade prevista.');
                }
                $funcionariosRelatorio[] = [
                    'id' => $id,
                    'matricula' => rdTexto($funcionario['matricula'] ?? '', 20),
                    'nome' => rdTexto($funcionario['nome'] ?? '', 100),
                    'funcao' => rdTexto($funcionario['funcao'] ?? '', 100),
                    'categoria' => $categoria,
                    'prevista' => $prevista,
                    'diurno' => $diurno,
                    'noturno' => $noturno,
                ];
            }

            $idsVeiculosPermitidos = array_fill_keys(array_map(
                static fn($veiculo) => (int)$veiculo['id'],
                $veiculosAtivos
            ), true);
            foreach (($relatorioSalvo['dados']['veiculos'] ?? []) as $veiculoSalvo) {
                if (isset($veiculoSalvo['id'])) {
                    $idsVeiculosPermitidos[(int)$veiculoSalvo['id']] = true;
                }
            }

            $veiculosFormulario = $_POST['veiculos'] ?? [];
            if (!is_array($veiculosFormulario)) {
                throw new InvalidArgumentException('A lista de veículos enviada é inválida.');
            }
            foreach (array_keys($veiculosFormulario) as $idEnviado) {
                $idValidado = filter_var((string)$idEnviado, FILTER_VALIDATE_INT);
                if ($idValidado === false || !isset($idsVeiculosPermitidos[$idValidado])) {
                    throw new InvalidArgumentException('A lista de veículos mudou. Recarregue o relatório e tente novamente.');
                }
            }
            $veiculosRelatorio = [];
            foreach ($dados['veiculos'] as $veiculo) {
                $id = (int)$veiculo['id'];
                if (!isset($idsVeiculosPermitidos[$id])) {
                    continue;
                }
                if (!is_array($veiculosFormulario[$id] ?? null)) {
                    throw new InvalidArgumentException('Dados de presença do veículo inválidos.');
                }
                $linha = $veiculosFormulario[$id];
                $prevista = rdCheckboxValor($linha['prevista'] ?? 0);
                $presente = rdCheckboxValor($linha['presente'] ?? 0);
                if (!$prevista && $presente) {
                    throw new InvalidArgumentException('Um veículo não pode estar presente sem quantidade prevista.');
                }
                $veiculosRelatorio[] = [
                    'id' => $id,
                    'prefixo' => rdTexto($veiculo['prefixo'] ?? '', 20),
                    'modelo' => rdTexto($veiculo['modelo'] ?? '', 100),
                    'placa' => rdTexto($veiculo['placa'] ?? '', 10),
                    'prevista' => $prevista,
                    'presente' => $presente,
                ];
            }

            $climaManha = rdTexto($_POST['clima']['manha'] ?? 'Bom', 20);
            $climaTarde = rdTexto($_POST['clima']['tarde'] ?? 'Bom', 20);
            $climaNoite = rdTexto($_POST['clima']['noite'] ?? 'Bom', 20);
            $opcoesClima = ['Bom', 'Chuva', 'Nublado'];
            if (!in_array($climaManha, $opcoesClima, true) || !in_array($climaTarde, $opcoesClima, true) || !in_array($climaNoite, $opcoesClima, true)) {
                throw new InvalidArgumentException('Selecione uma condição válida para o tempo.');
            }

            $equipamentosEnviados = $_POST['equipamentos_utilizados'] ?? [];
            if (!is_array($equipamentosEnviados)) {
                throw new InvalidArgumentException('A lista de equipamentos utilizados é inválida.');
            }
            $equipamentosUtilizados = [];
            foreach (array_keys($tiposEquipamentosUtilizados) as $chave) {
                $equipamentosUtilizados[$chave] = rdCheckboxValor($equipamentosEnviados[$chave] ?? 0);
            }

            $fotos = rdSalvarFotos($dados['fotos'] ?? [], $_FILES['fotos'] ?? [], $novosArquivos);
            $dados = [
                'clima' => [
                    'manha' => $climaManha,
                    'tarde' => $climaTarde,
                    'noite' => $climaNoite,
                    'chuva_mm' => rdTexto($_POST['chuva_mm'] ?? '', 20),
                ],
                'seguranca' => [
                    'acidentes_com_perda_tempo' => rdInteiro($_POST['acidentes_com_perda_tempo'] ?? 0),
                    'acumulado_com_perda_tempo' => rdInteiro($_POST['acumulado_com_perda_tempo'] ?? 0),
                    'acidentes_sem_perda_tempo' => rdInteiro($_POST['acidentes_sem_perda_tempo'] ?? 0),
                    'acumulado_sem_perda_tempo' => rdInteiro($_POST['acumulado_sem_perda_tempo'] ?? 0),
                ],
                'funcionarios' => $funcionariosRelatorio,
                'subempreiteiros' => rdLinhasSubempreiteiros($_POST['subempreiteiros'] ?? []),
                'veiculos' => $veiculosRelatorio,
                'equipamentos_utilizados' => $equipamentosUtilizados,
                'atividades' => rdLinhasTexto($_POST['atividades'] ?? [], 15),
                'desvios' => rdLinhasTexto($_POST['desvios'] ?? [], 13),
                'relato_seguranca' => rdLinhasTexto($_POST['relato_seguranca'] ?? [], 10),
                'fiscalizacao' => rdLinhasTexto($_POST['fiscalizacao'] ?? [], 7),
                'fotos' => $fotos,
            ];

            salvarRelatorioDiario($conn, $dataRelatorio, $dados, (int)$_SESSION['usuario_id']);
            registrarLog(
                $conn,
                'Salvou o Relatório Diário de ' . $dataRelatorio,
                'relatorio_diario',
                'Data do relatório: ' . $dataRelatorio
            );
            $url = 'index.php?data=' . rawurlencode($dataRelatorio) . '&salvo=1';
            if (isset($_POST['imprimir'])) {
                $url .= '&imprimir=1';
            }
            header('Location: ' . $url);
            exit;
        } catch (InvalidArgumentException $exception) {
            foreach ($novosArquivos as $arquivo) {
                if (is_file($arquivo)) {
                    unlink($arquivo);
                }
            }
            $mensagemErro = $exception->getMessage();
        } catch (RuntimeException $exception) {
            foreach ($novosArquivos as $arquivo) {
                if (is_file($arquivo)) {
                    unlink($arquivo);
                }
            }
            error_log('Relatório Diário: ' . $exception->getMessage());
            $mensagemErro = 'Não foi possível salvar o relatório. Tente novamente ou contate o administrador.';
        }
    }

    if ($mensagemErro !== '') {
        if (!empty($novosArquivos)) {
            $dados['fotos'] = $relatorioSalvo['dados']['fotos'] ?? [];
        }
        if (isset($_POST['funcionarios']) && is_array($_POST['funcionarios'])) {
            foreach ($dados['funcionarios'] as &$funcionario) {
                $linha = $_POST['funcionarios'][$funcionario['id']] ?? [];
                if (is_array($linha)) {
                    $funcionario['categoria'] = rdTexto($linha['categoria'] ?? $funcionario['categoria'] ?? '', 3);
                    $funcionario['prevista'] = rdCheckboxExibicao($linha['prevista'] ?? $funcionario['prevista'] ?? 1);
                    $funcionario['diurno'] = rdCheckboxExibicao($linha['diurno'] ?? 0);
                    $funcionario['noturno'] = rdCheckboxExibicao($linha['noturno'] ?? 0);
                    if ($funcionario['prevista'] === 0) {
                        $funcionario['categoria'] = '';
                        $funcionario['diurno'] = 0;
                        $funcionario['noturno'] = 0;
                    }
                }
            }
            unset($funcionario);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagemErro !== '') {
    $dados['clima']['manha'] = rdTexto($_POST['clima']['manha'] ?? $dados['clima']['manha'], 20);
    $dados['clima']['tarde'] = rdTexto($_POST['clima']['tarde'] ?? $dados['clima']['tarde'], 20);
    $dados['clima']['noite'] = rdTexto($_POST['clima']['noite'] ?? $dados['clima']['noite'], 20);
    $dados['clima']['chuva_mm'] = rdTexto($_POST['chuva_mm'] ?? $dados['clima']['chuva_mm'], 20);
    foreach (['acidentes_com_perda_tempo', 'acumulado_com_perda_tempo', 'acidentes_sem_perda_tempo', 'acumulado_sem_perda_tempo'] as $campo) {
        $dados['seguranca'][$campo] = rdInteiroExibicao($_POST[$campo] ?? $dados['seguranca'][$campo]);
    }
    $equipamentosEnviados = $_POST['equipamentos_utilizados'] ?? [];
    if (is_array($equipamentosEnviados)) {
        foreach (array_keys($tiposEquipamentosUtilizados) as $chave) {
            $dados['equipamentos_utilizados'][$chave] = rdCheckboxExibicao($equipamentosEnviados[$chave] ?? 0);
        }
    }
    foreach (['atividades' => 15, 'desvios' => 13, 'relato_seguranca' => 10, 'fiscalizacao' => 7] as $campo => $limite) {
        $dados[$campo] = rdLinhasTexto($_POST[$campo] ?? $dados[$campo], $limite, false);
    }
    $dados['subempreiteiros'] = rdLinhasSubempreiteiros($_POST['subempreiteiros'] ?? $dados['subempreiteiros'], false);
    if (isset($_POST['veiculos']) && is_array($_POST['veiculos'])) {
        foreach ($dados['veiculos'] as &$veiculo) {
            $linha = $_POST['veiculos'][$veiculo['id']] ?? [];
            if (is_array($linha)) {
                $veiculo['prevista'] = rdCheckboxExibicao($linha['prevista'] ?? 0);
                $veiculo['presente'] = rdCheckboxExibicao($linha['presente'] ?? 0);
                if (!$veiculo['prevista']) {
                    $veiculo['presente'] = 0;
                }
            }
        }
        unset($veiculo);
    }
}

$funcionariosMoi = array_values(array_filter($dados['funcionarios'], static fn($item) => ($item['categoria'] ?? '') === 'MOI'));
$funcionariosMod = array_values(array_filter($dados['funcionarios'], static fn($item) => ($item['categoria'] ?? '') === 'MOD'));
$funcionariosPorCategoria = array_filter(['MOI' => $funcionariosMoi, 'MOD' => $funcionariosMod]);
$temEvidencias = false;
for ($indiceFoto = 1; $indiceFoto <= 8; $indiceFoto++) {
    if (!empty($dados['fotos'][(string)$indiceFoto])) {
        $temEvidencias = true;
        break;
    }
}
$valoresClima = ['Bom', 'Chuva', 'Nublado'];
$camposLinhas = [
    'atividades' => ['titulo' => 'Atividades realizadas', 'maximo' => 15],
    'desvios' => ['titulo' => 'Desvios do planejado x plano de ação', 'maximo' => 13],
    'relato_seguranca' => ['titulo' => 'Relato de segurança', 'maximo' => 10],
    'fiscalizacao' => ['titulo' => 'Comentários da fiscalização', 'maximo' => 7],
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório Diário | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600;700&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,.1);
            --ink:#0D1117; --slate:#1A2233; --steel:#263248;
            --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
            --danger:#D94F4F; --success:#3DAB6A; --warning:#E8A838; --info:#4A90D9;
            --line:rgba(200,169,110,.15); --paper-line:#b8c2c0;
        }
        body { position:relative; min-height:100vh; background:#111827; color:var(--cloud); font-family:'Barlow',sans-serif; font-size:14px; }
        body::before {
            content:''; position:fixed; inset:0; pointer-events:none; z-index:0;
            background-image:repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,.018) 39px,rgba(255,255,255,.018) 40px),repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,.018) 39px,rgba(255,255,255,.018) 40px);
        }
        .page-wrap { position:relative; z-index:1; max-width:1200px; }
        .heading { background:var(--slate); color:var(--cloud); border:1px solid var(--line); border-radius:12px; }
        .heading h1 { color:var(--ore); font-family:'Barlow Condensed',sans-serif; font-size:1.8rem; font-weight:700; }
        .panel { background:var(--slate); color:var(--cloud); border:1px solid var(--line); border-radius:10px; box-shadow:0 2px 12px rgba(0,0,0,.18); }
        .section-heading { color:var(--ore); border-bottom:1px solid var(--line); padding-bottom:.5rem; }
        .table { --bs-table-color:var(--cloud); --bs-table-bg:transparent; --bs-table-border-color:rgba(255,255,255,.07); --bs-table-striped-bg:rgba(200,169,110,.03); --bs-table-hover-bg:rgba(200,169,110,.04); }
        .table>:not(caption)>*>* { background-color:transparent; color:var(--cloud); }
        .table thead th { background:var(--steel)!important; color:var(--mist); border-color:var(--line); }
        .small-label { font-size:.78rem; font-weight:700; color:var(--mist); }
        .text-muted { color:var(--mist)!important; }
        .employee-row { border-bottom:1px solid rgba(255,255,255,.05); }
        .form-control,.form-select { background-color:var(--steel); border-color:rgba(200,169,110,.22); color:var(--white); }
        .form-control:focus,.form-select:focus { background-color:var(--steel); border-color:var(--ore); color:var(--white); box-shadow:0 0 0 .2rem rgba(200,169,110,.14); }
        .form-select option { background:var(--slate); color:var(--white); }
        .form-control::file-selector-button { background:var(--slate); color:var(--cloud); }
        .attendance-toggle { display:inline-flex; align-items:center; justify-content:center; min-width:32px; min-height:28px; cursor:pointer; }
        .attendance-toggle input[type=checkbox] { width:18px; height:18px; margin:0; accent-color:var(--ore); cursor:pointer; }
        .attendance-toggle input[type=checkbox]:focus-visible { outline:2px solid var(--ore); outline-offset:2px; }
        .attendance-toggle input[type=checkbox]:disabled { cursor:not-allowed; opacity:.5; }
        .employee-count { background:rgba(74,144,217,.14); border:1px solid rgba(74,144,217,.3); color:#90C0F0; }
        .btn-ore { border:1px solid var(--ore); background:var(--ore); color:var(--ink); font-weight:700; }
        .btn-ore:hover { border-color:var(--ore-dk); background:var(--ore-dk); color:var(--ink); }
        .btn-outline-ore { border:1px solid rgba(200,169,110,.35); background:transparent; color:var(--ore); }
        .btn-outline-ore:hover { border-color:var(--ore); background:var(--ore-lt); color:var(--ore); }
        .btn-success { border-color:var(--success); background:var(--success); color:#fff; }
        .btn-success:hover { border-color:#35995e; background:#35995e; color:#fff; }
        .btn-outline-danger { border-color:rgba(217,79,79,.4); color:#F4A0A0; }
        .btn-outline-danger:hover { border-color:var(--danger); background:rgba(217,79,79,.15); color:#F4A0A0; }
        .alert-success { background:rgba(61,171,106,.1); border-color:rgba(61,171,106,.3); color:#6FD4A0; }
        .alert-danger { background:rgba(217,79,79,.1); border-color:rgba(217,79,79,.3); color:#F4A0A0; }
        .report-paper { background:#fff; border:1px solid #d5ddda; color:#202a29; padding:24px; }
        .report-paper table { color:#202a29; }
        .report-paper h2 { font-size:18px; text-align:center; margin-bottom:2px; }
        .report-paper h2,.report-paper h3 { color:#143c38; }
        .report-paper h3 { font-size:13px; margin:18px 0 6px; border-bottom:1px solid #70807c; padding-bottom:4px; text-transform:uppercase; }
        .report-paper table { width:100%; border-collapse:collapse; margin-bottom:8px; }
        .report-paper th,.report-paper td { border:1px solid var(--paper-line); padding:4px 5px; font-size:10px; vertical-align:top; color:#202a29; }
        .report-paper th { background:#edf2f1!important; }
        .report-paper .presence-mark { color:#143c38; font-size:14px; font-weight:700; text-align:center; }
        .report-paper .meta td { font-size:11px; }
        .report-paper .signatures { display:grid; grid-template-columns:1fr 1fr; gap:30px; margin-top:42px; text-align:center; font-size:10px; }
        .signature-line { border-top:1px solid #222; padding-top:5px; }
        .photo-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        .photo-box { height:195px; border:1px solid var(--paper-line); display:flex; flex-direction:column; align-items:center; justify-content:center; padding:6px; }
        .photo-box img { max-width:100%; max-height:165px; object-fit:contain; }
        .photo-box strong { font-size:10px; align-self:flex-start; }
        .print-only { display:none; }
        @media print {
            @page { size:A4 landscape; margin:10mm; }
            body { background:#fff!important; color:#000!important; font-size:10px; }
            body::before { display:none; }
            .no-print { display:none!important; }
            .page-wrap { max-width:none; padding:0!important; }
            .report-paper { border:0; padding:0; box-shadow:none; }
            .print-only { display:block!important; }
            .report-paper table { page-break-inside:avoid; }
            .report-paper h3 { page-break-after:avoid; }
            .evidence-page { break-before:page; page-break-before:always; }
            .photo-box { height:82mm; }
            .photo-box img { max-height:72mm; }
        }
    </style>
</head>
<body>
<main class="container page-wrap py-4">
    <header class="heading no-print p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h1 class="mb-1"><i class="bi bi-journal-check me-2"></i>Relatório Diário</h1>
            <div class="opacity-75"><?= $somenteLeitura ? 'Consulte o relatório salvo ou habilite a edição quando necessário.' : 'Preencha, salve e imprima o relatório no padrão do contrato.' ?></div>
        </div>
        <a class="btn btn-outline-light" href="../dashboard.php"><i class="bi bi-arrow-left me-1"></i>Voltar ao painel</a>
    </header>

    <section class="panel card no-print mb-4">
        <div class="card-body">
            <form method="get" class="d-flex flex-wrap align-items-end gap-2">
                <div>
                    <label class="small-label" for="data_consulta">Data do relatório</label>
                    <input class="form-control" type="date" id="data_consulta" name="data"
                           min="<?= escaparRelatorioDiario(RELATORIO_DIARIO_INICIO_CONTRATO) ?>"
                           max="<?= escaparRelatorioDiario($hojeRelatorio) ?>"
                           value="<?= escaparRelatorioDiario($dataRelatorio) ?>" required>
                </div>
                <button class="btn btn-ore" type="submit"><i class="bi bi-calendar2-check me-1"></i>Carregar data</button>
            </form>
        </div>
    </section>

    <?php if ($relatoriosRecentes): ?>
        <section class="panel card no-print mb-4">
            <div class="card-body">
                <h2 class="section-heading h5">Histórico de relatórios salvos</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Nº de controle</th><th>Data do relatório</th><th class="text-end">Ações</th></tr></thead>
                        <tbody>
                        <?php foreach ($relatoriosRecentes as $item): ?>
                            <?php $dataHistorico = (string)$item['data_relatorio']; ?>
                            <tr>
                                <td><?= (int)$item['numero_controle'] ?></td>
                                <td>
                                    <?= escaparRelatorioDiario(date('d/m/Y', strtotime($dataHistorico))) ?>
                                    <?php if ($dataHistorico === $dataRelatorio): ?>
                                        <span class="badge employee-count ms-1"><?= $modoEdicao ? 'Em edição' : 'Somente leitura' ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-ore" href="index.php?data=<?= rawurlencode($dataHistorico) ?>">
                                        <i class="bi bi-eye me-1"></i>Visualizar
                                    </a>
                                    <a class="btn btn-sm btn-outline-light" href="index.php?data=<?= rawurlencode($dataHistorico) ?>&amp;editar=1">
                                        <i class="bi bi-pencil me-1"></i>Editar
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($mensagemErro !== ''): ?>
        <div class="alert alert-danger no-print" role="alert"><?= escaparRelatorioDiario($mensagemErro) ?></div>
    <?php elseif ($mensagemSucesso !== ''): ?>
        <div class="alert alert-success no-print" role="status"><?= escaparRelatorioDiario($mensagemSucesso) ?></div>
    <?php endif; ?>

    <?php if ($somenteLeitura): ?>
        <section class="panel card no-print mb-4">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h2 class="section-heading h5 mb-1">Relatório finalizado</h2>
                    <p class="text-muted mb-0">Este relatório está em modo somente leitura. Para alterá-lo, escolha Editar.</p>
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-ore" href="index.php?data=<?= rawurlencode($dataRelatorio) ?>&amp;editar=1">
                        <i class="bi bi-pencil me-1"></i>Editar relatório
                    </a>
                    <button class="btn btn-outline-light" type="button" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i>Imprimir / PDF
                    </button>
                </div>
            </div>
        </section>
    <?php elseif ($relatorioSalvo !== null && $modoEdicao): ?>
        <section class="panel card no-print mb-4">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                <p class="text-muted mb-0">Modo de edição do relatório salvo.</p>
                <a class="btn btn-outline-light" href="index.php?data=<?= rawurlencode($dataRelatorio) ?>">
                    <i class="bi bi-eye me-1"></i>Cancelar edição
                </a>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$somenteLeitura): ?>
    <form id="form-relatorio" class="no-print" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= escaparRelatorioDiario(generateCsrfToken()) ?>">
        <input type="hidden" name="data_relatorio" value="<?= escaparRelatorioDiario($dataRelatorio) ?>">
        <section class="card panel mb-4">
            <div class="card-body">
                <h2 class="section-heading h5">Condições do dia</h2>
                <div class="row g-3">
                    <?php foreach (['manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'] as $chave => $rotulo): ?>
                        <div class="col-md-3">
                            <label class="small-label" for="clima_<?= escaparRelatorioDiario($chave) ?>">Tempo — <?= escaparRelatorioDiario($rotulo) ?></label>
                            <select class="form-select" name="clima[<?= escaparRelatorioDiario($chave) ?>]" id="clima_<?= escaparRelatorioDiario($chave) ?>">
                                <?php foreach ($valoresClima as $opcao): ?>
                                    <option value="<?= escaparRelatorioDiario($opcao) ?>" <?= $dados['clima'][$chave] === $opcao ? 'selected' : '' ?>><?= escaparRelatorioDiario($opcao) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                    <div class="col-md-3">
                        <label class="small-label" for="chuva_mm">Chuva (mm)</label>
                        <input class="form-control" id="chuva_mm" name="chuva_mm" value="<?= escaparRelatorioDiario($dados['clima']['chuva_mm']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="small-label" for="acidentes_com_perda_tempo">Acidentes c/ perda de tempo (dia)</label>
                        <input class="form-control" type="number" min="0" max="999" id="acidentes_com_perda_tempo" name="acidentes_com_perda_tempo" value="<?= (int)$dados['seguranca']['acidentes_com_perda_tempo'] ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="small-label" for="acumulado_com_perda_tempo">Acumulado c/ perda de tempo</label>
                        <input class="form-control" type="number" min="0" max="999" id="acumulado_com_perda_tempo" name="acumulado_com_perda_tempo" value="<?= (int)$dados['seguranca']['acumulado_com_perda_tempo'] ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="small-label" for="acidentes_sem_perda_tempo">Acidentes s/ perda de tempo (dia)</label>
                        <input class="form-control" type="number" min="0" max="999" id="acidentes_sem_perda_tempo" name="acidentes_sem_perda_tempo" value="<?= (int)$dados['seguranca']['acidentes_sem_perda_tempo'] ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="small-label" for="acumulado_sem_perda_tempo">Acumulado s/ perda de tempo</label>
                        <input class="form-control" type="number" min="0" max="999" id="acumulado_sem_perda_tempo" name="acumulado_sem_perda_tempo" value="<?= (int)$dados['seguranca']['acumulado_sem_perda_tempo'] ?>">
                    </div>
                </div>
            </div>
        </section>

        <section class="card panel mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <h2 class="section-heading h5 mb-3">Funcionários ativos em <?= escaparRelatorioDiario(date('d/m/Y', strtotime($dataRelatorio))) ?></h2>
                    <span class="badge employee-count"><?= count($dados['funcionarios']) ?> funcionários</span>
                </div>
                <?php if (!$dados['funcionarios']): ?>
                    <p class="text-muted mb-0">Nenhum funcionário elegível foi encontrado para esta data.</p>
                <?php else: ?>
                    <p class="text-muted small">Marque os funcionários previstos, classifique-os em MOI ou MOD e informe a presença por turno.</p>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Funcionário / função</th><th>Categoria</th><th>Prevista</th><th>Presente diurno</th><th>Presente noturno</th></tr></thead>
                            <tbody>
                            <?php foreach ($dados['funcionarios'] as $funcionario): ?>
                                <?php $idFuncionario = (int)$funcionario['id']; ?>
                                <tr class="employee-row">
                                    <td>
                                        <input type="hidden" name="funcionarios[<?= $idFuncionario ?>][id]" value="<?= $idFuncionario ?>">
                                        <strong><?= escaparRelatorioDiario($funcionario['nome']) ?></strong>
                                        <div class="small text-muted"><?= escaparRelatorioDiario($funcionario['funcao']) ?><?= !empty($funcionario['matricula']) ? ' · ' . escaparRelatorioDiario($funcionario['matricula']) : '' ?></div>
                                    </td>
                                    <td><select class="form-select form-select-sm employee-category" name="funcionarios[<?= $idFuncionario ?>][categoria]"
                                        <?= !empty($funcionario['prevista']) ? 'required' : '' ?>>
                                        <option value="">Selecione</option>
                                        <option value="MOI" <?= ($funcionario['categoria'] ?? '') === 'MOI' ? 'selected' : '' ?>>MOI</option>
                                        <option value="MOD" <?= ($funcionario['categoria'] ?? '') === 'MOD' ? 'selected' : '' ?>>MOD</option>
                                    </select></td>
                                    <td class="text-center">
                                        <span class="attendance-toggle">
                                            <input type="hidden" name="funcionarios[<?= $idFuncionario ?>][prevista]" value="0">
                                            <input class="employee-planned" type="checkbox" name="funcionarios[<?= $idFuncionario ?>][prevista]" value="1"
                                                aria-label="<?= escaparRelatorioDiario($funcionario['nome'] . ' prevista') ?>"
                                                <?= !empty($funcionario['prevista']) ? 'checked' : '' ?>>
                                        </span>
                                    </td>
                                    <?php foreach (['diurno' => 'diurno', 'noturno' => 'noturno'] as $campo => $turno): ?>
                                        <td class="text-center">
                                            <span class="attendance-toggle">
                                                <input type="hidden" name="funcionarios[<?= $idFuncionario ?>][<?= escaparRelatorioDiario($campo) ?>]" value="0">
                                                <input class="employee-presence" type="checkbox" name="funcionarios[<?= $idFuncionario ?>][<?= escaparRelatorioDiario($campo) ?>]" value="1"
                                                    aria-label="<?= escaparRelatorioDiario($funcionario['nome'] . ' presente ' . $turno) ?>"
                                                    <?= !empty($funcionario['prevista']) ? '' : 'disabled' ?>
                                                    <?= !empty($funcionario[$campo]) ? 'checked' : '' ?>>
                                            </span>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card panel mb-4">
            <div class="card-body">
                <h2 class="section-heading h5">Veículos ativos na data</h2>
                <p class="text-muted small">Marque se cada veículo está previsto e, quando previsto, se esteve presente. A seleção considera cadastro e data de devolução; devoluções antigas sem data registrada não podem ser reconstruídas.</p>
                <?php if (!$dados['veiculos']): ?>
                    <p class="text-muted mb-0">Nenhum veículo elegível foi encontrado para esta data.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Veículo</th><th>Placa</th><th>Previsto?</th><th>Presente</th></tr></thead>
                            <tbody>
                            <?php foreach ($dados['veiculos'] as $veiculo): ?>
                                <?php $idVeiculo = (int)$veiculo['id']; ?>
                                <tr class="vehicle-row">
                                    <td>
                                        <input type="hidden" name="veiculos[<?= $idVeiculo ?>][id]" value="<?= $idVeiculo ?>">
                                        <?= escaparRelatorioDiario(trim(($veiculo['prefixo'] ?? '') . ' ' . $veiculo['modelo'])) ?>
                                    </td>
                                    <td><?= escaparRelatorioDiario($veiculo['placa']) ?></td>
                                    <td class="text-center">
                                        <span class="attendance-toggle">
                                            <input type="hidden" name="veiculos[<?= $idVeiculo ?>][prevista]" value="0">
                                            <input class="vehicle-planned" type="checkbox" name="veiculos[<?= $idVeiculo ?>][prevista]" value="1"
                                                aria-label="<?= escaparRelatorioDiario($veiculo['modelo'] . ' previsto') ?>"
                                                <?= !empty($veiculo['prevista']) ? 'checked' : '' ?>>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="attendance-toggle">
                                            <input type="hidden" name="veiculos[<?= $idVeiculo ?>][presente]" value="0">
                                            <input class="vehicle-presence" type="checkbox" name="veiculos[<?= $idVeiculo ?>][presente]" value="1"
                                                aria-label="<?= escaparRelatorioDiario($veiculo['modelo'] . ' presente') ?>"
                                                <?= !empty($veiculo['prevista']) ? '' : 'disabled' ?>
                                                <?= !empty($veiculo['presente']) ? 'checked' : '' ?>>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card panel mb-4">
            <div class="card-body">
                <h2 class="section-heading h5">Equipamentos utilizados</h2>
                <p class="text-muted small">Marque os tipos de equipamento utilizados no dia.</p>
                <div class="row g-3">
                    <?php foreach ($tiposEquipamentosUtilizados as $chave => $rotulo): ?>
                        <div class="col-md-4">
                            <input type="hidden" name="equipamentos_utilizados[<?= escaparRelatorioDiario($chave) ?>]" value="0">
                            <label class="d-flex align-items-center gap-2" for="equipamento_<?= escaparRelatorioDiario($chave) ?>">
                                <span class="attendance-toggle">
                                    <input type="checkbox" id="equipamento_<?= escaparRelatorioDiario($chave) ?>"
                                        name="equipamentos_utilizados[<?= escaparRelatorioDiario($chave) ?>]" value="1"
                                        aria-label="<?= escaparRelatorioDiario($rotulo . ' utilizado') ?>"
                                        <?= !empty($dados['equipamentos_utilizados'][$chave]) ? 'checked' : '' ?>>
                                </span>
                                <span><?= escaparRelatorioDiario($rotulo) ?></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <?php foreach ($camposLinhas as $chave => $configuracao): ?>
            <section class="card panel mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h2 class="section-heading h5 mb-3"><?= escaparRelatorioDiario($configuracao['titulo']) ?></h2>
                        <button class="btn btn-sm btn-outline-ore" type="button" onclick="adicionarLinha('<?= escaparRelatorioDiario($chave) ?>')">
                            <i class="bi bi-plus-lg"></i> Adicionar linha
                        </button>
                    </div>
                    <div id="linhas-<?= escaparRelatorioDiario($chave) ?>">
                        <?php foreach (($dados[$chave] ?? []) as $indice => $linha): ?>
                            <div class="input-group mb-2 dynamic-row">
                                <span class="input-group-text"><?= (int)$indice + 1 ?></span>
                                <textarea class="form-control" rows="2" name="<?= escaparRelatorioDiario($chave) ?>[<?= (int)$indice ?>][descricao]"><?= escaparRelatorioDiario($linha['descricao'] ?? '') ?></textarea>
                                <button class="btn btn-outline-danger" type="button" onclick="this.closest('.dynamic-row').remove()" aria-label="Remover linha"><i class="bi bi-trash"></i></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <template id="template-<?= escaparRelatorioDiario($chave) ?>">
                        <div class="input-group mb-2 dynamic-row">
                            <span class="input-group-text"></span>
                            <textarea class="form-control" rows="2"></textarea>
                            <button class="btn btn-outline-danger" type="button" onclick="this.closest('.dynamic-row').remove()" aria-label="Remover linha"><i class="bi bi-trash"></i></button>
                        </div>
                    </template>
                </div>
            </section>
        <?php endforeach; ?>

        <section class="card panel mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <h2 class="section-heading h5 mb-3">Subempreiteiros — MOD</h2>
                    <button class="btn btn-sm btn-outline-ore" type="button" onclick="adicionarSubempreiteiro()">
                        <i class="bi bi-plus-lg"></i> Adicionar linha
                    </button>
                </div>
                <p class="text-muted small">Equipe terceirizada informada manualmente, conforme o modelo do relatório.</p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Empresa / função</th><th>Prevista</th><th>Presente diurno</th><th>Presente noturno</th><th></th></tr></thead>
                        <tbody id="linhas-subempreiteiros">
                        <?php foreach ($dados['subempreiteiros'] as $indice => $linha): ?>
                            <tr class="subempreiteiro-row">
                                <td><input class="form-control form-control-sm" name="subempreiteiros[<?= (int)$indice ?>][descricao]" value="<?= escaparRelatorioDiario($linha['descricao']) ?>"></td>
                                <?php foreach (['prevista', 'diurno', 'noturno'] as $campo): ?>
                                    <td><input class="form-control form-control-sm" type="number" min="0" max="999" name="subempreiteiros[<?= (int)$indice ?>][<?= escaparRelatorioDiario($campo) ?>]" value="<?= (int)$linha[$campo] ?>"></td>
                                <?php endforeach; ?>
                                <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="this.closest('tr').remove()" aria-label="Remover linha"><i class="bi bi-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <template id="template-subempreiteiro">
                    <tr class="subempreiteiro-row">
                        <td><input class="form-control form-control-sm"></td>
                        <td><input class="form-control form-control-sm" type="number" min="0" max="999" value="0"></td>
                        <td><input class="form-control form-control-sm" type="number" min="0" max="999" value="0"></td>
                        <td><input class="form-control form-control-sm" type="number" min="0" max="999" value="0"></td>
                        <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="this.closest('tr').remove()" aria-label="Remover linha"><i class="bi bi-trash"></i></button></td>
                    </tr>
                </template>
            </div>
        </section>

        <section class="card panel mb-4">
            <div class="card-body">
                <h2 class="section-heading h5">Evidências fotográficas</h2>
                <p class="text-muted small">Imagens JPG, PNG ou WEBP de até 10 MB cada. As fotos anteriores são mantidas quando não forem substituídas.</p>
                <div class="row g-3">
                    <?php for ($foto = 1; $foto <= 8; $foto++): ?>
                        <div class="col-md-3">
                            <label class="small-label" for="foto_<?= $foto ?>">Foto <?= $foto ?></label>
                            <input class="form-control" type="file" id="foto_<?= $foto ?>" name="fotos[<?= $foto ?>]" accept="image/jpeg,image/png,image/webp">
                            <?php if (!empty($dados['fotos'][(string)$foto])): ?>
                                <div class="small text-success mt-1"><i class="bi bi-image me-1"></i>Foto já armazenada.</div>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </section>
        <div class="d-flex justify-content-end gap-2 mb-5">
            <button class="btn btn-outline-ore" type="submit"><i class="bi bi-floppy me-1"></i>Salvar relatório</button>
            <button class="btn btn-success" type="submit" name="imprimir" value="1"><i class="bi bi-printer me-1"></i>Salvar e imprimir / PDF</button>
        </div>
    </form>
    <?php endif; ?>

   <article class="report-paper <?= $somenteLeitura ? '' : 'print-only' ?>" id="documento-relatorio">
    <div style="display: flex; align-items: center; gap: 300px; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 16px;">
        <img src="../img/logo_plus.png" alt="Logo" height="100" style="display: block;">
        <h2 style="margin: 200;">Relatório Diário</h2>
    </div>
        
        <table class="meta">
            <tr>
                <td><strong>Data:</strong> <?= escaparRelatorioDiario(date('d/m/Y', strtotime($dataRelatorio))) ?></td>
                <td><strong>Nº de controle:</strong> <?= $numeroControleRelatorio !== null ? (int)$numeroControleRelatorio : 'Gerado ao salvar' ?></td>
            </tr>
        </table>
        <table>
            <thead><tr><th>Condição do tempo</th><th>Manhã</th><th>Tarde</th><th>Noite</th><th>Chuva (mm)</th><th>Acidentes c/ perda de tempo (dia / acum.)</th><th>Acidentes s/ perda de tempo (dia / acum.)</th></tr></thead>
            <tbody><tr>
                <td><?= escaparRelatorioDiario($dados['clima']['manha'] === 'Bom' && $dados['clima']['tarde'] === 'Bom' ? 'Bom' : 'Variável') ?></td>
                <td><?= escaparRelatorioDiario($dados['clima']['manha']) ?></td>
                <td><?= escaparRelatorioDiario($dados['clima']['tarde']) ?></td>
                <td><?= escaparRelatorioDiario($dados['clima']['noite']) ?></td>
                <td><?= escaparRelatorioDiario($dados['clima']['chuva_mm']) ?></td>
                <td><?= (int)$dados['seguranca']['acidentes_com_perda_tempo'] ?> / <?= (int)$dados['seguranca']['acumulado_com_perda_tempo'] ?></td>
                <td><?= (int)$dados['seguranca']['acidentes_sem_perda_tempo'] ?> / <?= (int)$dados['seguranca']['acumulado_sem_perda_tempo'] ?></td>
            </tr></tbody>
        </table>

        <?php foreach ($funcionariosPorCategoria as $categoria => $lista): ?>
            <h3>Contratada — Mão de obra <?= $categoria === 'MOI' ? 'indireta (MOI)' : 'direta (MOD)' ?></h3>
            <table>
                <thead><tr><th>#</th><th>Descrição / função</th><th>Previsto?</th><th>Presente diurno</th><th>Presente noturno</th></tr></thead>
                <tbody>
                <?php foreach ($lista as $indice => $funcionario): ?>
                    <tr><td><?= $indice + 1 ?></td><td><?= escaparRelatorioDiario($funcionario['funcao'] . ' - ' . $funcionario['nome']) ?></td><td class="presence-mark"><?= !empty($funcionario['prevista']) ? '&#9745;' : '&#9744;' ?></td><td class="presence-mark"><?= !empty($funcionario['diurno']) ? '&#9745;' : '&#9744;' ?></td><td class="presence-mark"><?= !empty($funcionario['noturno']) ? '&#9745;' : '&#9744;' ?></td></tr>
                <?php endforeach; ?>
                <tr><th colspan="2">Totais — prevista / presentes por turno</th><td><?= array_sum(array_column($lista, 'prevista')) ?></td><td><?= array_sum(array_column($lista, 'diurno')) ?></td><td><?= array_sum(array_column($lista, 'noturno')) ?></td></tr>
                </tbody>
            </table>
            <p><strong>Presentes:</strong> <?= array_sum(array_column($lista, 'diurno')) + array_sum(array_column($lista, 'noturno')) ?>
                · <strong>Ausentes:</strong> <?= array_sum(array_map(static fn($item) => !empty($item['prevista']) && empty($item['diurno']) && empty($item['noturno']) ? 1 : 0, $lista)) ?></p>
        <?php endforeach; ?>
        <h3>Subempreiteiros — MOD</h3>
        <table>
            <thead><tr><th>#</th><th>Empresa / função</th><th>Quant. prevista</th><th>Presente diurno</th><th>Presente noturno</th></tr></thead>
            <tbody>
            <?php foreach ($dados['subempreiteiros'] as $indice => $linha): ?>
                <tr><td><?= $indice + 1 ?></td><td><?= escaparRelatorioDiario($linha['descricao']) ?></td><td><?= (int)$linha['prevista'] ?></td><td><?= (int)$linha['diurno'] ?></td><td><?= (int)$linha['noturno'] ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$dados['subempreiteiros']): ?><tr><td colspan="5">Sem registros.</td></tr><?php endif; ?>
            <tr><th colspan="2">Totais</th><td><?= array_sum(array_column($dados['subempreiteiros'], 'prevista')) ?></td><td><?= array_sum(array_column($dados['subempreiteiros'], 'diurno')) ?></td><td><?= array_sum(array_column($dados['subempreiteiros'], 'noturno')) ?></td></tr>
            </tbody>
        </table>
        <h3>Equipamentos</h3>
        <table>
            <thead><tr><th>#</th><th>Descrição</th><th>Previsto?</th><th>Presente</th><th>Tag</th><th>Placa</th></tr></thead>
            <tbody>
            <?php foreach ($dados['veiculos'] as $indice => $veiculo): ?>
                <tr><td><?= $indice + 1 ?></td><td><?= escaparRelatorioDiario(trim(($veiculo['prefixo'] ?? '') . ' ' . $veiculo['modelo'])) ?></td><td class="presence-mark"><?= !empty($veiculo['prevista']) ? '&#9745;' : '&#9744;' ?></td><td class="presence-mark"><?= !empty($veiculo['presente']) ? '&#9745;' : '&#9744;' ?></td><td></td><td><?= escaparRelatorioDiario($veiculo['placa']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$dados['veiculos']): ?><tr><td colspan="6">Sem veículos ativos nesta data.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <h3>Equipamentos utilizados</h3>
        <table>
            <thead><tr><th>Tipo</th><th>Utilizado?</th></tr></thead>
            <tbody>
            <?php foreach ($tiposEquipamentosUtilizados as $chave => $rotulo): ?>
                <tr><td><?= escaparRelatorioDiario($rotulo) ?></td><td class="presence-mark"><?= !empty($dados['equipamentos_utilizados'][$chave]) ? '&#9745;' : '&#9744;' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php foreach ($camposLinhas as $chave => $configuracao): ?>
            <h3><?= escaparRelatorioDiario($configuracao['titulo']) ?></h3>
            <table><tbody>
                <?php foreach ($dados[$chave] as $indice => $linha): ?>
                    <tr><td style="width:35px"><?= $indice + 1 ?></td><td><?= nl2br(escaparRelatorioDiario($linha['descricao'])) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$dados[$chave]): ?><tr><td>—</td></tr><?php endif; ?>
            </tbody></table>
        <?php endforeach; ?>
        <div class="signatures">
            <div class="signature-line">Ass. Gerente do Contrato PLUS MINERAL</div>
            <div class="signature-line">Ass. Recebido ITAMINAS</div>
        </div>

        <?php if ($temEvidencias): ?>
        <section class="evidence-page">
            <h2>Evidências</h2>
            <div class="photo-grid mt-3">
                <?php for ($foto = 1; $foto <= 8; $foto++): ?>
                    <div class="photo-box">
                        <strong>FOTO <?= $foto ?>:</strong>
                        <?php if (!empty($dados['fotos'][(string)$foto])): ?>
                            <img src="foto.php?data=<?= rawurlencode($dataRelatorio) ?>&amp;foto=<?= $foto ?>" alt="Evidência fotográfica <?= $foto ?>">
                        <?php else: ?>
                            <span class="text-muted">Sem imagem</span>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="signatures">
                <div class="signature-line">Ass. Gerente do Contrato PLUS MINERAL</div>
                <div class="signature-line">Ass. Recebido ITAMINAS</div>
            </div>
        </section>
        <?php endif; ?>
    </article>
</main>
<script>
const limitesLinhas = <?= json_encode(array_map(static fn($configuracao) => $configuracao['maximo'], $camposLinhas), JSON_UNESCAPED_UNICODE) ?>;
let proximoIndiceLinha = Date.now();
let proximoIndiceSubempreiteiro = Date.now();
function adicionarLinha(chave) {
    const container = document.getElementById('linhas-' + chave);
    const template = document.getElementById('template-' + chave);
    const limite = limitesLinhas[chave];
    if (container.querySelectorAll('.dynamic-row').length >= limite) return;
    const fragmento = template.content.cloneNode(true);
    const indice = proximoIndiceLinha++;
    fragmento.querySelector('.input-group-text').textContent = String(container.querySelectorAll('.dynamic-row').length + 1);
    fragmento.querySelector('textarea').name = chave + '[' + indice + '][descricao]';
    container.appendChild(fragmento);
}
function adicionarSubempreiteiro() {
    const container = document.getElementById('linhas-subempreiteiros');
    if (container.querySelectorAll('.subempreiteiro-row').length >= 13) return;
    const fragmento = document.getElementById('template-subempreiteiro').content.cloneNode(true);
    const indice = proximoIndiceSubempreiteiro++;
    const campos = fragmento.querySelectorAll('input');
    campos[0].name = 'subempreiteiros[' + indice + '][descricao]';
    campos[1].name = 'subempreiteiros[' + indice + '][prevista]';
    campos[2].name = 'subempreiteiros[' + indice + '][diurno]';
    campos[3].name = 'subempreiteiros[' + indice + '][noturno]';
    container.appendChild(fragmento);
}
function sincronizarFuncionario(linha) {
    const previsto = linha.querySelector('.employee-planned').checked;
    const categoria = linha.querySelector('.employee-category');
    categoria.required = previsto;
    if (!previsto) categoria.value = '';
    linha.querySelectorAll('.employee-presence').forEach(function (presenca) {
        presenca.disabled = !previsto;
        if (!previsto) presenca.checked = false;
    });
}
document.querySelectorAll('.employee-row').forEach(function (linha) {
    const previsto = linha.querySelector('.employee-planned');
    previsto.addEventListener('change', function () { sincronizarFuncionario(linha); });
    sincronizarFuncionario(linha);
});
function sincronizarVeiculo(linha) {
    const previsto = linha.querySelector('.vehicle-planned').checked;
    const presenca = linha.querySelector('.vehicle-presence');
    presenca.disabled = !previsto;
    if (!previsto) presenca.checked = false;
}
document.querySelectorAll('.vehicle-row').forEach(function (linha) {
    const previsto = linha.querySelector('.vehicle-planned');
    previsto.addEventListener('change', function () { sincronizarVeiculo(linha); });
    sincronizarVeiculo(linha);
});
<?php if ($imprimirAposSalvar): ?>
window.addEventListener('load', function () { window.print(); });
<?php endif; ?>
</script>
</body>
</html>
