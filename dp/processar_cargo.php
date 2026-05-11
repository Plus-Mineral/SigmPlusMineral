<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: rh_gestao_cargos.php');
    exit();
}

$id_cargo = isset($_POST['id_cargo']) ? intval($_POST['id_cargo']) : null;
$nome = trim($_POST['nome_cargo'] ?? '');

if ($nome === '') {
    header('Location: rh_gestao_cargos.php?erro=nome_obrigatorio');
    exit();
}

$nome = mysqli_real_escape_string($conn, $nome);

$cursos_extras = isset($_POST['cursos_extras']) ? array_filter($_POST['cursos_extras'], function ($value) {
    return trim($value) !== '';
}) : [];
$cursos_tipos = isset($_POST['cursos_tipo']) ? $_POST['cursos_tipo'] : [];

$lista_cursos_processada = [];
foreach ($cursos_extras as $key => $valor) {
    $lista_cursos_processada[] = [
        'nome' => mysqli_real_escape_string($conn, trim($valor)),
        'tipo' => mysqli_real_escape_string($conn, $cursos_tipos[$key] ?? 'Desejável')
    ];
}

$requisitos = [
    'escolaridade' => [
        'nivel' => mysqli_real_escape_string($conn, $_POST['escolaridade'] ?? ''),
        'curso' => mysqli_real_escape_string($conn, $_POST['curso_superior'] ?? ''),
        'tipo' => mysqli_real_escape_string($conn, $_POST['escolaridade_tipo'] ?? 'Obrigatório')
    ],
    'cnh' => [
        'categoria' => mysqli_real_escape_string($conn, $_POST['cnh_cat'] ?? ''),
        'tipo' => mysqli_real_escape_string($conn, $_POST['cnh_tipo'] ?? 'Desejável')
    ],
    'nrs' => [
        'lista' => mysqli_real_escape_string($conn, $_POST['nrs'] ?? ''),
        'tipo' => mysqli_real_escape_string($conn, $_POST['nrs_tipo'] ?? 'Desejável')
    ],
    'cursos_complementares' => $lista_cursos_processada
];

$requisitos_json = json_encode($requisitos, JSON_UNESCAPED_UNICODE);

if ($id_cargo > 0) {
    $sql = 'UPDATE rh_cargos_competencias SET nome_cargo = ?, requisitos_json = ? WHERE id = ?';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssi', $nome, $requisitos_json, $id_cargo);
} else {
    $sql = 'INSERT INTO rh_cargos_competencias (nome_cargo, requisitos_json) VALUES (?, ?)';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $nome, $requisitos_json);
}

if (!$stmt) {
    header('Location: rh_gestao_cargos.php?erro=prepare_falhou');
    exit();
}

if ($stmt->execute()) {
    header('Location: rh_gestao_cargos.php?sucesso=1');
    exit();
} else {
    header('Location: rh_gestao_cargos.php?erro=' . urlencode($stmt->error));
    exit();
}
