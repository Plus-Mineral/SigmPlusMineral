<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// --- LÓGICA DE EXCLUSÃO ---
if (isset($_GET['excluir'])) {
    $id = intval($_GET['excluir']);
    
    $stmt = $conn->prepare("DELETE FROM seguranca_treinamentos WHERE id = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        header("Location: seguranca_dashboard.php?msg=sucesso_del");
    } else {
        header("Location: seguranca_dashboard.php?msg=erro");
    }
    exit;
}

// --- LÓGICA DE INSERÇÃO MÚLTIPLA ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // 1. DADOS FIXOS (Comuns a todos os cursos do envio)
    $matricula       = $_POST['matricula'] ?? '';
    $cnh_categoria   = $_POST['cnh_categoria'] ?? '';
    $venc_cnh        = !empty($_POST['venc_cnh']) ? $_POST['venc_cnh'] : NULL;
    $venc_credencial = !empty($_POST['venc_credencial']) ? $_POST['venc_credencial'] : NULL;

    // 2. ARRAYS DE CURSOS
    $nomes_treino    = $_POST['nome_treinamento'] ?? [];
    $datas_realiza   = $_POST['data_treinamento'] ?? [];
    $datas_vence     = $_POST['data_vencimento'] ?? [];
    $cargas_horaria  = $_POST['carga_horaria'] ?? [];

    // Validação básica de campos obrigatórios do cabeçalho
    if (empty($matricula) || empty($venc_credencial) || empty($nomes_treino)) {
        header("Location: seguranca_dashboard.php?msg=campos_vazio");
        exit;
    }

    // Iniciamos uma transação para garantir que ou salva todos os cursos ou nenhum
    $conn->begin_transaction();

    try {
        $sql = "INSERT INTO seguranca_treinamentos 
                (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento, cnh_categoria, venc_cnh, venc_credencial) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);

        // Percorre o array de nomes de treinamento
        foreach ($nomes_treino as $index => $nome_treino) {
            
            // Pula se o nome do treinamento estiver vazio nesta linha específica
            if (empty($nome_treino)) continue;

            $data_r = $datas_realiza[$index] ?? NULL;
            $data_v = $datas_vence[$index] ?? NULL;
            $carga  = $cargas_horaria[$index] ?? '';

            // Vincula os parâmetros e executa para cada curso
            $stmt->bind_param("ssssssss", 
                $matricula, 
                $nome_treino, 
                $carga, 
                $data_r, 
                $data_v, 
                $cnh_categoria, 
                $venc_cnh, 
                $venc_credencial
            );
            
            $stmt->execute();
        }

        // Se tudo deu certo, confirma no banco
        $conn->commit();
        header("Location: seguranca_dashboard.php?msg=sucesso");

    } catch (Exception $e) {
        // Se houver qualquer erro, desfaz as inserções
        $conn->rollback();
        header("Location: seguranca_dashboard.php?msg=erro_db");
    }

    if (isset($stmt)) $stmt->close();
    exit;
}
