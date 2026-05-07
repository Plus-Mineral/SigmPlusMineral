<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if(isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        http_response_code(400);
        echo json_encode([]);
        exit();
    }

    $stmt = $conn->prepare("SELECT * FROM facilities_oc_itens WHERE oc_id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $itens = [];
    while($row = $result->fetch_assoc()) {
        $itens[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($itens);
    exit();
}