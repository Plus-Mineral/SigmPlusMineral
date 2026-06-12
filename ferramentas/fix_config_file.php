<?php
$path = __DIR__ . '/../cfg/config.php';
$content = file_get_contents($path);

// Detect and remove BOM
$bom = substr($content, 0, 3);
if (bin2hex($bom) === 'efbbbf') {
    $content = substr($content, 3);
    echo "Removed UTF-8 BOM\n";
}

// Check if UTF-16 (BOM is FF FE or FE FF)
$bom16 = substr($content, 0, 2);
if (bin2seq($bom16) === 'fffe' || bin2hex($bom16) === 'feff') {
    echo "UTF-16 detected! Converting to UTF-8...\n";
    $content = mb_convert_encoding($content, 'UTF-8', 'UTF-16LE');
}

// Now try to find the section
$search = 'if ($remote_config !== null && isset($remote_config';
echo "Searching for: $search\n";
$pos = strpos($content, $search);
if ($pos === false) {
    // Try a shorter search
    $pos = strpos($content, '$remote_config');
    if ($pos !== false) {
        echo "Found at position: $pos\n";
        echo substr($content, $pos, 400) . "\n";
    } else {
        echo "Still not found. File encoding issue persists.\n";
        echo "First 20 bytes hex: " . bin2hex(substr($content, 0, 20)) . "\n";
        echo "First 100 chars:\n" . substr($content, 0, 100) . "\n";
    }
} else {
    echo "Found at position: $pos\n";
}

function bin2seq($str) {
    return bin2hex($str);
}
