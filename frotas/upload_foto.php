<?php
header('Content-Type: application/json');

ini_set('memory_limit', '512M');

if (!isset($_FILES['foto'])) {
    echo json_encode(['success' => false, 'error' => 'Nenhum arquivo enviado.']);
    exit;
}

$file = $_FILES['foto'];
$campo = $_POST['campo'] ?? 'foto';
$tmp = $file['tmp_name'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'Erro no upload do arquivo: ' . $file['error']]);
    exit;
}

$info = getimagesize($tmp);
if (!$info) {
    echo json_encode(['success' => false, 'error' => 'Arquivo não é uma imagem válida.']);
    exit;
}

$mime = $info['mime'];

switch ($mime) {
    case 'image/jpeg': $image = @imagecreatefromjpeg($tmp); break;
    case 'image/png':  $image = @imagecreatefrompng($tmp);  break;
    case 'image/webp': $image = @imagecreatefromwebp($tmp); break;
    default:
        echo json_encode(['success' => false, 'error' => 'Formato não suportado: ' . $mime]);
        exit;
}

if (!$image) {
    echo json_encode(['success' => false, 'error' => 'Falha ao processar recurso de imagem.']);
    exit;
}

// CORREÇÃO DE ORIENTAÇÃO (EXIF)
if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
    $exif = @exif_read_data($tmp);
    if (!empty($exif['Orientation'])) {
        switch ($exif['Orientation']) {
            case 3: $image = imagerotate($image, 180, 0); break;
            case 6: $image = imagerotate($image, -90, 0); break;
            case 8: $image = imagerotate($image, 90, 0); break;
        }
    }
}

// Redimensionamento (Máximo 1200px)
$width = imagesx($image);
$height = imagesy($image);
$max = 1200;

if ($width > $max || $height > $max) {
    if ($width > $height) {
        $new_width = $max;
        $new_height = floor($height * ($max / $width));
    } else {
        $new_height = $max;
        $new_width = floor($width * ($max / $height));
    }

    $new_image = imagecreatetruecolor($new_width, $new_height);
    $white = imagecolorallocate($new_image, 255, 255, 255);
    imagefill($new_image, 0, 0, $white);
    imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    imagedestroy($image);
    $final_image = $new_image;
} else {
    $final_image = $image;
}

$dir = "uploads/checklists/";
if (!is_dir($dir)) { mkdir($dir, 0775, true); }

$nome_arquivo = $campo . "_" . uniqid() . ".jpg";
$caminho_final = $dir . $nome_arquivo;

if (imagejpeg($final_image, $caminho_final, 70)) {
    imagedestroy($final_image);
    echo json_encode(['success' => true, 'path' => $caminho_final]);
} else {
    echo json_encode(['success' => false, 'error' => 'Falha ao salvar no servidor.']);
}
