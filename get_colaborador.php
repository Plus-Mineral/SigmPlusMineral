<?php
require_once(__DIR__ . '/cfg/config.php');

if (isset($_GET['matricula'])) {
    $matricula = sanitizeInput($_GET['matricula']);

    try {
        $stmt = executeQuery($conn, 'SELECT nome_completo FROM usuarios WHERE matricula = ? LIMIT 1', 's', $matricula);
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            echo htmlspecialchars(trim($row['nome_completo']), ENT_QUOTES, 'UTF-8');
        } else {
            echo 'Colaborador não encontrado';
        }
    } catch (Exception $e) {
        error_log('get_colaborador error: ' . $e->getMessage());
        echo 'Erro ao buscar colaborador';
    }
}
?>