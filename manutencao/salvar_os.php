<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once('../auth.php'); 
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Acesso negado.");
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Requisição inválida. Atualize a página e tente novamente.');
}

// 1. RECEBIMENTO DOS CAMPOS
$id_ss                = $_POST['id_ss'] ?? null;
$tecnico_abertura     = $_POST['tecnico_abertura'] ?? '';
$data_inicio          = $_POST['data_inicio'] ?? date('Y-m-d H:i:s');
$tag_equipamento      = $_POST['tag_equipamento'] ?? '';
$tipo_manutencao      = $_POST['tipo_manutencao'] ?? '';
$area_manutencao      = $_POST['area_manutencao'] ?? '';
$prioridade_real      = $_POST['prioridade_real'] ?? 'Média';
$data_previsao        = $_POST['data_previsao_termino'] ?? null;
$tempo_estimado       = $_POST['tempo_estimado'] ?? '';
$maquinas_pesadas     = $_POST['maquinas_pesadas'] ?? '';
$observacoes_os       = $_POST['observacoes'] ?? '';

// 2. PROCESSAMENTO DAS TAREFAS (GANTT)
$tarefas_desc         = $_POST['tarefas_desc'] ?? [];
$tarefas_duracao      = $_POST['tarefas_duracao'] ?? [];
$lista_tarefas_texto  = "";

foreach($tarefas_desc as $index => $desc) {
    if(!empty(trim($desc))) {
        $duracao = $tarefas_duracao[$index] ?? 0;
        $lista_tarefas_texto .= "- " . trim($desc) . " ({$duracao}h)\n";
    }
}

// Se não houver tarefas dinâmicas, usamos uma mensagem padrão
if(empty(trim($lista_tarefas_texto))) {
    $lista_tarefas_texto = "Nenhuma tarefa detalhada informada.";
}

$equipe_ids   = $_POST['equipe_ids'] ?? [];
$produtos_ids = $_POST['produto_id'] ?? [];
$quantidades  = $_POST['qtd'] ?? [];

$conn->begin_transaction();

try {
    // 3. INSERÇÃO NA TABELA (Note o nome correto da coluna: descricao_servico)
    
$sql_os = "INSERT INTO manutencao_ordens_servico 
           (solicitacao_id, tecnico_responsavel, data_inicio, tag_equipamento, 
            tipo_manutencao, area_manutencao, descricao_servico, status, 
            prioridade_real, data_previsao_termino, tempo_estimado, maquinas_pesadas, observacoes) 
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"; // Agora com 13 interrogações

$stmt_os = $conn->prepare($sql_os);

// Definição: 1 'i' e 12 's' = 13 total.
// Variáveis: Passamos exatamente 13 valores.
$status_inicial = 'Aberta';

$stmt_os->bind_param("issssssssssss", 
    $id_ss,               // 1 (i)
    $tecnico_abertura,    // 2 (s)
    $data_inicio,         // 3 (s)
    $tag_equipamento,     // 4 (s)
    $tipo_manutencao,     // 5 (s)
    $area_manutencao,     // 6 (s)
    $lista_tarefas_texto, // 7 (s)
    $status_inicial,      // 8 (s) <-- Faltava passar esta variável!
    $prioridade_real,     // 9 (s)
    $data_previsao,       // 10 (s)
    $tempo_estimado,      // 11 (s)
    $maquinas_pesadas,    // 12 (s)
    $observacoes_os       // 13 (s)
);
    
    if (!$stmt_os->execute()) {
        throw new Exception("Erro no banco: " . $stmt_os->error);
    }
    
    $os_id = $conn->insert_id;
    registrarLog($conn, 'CRIAR_OS', 'manutencao_ordens_servico', "OS #{$os_id} criada a partir da solicitação #{$id_ss}, equipamento: {$tag_equipamento}");

    // 4. ATUALIZA SOLICITAÇÃO
    $stmt_ss = $conn->prepare("UPDATE manutencao_solicitacoes SET status = 'OS Aberta' WHERE id = ?");
    $stmt_ss->bind_param("i", $id_ss);
    $stmt_ss->execute();

    // 5. SALVA EQUIPE
    if (!empty($equipe_ids)) {
        $stmt_eq = $conn->prepare("INSERT INTO manutencao_os_equipe (os_id, usuario_id) VALUES (?, ?)");
        foreach ($equipe_ids as $membro_id) {
            $stmt_eq->bind_param("ii", $os_id, $membro_id);
            $stmt_eq->execute();
        }
    }

    // 6. SALVA MATERIAIS
    if (!empty($produtos_ids)) {
        $stmt_mat = $conn->prepare("INSERT INTO manutencao_os_materiais (os_id, produto_id, quantidade) VALUES (?, ?, ?)");
        foreach ($produtos_ids as $index => $prod_id) {
            $qtd = $quantidades[$index];
            $stmt_mat->bind_param("iid", $os_id, $prod_id, $qtd);
            $stmt_mat->execute();
        }
    }

    $conn->commit();
    echo "<script>alert('OS #$os_id gerada com sucesso!'); window.location.href='gerenciar_os.php';</script>";

} catch (Exception $e) {
    $conn->rollback();
    die("Erro crítico ao salvar OS: " . $e->getMessage());
}
