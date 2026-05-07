<?php
// 1. Verificações de Segurança e Sessão
require_once('../auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');

// Configurar cabeçalho para resposta JSON (importante para o fetch do JS)
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // 2. Recebimento de Dados Sanitizados
    $nome_candidato = mysqli_real_escape_string($conn, $_POST['nome_candidato']);
    $vaga           = mysqli_real_escape_string($conn, $_POST['vaga']);
    $relatorio_html = $_POST['relatorio_html']; // Mantemos o HTML original da IA
    // Verifique se o POST está pegando o valor enviado pelo JS
$match_score = isset($_POST['match_score']) ? intval($_POST['match_score']) : 0;
    
    // 3. Gerenciamento do Upload do PDF
    $diretorio_destino = "../../uploads/curriculos_ia/";
    
    // Criar diretório caso não exista
    if (!is_dir($diretorio_destino)) {
        mkdir($diretorio_destino, 0777, true);
    }

    $nome_arquivo_original = $_FILES['curriculo']['name'];
    $extensao = pathinfo($nome_arquivo_original, PATHINFO_EXTENSION);
    
    // Gerar nome único para evitar sobrescrita (Timestamp + Nome Limpo)
    $novo_nome_arquivo = time() . "_" . preg_replace("/[^a-zA-Z0-9]/", "_", $nome_candidato) . "." . $extensao;
    $caminho_final = $diretorio_destino . $novo_nome_arquivo;

    if (move_uploaded_file($_FILES['curriculo']['tmp_name'], $caminho_final)) {
        
        // 4. Inserção no Banco de Dados
        // Nota: A tabela rh_analises_curriculos deve existir com esses campos
        $sql = "INSERT INTO rh_analises_curriculos 
                (candidato_nome, vaga_pretendida, match_score, relatorio_html, arquivo_path, data_analise) 
                VALUES (?, ?, ?, ?, ?, NOW())";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssiss", $nome_candidato, $vaga, $match_score, $relatorio_html, $novo_nome_arquivo);

        if ($stmt->execute()) {
            echo json_encode([
                'status' => 'sucesso', 
                'message' => 'Análise salva com sucesso!',
                'id' => $conn->insert_id
            ]);
        } else {
            echo json_encode([
                'status' => 'erro', 
                'message' => 'Erro ao salvar no banco: ' . $conn->error
            ]);
        }
        
        $stmt->close();
    } else {
        echo json_encode([
            'status' => 'erro', 
            'message' => 'Erro ao mover o arquivo para o servidor.'
        ]);
    }

} else {
    echo json_encode(['status' => 'erro', 'message' => 'Método de requisição inválido.']);
}

$conn->close();
?>
