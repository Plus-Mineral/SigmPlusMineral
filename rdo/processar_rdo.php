<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/rdo_equipamento.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');
require_once(__DIR__ . '/../helpers/rdo_historico.php');

// Validar token CSRF
if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
    die("Erro de segurança: Token CSRF inválido.");
}

// 1. CAPTURA E TRATAMENTO DE DADOS BÁSICOS
$data_rdo        = $_POST['data_rdo'];
$turno           = $_POST['turno'];
$clima           = $_POST['clima'];
$lider_turno     = $_POST['lider_turno'];
$nivel_agua_ok   = (int)$_POST['nivel_agua_ok'];
$calha_obstruida = (int)$_POST['calha_obstruida'];
$nivel_comportas = $_POST['nivel_comportas'];
$obstrucao_bicos = (int)$_POST['obstrucao_bicos'];
$mapa_obstrucao  = $obstrucao_bicos ? ($_POST['mapa_obstrucao'] ?? '') : '';
$comentarios     = $_POST['comentarios'];
$data_registro   = date('Y-m-d H:i:s');

// Função auxiliar para garantir que valores como "1,5" virem "1.5"
function limparDecimal($valor) {
    $valor = str_replace(',', '.', $valor);
    return (float)$valor;
}

// INICIAR TRANSAÇÃO
$conn->begin_transaction();

