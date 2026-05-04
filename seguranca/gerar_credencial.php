<?php
require_once('../auth.php');
require_once(__DIR__ . '/../../config.php');

$matricula = $_GET['matricula'] ?? '';

// 1. BUSCA DADOS BÁSICOS DO COLABORADOR
$sql_user = "SELECT * FROM usuarios WHERE matricula = ? LIMIT 1";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("s", $matricula);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) { die("Colaborador não encontrado."); }

// 2. CONFIGURAÇÃO DE ÍCONES
$icones_map = [
    "NR 01 - Integração ao Ambiente da Mineração" => "nr01-06-22.png", "NR 06 - Equipamentos de Proteção (EPI)" => "nr01-06-22.png", "NR 10 - Segurança em Eletricidade" => "nr10.png",
    "NR 11 - Transporte e Movimentação" => "nr11.png", "NR 12 - Máquinas e Equip. - TCM / básico" => "12.png", "NR 22 - Segurança na Mineração" => "nr01-06-22.png",
    "NR 12 - Ferramentas Eletroportáteis - Parafusadeira" => "parafusadeira.png", "NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira" => "esmeril.png",
    "NR 34 - Trabalho a Quente" => "nr34.png", "NR 35 - Trabalho em Altura" => "nr35.png", "PAE" => "pae.png",
    "Bloqueio Energia" => "bloqueio.png", "Direção Defensiva" => "direcao.png",
    "Ferramental" => "ferramentas.png", "Materiais Perigosos" => "materiais.png", 
    "Brigada" => "brigada.png", "Política de Trânsito" => "logo_itaminas.png"
];

// 3. FUNÇÕES DE APOIO
function getCorStatus($data_br) {
    if (empty($data_br) || $data_br == '___/___/___') return '#ddd';
    $partes = explode('/', $data_br);
    if(count($partes) < 3) return '#ddd';
    
    $data_venc = strtotime($partes[2].'-'.$partes[1].'-'.$partes[0]);
    $hoje = strtotime(date('Y-m-d'));
    $trinta_dias = strtotime('+30 days', $hoje);

    if ($data_venc < $hoje) return '#d00'; // Vencido
    if ($data_venc <= $trinta_dias) return '#ffc107'; // Alerta
    return '#004085'; // OK
}

// 4. BUSCA TREINAMENTOS NO BANCO DE DADOS
$sql_treinos = "SELECT nome_treinamento, data_vencimento, cnh_categoria FROM seguranca_treinamentos 
                WHERE matricula = ? AND data_vencimento >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)"; 
$stmt_t = $conn->prepare($sql_treinos);
$stmt_t->bind_param("s", $matricula);
$stmt_t->execute();
$res_t = $stmt_t->get_result();

$treinos_ativos = [];
$dados_extras = ['aso' => '___/___/___', 'cnh_cat' => 'N/A'];

while($t = $res_t->fetch_assoc()) {
    $nome_formatado = trim($t['nome_treinamento']);
    $data_formatada = date('d/m/Y', strtotime($t['data_vencimento']));
    
    // Alimenta a lista de treinos ativos
    $treinos_ativos[$nome_formatado] = $data_formatada;
    
    // Captura dados de ASO e CNH
    if (strpos(strtoupper($nome_formatado), 'ASO') !== false) {
        $dados_extras['aso'] = $data_formatada;
        $dados_extras['cnh_cat'] = !empty($t['cnh_categoria']) ? $t['cnh_categoria'] : 'N/A';
    }
}

// 5. PROCESSAMENTO DA FILA ÚNICA (Frente e Verso)
$todos_possiveis = ["NR 01 - Integração ao Ambiente da Mineração", "NR 06 - Equipamentos de Proteção (EPI)", "NR 10 - Segurança em Eletricidade", "NR 11 - Transporte e Movimentação", "NR 12 - Máquinas e Equip. - TCM / básico", "NR 12 - Ferramentas Eletroportáteis - Parafusadeira", "NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira", "NR 22 - Segurança na Mineração", "NR 34 - Trabalho a Quente", "NR 35 - Trabalho em Altura", "Direção Defensiva", "Política de Trânsito", "Materiais Perigosos", "Brigada", "Bloqueio Energia", "Ferramental"];

$treinos_habilitados = [];
foreach ($todos_possiveis as $nome) {
    if (isset($treinos_ativos[$nome])) {
        $val = $treinos_ativos[$nome];
        $treinos_habilitados[] = [
            'nome' => $nome,
            'validade' => $val,
            'icone' => $icones_map[$nome] ?? "",
            'cor' => getCorStatus($val)
        ];
    }
}

