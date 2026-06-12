<?php
/**
 * GERADOR DE HASHES DE INTEGRIDADE — SIGM
 * ══════════════════════════════════════════════
 * Gera hashes SHA-256 dos arquivos críticos do núcleo.
 * Use este script para configurar o anti-tamper.
 * ══════════════════════════════════════════════
 */

require_once __DIR__ . '/../helpers/LicenseGuard.php';

$coreDir = __DIR__ . '/..';

$criticalFiles = [
    'cfg/config.php',
    'auth.php',
    'helpers/LicenseGuard.php',
    'helpers/SecurityHelper.php',
    'helpers/ErrorHandler.php',
];

echo "════════════════════════════════════════════════\n";
echo "  SIGM — Hashes de Integridade\n";
echo "════════════════════════════════════════════════\n\n";

$hashes = LicenseGuard::generateIntegrityHashes($coreDir, $criticalFiles);

echo "Adicione ao config.php:\n\n";
echo "// Hashes de integridade dos arquivos críticos\n";
echo "\$expectedHashes = [\n";
foreach ($hashes as $file => $hash) {
    echo "    '{$file}' => '{$hash}',\n";
}
echo "];\n\n";

echo "Para verificar integridade:\n";
echo "\$result = LicenseGuard::verifyCoreIntegrity(__DIR__, \$expectedHashes);\n\n";

echo "════════════════════════════════════════════════\n";
echo "  ARQUIVOS VERIFICADOS: " . count($hashes) . "\n";
echo "════════════════════════════════════════════════\n";
