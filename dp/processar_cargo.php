<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id_cargo = $_POST['id_cargo'] ?? null;
$nome = mysqli_real_escape_string($conn, $_POST['nome_cargo']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Sanitização básica do nome do cargo
    $nome = mysqli_real_escape_string($conn, $_POST['nome_cargo']);
    
    // 2. Tratamento dos Cursos Complementares (Arrays)
    // Filtramos para remover entradas vazias
    $cursos_extras = isset($_POST['cursos_extras']) ? array_filter($_POST['cursos_extras']) : [];
    $cursos_tipos  = isset($_POST['cursos_tipo']) ? $_POST['cursos_tipo'] : [];
    
    $lista_cursos_processada = [];
    foreach ($cursos_extras as $key => $valor) {
        $lista_cursos_processada[] = [
            'nome' => mysqli_real_escape_string($conn, $valor),
            'tipo' => mysqli_real_escape_string($conn, $cursos_tipos[$key] ?? 'Desejável')
        ];
    }

    // 3. Montando o Objeto Estruturado para o JSON
    $requisitos = [
        'escolaridade' => [
            'nivel' => mysqli_real_escape_string($conn, $_POST['escolaridade']),
            'curso' => mysqli_real_escape_string($conn, $_POST['curso_superior'] ?? ''),
            'tipo'  => mysqli_real_escape_string($conn, $_POST['escolaridade_tipo'])
        ],
        'cnh' => [
            'categoria' => mysqli_real_escape_string($conn, $_POST['cnh_cat']),
            'tipo'      => mysqli_real_escape_string($conn, $_POST['cnh_tipo'])
        ],
        'nrs' => [
            'lista' => mysqli_real_escape_string($conn, $_POST['nrs']),
            'tipo'  => mysqli_real_escape_string($conn, $_POST['nrs_tipo'])
        ],
        'cursos_complementares' => $lista_cursos_processada
    ];

    // Converte para JSON com suporte a caracteres acentuados (UTF-8)
    $requisitos_json = json_encode($requisitos, JSON_UNESCAPED_UNICODE);

    // 4. Persistência no Banco de Dados
    // Certifique-se de que a coluna 'requisitos_json' existe na tabela
    $sql = "INSERT INTO rh_cargos_competencias (nome_cargo, requisitos_json) VALUES (?, ?)";
    
    try {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $nome, $requisitos_json);

        if ($stmt->execute()) {
            header("Location: rh_gestao_cargos.php?sucesso=1");
            exit();
        } else {
            throw new Exception($conn->error);
        }
    } catch (Exception $e) {
        echo "Erro ao cadastrar: " . $e->getMessage();
    }
    if ($id_cargo) {
    // Lógica de Edição
    $sql = "UPDATE rh_cargos_competencias SET nome_cargo = ?, requisitos_json = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssi", $nome, $requisitos_json, $id_cargo);
} else {
    // Lógica de Inserção
    $sql = "INSERT INTO rh_cargos_competencias (nome_cargo, requisitos_json) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $nome, $requisitos_json);
}

if ($stmt->execute()) {
    header("Location: rh_gestao_cargos.php?sucesso=1");
} else {
    echo "Erro: " . $conn->error;
}
}