// Separação dinâmica: 5 para a frente, o restante para o verso
$limite_frente = 6;
$treinos_frente = array_slice($treinos_habilitados, 0, $limite_frente);
$treinos_verso = array_slice($treinos_habilitados, $limite_frente);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Crachá Digital - <?= $user['nome_completo'] ?></title>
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
    
    .container-credenciais { 
        display: flex; 
        flex-wrap: wrap; 
        gap: 40px; 
        justify-content: center; 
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

    .furo-cordao {
        width: 120px;           
        height: 12px;          
        background-color: #fff; /* Alterado para branco para parecer vazado */
        border: 1px dashed #999; 
        border-radius: 20px;   
        position: absolute;
        top: 15px;             
        left: 50%;
        transform: translateX(-50%); 
        z-index: 10; /* Garante que fique acima de logos */
    }
    .header-logos { 
        display: flex; 
        height: 100px; 
        border-bottom: 3px solid #004085; 
    }
    
    .logo-box { 
        flex: 1; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        padding: 8px; 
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
        .btn-imprimir { 
            display: none; 
        } 
        
        /* Remove o fundo cinza e paddings do body */
        body { 
            background: none; 
            padding: 0; 
            margin: 0;
        } 
        
        /* Ajusta o container para exibir LADO A LADO */
        .container-credenciais { 
            display: flex !important; 
            flex-direction: row !important; 
            flex-wrap: nowrap !important;
            gap: 15px; /* Pequeno espaço entre frente e verso para o corte */
            justify-content: center;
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

<div style="text-align: center; margin-bottom: 20px;">
    <button class="btn-imprimir" onclick="window.print()" style="background: #198754; color: white; padding: 12px 30px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold;">IMPRIMIR CREDENCIAL</button>
</div>

<div class="container-credenciais">
    
    <div class="cartao">
        <div class="furo-cordao"></div><br>
        <div class="header-logos">
            <div></div>
            <div class="logo-box"><img src="../img/logo_itaminas.png" style="max-width: 90%;"></div>
            <div class="logo-box"><img src="../img/logo_plus.png" style="max-width: 100%;"></div>
            <div class="foto-box">
                <?php if(!empty($user['foto_perfil'])): ?>
                    <img src="../img/<?= $user['foto_perfil'] ?>" style="max-width: 70%; object-fit: cover;">
                <?php else: ?>
                    <span style="font-size: 12px; color: #ccc;">FOTO</span>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="barra-titulo">Crachá Funcional</div>
        
        <div class="info-container">
            <div class="campo-info"><strong>Nome Completo</strong><span><?= mb_strtoupper($user['nome_completo']) ?></span></div>
            <div style="display: flex; gap: 6px;">
                <div class="campo-info" style="flex: 1;"><strong>Matrícula</strong><span><?= $user['matricula'] ?></span></div>
                <div class="campo-info" style="flex: 1;"><strong>Setor</strong><span><?= mb_strtoupper($user['setor']) ?></span></div>
            </div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <div class="campo-info" style="flex: 1;"><strong>Função</strong><span><?= mb_strtoupper($user['funcao'] ?? '---') ?></span></div>
                <?php $corAso = getCorStatus($dados_extras['aso']); ?>
                <div class="status-badge" style="color: <?= $corAso ?>; border: 1px solid <?= $corAso ?>;">
                    <strong>VENCIMENTO ASO</strong>
                    <span><?= $dados_extras['aso'] ?></span>
                </div>
            </div>
        </div>

        <div class="secao-titulo">Autorizações</div>
        
        <div class="grid-treinos">
            <?php foreach ($treinos_frente as $item): ?>
                <div class="item-treino" style="border-color: <?= $item['cor'] ?>;">
                    <div class="treino-icon">
                        <?php if($item['icone']): ?><img src="../img/<?= $item['icone'] ?>"><?php endif; ?>
                    </div>
                    <div class="treino-nome"><?= $item['nome'] ?></div>
                    <div class="treino-val" style="color: <?= $item['cor'] ?>;">
                        <?= $item['validade'] ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="cartao">
        <div class="furo-cordao"></div><br><br>
        <div class="secao-titulo" style="background: #444;">Treinamentos Adicionais</div>
        
        <div class="grid-treinos">
            <?php if (empty($treinos_verso)): ?>
                <div style="text-align: center; color: #ccc; margin-top: 20px; font-size: 12px;">Nenhum treinamento adicional habilitado.</div>
            <?php else: ?>
                <?php foreach ($treinos_verso as $item): ?>
                    <div class="item-treino" style="border-color: <?= $item['cor'] ?>;">
                        <div class="treino-icon">
                            <?php if($item['icone']): ?><img src="../img/<?= $item['icone'] ?>"><?php endif; ?>
                        </div>
                        <div class="treino-nome"><?= $item['nome'] ?></div>
                        <div class="treino-val" style="color: <?= $item['cor'] ?>;">
                            <?= $item['validade'] ?>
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

</body>
</html>