<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
checkPageAccess($acesso_master); // Segurança Máxima

// ======================== FUNÇÕES PARA LEITURA DE LOGS ========================

/**
 * Lê e parseia o arquivo error_log.txt
 * Retorna array com erros estruturados
 */
function lerErrorLog($maxEntries = 100) {
    $logFile = __DIR__ . '/../logs/error_log.txt';
    
    if (!file_exists($logFile)) {
        return [];
    }
    
    // Lê o arquivo
    $content = @file_get_contents($logFile);
    if (empty($content)) return [];
    
    // Remove BOM UTF-8 se existir
    if (substr($content, 0, 3) === pack("CCC", 0xef, 0xbb, 0xbf)) {
        $content = substr($content, 3);
    }
    
    // Tenta converter se estiver em UTF-16
    if (stripos($content, 'ÿþ') === 0 || strpos($content, "\xFF\xFE") === 0) {
        $converted = @iconv('UTF-16LE', 'UTF-8//IGNORE', $content);
        if ($converted !== false) {
            $content = $converted;
        }
    }
    
    $entries = [];
    
    // Normaliza quebras de linha
    $content = str_replace("\r\n", "\n", $content);
    
    // Separa por blocos de log (dois ou mais hífens consecutivos em uma linha)
    $blocks = preg_split('/^-{40,}/m', $content);
    
    $i = 0;
    while ($i < count($blocks)) {
        $block = trim($blocks[$i] ?? '');
        
        if (empty($block) || strlen($block) < 5) {
            $i++;
            continue;
        }
        
        $lines = array_map('trim', explode("\n", $block));
        $lines = array_filter($lines, fn($l) => !empty($l));
        
        if (empty($lines)) {
            $i++;
            continue;
        }
        
        $parsed = [
            'tipo' => 'Unknown',
            'mensagem' => '',
            'arquivo' => '',
            'linha' => 0,
            'timestamp' => '',
            'usuario' => 'Sistema',
            'ip' => '',
            'uri' => '',
            'stack_trace' => ''
        ];
        
        $firstLine = $lines[0];
        
        // Se a primeira linha começa com [, é um erro
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+([A-Z_]+):\s+(.*?)\s+in\s+(.+?)\s+on line (\d+)/', $firstLine, $matches)) {
            $parsed['timestamp'] = $matches[1];
            $parsed['tipo'] = $matches[2];
            $parsed['mensagem'] = $matches[3];
            $parsed['arquivo'] = $matches[4];
            $parsed['linha'] = (int)$matches[5];
            
            // Tenta pegar o próximo bloco que deve ter User/IP/URI
            if ($i + 1 < count($blocks)) {
                $nextBlock = trim($blocks[$i + 1] ?? '');
                $nextLines = array_map('trim', explode("\n", $nextBlock));
                $nextLines = array_filter($nextLines, fn($l) => !empty($l));
                
                // Verifica se o próximo bloco tem User/IP/URI
                $isMetadataBlock = false;
                foreach ($nextLines as $line) {
                    if (preg_match('/^(User|IP|URI):\s+/i', $line)) {
                        $isMetadataBlock = true;
                        break;
                    }
                }
                
                if ($isMetadataBlock) {
                    foreach ($nextLines as $line) {
                        if (preg_match('/^User:\s+(.+)$/i', $line, $m)) {
                            $parsed['usuario'] = trim($m[1]);
                        } elseif (preg_match('/^IP:\s+(.+)$/i', $line, $m)) {
                            $parsed['ip'] = trim($m[1]);
                        } elseif (preg_match('/^URI:\s+(.+)$/i', $line, $m)) {
                            $parsed['uri'] = trim($m[1]);
                        }
                    }
                    $i++; // Pula o bloco de metadados
                }
            }
            
            $entries[] = $parsed;
            if (count($entries) >= $maxEntries) break;
        }
        
        $i++;
    }
    
    return array_reverse($entries); // Retorna em ordem reversa (mais recentes primeiro)
}

// ======================== PROCESSAMENTO DE FILTROS ========================