try {
    // 2. INSERIR REGISTRO PRINCIPAL
    $sql_rdo = "INSERT INTO rdo_mineracao (
                    data_rdo, clima, turno, lider_turno, nivel_agua_ok, 
                    calha_obstruida, nivel_comportas, obstrucao_bicos, mapa_obstrucao, 
                    comentarios, criado_em
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt_rdo = $conn->prepare($sql_rdo);
    $stmt_rdo->bind_param("ssssiiissss", 
        $data_rdo, $clima, $turno, $lider_turno, $nivel_agua_ok, 
        $calha_obstruida, $nivel_comportas, $obstrucao_bicos, $mapa_obstrucao, 
        $comentarios, $data_registro
    );
    
    if (!$stmt_rdo->execute()) {
        throw new Exception("Erro ao gravar RDO Principal: " . $stmt_rdo->error);
    }
    
    $rdo_id = $conn->insert_id;

    // 3. PROCESSAR LISTA DE PRESENÇA
    if (isset($_POST['presenca']) && is_array($_POST['presenca'])) {
        $stmt_pre = $conn->prepare("INSERT INTO rdo_presenca (rdo_id, usuario_id, status) VALUES (?, ?, ?)");
        foreach ($_POST['presenca'] as $id_do_usuario => $status_selecionado) {
            $u_id = (int)$id_do_usuario;
            $st = $conn->real_escape_string($status_selecionado);
            $stmt_pre->bind_param("iis", $rdo_id, $u_id, $st);
            $stmt_pre->execute();
        }
    }

    // 4. PROCESSAR AMOSTRAS DE DENSIDADE (Entrada e Saída)
if (isset($_POST['dens_hora']) && is_array($_POST['dens_hora'])) {
    // Note as novas colunas: vazao_m3h e tipo
    $stmt_den = $conn->prepare("INSERT INTO rdo_densidades (rdo_id, horario_amostra, valor_densidade, vazao_m3h, tipo) VALUES (?, ?, ?, ?, ?)");
    
    foreach ($_POST['dens_hora'] as $tipo => $horas) { // $tipo será 'entrada' ou 'saida'
        foreach ($horas as $key => $hora) {
            if (!empty($hora)) {
                $valor_dens = limparDecimal($_POST['dens_valor'][$tipo][$key]); 
                $vazao_m3h  = limparDecimal($_POST['dens_vazao'][$tipo][$key]);
                
                // sdd s -> string(hora), d(decimal dens), d(decimal vazao), s(tipo)
                $stmt_den->bind_param("isdds", $rdo_id, $hora, $valor_dens, $vazao_m3h, $tipo);
                $stmt_den->execute();
            }
        }
    }
}

    $mapaPadrao = obterUltimoMapaBicosPato($conn);
    $mapaConfigurado = count(array_filter(
        $mapaPadrao['mapa'],
        static fn($bico) => $bico['estado'] !== ''
    )) === count(idsBicosPato());
    if ($mapaConfigurado) {
        registrarMapaBicosPatoOperacao(
            $conn,
            $rdo_id,
            $mapaPadrao['mapa'],
            isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
            'Configuração inicial herdada do mapa padrão.',
            [
                'origem_mapa_global_versao' => $mapaPadrao['origem_global_versao'],
                'origem_mapa_rdo_id' => $mapaPadrao['origem_rdo_id'] ?? null,
            ]
        );
    }

    // 5. PROCESSAR REGISTRO DE PARADAS
    if (isset($_POST['area_parada']) && is_array($_POST['area_parada'])) {
        $sql_p = "INSERT INTO rdo_paradas (rdo_id, area, hora_inicio, hora_termino, real_min, motivo, previsao_min, horario_retomada) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_p = $conn->prepare($sql_p);

        foreach ($_POST['area_parada'] as $i => $area_val) {
            if (empty($area_val) || empty($_POST['motivo_parada'][$i])) continue;

            $h_ini = $_POST['hora_inicio'][$i];
            $h_fim = $_POST['hora_termino'][$i];
            $motivo_val = $_POST['motivo_parada'][$i];
            $prev_val = (int)$_POST['tempo_previsao'][$i];
            $retomada_val = (!empty($_POST['horario_retomada'][$i])) ? $_POST['horario_retomada'][$i] : '00:00:00';
            $real_min_val = (int)$_POST['tempo_real'][$i];

            $stmt_p->bind_param("isssisis", $rdo_id, $area_val, $h_ini, $h_fim, $real_min_val, $motivo_val, $prev_val, $retomada_val);
            $stmt_p->execute();
        }
    }

    // 6. UPLOAD DE FOTOS (Onde o problema acontecia)
    if (isset($_FILES['midia_rdo']) && !empty($_FILES['midia_rdo']['name'][0])) {
        // Usamos o caminho absoluto baseado no diretório do script
        $diretorio_fisico = __DIR__ . "/uploads/"; 
        
        foreach ($_FILES['midia_rdo']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['midia_rdo']['error'][$key] === UPLOAD_ERR_OK) {
                $extensao = strtolower(pathinfo($_FILES['midia_rdo']['name'][$key], PATHINFO_EXTENSION));
                $nome_unico = "RDO_" . $rdo_id . "_" . uniqid() . "." . $extensao;
                $destino = $diretorio_fisico . $nome_unico;
                $caminho_db = "uploads/" . $nome_unico;

                if (move_uploaded_file($tmp_name, $destino)) {
                    $stmt_f = $conn->prepare("INSERT INTO rdo_fotos (rdo_id, caminho) VALUES (?, ?)");
                    $stmt_f->bind_param("is", $rdo_id, $caminho_db);
                    $stmt_f->execute();
                }
            }
        }
    }

    registrarHistoricoEquipamentoRdo(
        $conn,
        $rdo_id,
        'rdo',
        isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null
    );
    registrarVersaoRdo(
        $conn,
        $rdo_id,
        'criacao',
        isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
        null
    );

    // Tudo certo! Grava permanentemente
    $conn->commit();
    registrarLog(
        $conn,
        'Lançou o RDO #' . $rdo_id . ' do turno ' . $turno . ' em ' . $data_rdo,
        'rdo_mineracao',
        'RDO #' . $rdo_id . ', turno ' . $turno . ', data ' . $data_rdo
    );
    header("Location: listar_rdos.php?status=sucesso");
    exit();

} catch (Exception $e) {
    // Se algo deu errado, desfaz tudo para não deixar lixo no banco
    $conn->rollback();
    die("Erro Crítico ao salvar RDO: " . $e->getMessage());
}
?>