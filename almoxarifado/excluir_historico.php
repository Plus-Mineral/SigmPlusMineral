<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: almoxarifado_historico.php");
    exit;
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Token inválido');
}

// --- FUNÇÃO PARA MANTER OS FILTROS NA URL ---
$queryFilters = [];
foreach ($_POST as $key => $value) {
    if (str_starts_with($key, 'filtro_') && $value !== '') {
        $realKey = str_replace('filtro_', '', $key);
        $queryFilters[$realKey] = $value;
    }
}
$filtrosUrl = !empty($queryFilters) ? '&' . http_build_query($queryFilters) : '';

$id_mov = (int)($_POST['id_movimentacao'] ?? 0);

if ($id_mov <= 0) {
    header("Location: almoxarifado_historico.php?erro=id_invalido" . $filtrosUrl);
    exit;
}

// Apenas exclui o registro da movimentação.
// O saldo em estoque NÃO é alterado — a correção deve ser feita via Devolução ou Entrada.
$stmt = $conn->prepare("DELETE FROM almoxarifado_movimentacao WHERE id = ?");
$stmt->bind_param("i", $id_mov);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    registrarLog($conn, 'EXCLUSAO_MOVIMENTACAO', 'almoxarifado_movimentacao', "Movimentação #{$id_mov} excluída do histórico");
    header("Location: almoxarifado_historico.php?sucesso=excluido");
} else {
        header("Location: almoxarifado_historico.php?erro=falha_exclusao" . $filtrosUrl);
}
exit;