$filtro_tipo = sanitizeInput($_GET['tipo'] ?? '');
$filtro_usuario = sanitizeInput($_GET['usuario'] ?? '');
$filtro_data = sanitizeInput($_GET['data'] ?? '');
$filtro_busca = sanitizeInput($_GET['busca'] ?? '');
$abas = sanitizeInput($_GET['aba'] ?? 'auditoria'); // 'auditoria' ou 'erros'

function formatarAcaoAuditoria(string $acao, string $detalhes = ''): string
{
    if (!preg_match('/^(GET|POST)\s+([A-Za-z0-9_.\/-]+)$/i', trim($acao), $match)) {
        return $acao;
    }

    $metodo = strtoupper($match[1]);
    $arquivo = basename($match[2]);

    $acoes = [
        'processar_rdo.php' => 'Processou um RDO',
        'listar_rdos.php' => 'Consultou a lista de RDOs',
        'dashboard_bicos_pato.php' => 'Consultou o mapa de bicos do Pato',
        'lancar_rdo.php' => 'Abriu o formulário de lançamento de RDO',
        'editar_rdo.php' => 'Abriu um RDO para edição',
        'ver_rdo.php' => 'Consultou um RDO',
        'checklist_veiculo.php' => 'Abriu o checklist de um veículo',
        'salvar_checklist.php' => 'Registrou o checklist de um veículo',
        'index.php' => str_contains(strtolower($detalhes), 'relatorio')
            ? 'Consultou o Relatório Diário'
            : 'Acessou uma página',
    ];

    return $acoes[$arquivo] ?? ($metodo === 'POST'
        ? 'Realizou uma ação no sistema'
        : 'Consultou uma página do sistema');
}

// Busca logs da auditoria (tabela logs_sistema)
$sqlAuditoria = "SELECT l.*, COALESCE(l.nome_usuario, u.nome_completo) AS nome_completo,
        COALESCE(l.matricula, u.matricula) AS matricula, u.funcao
        FROM logs_sistema l 
        LEFT JOIN usuarios u ON l.usuario_id = u.id 
        WHERE 1=1";

