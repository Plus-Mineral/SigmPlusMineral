<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// Verifica se o usuário tem permissão
if (!$acesso_administrativo && !$acesso_gerencial) {
    header("Location: frota.php?erro=sem_permissao");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    // Retorna o veículo para 'Disponível'
    $sql = "UPDATE frota_alugada SET status_veiculo = 'Disponível' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        registrarLog($conn, "LIBERAR_VEICULO", "frota_alugada", "Veículo ID {$id} liberado manualmente.");
        
        header("Location: frota.php?msg=veiculo_liberado");
    }
} else {
    header("Location: frota.php");
}
exit;