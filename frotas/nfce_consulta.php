<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/nfce_helpers.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jsonSaida(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Consulta pública (sem captcha) de razão social / nome fantasia / CNAE pelo CNPJ.
 * Retorna null se a consulta falhar: o preenchimento automático é opcional.
 */
function buscarEmitentePorCnpj(string $cnpj): ?array
{
    if (isset($_SESSION['nfce_emitentes'][$cnpj])) {
        return $_SESSION['nfce_emitentes'][$cnpj];
    }
    if (!function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init('https://brasilapi.com.br/api/cnpj/v1/' . $cnpj);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $corpo = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($corpo === false || $status !== 200) {
        return null;
    }
    $dados = json_decode($corpo, true);
    if (!is_array($dados)) {
        return null;
    }

    $razao = trim((string)($dados['razao_social'] ?? ''));
    $fantasia = trim((string)($dados['nome_fantasia'] ?? ''));
    $emitente = [
        'nome'          => mb_substr($fantasia !== '' ? $fantasia : $razao, 0, 100),
        'razao_social'  => mb_substr($razao, 0, 150),
        // 4731-8/00 = comércio varejista de combustíveis para veículos automotores
        'posto'         => (int)($dados['cnae_fiscal'] ?? 0) === 4731800,
    ];
    $_SESSION['nfce_emitentes'][$cnpj] = $emitente;
    return $emitente;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonSaida(405, ['ok' => false, 'erro' => 'Método não permitido.']);
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    jsonSaida(400, ['ok' => false, 'erro' => 'Requisição inválida. Atualize a página.']);
}

$qrCode = $_POST['qr_code'] ?? '';
$chave = is_string($qrCode) ? extrairChaveNfceMg($qrCode) : null;
if ($chave === null) {
    jsonSaida(422, ['ok' => false, 'erro' => 'QR inválido. Use o QR da NFC-e de Minas Gerais.']);
}

$info = decomporChaveNfce($chave);
if ($info['modelo'] !== '65') {
    jsonSaida(422, ['ok' => false, 'erro' => 'O documento lido não é uma NFC-e (modelo 65).']);
}
if (!cnpjValido($info['cnpj'])) {
    jsonSaida(422, ['ok' => false, 'erro' => 'CNPJ do emitente inválido na chave da nota.']);
}

// Duplicidade
$duplicada = false;
try {
    $stmt = $conn->prepare('SELECT id FROM consumo_combustivel WHERE chave_nfce = ? LIMIT 1');
    $stmt->bind_param('s', $chave);
    $stmt->execute();
    $duplicada = (bool)$stmt->get_result()->fetch_assoc();
} catch (Throwable $e) {
    error_log('Falha ao checar duplicidade de NFC-e: ' . $e->getMessage());
}

// Mês de emissão (a chave só traz ano e mês)
$inicio = sprintf('%04d-%02d-01', $info['ano'], $info['mes']);
$fim = min(date('Y-m-t', strtotime($inicio)), date('Y-m-d'));

jsonSaida(200, [
    'ok'           => true,
    'chave'        => $chave,
    'cnpj'         => $info['cnpj'],
    'numero'       => $info['numero'],
    'serie'        => $info['serie'],
    'ano'          => $info['ano'],
    'mes'          => $info['mes'],
    'emissao_ini'  => $inicio,
    'emissao_fim'  => $fim,
    'duplicada'    => $duplicada,
    'emitente'     => buscarEmitentePorCnpj($info['cnpj']),
]);
