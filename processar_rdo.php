<?php
require_once('auth.php');
require_once(__DIR__ . '/../config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['csrf_token'])) {
    header("Location: listar_rdos.php?erro=" . urlencode('Requisição inválida.'));
    exit();
}

if (!validateCsrfToken($_POST['csrf_token'])) {
    header("Location: listar_rdos.php?erro=" . urlencode('Requisição inválida. Atualize a página e tente novamente.'));
    exit();
}

$data_rdo = validateDate($_POST['data_rdo'] ?? '');
$turno = sanitizeInput($_POST['turno'] ?? '');
$clima = sanitizeInput($_POST['clima'] ?? '');
$lider_turno = sanitizeInput($_POST['lider_turno'] ?? '');
$nivel_agua_ok = filter_var($_POST['nivel_agua_ok'] ?? null, FILTER_VALIDATE_INT);
$calha_obstruida = filter_var($_POST['calha_obstruida'] ?? null, FILTER_VALIDATE_INT);
$nivel_comportas = sanitizeInput($_POST['nivel_comportas'] ?? '');
$obstrucao_bicos = filter_var($_POST['obstrucao_bicos'] ?? null, FILTER_VALIDATE_INT);
$mapa_obstrucao = sanitizeInput($_POST['mapa_obstrucao'] ?? '');
$comentarios = sanitizeInput($_POST['comentarios'] ?? '');
$data_registro = date('Y-m-d H:i:s');

if ($data_rdo === false || $turno === '' || $clima === '' || $lider_turno === '' || $nivel_agua_ok === false || $calha_obstruida === false || $nivel_comportas === '' || $obstrucao_bicos === false) {
    header("Location: listar_rdos.php?erro=" . urlencode('Dados inválidos ou incompletos.'));
    exit();
}

$conn->begin_transaction();

