<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. VALIDAÇÃO DO ID
if (isset($_GET['id']) && !empty($_GET['id'])) {
    $id = intval($_GET['id']);

    // 2. EXECUÇÃO DA EXCLUSÃO
    $sql = "DELETE FROM qualidade WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        // Redireciona com sucesso
        header("Location: listar_amostras.php?msg=deleted");
        exit;
    } else {
        // Redireciona com erro técnico
        header("Location: listar_amostras.php?msg=error");
        exit;
    }
} else {
    // Se acessar o arquivo sem ID, volta para a lista
    header("Location: listar_amostras.php");
    exit;
}
?>