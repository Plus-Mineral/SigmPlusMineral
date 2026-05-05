<?php
require_once('auth.php');
require_once(__DIR__ . '/../config.php');

function calculateDurationMinutes(string $start, string $end): int {
    $startDate = new DateTime($start);
    $endDate = new DateTime($end);
    if ($endDate < $startDate) {
        $endDate->modify('+1 day');
    }
    $interval = $startDate->diff($endDate);
    return ($interval->days * 1440) + ($interval->h * 60) + $interval->i;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) {
        http_response_code(400);
        exit('Identificador do RDO inválido.');
    }

    $conn->begin_transaction();

    try {
        $data_rdo       = validateDate($_POST['data_rdo'] ?? '');
        $turno          = sanitizeInput($_POST['turno'] ?? '');
        $clima          = sanitizeInput($_POST['clima'] ?? '');
        $lider_turno    = sanitizeInput($_POST['lider_turno'] ?? '');
        $nivel_agua     = filter_var($_POST['nivel_agua_ok'] ?? 0, FILTER_VALIDATE_INT);
        $obstrucao      = filter_var($_POST['obstrucao_bicos'] ?? 0, FILTER_VALIDATE_INT);
        $mapa_obstrucao = sanitizeInput($_POST['mapa_obstrucao'] ?? '');
        $comentarios    = sanitizeInput($_POST['comentarios'] ?? '');

        if ($nivel_agua === false) {
            $nivel_agua = 0;
        }

        if ($obstrucao === false) {
            $obstrucao = 0;
        }

        executeQuery(
            $conn,
            'UPDATE rdo_mineracao SET data_rdo = ?, turno = ?, clima = ?, lider_turno = ?, nivel_agua_ok = ?, obstrucao_bicos = ?, mapa_obstrucao = ?, comentarios = ? WHERE id = ?',
            'sssiiisi',
            $data_rdo,
            $turno,
            $clima,
            $lider_turno,
            $nivel_agua,
            $obstrucao,
            $mapa_obstrucao,
            $comentarios,
            $id
        );

        executeQuery($conn, 'DELETE FROM rdo_paradas WHERE rdo_id = ?', 'i', $id);
        if (isset($_POST['area_parada']) && is_array($_POST['area_parada'])) {
            foreach ($_POST['area_parada'] as $key => $area) {
                $area = sanitizeInput((string)$area);
                if ($area === '') {
                    continue;
                }

                $h_inicio   = validateTime((string)($_POST['hora_inicio'][$key] ?? ''));
                $h_termino  = validateTime((string)($_POST['hora_termino'][$key] ?? ''));
                $motivo     = sanitizeInput($_POST['motivo_parada'][$key] ?? '');
                $h_retomada = !empty($_POST['horario_retomada'][$key]) ? validateTime((string)$_POST['horario_retomada'][$key]) : '00:00:00';
                $minutos_reais = calculateDurationMinutes($h_inicio, $h_termino);

                executeQuery(
                    $conn,
                    'INSERT INTO rdo_paradas (rdo_id, area, hora_inicio, horario_retomada, hora_termino, real_min, motivo) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    'isssiss',
                    $id,
                    $area,
                    $h_inicio,
                    $h_retomada,
                    $h_termino,
                    $minutos_reais,
                    $motivo
                );
            }
        }

        executeQuery($conn, 'DELETE FROM rdo_densidades WHERE rdo_id = ?', 'i', $id);
        if (isset($_POST['densidade_hora']) && is_array($_POST['densidade_hora'])) {
            foreach ($_POST['densidade_hora'] as $key => $hora) {
                $hora = sanitizeInput((string)$hora);
                if ($hora === '') {
                    continue;
                }

                $valor_final = parseBrazilianDecimal((string)($_POST['densidade_valor'][$key] ?? '0'));
                executeQuery($conn, 'INSERT INTO rdo_densidades (rdo_id, horario_amostra, valor_densidade) VALUES (?, ?, ?)', 'isd', $id, $hora, $valor_final);
            }
        }

        executeQuery($conn, 'DELETE FROM rdo_presenca WHERE rdo_id = ?', 'i', $id);
        if (isset($_POST['presenca']) && is_array($_POST['presenca'])) {
            $stmt_pre = $conn->prepare('INSERT INTO rdo_presenca (rdo_id, usuario_id, status) VALUES (?, ?, ?)');
            if (!$stmt_pre) {
                throw new Exception('Falha ao preparar inserção de presença: ' . $conn->error);
            }

            foreach ($_POST['presenca'] as $usuario_id => $status) {
                $usuario_id = filter_var($usuario_id, FILTER_VALIDATE_INT);
                if ($usuario_id === false) {
                    continue;
                }

                $status = sanitizeInput((string)$status);
                $stmt_pre->bind_param('iis', $id, $usuario_id, $status);
                $stmt_pre->execute();
            }
        }

        if (isset($_POST['delete_midias']) && is_array($_POST['delete_midias'])) {
            $stmt_select_midia = $conn->prepare('SELECT caminho FROM rdo_fotos WHERE id = ?');
            $stmt_delete_midia = $conn->prepare('DELETE FROM rdo_fotos WHERE id = ?');
            if (!$stmt_select_midia || !$stmt_delete_midia) {
                throw new Exception('Falha ao preparar remoção de mídias: ' . $conn->error);
            }

            foreach ($_POST['delete_midias'] as $midia_id) {
                $midia_id = filter_var($midia_id, FILTER_VALIDATE_INT);
                if ($midia_id === false) {
                    continue;
                }

                $stmt_select_midia->bind_param('i', $midia_id);
                $stmt_select_midia->execute();
                $result = $stmt_select_midia->get_result();

                if ($row = $result->fetch_assoc()) {
                    $uploadPath = __DIR__ . '/' . ltrim($row['caminho'], '/');
                    if (is_file($uploadPath)) {
                        unlink($uploadPath);
                    }
                }

                $stmt_delete_midia->bind_param('i', $midia_id);
                $stmt_delete_midia->execute();
            }
        }

        if (isset($_FILES['novas_midias']) && is_array($_FILES['novas_midias']['tmp_name'])) {
            foreach ($_FILES['novas_midias']['tmp_name'] as $index => $tmpName) {
                if (empty($tmpName) || $_FILES['novas_midias']['error'][$index] !== UPLOAD_ERR_OK) {
                    continue;
                }

                $upload = safeUploadFile(
                    [
                        'name' => $_FILES['novas_midias']['name'][$index],
                        'tmp_name' => $tmpName,
                        'error' => $_FILES['novas_midias']['error'][$index],
                        'size' => $_FILES['novas_midias']['size'][$index],
                    ],
                    ['jpg', 'jpeg', 'png', 'pdf'],
                    10 * 1024 * 1024,
                    __DIR__ . '/uploads'
                );

                $caminho_db = 'uploads/' . $upload['filename'];
                executeQuery($conn, 'INSERT INTO rdo_fotos (rdo_id, caminho) VALUES (?, ?)', 'is', $id, $caminho_db);
            }
        }

        $conn->commit();
        header('Location: listar_rdos.php?status=sucesso');
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        error_log('RDO update failure: ' . $e->getMessage());
        header('Location: listar_rdos.php?status=erro');
        exit();
    }
}
