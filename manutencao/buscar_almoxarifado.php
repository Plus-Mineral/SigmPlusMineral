<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

// Pegamos o termo de busca 'q' que vem do JavaScript
$q = $_GET['q'] ?? '';

if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

/**
 * SQL REFATORADO
 * Agora buscamos a varia�0�4�0�0o espec��fica (estoque_id) para que o t��cnico 
 * selecione o item exato (com seu respectivo CA e Tamanho).
 */
$sql = "SELECT 
            p.id, 
            p.nome as descricao, 
            p.local_setor,
            p.codigo_patrimonio,
            e.id as estoque_id,
            e.codigo_ca, 
            e.tamanho,
            e.quantidade as estoque
        FROM almoxarifado_produtos p
        INNER JOIN almoxarifado_estoque e ON p.id = e.produto_id
        WHERE (
            p.nome LIKE ? OR 
            e.codigo_ca LIKE ? OR 
            p.codigo_patrimonio LIKE ? OR
            p.codigo_produto LIKE ?
        )
        AND p.status_produto = 'ativo'
        ORDER BY p.nome ASC, e.tamanho ASC
        LIMIT 15";

$stmt = $conn->prepare($sql);
$busca = "%$q%";
// Adicionado p.codigo_produto na busca tamb��m para maior precis�0�0o
$stmt->bind_param("ssss", $busca, $busca, $busca, $busca);
$stmt->execute();
$res = $stmt->get_result();

$produtos = [];
while($row = $res->fetch_assoc()){
    // Criamos um campo 'codigo' amig��vel para o JavaScript exibir na busca
    // Prioridade: CA > Patrim�0�0nio > C��digo Interno
    if (!empty($row['codigo_ca']) && $row['codigo_ca'] !== 'N/A') {
        $row['codigo'] = "CA: " . $row['codigo_ca'];
    } elseif (!empty($row['codigo_patrimonio'])) {
        $row['codigo'] = "PAT: " . $row['codigo_patrimonio'];
    } else {
        $row['codigo'] = "ID: " . $row['id'];
    }

    $produtos[] = $row;
}

echo json_encode($produtos);
exit;