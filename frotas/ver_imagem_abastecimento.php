<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/AbastecimentoImagemStorage.php');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Método não permitido.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Identificador de abastecimento inválido.');
}

$stmt = $conn->prepare('SELECT imagem_comprovante, operador_id FROM consumo_combustivel WHERE id = ? LIMIT 1');
if (!$stmt) {
    error_log('Falha ao preparar consulta da imagem de abastecimento: ' . $conn->error);
    http_response_code(500);
    exit('Não foi possível carregar o comprovante.');
}
$stmt->bind_param('i', $id);
$stmt->execute();
$registro = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$registro || empty($registro['imagem_comprovante'])) {
    http_response_code(404);
    exit('Este abastecimento não possui imagem armazenada.');
}

$cargosAdministrativos = $acesso_administrativo ?? [];
$podeConsultar = (int)$registro['operador_id'] === (int)($_SESSION['usuario_id'] ?? 0)
    || (is_array($cargosAdministrativos)
        && in_array($_SESSION['funcao'] ?? '', $cargosAdministrativos, true));
if (!$podeConsultar) {
    http_response_code(403);
    exit('Você não tem permissão para consultar este comprovante.');
}

$caminho = caminhoImagemAbastecimento((string)$registro['imagem_comprovante']);
if ($caminho === null) {
    error_log('Imagem não encontrada para o abastecimento ID ' . $id . '.');
    http_response_code(404);
    exit('Imagem do comprovante não encontrada.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($caminho);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    error_log('Tipo de imagem inválido no armazenamento do abastecimento ID ' . $id . '.');
    http_response_code(415);
    exit('Formato de imagem não permitido.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: inline; filename="comprovante-abastecimento-' . $id . '.' . pathinfo($caminho, PATHINFO_EXTENSION) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($caminho);
