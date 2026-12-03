<?php

function normalizarLocalidadeAbastecimento(string $valor): string
{
    $valor = trim($valor);
    if (preg_match('//u', $valor) !== 1 && function_exists('iconv')) {
        $utf8 = iconv('Windows-1252', 'UTF-8//IGNORE', $valor);
        if (is_string($utf8)) {
            $valor = $utf8;
        }
    }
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
    if (function_exists('iconv')) {
        $transliterado = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
        if (is_string($transliterado)) {
            $valor = $transliterado;
        }
    }

    $normalizado = preg_replace('/\s+/', ' ', strtoupper($valor));
    return is_string($normalizado) ? trim($normalizado) : '';
}

function normalizarUfAbastecimento(string $uf): string
{
    $mapa = [
        'ACRE' => 'AC',
        'ALAGOAS' => 'AL',
        'AMAPA' => 'AP',
        'AMAZONAS' => 'AM',
        'BAHIA' => 'BA',
        'CEARA' => 'CE',
        'DISTRITO FEDERAL' => 'DF',
        'ESPIRITO SANTO' => 'ES',
        'GOIAS' => 'GO',
        'MARANHAO' => 'MA',
        'MATO GROSSO' => 'MT',
        'MATO GROSSO DO SUL' => 'MS',
        'MINAS GERAIS' => 'MG',
        'PARA' => 'PA',
        'PARAIBA' => 'PB',
        'PARANA' => 'PR',
        'PERNAMBUCO' => 'PE',
        'PIAUI' => 'PI',
        'RIO DE JANEIRO' => 'RJ',
        'RIO GRANDE DO NORTE' => 'RN',
        'RIO GRANDE DO SUL' => 'RS',
        'RONDONIA' => 'RO',
        'RORAIMA' => 'RR',
        'SANTA CATARINA' => 'SC',
        'SAO PAULO' => 'SP',
        'SERGIPE' => 'SE',
        'TOCANTINS' => 'TO',
    ];
    $normalizado = normalizarLocalidadeAbastecimento($uf);
    if (preg_match('/^[A-Z]{2}$/', $normalizado)) {
        return in_array($normalizado, $mapa, true) ? $normalizado : '';
    }
    return $mapa[$normalizado] ?? '';
}

function tipoAnpAbastecimento(string $produto): ?string
{
    $produto = normalizarLocalidadeAbastecimento($produto);
    if (strpos($produto, 'GASOLINA') !== false) {
        return 'Gasolina';
    }
    if (strpos($produto, 'DIESEL') !== false) {
        return 'Diesel';
    }
    if (strpos($produto, 'ETANOL') !== false) {
        return 'Etanol';
    }
    if (strpos($produto, 'GNV') !== false || strpos($produto, 'GAS NATURAL VEICULAR') !== false) {
        return 'GNV';
    }
    return null;
}

function dataAnpAbastecimentoValida($valor): ?string
{
    if (!is_scalar($valor)) {
        return null;
    }
    $valor = trim((string)$valor);
    if ($valor === '') {
        return null;
    }

    if (is_numeric($valor) && (float)$valor > 20000 && (float)$valor < 100000) {
        $dias = (int)$valor;
        return (new DateTimeImmutable('1899-12-30'))->modify('+' . $dias . ' days')->format('Y-m-d');
    }

    foreach (['!d/m/Y', '!Y-m-d', '!d-m-Y'] as $formato) {
        $data = DateTime::createFromFormat($formato, $valor);
        $erros = DateTime::getLastErrors();
        if ($data && ($erros === false || (!$erros['warning_count'] && !$erros['error_count']))) {
            return $data->format('Y-m-d');
        }
    }
    return null;
}

function numeroAnpAbastecimento($valor): ?float
{
    if (!is_scalar($valor)) {
        return null;
    }
    $numero = trim((string)$valor);
    if ($numero === '') {
        return null;
    }
    $numero = str_replace(["\xc2\xa0", 'R$', ' '], '', $numero);
    if (strpos($numero, ',') !== false) {
        $numero = str_replace('.', '', $numero);
        $numero = str_replace(',', '.', $numero);
    }
    if (!is_numeric($numero)) {
        return null;
    }
    $resultado = (float)$numero;
    return is_finite($resultado) && $resultado > 0 ? $resultado : null;
}
