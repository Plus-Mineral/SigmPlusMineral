<?php
// 1. Forçar o cabeçalho JSON antes de qualquer saída
header('Content-Type: application/json');

// 2. Desativar exibição de erros que possam corromper o JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once(__DIR__ . '/../cfg/config.php');

$os_id = isset($_GET['os_id']) ? intval($_GET['os_id']) : 0;

// Inicializamos a resposta padrão
$response = ['status' => 'nao_encontrado'];

if ($os_id > 0) {
    try {
        // Busca o Plano
        $sql_plano = "SELECT html_plano FROM manutencao_os_planos_ia WHERE os_id = ?";
        $stmt = $conn->prepare($sql_plano);
        $stmt->bind_param("i", $os_id);
        $stmt->execute();
        $res_plano = $stmt->get_result();
        $plano = $res_plano->fetch_assoc();

        // Busca o Progresso (Checklist)
        $sql_checks = "SELECT fase_id FROM manutencao_os_checklist_progresso WHERE os_id = ? AND concluido = 1";
        $stmt_c = $conn->prepare($sql_checks);
        $stmt_c->bind_param("i", $os_id);
        $stmt_c->execute();
        $res_checks = $stmt_c->get_result();
        
        $concluidos = [];
        while($c = $res_checks->fetch_assoc()) {
            $concluidos[] = $c['fase_id'];
        }

        if ($plano) {
            $response = [
                'status' => 'sucesso', 
                'html' => $plano['html_plano'],
                'concluidos' => $concluidos
            ];
        }
    } catch (Exception $e) {
        $response = ['status' => 'erro', 'mensagem' => $e->getMessage()];
    }
}

// 3. Garante que SEMPRE haverá um echo de JSON válido
echo json_encode($response);
exit;
?>
