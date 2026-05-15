<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

try {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'ID inválido']);
        exit;
    }

    $conn->set_charset("utf8mb4");

    // Dados da solicitação
    $stmt = $conn->prepare("SELECT s.*, u.nome_completo as solicitante_nome FROM manutencao_solicitacoes s JOIN usuarios u ON (s.matricula_solicitante COLLATE utf8mb4_general_ci) = (u.matricula COLLATE utf8mb4_general_ci) WHERE s.id = ?");
    if (!$stmt) {
        throw new Exception("Erro ao preparar query: " . $conn->error);
    }
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
        throw new Exception("Erro ao executar: " . $stmt->error);
    }
    $ss = $stmt->get_result()->fetch_assoc();

    if (!$ss) {
        http_response_code(404);
        echo json_encode(['error' => 'Solicitação não encontrada']);
        exit;
    }

    // Verifica se já existe OS aberta para o mesmo equipamento
    $os_existentes = [];
    if (!empty($ss['equipamento'])) {
        $stmt_os = $conn->prepare("SELECT id, tag_equipamento, status, data_inicio FROM manutencao_ordens_servico WHERE tag_equipamento = ? AND status IN ('Aberta', 'Em Execução', 'Aguardando Peça') ORDER BY data_inicio DESC LIMIT 5");
        if ($stmt_os) {
            $stmt_os->bind_param("s", $ss['equipamento']);
            if ($stmt_os->execute()) {
                $res_os = $stmt_os->get_result();
                while ($r = $res_os->fetch_assoc()) $os_existentes[] = $r;
            }
        }
    }

    // Busca fotos da OS anterior se existir
    $fotos = [];
    if (!empty($os_existentes)) {
        $os_ids = array_column($os_existentes, 'id');
        $os_list = implode(',', array_map('intval', $os_ids));
        $res_fotos = $conn->query("SELECT os_id, caminho_foto FROM manutencao_os_fotos WHERE os_id IN ($os_list) ORDER BY id ASC");
        if ($res_fotos) {
            while ($f = $res_fotos->fetch_assoc()) {
                $fotos[] = $f;
            }
        }
    }

    // Valida o caminho do anexo: descarta paths de filesystem que vieram de registros antigos
    $anexo_path = null;
    if (!empty($ss['anexo_path'])) {
        $path = $ss['anexo_path'];
        // Só retorna se for um caminho relativo web (começa com "uploads/")
        if (strpos($path, 'uploads/') === 0) {
            $anexo_path = $path;
        }
    }

    echo json_encode([
        'ss' => $ss,
        'os_existentes' => $os_existentes,
        'fotos' => $fotos,
        'anexo_path' => $anexo_path,
    ]);

} catch (Exception $e) {
    error_log("get_ss_preview.php ERROR: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
