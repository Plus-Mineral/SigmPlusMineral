<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['fotos'])) {
    $os_id = intval($_POST['os_id']);
    $upload_dir = "../../uploads/os_evidencias/$os_id/";

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    foreach ($_FILES['fotos']['tmp_name'] as $key => $tmp_name) {
        $nome_original = $_FILES['fotos']['name'][$key];
        $extensao = strtolower(pathinfo($nome_original, PATHINFO_EXTENSION));
        $novo_nome = "os_" . $os_id . "_" . uniqid() . ".jpg"; // Forçamos .jpg para compressão
        $caminho_final = $upload_dir . $novo_nome;

        // --- LÓGICA DE COMPRESSÃO ---
        if ($extensao == 'jpg' || $extensao == 'jpeg') {
            $img = imagecreatefromjpeg($tmp_name);
        } elseif ($extensao == 'png') {
            $img = imagecreatefrompng($tmp_name);
        } elseif ($extensao == 'webp') {
            $img = imagecreatefromwebp($tmp_name);
        } else {
            continue; // Pula arquivos não suportados
        }

        // Salva a imagem como JPG com qualidade 70 (ótimo custo-benefício de espaço)
        if (imagejpeg($img, $caminho_final, 70)) {
            // Salva apenas o caminho relativo no banco
            $caminho_db = "uploads/os_evidencias/$os_id/$novo_nome";
            $stmt = $conn->prepare("INSERT INTO manutencao_os_fotos (os_id, caminho_foto) VALUES (?, ?)");
            $stmt->bind_param("is", $os_id, $caminho_db);
            $stmt->execute();
        }
        imagedestroy($img);
    }
    echo json_encode(['status' => 'success']);
}
