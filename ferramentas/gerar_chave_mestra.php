<?php
/**
 * GERADOR DE CHAVE MESTRA — SIGM LicenseGuard
 * ══════════════════════════════════════════════
 * UTILIZE OFFLINE — NUNCA EXECUTE EM PRODUÇÃO
 * ══════════════════════════════════════════════
 * 
 * Este script gera:
 * 1. Chave mestra (LICENSE_SECRET_KEY)
 * 2. IV (LICENSE_SECRET_IV)  
 * 3. Token de licença para um domínio específico
 * 
 * ATENÇÃO: Mantenha estas chaves em local seguro.
 * Se perder as chaves, licenças existentes serão invalidadas.
 */

echo "\n════════════════════════════════════════════════\n";
echo "  SIGM LicenseGuard — Gerador de Chave Mestra\n";
echo "════════════════════════════════════════════════\n\n";

// ── 1. Gerar chave mestra ──────────────────────────────────
$masterKey = bin2hex(random_bytes(32));
$masterIv = bin2hex(random_bytes(16));

echo "🔑 CHAVE MESTRA (LICENSE_SECRET_KEY):\n";
echo "   {$masterKey}\n\n";
echo "🔑 IV (LICENSE_SECRET_IV):\n";
echo "   {$masterIv}\n\n";

echo "┌─────────────────────────────────────────────────────┐\n";
echo "│ Adicione ao .env:                                   │\n";
echo "│ LICENSE_SECRET_KEY={$masterKey}  │\n";
echo "│ LICENSE_SECRET_IV={$masterIv}           │\n";
echo "└─────────────────────────────────────────────────────┘\n\n";

// ── 2. Interface interativa para gerar licenças ───────────
echo "════════════════════════════════════════════════\n";
echo "  GERAR TOKEN DE LICENÇA\n";
echo "════════════════════════════════════════════════\n";

$domain = readline("Domínio (ex: sigm.plusmineral.com.br): ");
$expiry = readline("Validade (YYYY-MM-DD, ex: 2027-12-31): ");

if (empty($domain) || empty($expiry)) {
    echo "\n❌ Domínio e validade são obrigatórios.\n";
    exit(1);
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
    echo "\n❌ Data inválida. Use o formato YYYY-MM-DD.\n";
    exit(1);
}

if (strtotime($expiry) < time()) {
    echo "\n❌ Data de validade não pode ser no passado.\n";
    exit(1);
}

require_once __DIR__ . '/../helpers/LicenseGuard.php';

$token = LicenseGuard::generateLicense($domain, $expiry, $masterKey, $masterIv);

echo "\n✅ TOKEN GERADO COM SUCESSO!\n";
echo "─────────────────────────────────────────────\n";
echo "Domínio: {$domain}\n";
echo "Validade: {$expiry}\n";
echo "─────────────────────────────────────────────\n";
echo "TOKEN:\n{$token}\n";
echo "─────────────────────────────────────────────\n\n";

// ── 3. Testar token gerado ────────────────────────────────
echo "════════════════════════════════════════════════\n";
echo "  TESTANDO TOKEN GERADO...\n";
echo "════════════════════════════════════════════════\n";

require_once __DIR__ . '/../cfg/config.php';

$resultado = LicenseGuard::validateLicense($token, $masterKey, $masterIv);

if ($resultado === true) {
    echo "✅ VALIDAÇÃO: OK — Licença válida!\n\n";
} else {
    echo "❌ VALIDAÇÃO: {$resultado}\n\n";
}

echo "════════════════════════════════════════════════\n";
echo "  INSTRUÇÕES\n";
echo "════════════════════════════════════════════════\n";
echo "1. Adicione LICENSE_SECRET_KEY e LICENSE_SECRET_IV ao .env\n";
echo "2. Cole o TOKEN gerado acima no admin_licenca.php\n";
echo "3. Mantenha este script OFFLINE e SEGURO\n";
echo "════════════════════════════════════════════════\n";
