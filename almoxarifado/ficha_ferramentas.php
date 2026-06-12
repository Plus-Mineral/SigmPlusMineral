<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$matricula = $_GET['matricula'] ?? null;
$funcionario = null;
$retiradas = [];
$hashes_autenticacao = [];

if ($matricula) {
    $stmt_f = $conn->prepare("SELECT * FROM usuarios WHERE matricula = ?");
    $stmt_f->bind_param("s", $matricula);
    $stmt_f->execute();
    $funcionario = $stmt_f->get_result()->fetch_assoc();

    if ($funcionario) {
        // SQL ATUALIZADO: Adicionado m.tamanho e m.observacao
        $sql = "SELECT m.id, m.data_movimento, m.data_previsao_devolucao, m.data_devolucao, m.quantidade, 
                       m.tamanho, m.observacao,
                       m.assinatura_digital, m.status_assinatura, m.data_assinatura_usuario, m.ip_assinatura,
                       p.nome, p.codigo_patrimonio, p.unidade_medida 
                FROM almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON m.produto_id = p.id
                WHERE m.usuario_matricula = ? 
                AND m.tipo = 'Saida' 
                AND p.local_setor = 'Ferramentas'
                ORDER BY m.data_movimento DESC";
                        
        $stmt_e = $conn->prepare($sql);
        $stmt_e->bind_param("s", $matricula);
        $stmt_e->execute();
        $result = $stmt_e->get_result();
        
        while($row = $result->fetch_assoc()){
            $retiradas[] = $row;
            if(($row['status_assinatura'] ?? '') == 'assinado'){
                $hashes_autenticacao[] = $row;
            }
        }
    }
}

$dominio = "www.sigmplusmineral.com.br"; 

