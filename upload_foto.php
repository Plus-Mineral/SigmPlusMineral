<?php
require_once(__DIR__ . '/cfg/config.php');
require_once(__DIR__ . '/helpers/UploadHelper.php');
header('Content-Type: application/json');

ini_set('memory_limit', '512M');

if (!isset($_FILES['foto'])) {
    echo json_encode(['success' => false, 'error' => 'Nenhum arquivo enviado.']);
    exit;
}

$file = $_FILES['foto'];
$campo = $_POST['campo'] ?? 'foto';

$validacao = UploadHelper::validar($file);
if (!$validacao['valido']) {
    echo json_encode(['success' => false, 'error' => $validacao['erro']]);
    exit;
}

$nome_arquivo = $campo . '_' . uniqid() . '.jpg';
$destino = __DIR__ . '/uploads/checklists/';

$resultado = UploadHelper::comprimirESalvar($file, $destino, $nome_arquivo);

if ($resultado) {
    echo json_encode(['success' => true, 'path' => $nome_arquivo]);
} else {
    echo json_encode(['success' => false, 'error' => 'Falha ao processar e salvar a imagem.']);
}