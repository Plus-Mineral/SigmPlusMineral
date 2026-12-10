<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/rdo_equipamento.php');
require_once(__DIR__ . '/../helpers/rdo_historico.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validar token CSRF
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die("Erro de segurança: Token CSRF inválido.");
    }
    
    $id = (int)$_POST['id'];
    $justificativa = trim((string)($_POST['justificativa_edicao'] ?? ''));
    if (mb_strlen($justificativa, 'UTF-8') < 10) {
        die("Informe uma justificativa com pelo menos 10 caracteres.");
    }
    
    // Iniciar transação para segurança dos dados
    $conn->begin_transaction();

    try {
        garantirVersaoInicialRdo($conn, $id);
        // 1. DADOS MESTRES (RDO)
        $data_rdo       = $_POST['data_rdo'];
        $turno          = $_POST['turno'];
        $clima          = $_POST['clima'];
        $lider_turno    = $_POST['lider_turno'];
        $nivel_agua     = (int)$_POST['nivel_agua_ok'];
        $calha_obstruida = (int)($_POST['calha_obstruida'] ?? 0);
        $nivel_comportas = $_POST['nivel_comportas'] ?? 'Correto';
        $obstrucao      = (int)$_POST['obstrucao_bicos'];
        $mapa_obstrucao = $obstrucao ? ($_POST['mapa_obstrucao'] ?? '') : '';
        $comentarios    = $_POST['comentarios'] ?? '';

        $sql_update = "UPDATE rdo_mineracao SET 
                        data_rdo = ?, 
                        turno = ?, 
                        clima = ?, 
                        lider_turno = ?,
                        nivel_agua_ok = ?,
                        calha_obstruida = ?,
                        nivel_comportas = ?,
                        obstrucao_bicos = ?,
                        mapa_obstrucao = ?,
                        comentarios = ? 
                       WHERE id = ?";
        
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("ssssiisissi",
            $data_rdo, $turno, $clima, $lider_turno, $nivel_agua,
            $calha_obstruida, $nivel_comportas, $obstrucao, $mapa_obstrucao, $comentarios, $id
        );
        
        if (!$stmt_update->execute()) {
            throw new Exception("Erro ao atualizar dados mestres");
        }
        $stmt_update->close();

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

        // 3. ATUALIZAR DENSIDADES (Limpa os registros anteriores e insere os novos)
$conn->query("DELETE FROM rdo_densidades WHERE rdo_id = $id");

if (isset($_POST['dens_hora']) && is_array($_POST['dens_hora'])) {
    // Preparar a query para evitar SQL Injection e lidar com as novas colunas
    $stmt_den = $conn->prepare("INSERT INTO rdo_densidades (rdo_id, horario_amostra, valor_densidade, vazao_m3h, tipo) VALUES (?, ?, ?, ?, ?)");
    
    foreach ($_POST['dens_hora'] as $tipo => $horas) { 
        // $tipo será 'entrada' ou 'saida' vindo das chaves do array do formulário
        foreach ($horas as $key => $hora) {
            if (empty($hora)) continue;

            // Dentro do loop de densidades
$dens_raw = $_POST['dens_valor'][$tipo][$key];
// Substitui vírgula por ponto, mas mantém o ponto se já existir
$dens_limpa = str_replace(',', '.', $dens_raw);
$valor_dens_final = (float)$dens_limpa;

$vazao_raw = $_POST['dens_vazao'][$tipo][$key];
$vazao_limpa = str_replace(',', '.', $vazao_raw);
$valor_vazao_final = (float)$vazao_limpa;

            // Vincula os parâmetros: i (int), s (string), d (double/float), d (double/float), s (string)
            $stmt_den->bind_param("isdds", $id, $hora, $valor_dens_final, $valor_vazao_final, $tipo);
            $stmt_den->execute();
        }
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

        registrarHistoricoEquipamentoRdo(
            $conn,
            $id,
            'rdo',
            isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null
        );
        registrarVersaoRdo(
            $conn,
            $id,
            'edicao',
            isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
            $justificativa
        );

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