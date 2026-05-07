<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if (isset($_GET['id'])) {
    $id_movimentacao = $_GET['id'];
    $data_hoje = date('Y-m-d');

    // Atualiza a data de devolução no banco
    $stmt = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ? WHERE id = ?");
    $stmt->bind_param("si", $data_hoje, $id_movimentacao);

    if ($stmt->execute()) {
        header("Location: " . $_SERVER['HTTP_REFERER'] . "&status=devolvido");
    } else {
        echo "Erro ao registrar devolução.";
    }
}
