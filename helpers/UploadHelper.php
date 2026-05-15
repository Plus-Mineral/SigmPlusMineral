<?php
/**
 * UploadHelper — Centraliza upload, validação e compressão de imagens
 */
class UploadHelper
{
    private static array $extensoes_validas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    private static array $mimes_validos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    private static int $tamanho_maximo = 5 * 1024 * 1024; // 5 MB
    private static int $dimensao_maxima = 1200;

    /**
     * Define o tamanho máximo (em bytes)
     */
    public static function setTamanhoMaximo(int $bytes): void
    {
        self::$tamanho_maximo = $bytes;
    }

    /**
     * Valida se o arquivo é uma imagem permitida
     * @return array{valido: bool, erro: string}
     */
    public static function validar(array $file): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $mensagens = [
                UPLOAD_ERR_INI_SIZE => 'Arquivo excede o limite do servidor.',
                UPLOAD_ERR_FORM_SIZE => 'Arquivo excede o limite do formulário.',
                UPLOAD_ERR_PARTIAL => 'Upload foi parcialmente concluído.',
                UPLOAD_ERR_NO_FILE => 'Nenhum arquivo enviado.',
            ];
            return ['valido' => false, 'erro' => $mensagens[$file['error']] ?? 'Erro desconhecido no upload.'];
        }

        if ($file['size'] > self::$tamanho_maximo) {
            $mb = self::$tamanho_maximo / 1024 / 1024;
            return ['valido' => false, 'erro' => "Arquivo muito grande. Máximo: {$mb} MB."];
        }

        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime'], self::$mimes_validos, true)) {
            return ['valido' => false, 'erro' => 'Arquivo não é uma imagem válida.'];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::$extensoes_validas, true)) {
            return ['valido' => false, 'erro' => 'Extensão não permitida: ' . $ext];
        }

        return ['valido' => true, 'erro' => ''];
    }

    /**
     * Comprime e redimensiona a imagem, salvando no diretório de destino
     * @return array{caminho: string, nome: string}|null
     */
    public static function comprimirESalvar(array $file, string $destino, ?string $nome_personalizado = null): ?array
    {
        $info = @getimagesize($file['tmp_name']);
        if (!$info) return null;

        $mime = $info['mime'];
        $imagem = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
            'image/png' => @imagecreatefrompng($file['tmp_name']),
            'image/webp' => @imagecreatefromwebp($file['tmp_name']),
            'image/gif' => @imagecreatefromgif($file['tmp_name']),
            default => null,
        };
        if (!$imagem) return null;

        // Corrige orientação EXIF (JPEG)
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file['tmp_name']);
            if (!empty($exif['Orientation'])) {
                $imagem = match ($exif['Orientation']) {
                    3 => imagerotate($imagem, 180, 0),
                    6 => imagerotate($imagem, -90, 0),
                    8 => imagerotate($imagem, 90, 0),
                    default => $imagem,
                };
            }
        }

        // Redimensiona se necessário
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);
        $max = self::$dimensao_maxima;

        if ($largura > $max || $altura > $max) {
            $nova_l = $largura > $altura ? $max : (int)round($largura * $max / $altura);
            $nova_a = $altura > $largura ? $max : (int)round($altura * $max / $largura);
            $nova = imagecreatetruecolor($nova_l, $nova_a);
            $branco = imagecolorallocate($nova, 255, 255, 255);
            imagefill($nova, 0, 0, $branco);
            imagecopyresampled($nova, $imagem, 0, 0, 0, 0, $nova_l, $nova_a, $largura, $altura);
            imagedestroy($imagem);
            $imagem = $nova;
        }

        if (!is_dir($destino)) {
            mkdir($destino, 0755, true);
        }

        $nome = $nome_personalizado ?? uniqid('img_') . '.jpg';
        $caminho = rtrim($destino, '/\\') . DIRECTORY_SEPARATOR . $nome;

        $ok = imagejpeg($imagem, $caminho, 70);
        imagedestroy($imagem);

        return $ok ? ['caminho' => $caminho, 'nome' => $nome] : null;
    }

    /**
     * Faz upload de múltiplas imagens
     * @return array{array{caminho: string, nome: string}[]}
     */
    public static function uploadMultiplos(array $files, string $destino, string $prefixo = ''): array
    {
        $resultados = [];
        foreach ($files['tmp_name'] as $i => $tmp) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
            $arquivo = [
                'name' => $files['name'][$i],
                'tmp_name' => $tmp,
                'error' => $files['error'][$i],
                'size' => $files['size'][$i],
            ];
            $val = self::validar($arquivo);
            if (!$val['valido']) continue;
            $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
            $nome = $prefixo . '_' . uniqid() . '.' . $ext;
            $res = self::comprimirESalvar($arquivo, $destino, $nome);
            if ($res) $resultados[] = $res;
        }
        return $resultados;
    }
}
