<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json; charset=utf-8');

$apiKey = env('OPENAI_API_KEY');
if (empty($apiKey)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'OpenAI API key não configurada.']);
    exit();
}

$input = file_get_contents('php://input');
if (empty($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Requisição inválida.']);
    exit();
}

$payload = json_decode($input, true);
if ($payload === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'JSON inválido.']);
    exit();
}

$ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $apiKey,
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false) {
    error_log('[IA] Falha cURL: ' . $curlError);
    http_response_code(502);
    echo json_encode(['success' => false, 'error' => 'Falha na comunicação com OpenAI.', 'details' => $curlError]);
    exit();
}

if (($httpCode ?: 200) >= 400) {
    $erroApi = json_decode($response, true);
    $failedGeneration = $erroApi['error']['failed_generation'] ?? $erroApi['failed_generation'] ?? null;
    error_log('[IA] HTTP ' . ($httpCode ?: 200) . ' | model=' . ($payload['model'] ?? 'não informado') . ' | message=' . ($erroApi['error']['message'] ?? 'sem mensagem') . ' | failed_generation=' . ($failedGeneration ?: 'não informado'));
}

http_response_code($httpCode ?: 200);
echo $response;