$url_validacao = "http://" . $dominio . "/seguranca/validar_ferramenta.php?matricula=" . urlencode($matricula ?? '');
$qr_code_url = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($url_validacao);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Retirada de Ferramentas | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', sans-serif; }
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; }
            .ficha-container { box-shadow: none !important; border: none !important; width: 100% !important; margin: 0; padding: 10px; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
        .ficha-container { background: white; max-width: 1050px; margin: 20px auto; border: 1px solid #ddd; padding: 30px; border-radius: 8px; }
        .table-ferramentas th { 
            font-size: 9px; 
            background-color: #222 !important; 
            color: white !important; 
            text-transform: uppercase; 
            text-align: center;
            vertical-align: middle;
            border: 1px solid #333 !important;
        }
        .table-ferramentas td { font-size: 10px; vertical-align: middle; border: 1px solid #dee2e6 !important; height: 45px; }
        .termo-ferramenta { font-size: 10px; text-align: justify; border: 1px solid #000; padding: 10px; line-height: 1.4; background: #f9f9f9; }
        .signature-box { border-bottom: 2px solid #000; width: 250px; margin-bottom: 5px; }
        
        
        /* Estilo para a linha do log */
    .log-item-row {
        font-size: 7px;
        border-bottom: 1px solid #f0f0f0;
        padding: 2px 0;
        word-break: break-all; /* Garante que o Hash longo não quebre o layout */
    }

    /* Regras de Impressão */
    @media print {
        .log-item-row {
            page-break-inside: avoid; /* Impede que uma linha de log seja cortada entre duas páginas */
        }
        
        .log-container {
            page-break-before: auto;
        }
        
        /* Se o log for muito grande, ele empurra o QR Code e assinaturas para a próxima página de forma fluida */
        .autenticacao-footer {
            page-break-inside: auto;
        }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container my-4 no-print">
    <div class="card shadow-sm border-0">
        <div class="card-body d-flex justify-content-between align-items-center bg-light">
            <a href="almoxarifado_dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
            <form method="GET" class="d-flex flex-grow-1 mx-4">
                <input type="text" name="matricula" class="form-control form-control-sm me-2" placeholder="Matrícula..." value="<?= htmlspecialchars($matricula ?? '') ?>">
                <button type="submit" class="btn btn-primary btn-sm">Buscar</button>
            </form>
            <button onclick="window.print()" class="btn btn-dark btn-sm"><i class="bi bi-printer"></i> Imprimir Ficha</button>
        </div>
    </div>
</div>

<?php if ($funcionario): ?>
<div class="ficha-container shadow-sm">
    <table class="table table-bordered mb-3 align-middle">
        <tr>
            <td style="width: 25%; background-color: #f2ede4; text-align: center; border-bottom: 2px solid #000;">
                    <img src="../img/logo_plus.png" height="60">
                </td>
            <td class="text-center" style="border-bottom: 2px solid #000;">
                <h5 class="fw-bold mb-0">CONTROLE DE CAUTELA E RETIRADA DE FERRAMENTAS</h5>
            </td>
        </tr>
    </table>

    <table class="table table-bordered align-middle mb-3">
        <tr>
            <td class="bg-light small fw-bold" style="width: 70%; font-size: 9px;">NOME COMPLETO DO COLABORADOR</td>
            <td class="bg-light small fw-bold" style="font-size: 9px;">MATRÍCULA</td>
        </tr>
        <tr>
            <td class="fw-bold text-uppercase"><?= htmlspecialchars($funcionario['nome_completo']) ?></td>
            <td class="fw-bold"><?= htmlspecialchars($funcionario['matricula']) ?></td>
        </tr>
    </table>

    <table class="table table-sm table-bordered table-ferramentas text-center align-middle mb-3">
        <thead>
            <tr>
                <th width="12%">Patrimônio</th>
                <th width="25%" class="text-start ps-2">Descrição da Ferramenta</th>
                <th width="10%">Tamanho</th>
                <th width="5%">Qtd</th>
                <th width="10%">Saída</th>
                <th width="10%">Devolução</th>
                <th width="15%">Observações</th>
                <th width="13%">Assinatura</th>
            </tr>
        </thead>
        <tbody>
            <?php if(count($retiradas) > 0): foreach($retiradas as $item): ?>
            <tr>
                <td class="fw-bold"><?= $item['codigo_patrimonio'] ?? 'N/A' ?></td>
                <td class="text-start ps-2 fw-bold"><?= htmlspecialchars($item['nome']) ?></td>
                <td><?= htmlspecialchars($item['tamanho'] ?: '---') ?></td>
                <td class="fw-bold"><?= $item['quantidade'] ?></td>
                <td><?= date('d/m/Y', strtotime($item['data_movimento'])) ?></td>
                <td class="fw-bold text-success">
                <?= (!empty($item['data_devolucao']) && $item['data_devolucao'] != '0000-00-00') ? date('d/m/Y', strtotime($item['data_devolucao'] ?? '')) : '---' ?>
            </td>
                <td class="small text-muted" style="font-size: 9px;"><?= htmlspecialchars($item['observacao'] ?: '') ?></td>
                <td style="background-color: #fafafa; padding: 0 !important;">
                    <?php if ($item['status_assinatura'] == 'assinado'): ?>
                        <?php if(!empty($funcionario['assinatura_imagem'])): ?>
                            <img src="<?= $funcionario['assinatura_imagem'] ?>" style="max-height: 40px; width: auto; mix-blend-mode: multiply;">
                        <?php else: ?>
                            <span class="text-success fw-bold" style="font-size: 8px;">AUTENTICADO</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="8" class="p-4 text-muted">Nenhuma ferramenta vinculada.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="termo-ferramenta mb-4">
        <strong>TERMO DE RESPONSABILIDADE:</strong> Declaro assumir total responsabilidade por extravio ou danos verificados após a retirada do equipamento; neste caso, comunicarei ao departamento responsável e providenciarei o reparo ou reposição do item retirado em 30 dias a contar da data prevista para devolução. Afirmo ter verificado que o(s) equipamento(s) encontrava(m)-se em perfeitas condições de uso.
    </div>

    <div class="row align-items-end mt-5">
        <div class="col-8">
            <div class="d-flex justify-content-around mb-4">
                <div class="text-center">
                    <div class="signature-box mx-auto"></div>
                    <small class="fw-bold">Assinatura do Solicitante</small>
                </div>
                <div class="text-center">
                    <div class="signature-box mx-auto"></div>
                    <small class="fw-bold">Conferência (Almoxarifado)</small>
                </div>
            </div>

        </div>

        <div class="col-4 text-center border-start">
            <img src="<?= $qr_code_url ?>" style="width: 90px;" class="mb-2">
            <p class="mb-1 fw-bold" style="font-size: 9px;">VALIDAR AUTENTICIDADE</p>
            <p style="font-size: 7px;" class="text-muted">Escaneie para validar a posse oficial e o status de devolução.</p>
        </div>
    </div>
    
    
    <div class="mt-4 border-top pt-2">
    <p class="fw-bold mb-1 text-muted" style="font-size: 8px;">LOG DE AUTENTICAÇÃO DIGITAL (HISTÓRICO COMPLETO):</p>
    
    <div class="log-container">
        <?php if(empty($hashes_autenticacao)): ?>
            <small class="text-muted" style="font-size: 7px;">Nenhuma assinatura digital registrada.</small>
        <?php else: foreach($hashes_autenticacao as $auth): ?>
            <div class="log-item-row text-muted">
                <i class="bi bi-fingerprint text-success"></i> 
                <strong><?= htmlspecialchars($auth['nome']) ?></strong> | 
                Hash: <span class="text-dark"><?= hash('sha256', $auth['id'] . $auth['data_assinatura_usuario']) ?></span> | 
                Data: <?= date('d/m/Y H:i', strtotime($auth['data_assinatura_usuario'])) ?> | 
                IP: <?= $auth['ip_assinatura'] ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
    
    <div class="col-4 text-center border-start">
            <img src="<?= $qr_code_url ?>" style="width: 90px;" class="mb-2">
            <p class="mb-1 fw-bold" style="font-size: 9px;">VALIDAR AUTENTICIDADE</p>
            <p style="font-size: 7px;" class="text-muted">Escaneie para validar a posse oficial e o status de devolução.</p>
        </div>
</div>
</div>
<?php endif; ?>
<script>
    // Função para alterar o título dinamicamente antes da impressão
    window.onbeforeprint = function() {
        <?php if ($funcionario): ?>
            // Define o nome do arquivo para o PDF
            document.title = "FICHA FERRAMENTARIA - <?= addslashes(mb_strtoupper($funcionario['nome_completo'])) ?>";
        <?php endif; ?>
    };

    // Opcional: Voltar o título original após imprimir/gerar PDF
    window.onafterprint = function() {
        document.title = "Ficha de Ferramentas | Plus Mineral";
    };
</script>

</body>
</html>
