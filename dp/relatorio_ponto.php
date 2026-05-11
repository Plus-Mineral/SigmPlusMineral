<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once('../cfg/function_ponto.php');

$user_id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$mes_ref = sanitizeInput($_GET['mes'] ?? '');

// Validação básica
if (!$user_id || empty($mes_ref)) {
    die('Parâmetros inválidos.');
}

// Dados do Funcionário
$stmt = $conn->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    die('Usuário não encontrado.');
}

$totais = [
    'trabalhadas' => 0,
    'extras' => 0,
    'noturnas' => 0
];

// Durante o loop de renderização da tabela do relatório:
$dados_dia = processarCalculoPonto($p, $funcionario['turno']);
if ($dados_dia) {
    $totais['trabalhadas'] += $dados_dia['trabalhadas'];
    $totais['extras']      += $dados_dia['extras'];
    $totais['noturnas']    += $dados_dia['noturnas'];
}
// Dias do mês
$qtd_dias = cal_days_in_month(CAL_GREGORIAN, date('m', strtotime($mes_ref)), date('Y', strtotime($mes_ref)));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Espelho de Ponto - <?= $user['nome_completo'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* CONFIGURAÇÃO PARA FOLHA A4 */
        @page {
            size: A4;
            margin: 1.5cm;
        }

        body { 
            background-color: #f0f0f0; 
            font-family: Arial, sans-serif;
            font-size: 11px;
        }

        .folha-a4 {
            background: white;
            width: 21cm;
            min-height: 29.7cm;
            margin: 0.5cm auto;
            padding: 1.5cm;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            position: relative;
        }

        /* Estilo da Tabela */
        .table-ponto { border: 1px solid #000 !important; }
        .table-ponto th { background-color: #f2f2f2 !important; border: 1px solid #000 !important; text-transform: uppercase; font-size: 10px; }
        .table-ponto td { border: 1px solid #000 !important; padding: 3px !important; }

        .header-logo { border-bottom: 2px solid #000; margin-bottom: 15px; padding-bottom: 10px; }
        
        /* Assinaturas no rodapé da página */
        .footer-assinaturas {
            margin-top: 50px;
            display: flex;
            justify-content: space-around;
        }
        
        .campo-assinatura {
            border-top: 1px solid #000;
            width: 200px;
            text-align: center;
            padding-top: 5px;
            font-size: 10px;
        }

        /* REGRAS DE IMPRESSÃO */
        @media print {
            body { background: none; padding: 0; }
            .folha-a4 { 
                margin: 0; 
                box-shadow: none; 
                width: 100%;
            }
            .no-print { display: none; }
        }
    </style>
</head>
<body>

<div class="no-print text-center py-3">
    <button onclick="window.print()" class="btn btn-primary btn-lg">
        <i class="bi bi-printer"></i> IMPRIMIR AGORA (A4)
    </button>
    <p class="text-muted small mt-2">Certifique-se que o destino de impressão é "Salvar como PDF" ou sua Impressora A4.</p>
</div>

<div class="folha-a4">
    <div class="header-logo d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold mb-0">PLUS MINERAL LTDA</h5>
            <p class="mb-0">CNPJ: 00.000.000/0000-00</p>
        </div>
        <div class="text-end">
            <h6 class="mb-0">REGISTRO INDIVIDUAL DE PONTO</h6>
            <p class="mb-0">Mês/Ano: <strong><?= date('m/Y', strtotime($mes_ref)) ?></strong></p>
        </div>
    </div>

    <div class="row mb-3">
        <div class="col-6"><strong>Nome:</strong> <?= $user['nome_completo'] ?></div>
        <div class="col-3"><strong>Matrícula:</strong> <?= $user['matricula'] ?></div>
        <div class="col-3 text-end"><strong>Turno:</strong> <?= $user['turno'] ?></div>
        <div class="col-12"><strong>Função:</strong> <?= $user['funcao'] ?></div>
    </div>

    <table class="table table-ponto text-center">
        <thead>
            <tr>
                <th width="15%">Data</th>
                <th>Entrada</th>
                <th width="15%">Intervalo</th>
                <th>Saída</th>
                <th>Ajuste/HE</th>
                <th>Total Dia</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $total_minutos_mes = 0;
            for($d=1; $d<=$qtd_dias; $d++): 
                $data_loop = $mes_ref . "-" . str_pad($d, 2, '0', STR_PAD_LEFT);
                $dia_semana = date('N', strtotime($data_loop)); // 1 (seg) a 7 (dom)
                
                $stmt_p = $conn->prepare("SELECT * FROM registro_ponto WHERE usuario_id = ? AND data_registro = ?");
                $stmt_p->bind_param("is", $user_id, $data_loop);
                $stmt_p->execute();
                $p = $stmt_p->get_result()->fetch_assoc();
                
                $h_sistema = 0;
                if($p && $p['entrada_1'] && $p['saida_2']) {
                    $e1 = new DateTime($p['entrada_1']);
                    $s2 = new DateTime($p['saida_2']);
                    $dif = $e1->diff($s2);
                    // Calcula total em minutos e subtrai 60min do almoço
                    $minutos = ($dif->h * 60 + $dif->i) - 60;
                    $h_sistema = $minutos > 0 ? $minutos / 60 : 0;
                }

                $ajuste = $p['ajuste_manual'] ?? 0;
                $saldo_dia = $h_sistema + $ajuste;
                $total_minutos_mes += ($saldo_dia * 60);

                // Formatação visual para Finais de Semana
                $bg_row = ($dia_semana >= 6) ? 'style="background-color: #f9f9f9;"' : '';
            ?>
            <tr <?= $bg_row ?>>
    <td style="font-size: 10px;">
        <?= date('d/m', strtotime($data_loop)) ?> 
        <small>(<?= strtr(date('D', strtotime($data_loop)), ['Sun'=>'Dom','Mon'=>'Seg','Tue'=>'Ter','Wed'=>'Qua','Thu'=>'Qui','Fri'=>'Sex','Sat'=>'Sab']) ?>)</small>
    </td>

    <td><?= (isset($p['entrada_1']) && $p['entrada_1']) ? substr($p['entrada_1'], 0, 5) : '--:--' ?></td>

    <td class="text-muted" style="font-size: 9px; font-style: italic;">1h P.A.</td>

    <td><?= (isset($p['saida_2']) && $p['saida_2']) ? substr($p['saida_2'], 0, 5) : '--:--' ?></td>

    <td class="<?= $ajuste < 0 ? 'text-danger' : 'text-primary' ?>">
        <?= $ajuste != 0 ? ($ajuste > 0 ? '+' : '') . number_format($ajuste, 2) : '-' ?>
    </td>

    <td class="fw-bold <?= $saldo_dia < 0 ? 'text-danger' : '' ?>">
        <?php 
            if ($saldo_dia != 0) {
                echo number_format($saldo_dia, 2) . 'h';
            } else {
                echo ($dia_semana >= 6) ? '-' : '0.00h'; 
            }
        ?>
    </td>

    <td style="border-left: 1px dashed #ccc; width: 80px;"></td>
</tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <div class="row mt-2">
        <div class="col-12 text-end">
            <div class="p-2 border bg-light d-inline-block">
                <strong>TOTAL DE HORAS TRABALHADAS NO PERÍODO: </strong>
                <span class="fs-5 ms-2"><?= floor($total_minutos_mes / 60) . ":" . str_pad(($total_minutos_mes % 60), 2, '0', STR_PAD_LEFT) ?>h</span>
            </div>
        </div>
    </div>

    <p class="small mt-3" style="font-size: 9px; text-align: justify;">
        Declaro que as informações constantes neste espelho de ponto são a expressão da verdade, estando em conformidade com os horários por mim praticados. 
        Estou ciente que o intervalo intrajornada de 1 (uma) hora é pré-assinalado conforme autoriza o Art. 74, § 2º da CLT.
    </p>

    <div class="footer-assinaturas">
        <div class="campo-assinatura">
            <strong><?= $user['nome_completo'] ?></strong><br>
            Colaborador
        </div>
        <div class="campo-assinatura">
            <strong>PLUS MINERAL</strong><br>
            Gestor Responsável
        </div>
    </div>
</div>

</body>
</html>