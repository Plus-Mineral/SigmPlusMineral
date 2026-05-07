<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once('auth.php');
require_once(__DIR__ . '/cfg/config.php');

// Aumenta limites para processar o JSON e as fotos
set_time_limit(160); 
ini_set('memory_limit', '512M');

function prepararFoto($campoBase) {
    // Pega o nome do arquivo que veio do JSON do upload_foto.php
    $nomeArquivo = $_POST[$campoBase . '_path'] ?? "";
    
    if (empty($nomeArquivo)) return "";

    // Como o upload_foto.php já salvou fisicamente em "uploads/checklists/",
    // aqui apenas limpamos o nome para garantir que não haja caminhos maliciosos (Directory Traversal)
    $limpo = basename($nomeArquivo); 
    
    return $limpo; // Salve apenas o nome no banco (ex: foto_frontal_65ff...jpg)
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalizar_checklist'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    
    $veiculo_id   = (int)$_POST['veiculo_id'];
    $km_inicio    = (int)$_POST['km_inicio'];
    $usuario_nome = $_SESSION['nome_completo'] ?? 'Usuário';
    $usuario_id   = $_SESSION['usuario_id'] ?? 0;
    
    // Captura os caminhos das fotos enviadas
    $foto_frontal    = prepararFoto('foto_frontal');
    $foto_traseira   = prepararFoto('foto_traseira');
    $foto_motorista  = prepararFoto('foto_motorista');
    $foto_passageiro = prepararFoto('foto_passageiro');
    $foto_odometro   = prepararFoto('foto_odometro');

    $observacoes = $conn->real_escape_string($_POST['observacoes'] ?? "");
    $respostas   = [];

    // Captura dinâmica dos itens 1 a 16
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'item_') === 0) {
            $num = str_replace('item_', '', $key);
            $respostas[$num] = $value;
        }
    }

    $respostas_json = json_encode($respostas, JSON_UNESCAPED_UNICODE);

    // 1. Inserção do Checklist
    $sql_vistoria = "INSERT INTO vistorias_veiculos 
                    (veiculo_id, usuario_id, km_inicio, respostas, foto_frontal, foto_motorista, foto_traseira, foto_passageiro, foto_odometro, observacoes, data_hora) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    
    $stmt = $conn->prepare($sql_vistoria);
    $stmt->bind_param("iiisssssss", 
        $veiculo_id, $usuario_id, $km_inicio, $respostas_json, 
        $foto_frontal, $foto_motorista, $foto_traseira, $foto_passageiro, $foto_odometro, $observacoes
    );
    
    if ($stmt->execute()) {
        // 2. Atualiza status do veículo e KM na tabela frota_alugada
        $stmt_up = $conn->prepare("UPDATE frota_alugada SET km_atual = ?, responsavel_atual = ?, status_veiculo = 'Em Uso' WHERE id = ?");
        $stmt_up->bind_param("isi", $km_inicio, $usuario_nome, $veiculo_id);
        $stmt_up->execute();

        // 3. Log do Sistema
        $acao_log = "Checklist Completo Realizado - Veículo ID: $veiculo_id - KM: $km_inicio";
        $stmt_log = $conn->prepare("INSERT INTO logs_sistema (usuario_id, acao, tabela_afetada, data_hora) VALUES (?, ?, 'vistorias_veiculos', NOW())");
        $stmt_log->bind_param("is", $usuario_id, $acao_log);
        $stmt_log->execute();

        header("Location: frota.php?msg=checklist_concluido");
    } else {
        die("Erro ao salvar: " . $stmt->error);
    }
    exit;
} else {
    header("Location: frota.php");
    exit;
}