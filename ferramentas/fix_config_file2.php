<?php
$path = __DIR__ . '/../cfg/config.php';
$content = file_get_contents($path);

$bom16 = bin2hex(substr($content, 0, 2));
echo "First 2 bytes hex: $bom16\n";
echo "First 50 bytes: " . bin2hex(substr($content, 0, 50)) . "\n";

// Check if UTF-16LE
if ($bom16 === 'feff' || $bom16 === 'fffe') {
    echo "UTF-16 detected (BOM: $bom16). Converting to UTF-8...\n";
    $content = iconv('UTF-16', 'UTF-8', $content);
    if ($content === false) {
        echo "iconv failed, trying mb_convert...\n";
        $content = mb_convert_encoding(file_get_contents($path), 'UTF-8', 'UTF-16');
    }
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // remove UTF-8 BOM if any
    file_put_contents($path, $content);
    echo "File converted to UTF-8\n";
}

// Now search for the block
$search = 'if ($remote_config !== null && isset($remote_config';
$pos = strpos($content, $search);
if ($pos !== false) {
    echo "Found at position: $pos\n";
    
    // Find the end of this if block (two closing braces)
    $blockStart = $pos;
    $braceCount = 0;
    $blockEnd = $pos;
    for ($i = $pos; $i < strlen($content); $i++) {
        if ($content[$i] === '{') $braceCount++;
        if ($content[$i] === '}') {
            $braceCount--;
            if ($braceCount === 0) {
                $blockEnd = $i;
                break;
            }
        }
    }
    
    $oldBlock = substr($content, $blockStart, $blockEnd - $blockStart + 1);
    echo "OLD BLOCK:\n$oldBlock\n\n";
    
    $newBlock = 'if ($remote_config !== null) {
        // Usar chaves e token do GitHub (sobrescreve .env)
        if (isset($remote_config[\'license_secret_key\'])) {
            putenv(\'LICENSE_SECRET_KEY=\' . $remote_config[\'license_secret_key\']);
            $_ENV[\'LICENSE_SECRET_KEY\'] = $remote_config[\'license_secret_key\'];
        }
        if (isset($remote_config[\'license_secret_iv\'])) {
            putenv(\'LICENSE_SECRET_IV=\' . $remote_config[\'license_secret_iv\']);
            $_ENV[\'LICENSE_SECRET_IV\'] = $remote_config[\'license_secret_iv\'];
        }
        if (isset($remote_config[\'license_key\'])) {
            $licenca_no_banco = $remote_config[\'license_key\'];
        }
    }';
    
    $content = str_replace($oldBlock, $newBlock, $content);
    file_put_contents($path, $content);
    echo "✅ Block replaced successfully!\n";
    
} else {
    echo "Search string not found.\n";
    echo "Trying partial match 'remote_config'...\n";
    $pos2 = strpos($content, 'remote_config');
    if ($pos2 !== false) {
        echo "Found 'remote_config' at $pos2\n";
        echo substr($content, $pos2 - 20, 300) . "\n";
    } else {
        echo "'remote_config' not found either.\n";
        echo "Content sample at byte 10000:\n" . substr($content, 10000, 200) . "\n";
    }
}

// Clean up the other temp files
$temps = ['fix_github_config.php', 'fix_github_config2.php', 'debug_config.php'];
foreach ($temps as $t) {
    $tp = __DIR__ . '/' . $t;
    if (file_exists($tp)) unlink($tp);
}
