<?php
/**
 * SETUP GITHUB CONFIG — SIGM LicenseGuard
 * ═══════════════════════════════════════════════════════════
 * Este script auxilia na configuração do repositório privado
 * do GitHub para sincronizar licença e configurações.
 * 
 * PASSO 1: Crie um repositório PRIVADO no GitHub
 * PASSO 2: Gere um Token de Acesso no GitHub
 * PASSO 3: Crie o arquivo config.json no repositório
 * PASSO 4: Configure as variáveis no .env
 * ═══════════════════════════════════════════════════════════
 */

echo "═══════════════════════════════════════════════════════════\n";
echo "  SIGM — Setup GitHub Config Remota\n";
echo "═══════════════════════════════════════════════════════════\n\n";

echo "┌─────────────────────────────────────────────────────────┐\n";
echo "│ PASSO 1: Crie um repositório PRIVADO no GitHub          │\n";
echo "│                                                         │\n";
echo "│ 1. Acesse github.com/new                                │\n";
echo "│ 2. Nome: sigm-config (ou outro nome)                    │\n";
echo "│ 3. Marque como PRIVATE                                  │\n";
echo "│ 4. Não inicie com README                                │\n";
echo "│ 5. Clique em Create repository                          │\n";
echo "└─────────────────────────────────────────────────────────┘\n\n";

echo "┌─────────────────────────────────────────────────────────┐\n";
echo "│ PASSO 2: Gere um Token de Acesso no GitHub              │\n";
echo "│                                                         │\n";
echo "│ 1. Acesse: github.com/settings/tokens?type=beta         │\n";
echo "│ 2. Clique em Generate new token > Generate new          │\n";
echo "│    classic token                                         │\n";
echo "│ 3. Nome: sigm-license-config                            │\n";
echo "│ 4. Expiration: Custom > 2027-12-31 (ou No expiration)  │\n";
echo "│ 5. Selecione apenas: repo (Full control of private      │\n";
echo "│    repositories)                                         │\n";
echo "│ 6. Clique em Generate token                              │\n";
echo "│ 7. COPIE o token gerado (mostrado apenas uma vez!)      │\n";
echo "└─────────────────────────────────────────────────────────┘\n\n";

echo "┌─────────────────────────────────────────────────────────┐\n";
echo "│ PASSO 3: Crie o arquivo config.json no repositório      │\n";
echo "│                                                         │\n";
echo "│ Clone o repositório e crie o arquivo abaixo:            │\n";
echo "└─────────────────────────────────────────────────────────┘\n\n";

// Gerar exemplo de config.json
require_once __DIR__ . '/../helpers/LicenseGuard.php';

// Gera chaves de exemplo
$exKey = bin2hex(random_bytes(32));
$exIv = bin2hex(random_bytes(16));

$configExample = [
    "// ATENCAO" => "Este arquivo contém a licença mestra do SIGM. Mantenha em repositório PRIVADO.",
    "license_key" => "COLE_AQUI_O_TOKEN_GERADO_PELO_gerar_chave_mestra.php",
    "license_secret_key" => $exKey,
    "license_secret_iv" => $exIv,
    "allowed_domains" => [
        "sigmplusmineral.com.br",
        "localhost",
        "localteste.sigmplusmineral.com.br"
    ],
    "config" => [
        "app_debug" => false,
        "log_level" => "warning",
        "session_timeout" => 3600,
    ],
    "// instrucoes" => "Execute ferramentas/gerar_chave_mestra.php para gerar um token valido e cole em license_key acima"
];

echo json_encode($configExample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n";

echo "┌─────────────────────────────────────────────────────────┐\n";
echo "│ PASSO 4: Configure o .env do SIGM                       │\n";
echo "│                                                         │\n";
echo "│ Adicione ao .env:                                       │\n";
echo "│                                                         │\n";
echo "│ GITHUB_CONFIG_REPO=SEU_USUARIO/sigm-config               │\n";
echo "│ GITHUB_TOKEN=ghp_SUA_CHAVE_AQUI                         │\n";
echo "│ LICENSE_SECRET_KEY={$exKey}    │\n";
echo "│ LICENSE_SECRET_IV={$exIv}               │\n";
echo "└─────────────────────────────────────────────────────────┘\n\n";

echo "═══════════════════════════════════════════════════════════\n";
echo "  COMO TESTAR\n";
echo "═══════════════════════════════════════════════════════════\n";
echo "1. git push do config.json para o repositório privado\n";
echo "2. Configure GITHUB_CONFIG_REPO e GITHUB_TOKEN no .env\n";
echo "3. Acesse qualquer página do SIGM\n";
echo "4. Verifique os logs: grep LicenseGuard logs/error_log.txt\n\n";

echo "═══════════════════════════════════════════════════════════\n";
echo "  AVISO DE SEGURANÇA\n";
echo "═══════════════════════════════════════════════════════════\n";
echo "• O token do GitHub dá acesso ao seu repositório privado\n";
echo "• NUNCA commite o .env ou o token no GitHub\n";
echo "• NUNCA compartilhe o config.json com terceiros\n";
echo "• Revogue o token em github.com/settings/tokens se houver\n";
echo "  vazamento\n";
echo "═══════════════════════════════════════════════════════════\n";
