<?php
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../cfg/seguranca_config.php');
require_once(__DIR__ . '/../helpers/saude_helpers.php');
ensureDpHealthDocumentsTable($conn);

$matricula = isset($_GET['matricula']) && is_scalar($_GET['matricula'])
    ? trim((string) $_GET['matricula'])
    : '';

if (!function_exists('dividirTreinosEmPaginas')) {
    require_once __DIR__ . '/../cfg/seguranca_config.php';
}

// 1. BUSCA DADOS BÁSICOS DO COLABORADOR
$sql_user = "SELECT * FROM usuarios WHERE matricula = ? LIMIT 1";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("s", $matricula);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($matricula === '' || !$user) {
    http_response_code(404);
    die("Colaborador não encontrado.");
}

function escaparCredencial($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// 2. BUSCA TREINAMENTOS NO BANCO DE DADOS
list($treinos_ativos, $dados_extras) = buscarTreinamentosRealizados($conn, $matricula);

$stmt_aso = $conn->prepare(
    "SELECT DATE_ADD(data_documento, INTERVAL 1 YEAR) AS validade
     FROM dp_documentos_saude
     WHERE colaborador_id = ? AND tipo = 'ASO'
     ORDER BY data_documento DESC, id DESC
     LIMIT 1"
);
if (!$stmt_aso) {
    error_log('Falha ao consultar validade do ASO: ' . $conn->error);
    throw new RuntimeException('Não foi possível consultar a validade do ASO.');
}
$colaborador_id = (int) $user['id'];
$stmt_aso->bind_param('i', $colaborador_id);
if (!$stmt_aso->execute()) {
    error_log('Falha ao executar consulta de validade do ASO: ' . $stmt_aso->error);
    $stmt_aso->close();
    throw new RuntimeException('Não foi possível consultar a validade do ASO.');
}
$aso_atual = $stmt_aso->get_result()->fetch_assoc();
$stmt_aso->close();

$dados_extras['aso'] = $aso_atual && !empty($aso_atual['validade'])
    ? date('d/m/Y', strtotime($aso_atual['validade']))
    : '___/___/___';

// 3. PROCESSAMENTO DA FILA ÚNICA (Frente e Verso)
$treinos_habilitados = processarTreinamentosHabilitados($treinos_ativos, $icones_map, $todos_possiveis);

// Separação dinâmica em páginas de até 12 itens: 6 na frente e 6 no verso
$paginas_credenciais = dividirTreinosEmPaginas($treinos_habilitados, 12);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Crachá Digital - <?= escaparCredencial($user['nome_completo']) ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <style>
        /* -----------------------------------------------------------
       ESTILOS GERAIS (Visualização na Tela)
    ----------------------------------------------------------- */
    body { 
        font-family: 'Segoe UI', Arial, sans-serif; 
        background: #f0f0f0; 
        padding: 20px; 
        margin: 0; 
    }
    
    .toolbar {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        .toolbar a, .toolbar button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 24px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s;
        }
        .toolbar .btn-back {
            background: #1A2233;
            color: #CDD5E0;
            border: 1px solid rgba(200,169,110,0.15);
        }
        .toolbar .btn-back:hover { background: #263248; }
        .toolbar .btn-print {
            background: #198754;
            color: #fff;
        }
        .toolbar .btn-print:hover { background: #157347; }
    
    .container-credenciais { 
        display: flex; 
        flex-wrap: wrap; 
        gap: 40px; 
        justify-content: center; 
    }

    .pagina-credencial {
        display: flex;
        flex-wrap: wrap;
        gap: 40px;
        justify-content: center;
        margin-bottom: 30px;
        page-break-after: always;
    }
    
    .cartao { 
        width: 9.5cm; 
        height: 14.5cm; 
        background: #fff; 
        border-radius: 12px; 
        box-shadow: 0 4px 15px rgba(0,0,0,0.15); 
        overflow: hidden; 
        display: flex; 
        flex-direction: column; 
        border: 1px solid #333; 
        position: relative; /* ADICIONADO: Necessário para o furo absoluto funcionar */
    } /* CORRIGIDO: Chave de fechamento que faltava aqui */

    
    .header-logos { 
        display: flex; 
        height: 100px; 
        border-bottom: 3px solid #004085; 
    }
    
    .logo-box { 
        flex: 2; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        width: 150px;
        padding: 10px; 
        border-right: 1px solid #eee; 
    }
    
    .foto-box { 
        width: 110px; 
        background: #f8f9fa; 
        border-left: 1px solid #004085; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        overflow: hidden; 
    }
    
    .barra-titulo { 
        background: #004085; /* Cor de fundo que sumia */
        color: white; 
        text-align: center; 
        padding: 1px; 
        font-weight: bold; 
        font-size: 11px; 
        text-transform: uppercase; 
    }
    
    .info-container { 
        padding: 6px 15px; 
    }
    
    .campo-info { 
        margin-bottom: 8px; 
        border-bottom: 1px solid #f0f0f0; 
        padding-bottom: 4px; 
    }
    
    .campo-info strong { 
        color: #004085; 
        display: block; 
        font-size: 7px; 
        text-transform: uppercase; 
    }
    
    .campo-info span { 
        font-size: 10px; 
        font-weight: bold; 
        color: #333; 
    }
    
    .secao-titulo { 
        background: #004085; /* Outra cor de fundo que sumia */
        color: white; 
        padding: 4px; 
        font-size: 11px; 
        font-weight: bold; 
        text-align: center; 
        text-transform: uppercase; 
    }
    
    .status-badge { 
        border-radius: 4px; 
        padding: 4px; 
        min-width: 80px; 
        text-align: center; 
    }
    
    .status-badge strong { 
        font-size: 8px; 
        display: block; 
        color: inherit; 
        opacity: 0.8; 
    }

    .grid-treinos { 
        padding: 3px; 
        flex-grow: 1; 
        display: flex; 
        flex-direction: column; 
        gap: 1px; 
    }
    
    .item-treino { 
        display: flex; 
        align-items: center; 
        border: 2px solid #444; 
        height: 30px; 
        border-radius: 8px; 
        overflow: hidden; 
    }
    
    .treino-icon { 
        width: 40px; 
        height: 100%; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        background: #f8f9fa; 
        border-right: 1px solid #eee; 
    }
    
    .treino-icon img { 
        max-width: 30px; 
        max-height: 30px; 
    }
    
    .treino-nome { 
        flex: 1; 
        font-size: 8px; 
        font-weight: bold; 
        padding-left: 8px; 
        text-transform: uppercase; 
    }
    
    .treino-val { 
        width: 70px; 
        height: 100%; 
        border-left: 1px solid #444; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        font-size: 10px; 
        font-weight: bold; 
    }
    
    .footer-emergencia { 
        background: #d00; /* Vermelho que sumia */
        color: white; 
        text-align: center; 
        padding: 1px; 
        font-size: 11px; 
        font-weight: bold; 
    }

    /* -----------------------------------------------------------
       ESTILOS ESPECÍFICOS PARA IMPRESSÃO
    ----------------------------------------------------------- */
    @media print { 
        /* Esconde o botão de imprimir */
        .no-print { display: none !important; }
        
        /* Remove o fundo cinza e paddings do body */
        body { 
            background: none; 
            padding: 0; 
            margin: 0;
        } 
        
        /* Ajusta o container para exibir LADO A LADO */
        .container-credenciais, .pagina-credencial {
            display: flex !important; 
            flex-direction: row !important; 
            flex-wrap: nowrap !important;
            gap: 15px; /* Pequeno espaço entre frente e verso para o corte */
            justify-content: center;
        }

        .pagina-credencial {
            page-break-after: always;
            margin-bottom: 0;
        }
        
        /* Configurações do cartão para impressão */
        .cartao { 
            box-shadow: none; 
            border: 1px solid #333; 
            page-break-inside: avoid; /* Impede que o cartão quebre no meio */
            
            /* Forçar cores de fundo na impressão */
            -webkit-print-color-adjust: exact; 
            print-color-adjust: exact;         
        }
        
        /* Garante que os textos brancos apareçam */
        .barra-titulo, .secao-titulo, .footer-emergencia {
            color: white !important;
        }
    /* Forçar visibilidade do furo na impressão */
        .furo-cordao {
            border: 1px dashed #000 !important;
        }
    }
    </style>
</head>
<body>

<div class="toolbar no-print" style="margin-bottom: 12px; display: flex; flex-wrap: wrap; justify-content: center; gap: 10px;">
    <a href="index.php" class="btn-back">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
        Voltar
    </a>
    <button class="btn-print" onclick="window.print()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="8" rx="1"/></svg>
        Imprimir
    </button>
</div>



<div class="container-credenciais">
    <?php foreach ($paginas_credenciais as $paginaIndex => $pagina): ?>
        <div class="pagina-credencial">
            <div class="cartao">
                <div class="header-logos">
                    <div></div>
                    <div class="logo-box"><img src="../img/logo_itaminas.png" style="max-width: 100%;"></div>
                    <div class="logo-box"><img src="../img/logo_plus.png" style="max-width: 200%;"></div>
                    <div class="foto-box">
                        <?php if(!empty($user['foto_perfil'])): ?>
                            <img src="../perfil/img/<?= rawurlencode((string) $user['foto_perfil']) ?>" style="max-width: 70%; object-fit: cover;">
                        <?php else: ?>
                            <span style="font-size: 12px; color: #ccc;">FOTO</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="barra-titulo">Crachá Funcional<?php if (count($paginas_credenciais) > 1): ?> - Página <?= $paginaIndex + 1 ?><?php endif; ?></div>
                
                <div class="info-container">
                    <div class="campo-info"><strong>Nome Completo</strong><span><?= escaparCredencial(mb_strtoupper($user['nome_completo'])) ?></span></div>
                    <div style="display: flex; gap: 6px;">
                        <div class="campo-info" style="flex: 1;"><strong>Matrícula</strong><span><?= escaparCredencial($user['matricula']) ?></span></div>
                        <div class="campo-info" style="flex: 1;"><strong>Setor</strong><span><?= escaparCredencial(mb_strtoupper($user['setor'])) ?></span></div>
                    </div>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <div class="campo-info" style="flex: 1;"><strong>Função</strong><span><?= escaparCredencial(mb_strtoupper($user['funcao'] ?? '---')) ?></span></div>
                        <?php $corAso = getCorStatus($dados_extras['aso']); ?>
                        <div class="status-badge" style="color: <?= escaparCredencial($corAso) ?>; border: 1px solid <?= escaparCredencial($corAso) ?>;">
                            <strong>VENCIMENTO ASO</strong>
                            <span><?= escaparCredencial($dados_extras['aso']) ?></span>
                        </div>
                    </div>
                </div>

                <div class="secao-titulo">Autorizações</div>
                
                <div class="grid-treinos">
                    <?php foreach ($pagina['frente'] as $item): ?>
                        <div class="item-treino" style="border-color: <?= escaparCredencial($item['cor']) ?>;">
                            <div class="treino-icon">
                                <?php if($item['icone']): ?><img src="../img/<?= rawurlencode((string) $item['icone']) ?>"><?php endif; ?>
                            </div>
                            <div class="treino-nome"><?= escaparCredencial($item['nome']) ?></div>
                            <div class="treino-val" title="<?= $item['adicional'] ? 'Treinamento Adicional, sem validade' : 'Validade do treinamento' ?>" style="color: <?= escaparCredencial($item['cor']) ?>;">
                                <?= escaparCredencial($item['validade']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="cartao">
                <div class="furo-cordao"></div><br><br>
                <div class="secao-titulo" style="background: #444;">Treinamentos Adicionais</div>
                
                <div class="grid-treinos">
                    <?php if (empty($pagina['verso'])): ?>
                        <div style="text-align: center; color: #ccc; margin-top: 20px; font-size: 12px;">Nenhum treinamento adicional habilitado.</div>
                    <?php else: ?>
                        <?php foreach ($pagina['verso'] as $item): ?>
                            <div class="item-treino" style="border-color: <?= escaparCredencial($item['cor']) ?>;">
                                <div class="treino-icon">
                                    <?php if($item['icone']): ?><img src="../img/<?= rawurlencode((string) $item['icone']) ?>"><?php endif; ?>
                                </div>
                                <div class="treino-nome"><?= escaparCredencial($item['nome']) ?></div>
                                <div class="treino-val" title="<?= $item['adicional'] ? 'Treinamento Adicional, sem validade' : 'Validade do treinamento' ?>" style="color: <?= escaparCredencial($item['cor']) ?>;">
                                    <?= escaparCredencial($item['validade']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="footer-emergencia">RAMAIS DE EMERGÊNCIA</div>
                <div style="text-align: center; font-size: 10px; padding: 8px; background: #f8f9fa; line-height: 1.4;">
                    <strong>SESMT Itaminas: (31) 99539-2538</strong><br>
                    Portaria: 200 | Ambulatório: 202
                </div>
                <div class="footer-emergencia">Contato SSO Plus Mineral</div>
                <div style="text-align: center; font-size: 10px; padding: 8px; background: #f8f9fa; line-height: 1.4;">
                    <strong>(16) 99111-6040</strong>
                </div>
                
                <div style="text-align: center; padding: 25px; margin-top: auto;">
                    <div style="border-top: 1px solid #000; width: 80%; margin: 0 auto; font-size: 9px; font-weight: bold; padding-top: 5px; text-transform: uppercase;">
                        Responsável Técnico SSMA Plus Mineral
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

</body>
</html>