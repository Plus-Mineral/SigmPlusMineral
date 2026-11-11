<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function ensureColumnExists($conn, $table, $column, $definition) {
    $tableEsc = $conn->real_escape_string($table);
    $columnEsc = $conn->real_escape_string($column);
    $check = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$columnEsc}'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE `{$tableEsc}` ADD COLUMN {$definition}");
    }
}

$matricula = $_GET['matricula'] ?? null;
// --- NOVOS FILTROS DE DATA ---
$data_inicio = $_GET['data_inicio'] ?? date('Y-01-01'); // Padrão: início do ano atual
$data_fim    = $_GET['data_fim'] ?? date('Y-m-d');      // Padrão: hoje
// Novo filtro: Definir se imprime tudo ou só da tabela para baixo
$apenas_tabela = isset($_GET['apenas_tabela']);

$funcionario = null;
$entregas = [];
$hashes_autenticacao = [];
$historico_cargos = [];
$usar_cargo_a_partir_data = isset($_GET['usar_cargo_a_partir_data']);

$conn->query("CREATE TABLE IF NOT EXISTS usuarios_cargos_historico (
    id INT NOT NULL AUTO_INCREMENT,
    usuario_id INT NOT NULL,
    cargo_anterior VARCHAR(100) DEFAULT NULL,
    cargo_novo VARCHAR(100) NOT NULL,
    setor_anterior VARCHAR(100) DEFAULT NULL,
    setor_novo VARCHAR(100) DEFAULT NULL,
    data_mudanca DATE NOT NULL,
    observacao VARCHAR(255) DEFAULT NULL,
    data_cadastro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_usuarios_cargos_historico_usuario (usuario_id),
    CONSTRAINT fk_usuarios_cargos_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
ensureColumnExists($conn, 'usuarios', 'cargo_anterior', '`cargo_anterior` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL');
ensureColumnExists($conn, 'usuarios', 'data_ultima_mudanca_cargo', '`data_ultima_mudanca_cargo` DATE DEFAULT NULL');
ensureColumnExists($conn, 'usuarios', 'setor_anterior', '`setor_anterior` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL');

if ($matricula) {
    // 1. Busca os dados do funcionário com setor do grupo
    $stmt_f = $conn->prepare("
        SELECT u.*,
               sg.nome   AS grupo_nome,
               sg.ges_numero AS grupo_ges_numero
        FROM usuarios u
        LEFT JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
        LEFT JOIN setores_grupos sg    ON sg.id = cg.grupo_id
        WHERE u.matricula = ?
        LIMIT 1
    ");
    $stmt_f->bind_param("s", $matricula);
    $stmt_f->execute();
    $funcionario = $stmt_f->get_result()->fetch_assoc();

    if ($funcionario) {
        $stmt_hist = $conn->prepare("SELECT cargo_anterior, cargo_novo, setor_anterior, setor_novo, data_mudanca, observacao FROM usuarios_cargos_historico WHERE usuario_id = ? ORDER BY data_mudanca ASC");
        $stmt_hist->bind_param("i", $funcionario['id']);
        $stmt_hist->execute();
        $historico_cargos = $stmt_hist->get_result()->fetch_all(MYSQLI_ASSOC);

        // 2. Busca as movimentações de SAÍDA filtrando pelo setor correto (local_setor)
        $sql = "SELECT m.id, m.data_movimento, m.data_devolucao, m.data_validade_epi, m.quantidade, m.tamanho, 
                       m.codigo_ca, 
                       m.assinatura_digital, m.status_assinatura, m.data_assinatura_usuario, m.ip_assinatura,
                       p.nome, p.unidade_medida 
                FROM almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON m.produto_id = p.id
                WHERE m.usuario_matricula = ? 
                AND m.tipo = 'Saida'
                AND p.local_setor = 'Segurança do Trabalho'
                AND (
                    DATE(m.data_movimento) BETWEEN ? AND ?
                    OR (m.data_devolucao IS NOT NULL AND DATE(m.data_devolucao) BETWEEN ? AND ?)
                )
                ORDER BY m.data_movimento ASC"; 
                    
        $stmt_e = $conn->prepare($sql);
        $stmt_e->bind_param("sssss", $matricula, $data_inicio, $data_fim, $data_inicio, $data_fim);
        $stmt_e->execute();
        $entregas_result = $stmt_e->get_result();
        
        while($row = $entregas_result->fetch_assoc()){
            $entregas[] = $row;
            if(($row['status_assinatura'] ?? '') == 'assinado'){
                $hashes_autenticacao[] = $row;
            }
        }
    }
}

// Endereço de validação e QR Code
$dominio = "www.sigmplusmineral.com.br"; 
// Altere para:
$url_validacao = "http://" . $dominio . "/seguranca/validar_epi.php?matricula=" . urlencode($matricula ?? '');
$qr_code_url = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($url_validacao);

$cargo_efetivo = $funcionario['funcao'] ?? 'Não Informado';

// Setor: busca no grupo de setor (setores_grupos); fallback para campo setor do usuário
if (!empty($funcionario['grupo_nome'])) {
    $setor_efetivo = 'GES ' . $funcionario['grupo_ges_numero'] . ' - ' . $funcionario['grupo_nome'];
} else {
    $setor_efetivo = $funcionario['setor'] ?? 'Não Informado';
}

if ($usar_cargo_a_partir_data && $funcionario) {
    foreach (array_reverse($historico_cargos) as $mudanca) {
        if (!empty($mudanca['data_mudanca']) && $mudanca['data_mudanca'] <= $data_inicio) {
            $cargo_efetivo = $mudanca['cargo_novo'] ?? $cargo_efetivo;
            // Mantém o setor do grupo; só substitui se o histórico tiver setor_novo preenchido
            if (!empty($mudanca['setor_novo'])) {
                $setor_efetivo = $mudanca['setor_novo'];
            }
            break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Ficha de EPI | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    /* Configurações Gerais da Tela */
    body { 
        background-color: #f4f7f6; 
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
        color: #333;
    }

    .ficha-container { 
        background: white; 
        max-width: 1050px; 
        margin: 10px auto; 
        border: 1px solid #ddd; 
        position: relative; 
        border-radius: 4px; 
        padding: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    }

    /* Estilo das Tabelas de EPI */
    .table-epi {
        border-collapse: collapse !important;
    }

    .table-epi th { 
        font-size: 8px; 
        background-color: #222 !important; 
        color: white !important; 
        text-transform: uppercase; 
        text-align: center;
        vertical-align: middle;
        letter-spacing: 0.5px;
        border: 1px solid #333 !important;
        /* Força a cor na impressão */
        print-color-adjust: exact; 
        -webkit-print-color-adjust: exact; 
    }

    .table-epi td { 
        font-size: 8px; 
        height: 40px; 
        vertical-align: middle;
        border: 1px solid #dee2e6 !important;
    }

    /* Linhas de Assinatura */
    .signature-line { 
        border-bottom: 2px solid #000; 
        width: 85%; 
        margin: 0 auto; 
    }

    /* Marcador Visual de Corte para o Usuário */
    .marcador-impressao { 
        border-top: 2px dashed #007bff; 
        color: #007bff; 
        font-size: 11px; 
        font-weight: bold;
        text-align: center; 
        margin: 25px 0; 
        padding-top: 5px;
        display: none; 
    }
    
    .no-print .marcador-impressao { 
        display: block; 
    }

    /* --- REGRAS DE IMPRESSÃO --- */
    @media print {
        /* Oculta elementos desnecessários */
        .no-print, .btn, .card, .navbar, footer { 
            display: none !important; 
        }

        /* Se o filtro estiver ativo, oculta o topo da ficha */
        .imprimir-reduzido { 
            display: none !important; 
        }

        body { 
            background: white !important; 
            margin: 0; 
            padding: 0; 
        }

        .ficha-container { 
            box-shadow: none !important; 
            border: none !important; 
            width: 100% !important; 
            max-width: 100% !important; 
            margin: 0; 
            padding: 10px; /* Pequeno respiro para a borda do papel */
        }

        /* Garante que tabelas não quebrem de forma estranha entre páginas */
        table { 
            page-break-inside: auto; 
        }
        tr { 
            page-break-inside: avoid; 
            page-break-after: auto; 
        }
        
        /* Força cores de fundo em todos os navegadores */
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
    }
     /* Estilo para a linha do log */
    .log-item-row {
        font-size: 12px;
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
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a href="almoxarifado_dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Voltar
        </a>
        <?php if ($funcionario): ?>
            <button onclick="window.print()" class="btn btn-dark btn-sm">
                <i class="bi bi-printer"></i> Imprimir Ficha
            </button>
        <?php endif; ?>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body bg-light">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="small fw-bold">Matrícula</label>
                    <input type="text" name="matricula" class="form-control form-control-sm" value="<?= htmlspecialchars($matricula ?? '') ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold">Início</label>
                    <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= $data_inicio ?>">
                </div>
                <div class="col-md-2">
                    <label class="small fw-bold">Fim</label>
                    <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= $data_fim ?>">
                </div>
                <div class="col-md-3">
                    <div class="form-check small mb-1">
                        <input class="form-check-input" type="checkbox" name="apenas_tabela" id="apenas_tabela" <?= $apenas_tabela ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="apenas_tabela">Imprimir apenas Itens e Assinatura</label>
                    </div>
                    <div class="form-check small">
                        <input class="form-check-input" type="checkbox" name="usar_cargo_a_partir_data" id="usar_cargo_a_partir_data" <?= $usar_cargo_a_partir_data ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="usar_cargo_a_partir_data">Usar cargo vigente a partir da data inicial</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100">Gerar Relatório</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($funcionario): ?>
<div class="ficha-container p-4 shadow-sm">
    
    <div class="<?= $apenas_tabela ? 'imprimir-reduzido' : '' ?>">
        <table class="table table-bordered mb-3 align-middle">
            <tr>
                <td style="width: 25%; background-color: #f2ede4; text-align: center; border-bottom: 2px solid #000;">
                    <img src="../img/logo_plus.png" height="60">
                </td>
                <td class="text-center" style="border-bottom: 2px solid #000;">
                    <h5 class="fw-bold mb-0">FICHA DE CONTROLE E ENTREGA DE MATERIAIS DE SEGURANÇA</h5>
                </td>
            </tr>
        </table>

        <table class="table table-bordered align-middle mb-3">
            <tr>
                <td class="bg-light small fw-bold" style="width: 50%; font-size: 9px;">CARGO/FUNÇÃO</td>
                <td class="bg-light small fw-bold" style="width: 50%; font-size: 9px;">SETOR DE TRABALHO</td>
            </tr>
            <tr>
                <td><?= htmlspecialchars($cargo_efetivo) ?></td>
                <td><?= htmlspecialchars($setor_efetivo) ?></td>
            </tr>
            <tr>
                <td class="bg-light small fw-bold" style="font-size: 9px;">NOME COMPLETO DO COLABORADOR</td>
                <td class="bg-light small fw-bold" style="font-size: 9px;">ADMISSÃO</td>
            </tr>
            <tr>
                <td class="fw-bold text-uppercase"><?= htmlspecialchars($funcionario['nome_completo']) ?></td>
                <td class="fw-bold"><?= date('d/m/Y', strtotime($funcionario['data_contratacao'])) ?></td>
            </tr>
        </table>

        
        <?php if (!empty($historico_cargos)): ?>
    <div class="mt-3 mb-3">
        <div class="fw-bold mb-2 text-uppercase text-center py-2" style="font-size: 8px; background-color: #0d6efd; color: #fff; border: 1px solid #0d6efd; border-radius: 2px;">
            HISTÓRICO DE MUDANÇAS DE CARGO
        </div>
        <div class="border rounded p-2" style="font-size: 9px; background-color: #f8f9fa; border: 1px solid #0d6efd !important;">
            <?php foreach ($historico_cargos as $mudanca): ?>
                <div class="mb-1 p-1 rounded" style="background-color: #ffffff; border-left: 3px solid #0d6efd; color: #000000; font-size: 12px;">
    <strong><?= date('d/m/Y', strtotime($mudanca['data_mudanca'])) ?></strong> — 
    <?= htmlspecialchars($mudanca['cargo_anterior'] ?: '—') ?> 
    <span style="color: #000000;">→</span> 
    <?= htmlspecialchars($mudanca['cargo_novo']) ?>

    <?php if (!empty($mudanca['observacao'])): ?>
        <div class="mt-1" style="font-size: 12px; color: #000000;">
            Obs.: <?= htmlspecialchars($mudanca['observacao']) ?>
        </div>
    <?php endif; ?>
</div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

        <div class="mb-3">
            <table class="table table-bordered mb-0">
                <tr><th class="bg-light text-center small fw-bold" style="font-size: 10px;">TERMO DE RESPONSABILIDADE</th></tr>
                <tr>
                    <td style="font-size: 8px; text-align: justify; line-height: 1.4; padding: 10px;">
                        Declaro ter recebido da <strong>Plus Mineral</strong> o material de proteção individual especificado neste documento, assumindo o compromisso de usá-lo em trabalho, 
zelando pela sua guarda e conservação e, devolvê-lo ao setor competente quando se tornar impróprio para o uso. A falta com o compromisso assumido 
poderá ser motivo de advertência, suspensão ou até demissão. Em caso de perda, extravio ou inutilização proposital do material recebido, assumo inteira 
responsabilidade pelo pagamento do seu valor, autorizando desde já o seu desconto. Recebi também orientações para utilização, conservação, restrição e 
demais informações sobre o uso de acordo com os requisitos da norma regulamentadora NR-06, portaria 3214 do Ministério do Trabalho, bem como 
conhecer os termos do Parágrafo Único do art. 158 da CLT:  
“Constitui ato faltoso do empregado a recusa injustificada:... ao uso de equipamentos de proteção individual fornecidos pela empresa”. 
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <?php if($apenas_tabela): ?>
        <div class="marcador-impressao"><i class="bi bi-scissors"></i> A IMPRESSÃO COMEÇARÁ A PARTIR DESTE PONTO</div>
    <?php endif; ?>
    
    <table class="table table-sm table-bordered table-epi text-center align-middle">
        
        <thead class="table-epi">
    <tr>
        <th colspan="7" class="text-center py-2" style="background-color: #e9e9e9 !important; color: #000 !important; font-weight: bold; border: 1px solid #000 !important; letter-spacing: 1px;">
            MOVIMENTAÇÕES REGISTRADAS NO PERÍODO DE: 
            <span style="border-bottom: 1px solid #000; padding: 0 5px;"><?= date('d/m/Y', strtotime($data_inicio)) ?></span> À 
            <span style="border-bottom: 1px solid #000; padding: 0 5px;"><?= date('d/m/Y', strtotime($data_fim)) ?></span>
        </th>
    </tr>
    <tr style="background-color: #e9e9e9 !important; color: #000 !important;">
        <th class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">DESCRIÇÃO DO MATERIAL</th>
        <th width="100" class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">CA</th>
        <th width="60" class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">QUANT.</th>
        <th width="120" class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">DATA DE ENTREGA</th>
        <th width="120" class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">DATA DE DEVOLUÇÃO</th>
        <th width="220" class="text-center" style="border: 1px solid #000 !important; font-weight: bold; vertical-align: middle;">ASSINATURA</th>
    </tr>
</thead>
        <tbody>
        <?php if(count($entregas) > 0): ?>
            <?php foreach($entregas as $row): ?>
            <tr>
                <td class="text-start ps-2 fw-bold">
                    <?= htmlspecialchars($row['nome']) ?> 
                    <?php if(!empty($row['tamanho'])): ?>
                        <small class="text-muted">[Tam: <?= htmlspecialchars($row['tamanho']) ?>]</small>
                    <?php endif; ?>
                </td>
                <td class="fw-bold"><?= htmlspecialchars($row['codigo_ca'] ?: 'N/A') ?></td>
                <td><?= $row['quantidade'] ?></td>
                <td><?= date('d/m/Y', strtotime($row['data_movimento'])) ?></td>
                
                <td>
                    <?= (!empty($row['data_devolucao']) && $row['data_devolucao'] != '0000-00-00') ? date('d/m/Y', strtotime($row['data_devolucao'])) : '--/--/--' ?>
                </td>
                <td style="background-color: #fafafa; position: relative; padding: 0 !important; vertical-align: middle; height: 40px; overflow: hidden;">
    <?php if (($row['status_assinatura'] ?? '') == 'assinado'): ?>
        <?php if(!empty($funcionario['assinatura_imagem'])): ?>
            <img src="<?= $funcionario['assinatura_imagem'] ?>" 
                 style="height: 100%; max-height: 55px; width: auto; object-fit: contain; filter: contrast(150%); transform: scale(1.2); mix-blend-mode: multiply;">
        <?php else: ?>
            <span class="text-success" style="font-size: 8px;"><i class="bi bi-check-circle"></i> Assinado</span>
        <?php endif; ?>
    <?php else: ?>
        <div style="border-bottom: 1px dotted #999; width: 85%; margin: 0 auto;"></div>
    <?php endif; ?>
</td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="7" class="p-4 text-muted italic">Nenhuma movimentação de EPI registrada para este colaborador no período selecionado.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <div class="autenticacao-footer mt-4">
    <div class="row mb-4">
        <div style="font-size: 8px; text-align: justify; background-color: #f8f9fa; border: 1px solid #000; padding: 8px; border-radius: 4px; line-height: 1.4;">
    <i class="bi bi-shield-check"></i> <strong>DECLARAÇÃO DE CIÊNCIA E CONCORDÂNCIA (SISTEMA SIGM):</strong> <br>
    Pelo presente termo, o colaborador declara estar plenamente ciente de todos os registros de movimentação, entregas e devoluções de Equipamentos de Proteção Individual (EPIs) realizados através do sistema <strong>SIGM</strong> no período de <strong><?= date('d/m/Y', strtotime($data_inicio)) ?></strong> a <strong><?= date('d/m/Y', strtotime($data_fim)) ?></strong>. 

    O colaborador confirma que <strong>reconhece como legítimas e de sua autoria todas as assinaturas digitais</strong> efetuadas no sistema durante este intervalo, ratificando o recebimento integral de todos os itens listados neste documento. Fica estabelecido que as validações eletrônicas e os respectivos hashes de integridade SHA-256 aqui gerados possuem plena validade jurídica, conforme a MP nº 2.200-2/2001, equivalendo-se à assinatura manuscrita para todos os fins de direito e comprovando a observância às normas de segurança do trabalho e ao Termo de Responsabilidade aceito.
</div>
    </div>
    
    
    <div class="row g-0 justify-content-center">
    <div class="col-10 text-center"> <div class="d-flex flex-column align-items-center mb-4">
            
            <div style="min-height: 80px; display: flex; align-items: flex-end; justify-content: center;">
            </div>

            <div style="border-bottom: 2px solid #000; width: 80%; margin: 0 auto;"></div>
            
            <div class="fw-bold mt-2" style="font-size: 14px; text-transform: uppercase;">
                <?= htmlspecialchars($funcionario['nome_completo']) ?>
            </div>
            
            <div class="text-muted fw-bold" style="font-size: 10px; text-transform: uppercase; letter-spacing: 1px;">
                Assinatura do Colaborador
            </div>
            
        </div>
    </div>
</div>


</div>
<?php elseif($matricula): ?>
    <div class="container text-center mt-5">
        <div class="alert alert-warning">Colaborador com a matrícula <strong><?= htmlspecialchars($matricula) ?></strong> não foi encontrado no sistema.</div>
    </div>
<?php endif; ?>
<script>
    // Função para alterar o título dinamicamente antes da impressão
    window.onbeforeprint = function() {
        <?php if ($funcionario): ?>
            // Define o nome do arquivo para o PDF
            document.title = "FICHA EPI - <?= addslashes(mb_strtoupper($funcionario['nome_completo'])) ?>";
        <?php endif; ?>
    };

    // Opcional: Voltar o título original após imprimir/gerar PDF
    window.onafterprint = function() {
        document.title = "Ficha de EPI | Plus Mineral";
    };
</script>

</body>
</html>
