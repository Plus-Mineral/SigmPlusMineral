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
        // Registra quem liberou no log
        $user_id = $_SESSION['usuario_id'];
        $log = "Veículo ID $id desbloqueado manualmente pelo gestor.";
        $conn->query("INSERT INTO logs_sistema (usuario_id, acao, data_hora) VALUES ($user_id, '$log', NOW())");
        
        header("Location: frota.php?msg=veiculo_liberado");
    }
} else {
    header("Location: frota.php");
}
exit;