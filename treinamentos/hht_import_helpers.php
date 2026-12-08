<?php

class HhtImportacaoException extends RuntimeException
{
}

function normalizarCabecalhoHhtImportado($valor): string
{
    $valor = ltrim(trim((string)$valor), "\xEF\xBB\xBF");
    $valor = strtr($valor, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'ç' => 'c', 'Ç' => 'C',
    ]);
    $normalizado = strtoupper($valor);
    $normalizado = preg_replace('/[^A-Z0-9]+/', ' ', $normalizado);
    return trim($normalizado ?? '');
}

function converterMesHhtImportado($valor): ?int
{
    $valor = trim((string)$valor);
    if ($valor === '') {
        return null;
    }

    if (is_numeric($valor)) {
        $mes = (float)$valor;
        return $mes >= 1 && $mes <= 12 && floor($mes) === $mes ? (int)$mes : null;
    }

    if (preg_match('/^\d{4}[-\/](\d{1,2})$/', $valor, $partes)) {
        $mes = (int)$partes[1];
        return $mes >= 1 && $mes <= 12 ? $mes : null;
    }
    if (preg_match('/^(\d{1,2})[-\/](?:\d{2}|\d{4})$/', $valor, $partes)) {
        $mes = (int)$partes[1];
        return $mes >= 1 && $mes <= 12 ? $mes : null;
    }

    $normalizado = normalizarCabecalhoHhtImportado($valor);
    $partes = preg_split('/[\s\/-]+/', $normalizado);
    $mesTexto = $partes[0] ?? '';
    $meses = [
        'JAN' => 1, 'JANEIRO' => 1, 'JANUARY' => 1,
        'FEV' => 2, 'FEVEREIRO' => 2, 'FEB' => 2, 'FEBRUARY' => 2,
        'MAR' => 3, 'MARCO' => 3, 'MARCH' => 3,
        'ABR' => 4, 'ABRIL' => 4, 'APR' => 4, 'APRIL' => 4,
        'MAI' => 5, 'MAIO' => 5, 'MAY' => 5,
        'JUN' => 6, 'JUNHO' => 6, 'JUNE' => 6,
        'JUL' => 7, 'JULHO' => 7, 'JULY' => 7,
        'AGO' => 8, 'AGOSTO' => 8, 'AUG' => 8, 'AUGUST' => 8,
        'SET' => 9, 'SETEMBRO' => 9, 'SEP' => 9, 'SEPTEMBER' => 9,
        'OUT' => 10, 'OUTUBRO' => 10, 'OCT' => 10, 'OCTOBER' => 10,
        'NOV' => 11, 'NOVEMBRO' => 11, 'NOVEMBER' => 11,
        'DEZ' => 12, 'DEZEMBRO' => 12, 'DEC' => 12, 'DECEMBER' => 12,
    ];

    return $meses[$mesTexto] ?? $meses[substr($mesTexto, 0, 3)] ?? null;
}

function converterValorHhtImportado($valor): ?float
{
    if (is_int($valor) || is_float($valor)) {
        return is_finite((float)$valor) && $valor >= 0 ? (float)$valor : null;
    }

    $valor = preg_replace('/[\s\x{00A0}]+/u', '', trim((string)$valor));
    if ($valor === null || $valor === '') {
        return null;
    }

    $posVirgula = strrpos($valor, ',');
    $posPonto = strrpos($valor, '.');
    if ($posVirgula !== false && $posPonto !== false) {
        if ($posVirgula > $posPonto) {
            $valor = str_replace('.', '', $valor);
            $valor = str_replace(',', '.', $valor);
        } else {
            $valor = str_replace(',', '', $valor);
        }
    } elseif ($posVirgula !== false) {
        $valor = str_replace(',', '.', $valor);
    } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $valor)) {
        $valor = str_replace('.', '', $valor);
    }

    if (!is_numeric($valor)) {
        return null;
    }
    $horas = (float)$valor;
    return is_finite($horas) && $horas >= 0 ? $horas : null;
}

function localizarColunasHhtImportado(array $cabecalho): ?array
{
    $indiceMes = null;
    $indiceHht = null;
    foreach ($cabecalho as $indice => $valor) {
        $nome = normalizarCabecalhoHhtImportado($valor);
        if ($indiceMes === null && preg_match('/^(MES|MONTH)( |$)/', $nome)) {
            $indiceMes = $indice;
        }
        if ($indiceHht === null && strpos($nome, 'HHT') !== false) {
            $indiceHht = $indice;
        }
    }

    return $indiceMes !== null && $indiceHht !== null && $indiceMes !== $indiceHht
        ? ['mes' => $indiceMes, 'hht' => $indiceHht]
        : null;
}

