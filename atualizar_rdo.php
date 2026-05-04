<?php
require_once('auth.php');
require_once(__DIR__ . '/../config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)$_POST['id'];
    
    // Iniciar transação para segurança dos dados
    $conn->begin_transaction();

    try {
        // 1. DADOS MESTRES (RDO)
        $data_rdo       = $conn->real_escape_string($_POST['data_rdo']);
        $turno          = $conn->real_escape_string($_POST['turno']);
        $clima          = $conn->real_escape_string($_POST['clima']);
        $lider_turno    = $conn->real_escape_string($_POST['lider_turno']);
        $nivel_agua     = (int)$_POST['nivel_agua_ok'];
        $obstrucao      = (int)$_POST['obstrucao_bicos'];
        $mapa_obstrucao = $conn->real_escape_string($_POST['mapa_obstrucao'] ?? '');
        $comentarios    = $conn->real_escape_string($_POST['comentarios'] ?? '');

        $sql_update = "UPDATE rdo_mineracao SET 
                        data_rdo = '$data_rdo', 
                        turno = '$turno', 
                        clima = '$clima', 
                        lider_turno = '$lider_turno',
                        nivel_agua_ok = $nivel_agua,
                        obstrucao_bicos = $obstrucao,
                        mapa_obstrucao = '$mapa_obstrucao',
                        comentarios = '$comentarios'
                       WHERE id = $id";

        if (!$conn->query($sql_update)) throw new Exception("Erro ao atualizar dados mestres");

        // 2. ATUALIZAR PARADAS
        $conn->query("DELETE FROM rdo_paradas WHERE rdo_id = $id");
        if (isset($_POST['area_parada']) && is_array($_POST['area_parada'])) {
            foreach ($_POST['area_parada'] as $key => $area) {
                if (empty($area)) continue;
                
                $area      = $conn->real_escape_string($area);
                $h_inicio  = $conn->real_escape_string($_POST['hora_inicio'][$key]);
                $h_termino = $conn->real_escape_string($_POST['hora_termino'][$key]);
                $motivo    = $conn->real_escape_string($_POST['motivo_parada'][$key]);
                $h_retomada = !empty($_POST['horario_retomada'][$key]) ? $conn->real_escape_string($_POST['horario_retomada'][$key]) : '00:00:00';

                // Cálculo de tempo real
                $start = new DateTime($h_inicio);
                $end   = new DateTime($h_termino);
                if ($end < $start) { $end->modify('+1 day'); }
                $intervalo = $start->diff($end);
                $minutos_reais = ($intervalo->days * 24 * 60) + ($intervalo->h * 60) + $intervalo->i;

                $conn->query("INSERT INTO rdo_paradas (rdo_id, area, hora_inicio, horario_retomada, hora_termino, real_min, motivo) 
                              VALUES ($id, '$area', '$h_inicio', '$h_retomada', '$h_termino', $minutos_reais, '$motivo')");
            }
        }

        // 3. ATUALIZAR DENSIDADES
        $conn->query("DELETE FROM rdo_densidades WHERE rdo_id = $id");
        if (isset($_POST['densidade_hora']) && is_array($_POST['densidade_hora'])) {
            foreach ($_POST['densidade_hora'] as $key => $hora) {
                if (empty($hora)) continue;
                $valor_limpo = str_replace(',', '.', str_replace('.', '', $_POST['densidade_valor'][$key]));
                $valor_final = (float)$valor_limpo;
                $conn->query("INSERT INTO rdo_densidades (rdo_id, horario_amostra, valor_densidade) VALUES ($id, '$hora', $valor_final)");
            }
        }

        // 4. ATUALIZAR PRESENÇA
        $conn->query("DELETE FROM rdo_presenca WHERE rdo_id = $id");
        if (isset($_POST['presenca']) && is_array($_POST['presenca'])) {
            $stmt_pre = $conn->prepare("INSERT INTO rdo_presenca (rdo_id, usuario_id, status) VALUES (?, ?, ?)");
            foreach ($_POST['presenca'] as $usuario_id => $status) {
                $stmt_pre->bind_param("iis", $id, $usuario_id, $status);
                $stmt_pre->execute();
            }
        }

        // 5. DELETAR MÍDIAS MARCADAS
        if (isset($_POST['delete_midias'])) {
            foreach ($_POST['delete_midias'] as $midia_id) {
                $midia_id = (int)$midia_id;
                $res = $conn->query("SELECT caminho FROM rdo_fotos WHERE id = $midia_id");
                if ($row = $res->fetch_assoc()) {
                    $caminho_arquivo = __DIR__ . "/" . $row['caminho'];
                    if (file_exists($caminho_arquivo)) unlink($caminho_arquivo);
                }
                $conn->query("DELETE FROM rdo_fotos WHERE id = $midia_id");
            }
        }

        // 6. UPLOAD DE NOVAS MÍDIAS (Adicionado)
        if (isset($_FILES['novas_midias']) && !empty($_FILES['novas_midias']['name'][0])) {
            $diretorio_fisico = __DIR__ . "/uploads/";
            foreach ($_FILES['novas_midias']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['novas_midias']['error'][$key] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['novas_midias']['name'][$key], PATHINFO_EXTENSION));
                    $nome_unico = "RDO_EDIT_" . $id . "_" . uniqid() . "." . $ext;
                    
                    if (move_uploaded_file($tmp_name, $diretorio_fisico . $nome_unico)) {
                        $caminho_db = "uploads/" . $nome_unico;
                        $conn->query("INSERT INTO rdo_fotos (rdo_id, caminho) VALUES ($id, '$caminho_db')");
                    }
                }
            }
        }

        // Se chegou aqui, confirma todas as alterações
        $conn->commit();
        header("Location: listar_rdos.php?status=sucesso");
        exit;

    } catch (Exception $e) {
        // Se deu erro, desfaz tudo
        $conn->rollback();
        die("Erro ao atualizar: " . $e->getMessage());
    }
}