<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../helpers/UploadQueue.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderUpload(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderUpload(405, ['success' => false, 'error' => 'Método não permitido.']);
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    responderUpload(403, ['success' => false, 'error' => 'Sessão expirada. Atualize a página.']);
}

if (!isset($_FILES['foto']) || !is_array($_FILES['foto'])) {
    responderUpload(400, ['success' => false, 'error' => 'Nenhum arquivo enviado.']);
}

$fieldName = $_POST['campo'] ?? 'foto';
if (!is_string($fieldName)) {
    responderUpload(400, ['success' => false, 'error' => 'Campo de upload inválido.']);
}

try {
    $queued = UploadQueue::enqueueChecklistPhoto(
        $conn,
        $_FILES['foto'],
        $fieldName,
        (int)$_SESSION['usuario_id']
    );
    responderUpload(202, [
        'success' => true,
        'path' => $queued['name'],
        'job_id' => $queued['id'],
        'status' => $queued['status'],
    ]);
} catch (InvalidArgumentException $e) {
    responderUpload(422, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Falha ao adicionar imagem do checklist à fila: ' . $e->getMessage());
    responderUpload(503, ['success' => false, 'error' => 'Não foi possível enfileirar a imagem. Tente novamente.']);
}
