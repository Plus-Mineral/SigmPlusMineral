<?php
// Funções compartilhadas entre lancar_abastecimento.php e nfce_consulta.php

function normalizarPlacaAbastecimento(string $placa): string
{
    return strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', trim($placa)));
}

function chaveNfceMgValida(string $chave): bool
{
    return preg_match('/^31\d{42}$/', $chave) === 1 && chaveAcessoFiscalValida($chave);
}

function chaveAcessoFiscalValida(string $chave): bool
{
    if (preg_match('/^\d{44}$/', $chave) !== 1) {
        return false;
    }

    $soma = 0;
    $peso = 2;
    for ($indice = 42; $indice >= 0; $indice--) {
        $soma += (int)$chave[$indice] * $peso;
        $peso = $peso === 9 ? 2 : $peso + 1;
    }

    $resto = $soma % 11;
    $digitoVerificador = $resto < 2 ? 0 : 11 - $resto;
    return $digitoVerificador === (int)$chave[43];
}

function extrairChaveNfceMg(string $qrCode): ?string
{
    if (strlen($qrCode) > 2048) {
        return null;
    }

    $parts = parse_url(trim($qrCode));
    if (!is_array($parts)
        || strtolower($parts['scheme'] ?? '') !== 'https'
        || !in_array(strtolower($parts['host'] ?? ''), [
            'portalsped.fazenda.mg.gov.br',
            'nfce.fazenda.mg.gov.br',
        ], true)
        || (isset($parts['port']) && $parts['port'] !== 443)
        || isset($parts['user'])
        || isset($parts['pass'])
        || ($parts['path'] ?? '') !== '/portalnfce/sistema/qrcode.xhtml') {
        return null;
    }

    parse_str($parts['query'] ?? '', $query);
    $chave = explode('|', (string)($query['p'] ?? ''), 2)[0];
    return chaveNfceMgValida($chave) ? $chave : null;
}

function cnpjValido(string $cnpj): bool
{
    if (!preg_match('/^\d{14}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }

    foreach ([12, 13] as $tamanho) {
        $soma = 0;
        $peso = $tamanho - 7;
        for ($i = 0; $i < $tamanho; $i++) {
            $soma += (int)$cnpj[$i] * $peso;
            $peso = $peso === 2 ? 9 : $peso - 1;
        }
        $resto = $soma % 11;
        $dv = $resto < 2 ? 0 : 11 - $resto;
        if ($dv !== (int)$cnpj[$tamanho]) {
            return false;
        }
    }
    return true;
}

/**
 * Layout da chave (44 dígitos):
 * cUF(2) AAMM(4) CNPJ(14) mod(2) série(3) nNF(9) tpEmis(1) cNF(8) DV(1)
 */
function decomporChaveNfce(string $chave): array
{
    return [
        'uf'     => substr($chave, 0, 2),
        'ano'    => 2000 + (int)substr($chave, 2, 2),
        'mes'    => (int)substr($chave, 4, 2),
        'cnpj'   => substr($chave, 6, 14),
        'modelo' => substr($chave, 20, 2),
        'serie'  => (int)substr($chave, 22, 3),
        'numero' => (int)substr($chave, 25, 9),
    ];
}
