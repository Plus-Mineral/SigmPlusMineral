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
    exit;
}

$dataInformada = $_GET['data'] ?? '';
$data = is_string($dataInformada) ? $dataInformada : '';
$indice = filter_var($_GET['foto'] ?? null, FILTER_VALIDATE_INT);
if (!dataRelatorioDiarioValida($data) || $indice === false || $indice < 1 || $indice > 8) {
    http_response_code(400);
    exit;
}

try {
    garantirTabelaRelatorioDiario($conn);
    $relatorio = buscarRelatorioDiario($conn, $data);
} catch (RuntimeException $exception) {
    error_log('Relatório Diário: falha ao consultar foto: ' . $exception->getMessage());
    http_response_code(500);
    exit;
}

$caminhoRelativo = $relatorio['dados']['fotos'][(string)$indice] ?? '';
if (!preg_match('/^uploads\/[a-f0-9]{32}\.(jpg|png|webp)$/', $caminhoRelativo)) {
    http_response_code(404);
    exit;
}

$caminho = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $caminhoRelativo);
if (!is_file($caminho) || !is_readable($caminho)) {
    http_response_code(404);
    exit;
}

$tiposMime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$extensao = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
header('Content-Type: ' . $tiposMime[$extensao]);
header('Content-Length: ' . filesize($caminho));
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($caminho);
