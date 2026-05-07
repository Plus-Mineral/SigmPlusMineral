<?php
// 1. ATIVAÇÃO DE LOGS INTERNOS
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function prepararFoto($campoBase) {
    $caminhoArquivo = $_POST[$campoBase . '_path'] ?? "";
    if (empty($caminhoArquivo)) return "";
    return basename($caminhoArquivo); 
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalizar_checklist'])) {
    
    try {
        $veiculo_id    = (int)$_POST['veiculo_id'];
        $km_registro   = (int)$_POST['km_registro'];
        $usuario_nome  = $_SESSION['nome_completo'] ?? 'Usuário';
        $usuario_id    = $_SESSION['usuario_id'] ?? 0;
        
        // Limpeza absoluta para o ENUM
        $tipo_raw = $_POST['tipo_operacao'] ?? 'saida';
        $tipo_operacao = preg_replace('/[^a-z]/', '', strtolower(trim($tipo_raw)));

        if (!in_array($tipo_operacao, ['saida', 'baixa', 'inspecao'])) {
            $tipo_operacao = 'saida';
        }

        $foto_frontal    = prepararFoto('foto_frontal');
        $foto_traseira   = prepararFoto('foto_traseira');
        $foto_motorista  = prepararFoto('foto_motorista');
        $foto_passageiro = prepararFoto('foto_passageiro');
        $foto_odometro   = prepararFoto('foto_odometro');

        $observacoes = $_POST['observacoes'] ?? "";
        $respostas   = [];

        foreach ($_POST as $key => $value) {
            if (strpos($key, 'item_') === 0) {
                $num = str_replace('item_', '', $key);
                $respostas[$num] = $value;
            }
        }
        $respostas_json = json_encode($respostas, JSON_UNESCAPED_UNICODE);

        // 2. QUERY CORRIGIDA: Nomeando colunas para evitar desalinhamento
        $sql_vistoria = "INSERT INTO vistorias_veiculos 
                        (veiculo_id, usuario_id, tipo_operacao, data_hora, km_inicio, respostas, 
                         foto_frontal, foto_motorista, foto_traseira, foto_passageiro, foto_odometro, observacoes) 
                        VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql_vistoria);
        
        // Ajuste dos tipos no bind_param: i (int), s (string)
        // Ordem: veiculo_id (i), usuario_id (i), tipo_operacao (s), km_inicio (i), respostas (s), fotos...(sssss), observacoes (s)
        $tipos = "iisisssssss"; 
        
        $stmt->bind_param($tipos, 
            $veiculo_id, 
            $usuario_id, 
            $tipo_operacao, 
            $km_registro, 
            $respostas_json, 
            $foto_frontal, 
            $foto_motorista, 
            $foto_traseira, 
            $foto_passageiro, 
            $foto_odometro, 
            $observacoes
        );
        
        $stmt->execute();

        // 3. ATUALIZAÇÃO DA FROTA
        $novo_status = ($tipo_operacao === 'baixa') ? 'Disponível' : 'Em Uso';
        $novo_responsavel = ($tipo_operacao === 'baixa') ? '-- PÁTIO --' : $usuario_nome;

        $stmt_up = $conn->prepare("UPDATE frota_alugada SET km_atual = ?, responsavel_atual = ?, status_veiculo = ? WHERE id = ?");
        $stmt_up->bind_param("issi", $km_registro, $novo_responsavel, $novo_status, $veiculo_id);
        $stmt_up->execute();

        header("Location: frota.php?msg=checklist_concluido&tipo=$tipo_operacao");
        exit;

    } catch (Exception $e) {
        ?>
        <!DOCTYPE html>
        <html lang="pt-br">
        <head>
            <meta charset="UTF-8">
            <title>Erro de Processamento - SIGM</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        </head>
        <body class="bg-light">
            <div class="container mt-5">
                <div class="card border-danger shadow">
                    <div class="card-header bg-danger text-white">
                        <h4 class="mb-0">⚠️ Falha ao Salvar Checklist</h4>
                    </div>
                    <div class="card-body">
                        <p class="lead">Erro técnico identificado:</p>
                        <div class="alert alert-secondary">
                            <strong>Mensagem:</strong> <?= htmlspecialchars($e->getMessage()) ?><br>
                            <strong>Arquivo:</strong> <?= $e->getFile() ?><br>
                            <strong>Linha:</strong> <?= $e->getLine() ?><br>
                            <strong>Tipo Processado:</strong> '<?= htmlspecialchars($tipo_operacao) ?>'
                        </div>
                        <hr>
                        <h5>Ações Sugeridas:</h5>
                        <ul>
                            <li>A query foi ajustada para seguir a ordem exata da sua tabela.</li>
                            <li>Verifique se o banco de dados não possui gatilhos (triggers) que impedem a inserção.</li>
                        </ul>
                        <a href="javascript:history.back()" class="btn btn-primary">Voltar e Corrigir</a>
                    </div>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}