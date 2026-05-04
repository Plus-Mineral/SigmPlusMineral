<?php
require_once('auth.php');
require_once(__DIR__ . '/../../config.php');

if(isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $sql = "SELECT * FROM facilities_oc_itens WHERE oc_id = $id";
    $result = $conn->query($sql);
    
    $itens = [];
    while($row = $result->fetch_assoc()) {
        $itens[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($itens);
    exit();
}