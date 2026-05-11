<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json');

function validarData(string $data): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $data);
    return $d && $d->format('Y-m-d') === $data;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método HTTP inválido.']);
    exit;
}

try {
    $statusPermitidos = ['trabalho', 'folga'];
    $periodo = [];
    $ids_usuarios = [];

    if (isset($_POST['data'])) {
        $data = $_POST['data'];
        $status = $_POST['status'] ?? 'trabalho';
        $usuario_id = isset($_POST['usuario_id']) ? (int)$_POST['usuario_id'] : 0;

        if (!$usuario_id) {
            throw new Exception('Usuário inválido.');
        }
        if (!validarData($data)) {
            throw new Exception('Data inválida.');
        }
        if (!in_array($status, $statusPermitidos, true)) {
            throw new Exception('Status inválido.');
        }

        $periodo = [$data];
        $ids_usuarios = [$usuario_id];
    } else {
        $acao = $_POST['acao'] ?? '';
        $data_inicio = $_POST['data_inicio'] ?? throw new Exception('Data início ausente.');
        $data_fim = $_POST['data_fim'] ?? throw new Exception('Data fim ausente.');

        if (!validarData($data_inicio) || !validarData($data_fim)) {
            throw new Exception('Intervalo de datas inválido.');
        }

        $inicio = new DateTime($data_inicio);
        $fim = new DateTime($data_fim);
        if ($inicio > $fim) {
            throw new Exception('A data de início não pode ser maior que a data fim.');
        }

        while ($inicio <= $fim) {
            $periodo[] = $inicio->format('Y-m-d');
            $inicio->modify('+1 day');
        }

        $status = strpos($acao, 'folga') !== false ? 'folga' : 'trabalho';
        if (!in_array($status, $statusPermitidos, true)) {
            throw new Exception('Status inválido.');
        }

        if (strpos($acao, 'turno') !== false) {
            $turno = $_POST['turno'] ?? '';
            $turnosValidos = ['A', 'B', 'C', 'D', 'Administrativo'];
            if (!in_array($turno, $turnosValidos, true)) {
                throw new Exception('Turno inválido.');
            }

            $stmtUsuarios = $conn->prepare('SELECT id FROM usuarios WHERE turno = ? AND status_conta = ?');
            $ativo = 'Ativo';
            $stmtUsuarios->bind_param('ss', $turno, $ativo);
            $stmtUsuarios->execute();
            $resultado = $stmtUsuarios->get_result();

            while ($linha = $resultado->fetch_assoc()) {
                $ids_usuarios[] = (int)$linha['id'];
            }
            $stmtUsuarios->close();
        } else {
            $ids_usuarios[] = isset($_POST['usuario_id']) ? (int)$_POST['usuario_id'] : 0;
        }
    }

    if (empty($ids_usuarios) || array_sum($ids_usuarios) === 0) {
        throw new Exception('Nenhum funcionário encontrado.');
    }

    $stmt = $conn->prepare('INSERT INTO escala_trabalho (usuario_id, data_escala, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = ?');
    if (!$stmt) {
        throw new Exception('Falha ao preparar comando SQL.');
    }

    foreach ($ids_usuarios as $uid) {
        foreach ($periodo as $data) {
            $stmt->bind_param('isss', $uid, $data, $status, $status);
            if (!$stmt->execute()) {
                throw new Exception('Falha ao salvar escala: ' . $stmt->error);
            }
        }
    }

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