if (!empty($filtro_usuario)) {
    $stmt = $conn->prepare("SELECT l.*, COALESCE(l.nome_usuario, u.nome_completo) AS nome_completo,
        COALESCE(l.matricula, u.matricula) AS matricula, u.funcao
        FROM logs_sistema l 
        LEFT JOIN usuarios u ON l.usuario_id = u.id 
        WHERE COALESCE(l.nome_usuario, u.nome_completo) LIKE ?
           OR COALESCE(l.matricula, u.matricula) LIKE ?
        ORDER BY l.data_hora DESC LIMIT 500");
    $search = "%{$filtro_usuario}%";
    $stmt->bind_param('ss', $search, $search);
    $stmt->execute();
    $logsAuditoria = $stmt->get_result();
    $stmt->close();
} else {
    $logsAuditoria = $conn->query($sqlAuditoria . " ORDER BY l.data_hora DESC LIMIT 500");
}

// Lê erros do arquivo
$errosArquivo = lerErrorLog(500);

// Filtra erros se necessário
if (!empty($filtro_tipo) || !empty($filtro_busca)) {
    $errosArquivo = array_filter($errosArquivo, function($erro) use ($filtro_tipo, $filtro_busca) {
        $matchTipo = empty($filtro_tipo) || stripos($erro['tipo'], $filtro_tipo) !== false;
        $matchBusca = empty($filtro_busca) || stripos($erro['mensagem'], $filtro_busca) !== false || 
                    stripos($erro['arquivo'], $filtro_busca) !== false;
        return $matchTipo && $matchBusca;
    });
}

$countAuditoria = $logsAuditoria->num_rows ?? 0;
$countErros = count($errosArquivo);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logs do Sistema | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --plus-green: #004d40;
            --plus-gold: #c5a059;
            --plus-light: #f8f9fa;
        }
        
        body {
            background-color: var(--plus-light);
            font-family: 'Segoe UI', Roboto, sans-serif;
        }
        
        .header-section {
            background: linear-gradient(135deg, var(--plus-green) 0%, #00695c 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0, 77, 64, 0.15);
        }
        
        .header-section h4 {
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .header-section .small {
            opacity: 0.9;
        }
        
        .nav-tabs {
            border-bottom: 2px solid #e9ecef;
            margin-bottom: 25px;
        }
        
        .nav-tabs .nav-link {
            color: #495057;
            border: none;
            font-weight: 500;
            position: relative;
            transition: all 0.3s ease;
        }
        
        .nav-tabs .nav-link:hover {
            color: var(--plus-green);
        }
        
        .nav-tabs .nav-link.active {
            color: var(--plus-green);
            background: none;
            border: none;
            border-bottom: 3px solid var(--plus-gold);
        }
        
        .badge-count {
            background: #dc3545;
            color: white;
            border-radius: 50%;
            padding: 2px 8px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .filter-card {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        
        .filter-card label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .log-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            margin-bottom: 20px;
        }
        
        .table-logs {
            font-size: 0.9rem;
        }
        
        .table-logs thead {
            background-color: var(--plus-green);
            color: white;
            font-weight: 600;
        }
        
        .table-logs tbody tr:hover {
            background-color: #f8f9fa;
            transition: 0.2s;
        }
        
        .badge-error {
            background-color: #dc3545;
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 6px;
        }
        
        .badge-warning {
            background-color: #ffc107;
            color: #000;
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 6px;
        }
        
        .badge-notice {
            background-color: #17a2b8;
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 6px;
        }
        
        .badge-info {
            background-color: #0275d8;
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 6px;
        }
        
        .badge-action {
            background-color: #28a745;
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 6px;
        }
        
        .timestamp {
            color: #6c757d;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .error-detail {
            background-color: #f8f9fa;
            border-left: 4px solid #dc3545;
            padding: 12px;
            margin: 10px 0;
            border-radius: 6px;
            font-family: 'Courier New', monospace;
            font-size: 0.85rem;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }
        
        .empty-state i {
            font-size: 3rem;
            opacity: 0.3;
            margin-bottom: 20px;
        }
        
        .btn-custom {
            border-radius: 8px;
            font-weight: 600;
            padding: 8px 16px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-gold {
            background-color: var(--plus-gold);
            color: white;
            border: none;
        }
        
        .btn-custom-gold:hover {
            background-color: #a68649;
            color: white;
        }
        
        .btn-custom-green {
            background-color: var(--plus-green);
            color: white;
            border: none;
        }
        
        .btn-custom-green:hover {
            background-color: #003d33;
            color: white;
        }
        
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            border-left: 4px solid var(--plus-gold);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        
        .stat-card h6 {
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .stat-card .number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--plus-green);
        }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="py-4">

<div class="container-xxl">
    <!-- Header -->
    <div class="header-section">
        <div class="row align-items-center">
            <div class="col">
                <h4 class="mb-0"><i class="bi bi-terminal-fill me-2"></i>Logs do Sistema</h4>
                <small>Monitoramento de Auditoria e Erros | Plus Mineral</small>
            </div>
            <div class="col-md-3 text-md-end mt-3 mt-md-0">
                <a href="../dashboard.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Painel</a>
            </div>
        </div>
    </div>

    <!-- Estatísticas -->
    <div class="stats-row">
        <div class="stat-card">
            <h6><i class="bi bi-clipboard-check me-1"></i>Logs de Auditoria</h6>
            <div class="number"><?= $countAuditoria ?></div>
        </div>
        <div class="stat-card">
            <h6><i class="bi bi-exclamation-triangle me-1"></i>Erros Detectados</h6>
            <div class="number"><?= $countErros ?></div>
        </div>
    </div>

    <!-- Abas -->
    <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= $abas === 'auditoria' ? 'active' : '' ?>" href="?aba=auditoria">
                <i class="bi bi-journal-text me-2"></i>Auditoria
                <span class="badge-count"><?= $countAuditoria ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $abas === 'erros' ? 'active' : '' ?>" href="?aba=erros">
                <i class="bi bi-bug me-2"></i>Erros do Sistema
                <span class="badge-count"><?= $countErros ?></span>
            </a>
        </li>
    </ul>

    <!-- TAB: AUDITORIA -->
    <?php if ($abas === 'auditoria'): ?>
        <div class="filter-card">
            <form method="GET" class="row g-3">
                <input type="hidden" name="aba" value="auditoria">
                <div class="col-md-6">
                    <label class="form-label">Buscar por Usuário</label>
                    <input type="text" name="usuario" class="form-control" placeholder="Nome do usuário..." 
                           value="<?= htmlspecialchars($filtro_usuario) ?>" autocomplete="off">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Buscar por Ação</label>
                    <input type="text" name="busca" class="form-control" placeholder="Digite para filtrar..." 
                           value="<?= htmlspecialchars($filtro_busca) ?>" autocomplete="off">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-custom btn-custom-green me-2">
                        <i class="bi bi-search me-1"></i>Filtrar
                    </button>
                    <a href="?aba=auditoria" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Limpar
                    </a>
                </div>
            </form>
        </div>

        <div class="log-card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-logs">
                    <thead>
                        <tr>
                            <th class="ps-3" style="width: 160px;">Data/Hora</th>
                            <th style="width: 180px;">Usuário</th>
                            <th style="width: 150px;">Ação</th>
                            <th>Detalhes</th>
                            <th style="width: 120px;">IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        if ($logsAuditoria && $logsAuditoria->num_rows > 0):
                            while($l = $logsAuditoria->fetch_assoc()): 
                        ?>
                        <tr>
                            <td class="ps-3">
                                <span class="timestamp">
                                    <i class="bi bi-calendar-event me-1"></i>
                                    <?= date('d/m H:i:s', strtotime($l['data_hora'] ?? now())) ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-bold" style="font-size: 0.95rem;">
                                    <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($l['nome_completo'] ?? 'Sistema/Removido') ?>
                                </div>
                                <span class="badge bg-light text-dark border" style="font-size: 0.65rem;">
                                    Matrícula: <?= htmlspecialchars($l['matricula'] ?? 'N/A') ?>
                                </span>
                                <span class="badge bg-light text-dark border text-uppercase" style="font-size: 0.65rem;">
                                    <?= htmlspecialchars($l['funcao'] ?? 'N/A') ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                $acao = $l['acao'] ?? '';
                                $acaoExibida = formatarAcaoAuditoria((string)$acao, (string)($l['dados_extra'] ?? ''));
                                if (stripos($acaoExibida, 'excl') !== false): ?>
                                    <span class="badge badge-error"><i class="bi bi-trash me-1"></i><?= htmlspecialchars($acaoExibida) ?></span>
                                <?php elseif (stripos($acaoExibida, 'cria') !== false || stripos($acaoExibida, 'lanç') !== false || stripos($acaoExibida, 'registr') !== false || stripos($acaoExibida, 'salv') !== false): ?>
                                    <span class="badge badge-action"><i class="bi bi-plus-circle me-1"></i><?= htmlspecialchars($acaoExibida) ?></span>
                                <?php elseif (stripos($acaoExibida, 'atualiz') !== false || stripos($acaoExibida, 'edit') !== false): ?>
                                    <span class="badge badge-info"><i class="bi bi-pencil me-1"></i><?= htmlspecialchars($acaoExibida) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-notice"><i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($acaoExibida) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-secondary">
                                <strong>Módulo:</strong> <?= htmlspecialchars($l['tabela_afetada'] ?? 'N/A') ?>
                                <?php if (!empty($l['dados_extra'])): ?>
                                    <br><?= htmlspecialchars($l['dados_extra']) ?>
                                <?php endif; ?>
                                <?php if (!empty($l['registro_id'])): ?>
                                    <br><strong>ID:</strong> <?= $l['registro_id'] ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted small">
                                <i class="bi bi-globe me-1"></i><?= htmlspecialchars($l['ip_usuario'] ?? 'N/A') ?>
                            </td>
                        </tr>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox" style="font-size: 2rem; opacity: 0.3;"></i>
                                <p class="mt-3">Nenhum log de auditoria encontrado.</p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- TAB: ERROS -->
    <?php else: ?>
        <div class="filter-card">
            <form method="GET" class="row g-3">
                <input type="hidden" name="aba" value="erros">
                <div class="col-md-4">
                    <label class="form-label">Tipo de Erro</label>
                    <select name="tipo" class="form-select">
                        <option value="">Todos os Tipos</option>
                        <option value="E_ERROR" <?= $filtro_tipo === 'E_ERROR' ? 'selected' : '' ?>>E_ERROR</option>
                        <option value="E_WARNING" <?= $filtro_tipo === 'E_WARNING' ? 'selected' : '' ?>>E_WARNING</option>
                        <option value="E_PARSE" <?= $filtro_tipo === 'E_PARSE' ? 'selected' : '' ?>>E_PARSE</option>
                        <option value="E_NOTICE" <?= $filtro_tipo === 'E_NOTICE' ? 'selected' : '' ?>>E_NOTICE</option>
                        <option value="Exception" <?= $filtro_tipo === 'Exception' ? 'selected' : '' ?>>Exception</option>
                        <option value="Fatal" <?= $filtro_tipo === 'Fatal' ? 'selected' : '' ?>>Fatal Error</option>
                        <option value="SECURITY" <?= $filtro_tipo === 'SECURITY' ? 'selected' : '' ?>>SECURITY</option>
                        <option value="ACTION" <?= $filtro_tipo === 'ACTION' ? 'selected' : '' ?>>ACTION</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Buscar em Mensagem/Arquivo</label>
                    <input type="text" name="busca" class="form-control" placeholder="Digite para filtrar..." 
                           value="<?= htmlspecialchars($filtro_busca) ?>" autocomplete="off">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-custom btn-custom-green me-2">
                        <i class="bi bi-search me-1"></i>Filtrar
                    </button>
                    <a href="?aba=erros" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Limpar
                    </a>
                </div>
            </form>
        </div>

        <?php if (count($errosArquivo) > 0): ?>
            <?php foreach ($errosArquivo as $index => $erro): ?>
                <div class="log-card">
                    <div class="card-body">
                        <div class="row align-items-start">
                            <div class="col-md-8">
                                <div class="mb-2">
                                    <?php 
                                    $tipoErro = $erro['tipo'];
                                    if (stripos($tipoErro, 'error') !== false || $tipoErro === 'E_ERROR'):
                                        $badgeClass = 'badge-error';
                                    elseif (stripos($tipoErro, 'warning') !== false || $tipoErro === 'E_WARNING'):
                                        $badgeClass = 'badge-warning';
                                    elseif (stripos($tipoErro, 'exception') !== false):
                                        $badgeClass = 'badge-error';
                                    elseif (stripos($tipoErro, 'security') !== false):
                                        $badgeClass = 'badge-danger';
                                    else:
                                        $badgeClass = 'badge-notice';
                                    endif;
                                    ?>
                                    <span class="badge <?= $badgeClass ?> me-2">
                                        <i class="bi bi-exclamation-triangle me-1"></i><?= htmlspecialchars($tipoErro) ?>
                                    </span>
                                    <span class="timestamp">
                                        <i class="bi bi-clock me-1"></i><?= htmlspecialchars($erro['timestamp']) ?>
                                    </span>
                                </div>
                                <h6 class="fw-bold mb-2" style="color: #212529;">
                                    <?= htmlspecialchars(substr($erro['mensagem'], 0, 100)) ?>
                                    <?php if (strlen($erro['mensagem']) > 100): ?><span class="text-muted">...</span><?php endif; ?>
                                </h6>
                                
                                <?php if (!empty($erro['arquivo'])): ?>
                                    <div class="error-detail mb-2">
                                        <strong>📄 Arquivo:</strong> <?= htmlspecialchars($erro['arquivo']) ?>:<?= $erro['linha'] ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($erro['mensagem'])): ?>
                                    <div class="error-detail mb-2">
                                        <strong>⚠️ Mensagem Completa:</strong><br>
                                        <?= htmlspecialchars(substr($erro['mensagem'], 0, 500)) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($erro['stack_trace'])): ?>
                                    <details class="mt-2">
                                        <summary class="cursor-pointer text-primary fw-bold">
                                            <i class="bi bi-stack me-1"></i>Ver Stack Trace
                                        </summary>
                                        <div class="error-detail mt-2" style="border-left-color: #0275d8;">
                                            <pre class="mb-0"><?= htmlspecialchars(substr($erro['stack_trace'], 0, 1000)) ?></pre>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <div class="bg-light rounded p-3">
                                    <h6 class="fw-bold mb-3 text-secondary">Informações</h6>
                                    
                                    <div class="mb-2">
                                        <small class="text-muted d-block">👤 Usuário</small>
                                        <strong><?= htmlspecialchars($erro['usuario'] ?? 'Sistema') ?></strong>
                                    </div>

                                    <div class="mb-2">
                                        <small class="text-muted d-block">🌐 IP</small>
                                        <strong><?= htmlspecialchars($erro['ip'] ?? 'N/A') ?></strong>
                                    </div>

                                    <div class="mb-2">
                                        <small class="text-muted d-block">🔗 URI</small>
                                        <small class="text-break" title="<?= htmlspecialchars($erro['uri']) ?>">
                                            <?= htmlspecialchars(substr($erro['uri'], 0, 40)) ?>
                                            <?php if (strlen($erro['uri']) > 40): ?>..<?php endif; ?>
                                        </small>
                                    </div>

                                    <hr>
                                    <button class="btn btn-sm btn-outline-secondary w-100" type="button" 
                                            data-bs-toggle="modal" data-bs-target="#modalErro<?= $index ?>">
                                        <i class="bi bi-eye me-1"></i>Detalhes Completos
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal com detalhes completos do erro -->
                <div class="modal fade" id="modalErro<?= $index ?>" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header bg-dark text-white">
                                <h6 class="modal-title fw-bold">
                                    <i class="bi bi-exclamation-triangle me-2"></i>Detalhes do Erro
                                </h6>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6 class="fw-bold mb-2">Tipo</h6>
                                        <p><?= htmlspecialchars($erro['tipo']) ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6 class="fw-bold mb-2">Timestamp</h6>
                                        <p><?= htmlspecialchars($erro['timestamp']) ?></p>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6 class="fw-bold mb-2">Arquivo</h6>
                                        <p class="text-break"><?= htmlspecialchars($erro['arquivo'] ?? 'N/A') ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6 class="fw-bold mb-2">Linha</h6>
                                        <p><?= $erro['linha'] ?? 'N/A' ?></p>
                                    </div>
                                </div>

                                <h6 class="fw-bold mb-2 mt-3">Mensagem</h6>
                                <div class="error-detail">
                                    <?= htmlspecialchars($erro['mensagem']) ?>
                                </div>

                                <h6 class="fw-bold mb-2 mt-3">Usuário & Conexão</h6>
                                <div class="row">
                                    <div class="col-md-4">
                                        <small class="text-muted">Usuário:</small>
                                        <p><?= htmlspecialchars($erro['usuario']) ?></p>
                                    </div>
                                    <div class="col-md-4">
                                        <small class="text-muted">IP:</small>
                                        <p><?= htmlspecialchars($erro['ip'] ?? 'N/A') ?></p>
                                    </div>
                                    <div class="col-md-4">
                                        <small class="text-muted">URI:</small>
                                        <p class="text-break" style="font-size: 0.85rem;"><?= htmlspecialchars($erro['uri'] ?? 'N/A') ?></p>
                                    </div>
                                </div>

                                <?php if (!empty($erro['stack_trace'])): ?>
                                    <h6 class="fw-bold mb-2 mt-3">Stack Trace</h6>
                                    <div class="error-detail">
                                        <pre class="mb-0"><?= htmlspecialchars($erro['stack_trace']) ?></pre>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="bi bi-check-circle text-success"></i>
                <h6 class="fw-bold text-success mt-3">Nenhum erro detectado!</h6>
                <p class="text-muted">O sistema está operando normalmente.</p>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-refresh a cada 5 minutos
    setTimeout(() => {
        location.reload();
    }, 5 * 60 * 1000);
</script>

</body>
</html>