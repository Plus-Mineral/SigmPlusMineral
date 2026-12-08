<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../treinamentos/matriz_helpers.php');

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

// --- LÓGICA DE EDIÇÃO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['editar'])) {
    
    $matricula       = $_POST['editar_matricula'] ?? '';
    $cnh_categoria   = $_POST['cnh_categoria'] ?? '';
    $venc_cnh        = !empty($_POST['venc_cnh']) ? $_POST['venc_cnh'] : NULL;
    $venc_credencial = !empty($_POST['venc_credencial']) ? $_POST['venc_credencial'] : NULL;

    $treino_ids      = $_POST['treino_id'] ?? [];
    $nomes_treino    = $_POST['nome_treinamento'] ?? [];
    $datas_realiza   = $_POST['data_treinamento'] ?? [];
    $datas_vence     = $_POST['data_vencimento'] ?? [];
    $cargas_horaria  = $_POST['carga_horaria'] ?? [];
    $bloqueia_credencial = $_POST['bloqueia_credencial'] ?? [];

    if (empty($matricula) || empty($venc_credencial)) {
        header("Location: seguranca_dashboard.php?msg=campos_vazio");
        exit;
    }

    $conn->begin_transaction();

    try {
        // Primeiro, deleta todos os treinamentos existentes para esta matrícula
        $stmt_del = $conn->prepare("DELETE FROM seguranca_treinamentos WHERE matricula = ?");
        $stmt_del->bind_param("s", $matricula);
        $stmt_del->execute();

        // Agora insere os novos treinamentos
        $sql = "INSERT INTO seguranca_treinamentos 
                (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento, cnh_categoria, venc_cnh, venc_credencial, bloqueia_credencial) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);

        foreach ($nomes_treino as $index => $nome_treino) {
            if (empty($nome_treino)) continue;

            $data_r = $datas_realiza[$index] ?? NULL;
            $data_v = $datas_vence[$index] ?? NULL;
            $carga  = normalizarCargaHoraria(trim((string)($cargas_horaria[$index] ?? '')));
            if ($carga === null) {
                throw new InvalidArgumentException('Carga horária inválida. Use o formato HH:MM, por exemplo 02:00.');
            }
            $bloqueiaValue = $bloqueia_credencial[$index] ?? 0;
            $bloqueia = is_array($bloqueiaValue) ? (in_array('1', $bloqueiaValue) ? 1 : 0) : (int)$bloqueiaValue;

            $stmt->bind_param("ssssssssi", 
                $matricula, 
                $nome_treino, 
                $carga, 
                $data_r, 
                $data_v, 
                $cnh_categoria, 
                $venc_cnh, 
                $venc_credencial,
                $bloqueia
            );
            
            $stmt->execute();

            if (!empty($data_r) && !empty($data_v) && !empty($nome_treino)) {
                $data_planejada = date('Y-m-d', strtotime($data_v . ' -7 days'));
                if ($data_planejada !== false && $data_planejada !== '1970-01-01') {
                    $check_planejado = $conn->prepare("SELECT id FROM seguranca_treinamentos WHERE matricula = ? AND nome_treinamento = ? AND tipo_registro = 'P' AND data_treinamento = ? LIMIT 1");
                    $check_planejado->bind_param('sss', $matricula, $nome_treino, $data_planejada);
                    $check_planejado->execute();
                    $ja_existe = $check_planejado->get_result()->fetch_assoc();
                    $check_planejado->close();

                    if (!$ja_existe) {
                        $stmt_planejado = $conn->prepare("INSERT INTO seguranca_treinamentos (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento, cnh_categoria, venc_cnh, venc_credencial, instrutor, local_treinamento, observacoes, bloqueia_credencial, tipo_registro, mes_referencia) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', '', 0, 'P', ?)");
                        $mes_planejado = date('Y-m-01', strtotime($data_planejada));
                        $stmt_planejado->bind_param('sssssssss', $matricula, $nome_treino, $carga, $data_planejada, $data_v, $cnh_categoria, $venc_cnh, $venc_credencial, $mes_planejado);
                        $stmt_planejado->execute();
                        $stmt_planejado->close();
                    }
                }
            }
        }

        $conn->commit();
        header("Location: seguranca_dashboard.php?msg=sucesso");

    } catch (Exception $e) {
        $conn->rollback();
        header("Location: seguranca_dashboard.php?msg=erro_db");
    }

    if (isset($stmt)) $stmt->close();
    if (isset($stmt_del)) $stmt_del->close();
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
    $bloqueia_credencial = $_POST['bloqueia_credencial'] ?? [];

    // Validação básica de campos obrigatórios do cabeçalho
    if (empty($matricula) || empty($venc_credencial) || empty($nomes_treino)) {
        header("Location: seguranca_dashboard.php?msg=campos_vazio");
        exit;
    }

    // Iniciamos uma transação para garantir que ou salva todos os cursos ou nenhum
    $conn->begin_transaction();

    try {
        $sql = "INSERT INTO seguranca_treinamentos 
                (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento, cnh_categoria, venc_cnh, venc_credencial, bloqueia_credencial) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);

        // Percorre o array de nomes de treinamento
        foreach ($nomes_treino as $index => $nome_treino) {
            
            // Pula se o nome do treinamento estiver vazio nesta linha específica
            if (empty($nome_treino)) continue;

            $data_r = $datas_realiza[$index] ?? NULL;
            $data_v = $datas_vence[$index] ?? NULL;
            $carga  = normalizarCargaHoraria(trim((string)($cargas_horaria[$index] ?? '')));
            if ($carga === null) {
                throw new InvalidArgumentException('Carga horária inválida. Use o formato HH:MM, por exemplo 02:00.');
            }
            $bloqueiaValue = $bloqueia_credencial[$index] ?? 0;
            $bloqueia = is_array($bloqueiaValue) ? (in_array('1', $bloqueiaValue) ? 1 : 0) : (int)$bloqueiaValue;

            // Vincula os parâmetros e executa para cada curso
            $stmt->bind_param("ssssssssi", 
                $matricula, 
                $nome_treino, 
                $carga, 
                $data_r, 
                $data_v, 
                $cnh_categoria, 
                $venc_cnh, 
                $venc_credencial,
                $bloqueia
            );
            
            $stmt->execute();

            if (!empty($data_r) && !empty($data_v) && !empty($nome_treino)) {
                $data_planejada = date('Y-m-d', strtotime($data_v . ' -7 days'));
                if ($data_planejada !== false && $data_planejada !== '1970-01-01') {
                    $check_planejado = $conn->prepare("SELECT id FROM seguranca_treinamentos WHERE matricula = ? AND nome_treinamento = ? AND tipo_registro = 'P' AND data_treinamento = ? LIMIT 1");
                    $check_planejado->bind_param('sss', $matricula, $nome_treino, $data_planejada);
                    $check_planejado->execute();
                    $ja_existe = $check_planejado->get_result()->fetch_assoc();
                    $check_planejado->close();

                    if (!$ja_existe) {
                        $stmt_planejado = $conn->prepare("INSERT INTO seguranca_treinamentos (matricula, nome_treinamento, carga_horaria, data_treinamento, data_vencimento, cnh_categoria, venc_cnh, venc_credencial, instrutor, local_treinamento, observacoes, bloqueia_credencial, tipo_registro, mes_referencia) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', '', 0, 'P', ?)");
                        $mes_planejado = date('Y-m-01', strtotime($data_planejada));
                        $stmt_planejado->bind_param('sssssssss', $matricula, $nome_treino, $carga, $data_planejada, $data_v, $cnh_categoria, $venc_cnh, $venc_credencial, $mes_planejado);
                        $stmt_planejado->execute();
                        $stmt_planejado->close();
                    }
                }
            }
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