function localizarMesesHhtImportado(array $cabecalho): ?array
{
    $colunasPorMes = [];
    foreach ($cabecalho as $indice => $valor) {
        if (is_numeric($valor)) {
            continue;
        }
        $mes = converterMesHhtImportado($valor);
        if ($mes !== null && !array_key_exists($mes, $colunasPorMes)) {
            $colunasPorMes[$mes] = $indice;
        }
    }

    return count($colunasPorMes) === 12 ? $colunasPorMes : null;
}

function extrairHhtImportadoDeLinhas(array $linhas): array
{
    foreach ($linhas as $indiceCabecalho => $linhaCabecalho) {
        if (count($linhaCabecalho) < 2) {
            continue;
        }
        $colunas = localizarColunasHhtImportado($linhaCabecalho);
        if ($colunas === null) {
            continue;
        }

        $hhtPorMes = [];
        foreach (array_slice($linhas, $indiceCabecalho + 1, null, true) as $indice => $linha) {
            adicionarLinhaHhtImportado(
                $hhtPorMes,
                $linha[$colunas['mes']] ?? '',
                $linha[$colunas['hht']] ?? '',
                $indice + 1
            );
        }
        return validarHhtImportadoCompleto($hhtPorMes);
    }

    $indiceCabecalhoMeses = null;
    $colunasPorMes = null;
    foreach ($linhas as $indice => $linha) {
        $mesesEncontrados = localizarMesesHhtImportado($linha);
        if ($mesesEncontrados !== null) {
            $indiceCabecalhoMeses = $indice;
            $colunasPorMes = $mesesEncontrados;
            break;
        }
    }
    if ($indiceCabecalhoMeses === null || $colunasPorMes === null) {
        throw new HhtImportacaoException('Não encontrei a tabela mensal de HHT nem cabeçalhos Mês e HHT.');
    }

    $candidatosHht = [];
    foreach (array_slice($linhas, $indiceCabecalhoMeses + 1, null, true) as $indice => $linha) {
        $rotulosHht = [];
        foreach ($linha as $valor) {
            $rotulo = normalizarCabecalhoHhtImportado($valor);
            if (strpos($rotulo, 'HHT') !== false) {
                $rotulosHht[] = $rotulo;
            }
        }
        if ($rotulosHht === []) {
            continue;
        }

        $valoresInformados = 0;
        foreach ($colunasPorMes as $coluna) {
            $valor = $linha[$coluna] ?? null;
            if ($valor !== null && trim((string)$valor) !== '') {
                $valoresInformados++;
            }
        }
        $rotuloCompleto = implode(' ', $rotulosHht);
        $ehLinhaDeExposicao = strpos($rotuloCompleto, 'EXPOSICAO') !== false;
        if ($valoresInformados === 0 && !$ehLinhaDeExposicao) {
            continue;
        }
        $candidatosHht[] = [
            'linha' => $linha,
            'indice' => $indice,
            'pontuacao' => $valoresInformados + ($ehLinhaDeExposicao ? 1000 : 0),
        ];
    }
    if ($candidatosHht === []) {
        throw new HhtImportacaoException('Não encontrei a linha de HHT na tabela mensal da aba.');
    }
    usort($candidatosHht, static function (array $a, array $b): int {
        return $b['pontuacao'] <=> $a['pontuacao'];
    });
    if (isset($candidatosHht[1]) && $candidatosHht[0]['pontuacao'] === $candidatosHht[1]['pontuacao']) {
        throw new HhtImportacaoException('A aba contém mais de uma linha de HHT possível.');
    }

    $hhtPorMes = [];
    foreach ($colunasPorMes as $mes => $coluna) {
        $valor = $candidatosHht[0]['linha'][$coluna] ?? null;
        if ($valor === null || trim((string)$valor) === '') {
            $horas = 0.0;
        } else {
            $horas = converterValorHhtImportado($valor);
            if ($horas === null) {
                throw new HhtImportacaoException(
                    'Valor de HHT inválido para o mês ' . $mes . ' na linha ' . ($candidatosHht[0]['indice'] + 1) . '.'
                );
            }
        }
        $hhtPorMes[$mes] = round($horas, 2);
    }

    return validarHhtImportadoCompleto($hhtPorMes);
}

function adicionarLinhaHhtImportado(array &$hhtPorMes, $valorMes, $valorHht, int $linha): void
{
    if (trim((string)$valorMes) === '' && trim((string)$valorHht) === '') {
        return;
    }

    $mes = converterMesHhtImportado($valorMes);
    if ($mes === null) {
        $rotulo = normalizarCabecalhoHhtImportado($valorMes);
        if ($rotulo === '' || strpos($rotulo, 'TOTAL') === 0 || strpos($rotulo, 'ANUAL') === 0) {
            return;
        }
        throw new HhtImportacaoException("Mês inválido na linha {$linha}.");
    }

    $horas = converterValorHhtImportado($valorHht);
    if ($horas === null) {
        throw new HhtImportacaoException("Valor de HHT inválido para o mês {$mes} na linha {$linha}.");
    }
    if (array_key_exists($mes, $hhtPorMes)) {
        throw new HhtImportacaoException("O mês {$mes} aparece mais de uma vez no arquivo.");
    }
    $hhtPorMes[$mes] = round($horas, 2);
}