try {
    $sql_rdo = "INSERT INTO rdo_mineracao (
                    data_rdo, clima, turno, lider_turno, nivel_agua_ok,
                    calha_obstruida, nivel_comportas, obstrucao_bicos, mapa_obstrucao,
                    comentarios, criado_em
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt_rdo = $conn->prepare($sql_rdo);
    if (!$stmt_rdo) {
        throw new Exception('Falha ao preparar inserção do RDO principal: ' . $conn->error);
    }

    $stmt_rdo->bind_param(
        'ssssiiissss',
        $data_rdo,
        $clima,
        $turno,
        $lider_turno,
        $nivel_agua_ok,
        $calha_obstruida,
        $nivel_comportas,
        $obstrucao_bicos,
        $mapa_obstrucao,
        $comentarios,
        $data_registro
    );

    if (!$stmt_rdo->execute()) {
        throw new Exception('Erro ao gravar RDO principal: ' . $stmt_rdo->error);
    }

    $rdo_id = $conn->insert_id;

    if (isset($_POST['presenca']) && is_array($_POST['presenca'])) {
        $stmt_pre = $conn->prepare("INSERT INTO rdo_presenca (rdo_id, usuario_id, status) VALUES (?, ?, ?)");
        if (!$stmt_pre) {
            throw new Exception('Falha ao preparar inserção de presença: ' . $conn->error);
        }

        foreach ($_POST['presenca'] as $id_do_usuario => $status_selecionado) {
            $u_id = filter_var($id_do_usuario, FILTER_VALIDATE_INT);
            if ($u_id === false || $u_id <= 0) {
                continue;
            }

            $status = sanitizeInput($status_selecionado);
            if ($status === '') {
                continue;
            }

            $stmt_pre->bind_param('iis', $rdo_id, $u_id, $status);
            if (!$stmt_pre->execute()) {
                throw new Exception('Erro ao gravar presença: ' . $stmt_pre->error);
            }
        }
    }

    if (isset($_POST['densidade_hora']) && is_array($_POST['densidade_hora'])) {
        $stmt_den = $conn->prepare("INSERT INTO rdo_densidades (rdo_id, horario_amostra, valor_densidade) VALUES (?, ?, ?)");
        if (!$stmt_den) {
            throw new Exception('Falha ao preparar inserção de densidades: ' . $conn->error);
        }

        foreach ($_POST['densidade_hora'] as $key => $hora) {
            $hora = sanitizeInput($hora);
            if ($hora === '') {
                continue;
            }

            try {
                $hora_valida = validateTime($hora);
            } catch (InvalidArgumentException $e) {
                continue;
            }

            $valor_texto = $_POST['densidade_valor'][$key] ?? '';
            try {
                $valor = parseBrazilianDecimal($valor_texto);
            } catch (InvalidArgumentException $e) {
                continue;
            }

            $stmt_den->bind_param('isd', $rdo_id, $hora_valida, $valor);
            if (!$stmt_den->execute()) {
                throw new Exception('Erro ao gravar densidade: ' . $stmt_den->error);
            }
        }
    }

    if (isset($_POST['area_parada']) && is_array($_POST['area_parada'])) {
        $sql_p = "INSERT INTO rdo_paradas (rdo_id, area, hora_inicio, hora_termino, real_min, motivo, previsao_min, horario_retomada) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_p = $conn->prepare($sql_p);
        if (!$stmt_p) {
            throw new Exception('Falha ao preparar inserção de paradas: ' . $conn->error);
        }

        foreach ($_POST['area_parada'] as $i => $area_val) {
            $area = sanitizeInput($area_val);
            $motivo = sanitizeInput($_POST['motivo_parada'][$i] ?? '');
            if ($area === '' || $motivo === '') {
                continue;
            }

            $h_ini = sanitizeInput($_POST['hora_inicio'][$i] ?? '');
            $h_fim = sanitizeInput($_POST['hora_termino'][$i] ?? '');
            $retomada_val = sanitizeInput($_POST['horario_retomada'][$i] ?? '');
            $prev_val = filter_var($_POST['tempo_previsao'][$i] ?? null, FILTER_VALIDATE_INT);
            $real_min_val = filter_var($_POST['tempo_real'][$i] ?? null, FILTER_VALIDATE_INT);

            if ($prev_val === false || $prev_val < 0 || $real_min_val === false || $real_min_val < 0) {
                continue;
            }

            try {
                $h_ini = validateTime($h_ini);
                $h_fim = validateTime($h_fim);
                $retomada_val = $retomada_val === '' ? '00:00:00' : validateTime($retomada_val);
            } catch (InvalidArgumentException $e) {
                continue;
            }

            $stmt_p->bind_param('isssisis', $rdo_id, $area, $h_ini, $h_fim, $real_min_val, $motivo, $prev_val, $retomada_val);
            if (!$stmt_p->execute()) {
                throw new Exception('Erro ao gravar parada: ' . $stmt_p->error);
            }
        }
    }

    if (isset($_FILES['midia_rdo']) && !empty($_FILES['midia_rdo']['name'][0])) {
        $diretorio_fisico = __DIR__ . '/uploads/';
        if (!is_dir($diretorio_fisico)) {
            mkdir($diretorio_fisico, 0755, true);
        }

        $allowed_ext = ['jpg', 'jpeg', 'png', 'pdf'];

        foreach ($_FILES['midia_rdo']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['midia_rdo']['error'][$key] !== UPLOAD_ERR_OK) {
                continue;
            }

            $original_name = $_FILES['midia_rdo']['name'][$key] ?? '';
            $extensao = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
            if (!in_array($extensao, $allowed_ext, true)) {
                continue;
            }

            $nome_unico = 'RDO_' . $rdo_id . '_' . uniqid() . '.' . $extensao;
            $destino = $diretorio_fisico . $nome_unico;
            $caminho_db = 'uploads/' . $nome_unico;

            if (move_uploaded_file($tmp_name, $destino)) {
                $stmt_f = $conn->prepare("INSERT INTO rdo_fotos (rdo_id, caminho) VALUES (?, ?)");
                if (!$stmt_f) {
                    throw new Exception('Falha ao preparar inserção de fotos: ' . $conn->error);
                }

                $stmt_f->bind_param('is', $rdo_id, $caminho_db);
                if (!$stmt_f->execute()) {
                    throw new Exception('Erro ao gravar foto do RDO: ' . $stmt_f->error);
                }
            }
        }
    }

    $conn->commit();
    header("Location: listar_rdos.php?status=sucesso");
    exit();
} catch (Exception $e) {
    $conn->rollback();
    header("Location: listar_rdos.php?erro=" . urlencode('Erro crítico ao salvar RDO.'));
    exit();
}
?>