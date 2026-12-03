<?php

function diretorioImagensAbastecimento(): string
{
    $configurado = trim((string)env('FROTA_ABASTECIMENTO_STORAGE_PATH', ''));
    if ($configurado === '') {
        return dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . '.sigm-private-storage'
            . DIRECTORY_SEPARATOR . 'frotas'
            . DIRECTORY_SEPARATOR . 'abastecimentos';
    }

    $absolutoWindows = preg_match('/^[A-Za-z]:[\\\\\/]/', $configurado) === 1
        || strpos($configurado, '\\\\') === 0;
    $absolutoUnix = strpos($configurado, '/') === 0;
    if (!$absolutoWindows && !$absolutoUnix) {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . $configurado;
    }

    return rtrim($configurado, '\\/');
}

function validarImagemAbastecimento(array $arquivo): array
{
    if (!isset($arquivo['error']) || is_array($arquivo['error'])) {
        throw new DomainException('Envie uma imagem da nota fiscal.');
    }
    if ($arquivo['error'] === UPLOAD_ERR_NO_FILE) {
        return [];
    }
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        $mensagens = [
            UPLOAD_ERR_INI_SIZE => 'A imagem excede o limite de upload configurado no servidor.',
            UPLOAD_ERR_FORM_SIZE => 'A imagem enviada excede o limite permitido.',
            UPLOAD_ERR_PARTIAL => 'O envio da imagem foi interrompido. Tente novamente.',
        ];
        throw new DomainException($mensagens[$arquivo['error']] ?? 'Não foi possível receber a imagem.');
    }

    if (!isset($arquivo['size'], $arquivo['tmp_name'])
        || !is_string($arquivo['tmp_name'])
        || !is_uploaded_file($arquivo['tmp_name'])
        || $arquivo['size'] <= 0
        || $arquivo['size'] > 6 * 1024 * 1024) {
        throw new DomainException('A imagem precisa ter até 6 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($arquivo['tmp_name']);
    $extensoes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $dimensoes = @getimagesize($arquivo['tmp_name']);
    if (!isset($extensoes[$mime])
        || $dimensoes === false
        || !isset($dimensoes[0], $dimensoes[1])
        || $dimensoes[0] < 1
        || $dimensoes[1] < 1
        || $dimensoes[0] > 8000
        || $dimensoes[1] > 8000
        || $dimensoes[0] * $dimensoes[1] > 30000000) {
        throw new DomainException('Formato inválido. Use uma imagem JPG, PNG ou WEBP legível.');
    }

    return ['extensao' => $extensoes[$mime], 'mime' => $mime];
}

function armazenarImagemAbastecimento(array $arquivo, array $validacao): ?string
{
    if (!$validacao) {
        return null;
    }

    $diretorio = diretorioImagensAbastecimento();
    if (!is_dir($diretorio) && !@mkdir($diretorio, 0700, true) && !is_dir($diretorio)) {
        throw new RuntimeException('Não foi possível criar o diretório privado dos comprovantes.');
    }
    if (!is_writable($diretorio)) {
        throw new RuntimeException('O diretório privado dos comprovantes não permite gravação.');
    }

    $nome = bin2hex(random_bytes(16)) . '.' . $validacao['extensao'];
    $destino = $diretorio . DIRECTORY_SEPARATOR . $nome;
    if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
        throw new RuntimeException('Não foi possível armazenar a imagem do comprovante.');
    }
    @chmod($destino, 0600);

    return $nome;
}

function caminhoImagemAbastecimento(string $nome): ?string
{
    if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nome) !== 1) {
        return null;
    }

    $diretorio = diretorioImagensAbastecimento();
    $arquivo = $diretorio . DIRECTORY_SEPARATOR . $nome;
    return is_file($arquivo) && is_readable($arquivo) ? $arquivo : null;
}

function removerImagemAbastecimento(?string $nome): void
{
    if ($nome === null) {
        return;
    }
    $arquivo = caminhoImagemAbastecimento($nome);
    if ($arquivo !== null && !unlink($arquivo)) {
        error_log('Não foi possível remover imagem de abastecimento após falha no registro.');
    }
}
