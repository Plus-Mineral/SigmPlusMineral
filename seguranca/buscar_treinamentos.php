<?php
require_once('../cfg/config.php');

$matricula = $_GET['matricula'] ?? '';

if (!$matricula) {
    echo json_encode(['error' => 'Matrícula não fornecida']);
    exit;
}

try {
    // Buscar treinamentos
    $sql = "SELECT id, nome_treinamento, DATE_FORMAT(data_treinamento, '%Y-%m-%d') as data_treinamento, 
                   DATE_FORMAT(data_vencimento, '%Y-%m-%d') as data_vencimento, carga_horaria, bloqueia_credencial
            FROM seguranca_treinamentos 
            WHERE matricula = ? AND tipo_registro = 'R'
            ORDER BY data_vencimento ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $matricula);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $treinamentos = [];
    while ($row = $result->fetch_assoc()) {
        $treinamentos[] = $row;
    }
    
    // Buscar dados de CNH e credencial (assumindo que são únicos por matrícula)
    $sql_dados = "SELECT cnh_categoria, DATE_FORMAT(venc_cnh, '%Y-%m-%d') as venc_cnh, 
                         DATE_FORMAT(venc_credencial, '%Y-%m-%d') as venc_credencial
                  FROM seguranca_treinamentos 
                  WHERE matricula = ? 
                  LIMIT 1";
    $stmt_dados = $conn->prepare($sql_dados);
    $stmt_dados->bind_param('s', $matricula);
    $stmt_dados->execute();
    $result_dados = $stmt_dados->get_result();
    $dados = $result_dados->fetch_assoc();
    
    echo json_encode([
        'treinamentos' => $treinamentos,
        'cnh_categoria' => $dados['cnh_categoria'] ?? '',
        'venc_cnh' => $dados['venc_cnh'] ?? '',
        'venc_credencial' => $dados['venc_credencial'] ?? ''
    ]);
    
} catch (Exception $e) {
    echo json_encode(['error' => 'Erro ao buscar dados: ' . $e->get_message()]);
}
?>