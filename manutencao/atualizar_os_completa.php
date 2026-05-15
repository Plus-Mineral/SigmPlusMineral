<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: gerenciar_os.php");
    exit;
}

$os_id = intval($_POST['os_id'] ?? 0);
if (!$os_id) {
    header("Location: gerenciar_os.php?erro=id_invalido");
    exit;
}

$tag       = $_POST['tag_equipamento'] ?? '';
$data_ini  = $_POST['data_inicio'] ?? '';
$data_prev = $_POST['data_previsao_termino'] ?? null;
$status    = $_POST['status'] ?? 'Aberta';
$prioridade = $_POST['prioridade_real'] ?? 'Média';
$turno     = $_POST['turno'] ?? 'A';
$tipo      = $_POST['tipo_manutencao'] ?? 'Corretiva';
$area      = $_POST['area_manutencao'] ?? 'Mecânica';
$maquinas  = $_POST['maquinas_pesadas'] ?? '';
$descricao = $_POST['descricao_servico'] ?? '';
$observacoes = $_POST['observacoes_os'] ?? '';

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("UPDATE manutencao_ordens_servico SET
        tag_equipamento = ?,
        data_inicio = ?,
        data_previsao_termino = ?,
        status = ?,
        prioridade_real = ?,
        turno = ?,
        tipo_manutencao = ?,
        area_manutencao = ?,
        maquinas_pesadas = ?,
        descricao_servico = ?,
        observacoes_os = ?
        WHERE id = ?");

    $stmt->bind_param("sssssssssssi",
        $tag, $data_ini, $data_prev, $status, $prioridade,
        $turno, $tipo, $area, $maquinas, $descricao, $observacoes, $os_id
    );
    $stmt->execute();

    if (isset($_POST['equipe_ids']) && is_array($_POST['equipe_ids'])) {
        $conn->query("DELETE FROM manutencao_os_equipe WHERE os_id = $os_id");
        $stmt_eq = $conn->prepare("INSERT INTO manutencao_os_equipe (os_id, usuario_id) VALUES (?, ?)");
        foreach ($_POST['equipe_ids'] as $uid) {
            $stmt_eq->bind_param("ii", $os_id, $uid);
            $stmt_eq->execute();
        }
    }

    $conn->commit();
    registrarLog($conn, 'EDITAR_OS', 'manutencao_ordens_servico', "OS #{$os_id} editada completamente");
    header("Location: gerenciar_os.php?sucesso=os_atualizada");
} catch (Exception $e) {
    $conn->rollback();
    header("Location: gerenciar_os.php?erro=" . urlencode($e->getMessage()));
}
