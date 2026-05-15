<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['fotos'])) {
    $os_id = intval($_POST['os_id']);
    $upload_dir = __DIR__ . '/../../uploads/os_evidencias/' . $os_id . '/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0775, true);
    }

    $prefixo = 'os_' . $os_id;
    $resultados = UploadHelper::uploadMultiplos($_FILES['fotos'], $upload_dir, $prefixo);

    foreach ($resultados as $res) {
        $caminho_relativo = 'uploads/os_evidencias/' . $os_id . '/' . $res['nome'];
        $stmt = $conn->prepare("INSERT INTO manutencao_os_fotos (os_id, caminho_foto) VALUES (?, ?)");
        $stmt->bind_param("is", $os_id, $caminho_relativo);
        $stmt->execute();
    }
    echo json_encode(['status' => 'success', 'fotos' => count($resultados)]);
}