function validarHhtImportadoCompleto(array $hhtPorMes): array
{
    for ($mes = 1; $mes <= 12; $mes++) {
        if (!array_key_exists($mes, $hhtPorMes)) {
            throw new HhtImportacaoException("O arquivo deve informar o HHT de todos os 12 meses; mês {$mes} não encontrado.");
        }
    }

    ksort($hhtPorMes);
    return $hhtPorMes;
}

function lerCsvHhtImportado(string $caminho): array
{
    $arquivo = fopen($caminho, 'rb');
    if ($arquivo === false) {
        throw new HhtImportacaoException('Não foi possível ler o arquivo CSV enviado.');
    }

    $amostra = fread($arquivo, 8192);
    if ($amostra === false) {
        fclose($arquivo);
        throw new HhtImportacaoException('Não foi possível ler o arquivo CSV enviado.');
    }
    rewind($arquivo);
    $delimitador = null;
    foreach (preg_split('/\r\n|\n|\r/', $amostra) ?: [] as $linhaAmostra) {
        $colunasPontoEVirgula = str_getcsv($linhaAmostra, ';', '"', '\\');
        if (
            count($colunasPontoEVirgula) > 1
            && (
                localizarColunasHhtImportado($colunasPontoEVirgula) !== null
                || localizarMesesHhtImportado($colunasPontoEVirgula) !== null
            )
        ) {
            $delimitador = ';';
            break;
        }
        $colunasVirgula = str_getcsv($linhaAmostra, ',', '"', '\\');
        if (
            count($colunasVirgula) > 1
            && (
                localizarColunasHhtImportado($colunasVirgula) !== null
                || localizarMesesHhtImportado($colunasVirgula) !== null
            )
        ) {
            $delimitador = ',';
            break;
        }
    }
    if ($delimitador === null) {
        $delimitador = substr_count($amostra, ';') >= substr_count($amostra, ',') ? ';' : ',';
    }
    $linhas = [];
    $numeroLinha = 0;

    try {
        while (($linha = fgetcsv($arquivo, 1000000, $delimitador, '"', '\\')) !== false) {
            $numeroLinha++;
            if ($numeroLinha > 200) {
                throw new HhtImportacaoException('O CSV deve conter no máximo 200 linhas.');
            }
            $linhas[] = $linha;
        }
    } finally {
        fclose($arquivo);
    }

    return extrairHhtImportadoDeLinhas($linhas);
}

function lerXlsxHhtImportado(string $caminho): array
{
    if (!extension_loaded('zip') || !extension_loaded('gd')) {
        throw new HhtImportacaoException('A leitura de Excel exige as extensões PHP zip e gd habilitadas; use CSV enquanto isso.');
    }
    require_once(__DIR__ . '/../vendor/autoload.php');

    $leitor = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
    $nomePlanilha = null;
    foreach ($leitor->listWorksheetNames($caminho) as $nome) {
        if (normalizarCabecalhoHhtImportado($nome) === 'ESTATISTICAS DE SEGURANCA') {
            $nomePlanilha = $nome;
            break;
        }
    }
    if ($nomePlanilha === null) {
        throw new HhtImportacaoException('O Excel deve conter a aba “Estatísticas de Segurança”.');
    }

    $leitor->setReadDataOnly(true);
    $leitor->setLoadSheetsOnly([$nomePlanilha]);
    $arquivo = $leitor->load($caminho);
    $planilha = $arquivo->getSheetByName($nomePlanilha);
    if (!$planilha) {
        throw new HhtImportacaoException('Não foi possível abrir a aba Estatísticas de Segurança.');
    }

    $ultimaLinha = min($planilha->getHighestRow(), 200);
    $ultimaColuna = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($planilha->getHighestColumn());
    $linhas = [];
    for ($linha = 1; $linha <= $ultimaLinha; $linha++) {
        $valores = [];
        for ($coluna = 1; $coluna <= $ultimaColuna; $coluna++) {
            $valores[] = $planilha->getCell([$coluna, $linha])->getCalculatedValue();
        }
        $linhas[] = $valores;
    }
    if ($planilha->getHighestRow() > 200) {
        throw new HhtImportacaoException('A aba de importação deve conter no máximo 200 linhas.');
    }
    $arquivo->disconnectWorksheets();

    return extrairHhtImportadoDeLinhas($linhas);
}
