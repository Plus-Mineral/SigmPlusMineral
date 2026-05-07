<?php
require_once('../auth.php');
checkPageAccess($acesso_gerencial); 
require_once(__DIR__ . '/../cfg/config.php');

if (isset($_GET['id']) && !empty($_GET['id'])) {
    $id = intval($_GET['id']);
    
    $sql = "DELETE FROM paradas_planejadas WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        header("Location: calendario.php?status=sucesso&msg=Parada excluída com sucesso.");
    } else {
        header("Location: calendario.php?status=erro&msg=Erro ao tentar excluir a parada.");
    }
    $stmt->close();
} else {
    header("Location: calendario.php?status=erro&msg=ID inválido.");
}
exit;
?>
