<?php
require_once(__DIR__ . '/../config.php');

if (isset($_GET['matricula'])) {
    $matricula = $conn->real_escape_string($_GET['matricula']);
    
    // Ajustado para buscar na coluna 'nome_completo'
    $res = $conn->query("SELECT nome_completo FROM usuarios WHERE matricula = '$matricula' LIMIT 1");
    
    if ($row = $res->fetch_assoc()) {
        echo trim($row['nome_completo']);
    } else {
        echo "Colaborador não encontrado";
    }
}
?>