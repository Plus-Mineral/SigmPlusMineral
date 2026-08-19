<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

$acao = $_GET['acao'] ?? '';

// --- AÇÃO: BUSCAR PRODUTO (POR CÓDIGO, CA OU PATRIMÔNIO) ---
if ($acao == 'produto') {
    $busca = trim($_GET['ca'] ?? $_GET['busca'] ?? $_GET['codigo'] ?? ''); 
    
    if (empty($busca)) {
        echo json_encode(['error' => 'Termo de busca vazio']);
        exit;
    }

    // 1. Busca o produto (Ajustado com TRIM para maior precisão no Bip do Scanner)
    $sql_busca = "SELECT p.id, p.nome, p.codigo_produto, p.codigo_patrimonio, p.local_setor, p.status_produto, p.validade_dias 
                  FROM almoxarifado_produtos p
                  LEFT JOIN almoxarifado_estoque e ON p.id = e.produto_id
                  WHERE (TRIM(p.codigo_produto) = ? 
                     OR TRIM(p.codigo_patrimonio) = ? 
                     OR TRIM(e.codigo_ca) = ? 
                     OR p.id = ?) 
                  AND p.status_produto != 'excluido' 
                  GROUP BY p.id
                  LIMIT 1";
    
    $stmt = $conn->prepare($sql_busca);
    $stmt->bind_param("ssss", $busca, $busca, $busca, $busca);
    $stmt->execute();
    $produto = $stmt->get_result()->fetch_assoc();

    if ($produto) {
        $id_real = $produto['id'];
        
        // 2. Busca a grade detalhada
        $sql_grades = "SELECT id as estoque_id, TRIM(tamanho) as tamanho, TRIM(codigo_ca) as codigo_ca, quantidade 
                       FROM almoxarifado_estoque 
                       WHERE produto_id = ? 
                       ORDER BY tamanho ASC, codigo_ca ASC";
        
        $stmt_g = $conn->prepare($sql_grades);
        $stmt_g->bind_param("i", $id_real);
        $stmt_g->execute();
        $res_g = $stmt_g->get_result();
        
        $grades = [];
        while($g = $res_g->fetch_assoc()) {
            $grades[] = [
                'estoque_id' => $g['estoque_id'],
                'tamanho'    => $g['tamanho'],
                'ca'         => $g['codigo_ca'],
                'qtd'        => (int)$g['quantidade']
            ];
        }

        echo json_encode([
            'id' => $id_real,
            'nome' => $produto['nome'],
            'codigo_produto' => $produto['codigo_produto'],
            'patrimonio' => $produto['codigo_patrimonio'],
            'setor' => $produto['local_setor'],
            'status' => $produto['status_produto'],
            'validade_dias' => $produto['validade_dias'],
            'grades' => $grades
        ]);
    } else {
        echo json_encode(['error' => 'Produto não encontrado']);
    }
    exit;
}

// --- AÇÃO: BUSCAR COLABORADOR ---
if($acao == 'usuario') {
    $mat = $_GET['matricula'] ?? '';
    
    if (empty($mat)) {
        echo json_encode(['error' => 'Matrícula não informada']);
        exit;
    }
    
    $stmt = $conn->prepare("SELECT nome_completo, funcao FROM usuarios WHERE matricula = ? LIMIT 1");
    $stmt->bind_param("s", $mat);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    
    if ($u) {
        echo json_encode([
            'nome' => $u['nome_completo'],
            'funcao' => $u['funcao']
        ]);
    } else {
        echo json_encode(['error' => 'Colaborador não encontrado']);
    }
    exit;
}

// --- AÇÃO: ALERTAS DE ESTOQUE ---
if($acao == 'alertas') {
    $sql_alertas = "SELECT p.nome, p.local_setor, 
                           TRIM(e.tamanho) as tamanho, 
                           SUM(e.quantidade) as quantidade,
                           p.estoque_minimo
                    FROM almoxarifado_estoque e 
                    JOIN almoxarifado_produtos p ON e.produto_id = p.id 
                    WHERE p.status_produto = 'ativo'
                    GROUP BY p.id, TRIM(e.tamanho)
                    HAVING SUM(e.quantidade) <= p.estoque_minimo
                    ORDER BY p.nome ASC";
    
    $res = $conn->query($sql_alertas);
    $alertas = [];
    while($row = $res->fetch_assoc()) {
        $alertas[] = $row;
    }
    echo json_encode($alertas);
    exit;
}
?>