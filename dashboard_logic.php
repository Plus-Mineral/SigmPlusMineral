<?php
/**
 * SIGM - SISTEMA INTEGRADO DE GESTÃO MINERAL
 * DASHBOARD LOGIC - LÓGICA SEPARADA DO DASHBOARD
 */

// -------------------------------------------------------------------------
// 1. CONFIGURAÇÕES, SEGURANÇA E SESSÃO
// -------------------------------------------------------------------------
require_once('auth.php'); // Certifique-se que session_start() está aqui
require_once(__DIR__ . '/cfg/config.php');

// Inicializar ErrorHandler para capturar erros e salvar logs
require_once(__DIR__ . '/helpers/ErrorHandler.php');
ErrorHandler::init();

date_default_timezone_set('America/Sao_Paulo');

$id_logado   = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$nome_usuario = $_SESSION['nome'] ?? 'Usuário';
$cargo_usuario = $_SESSION['funcao'] ?? 'Não Definido';
$hoje         = date('Y-m-d');
$mes_atual    = date('m');
$ano_atual    = date('Y');

// -------------------------------------------------------------------------
// 2. FUNÇÕES DE PROCESSAMENTO (LÓGICA UNIFICADA)
// -------------------------------------------------------------------------

/**
 * Processa paradas separando Operação (P1), Itaminas (P2) e Manutenção (HM)
 * HM afeta a DF, enquanto P1 e P2 são perdas de Utilização.
 */
function processarParadasUnificadas($result_set) {
    $dados = [
        'p1' => 0,          // Perdas Internas (Operação)
        'p2' => 0,          // Perdas Externas (Itaminas)
        'hm' => 0,          // Horas de Manutenção (Mec/Eletr)
        'manut_para_df' => 0, // Tempo real que parou a máquina (descontando sobreposições se houver)
        'mecanica' => 0, 'eletrica' => 0, 'processo' => 0,
        'mecanica_aprov' => 0, 'eletrica_aprov' => 0, 'processo_aprov' => 0
    ];

    $manutencoes = [];
    $janelas_itaminas = [];

    while ($row = $result_set->fetch_assoc()) {
        $minutos = (int)$row['real_min'];
        $area = mb_strtolower($row['area'] ?? '', 'UTF-8');

        $h_ini = strtotime($row['hora_inicio']);
        $h_fim = (!empty($row['horario_retomada']) && $row['horario_retomada'] !== '00:00:00')
                 ? strtotime($row['horario_retomada'])
                 : strtotime($row['hora_termino']);

        // 1. Identifica Perdas Externas (P2 - Itaminas)
        if (strpos($area, 'itaminas') !== false) {
            $dados['p2'] += $minutos;
            $janelas_itaminas[] = ['ini' => $h_ini, 'fim' => $h_fim];
        }
        // 2. Identifica Manutenção (HM)
        elseif (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false ||
                strpos($area, 'eletrica') !== false || strpos($area, 'elétrica') !== false) {

            $cat = (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false) ? 'mecanica' : 'eletrica';

            $dados['hm'] += $minutos;
            $dados[$cat] += $minutos;
            $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => $cat];

            // Impacto na DF (Tempo cronológico da parada)
            if ($h_fim > $h_ini) {
                $dados['manut_para_df'] += ($h_fim - $h_ini) / 60;
            }
        }
        // 3. Identifica Perdas Internas/Operação (P1)
        else {
            // Se for 'processo' ou qualquer outra área operacional (ex: demora pra descer)
            $dados['p1'] += $minutos;
            if (strpos($area, 'processo') !== false) {
                $dados['processo'] += $minutos;
                $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => 'processo'];
            }
        }
    }

    // 4. Cálculo de Aproveitamento HM dentro de janelas Itaminas
    foreach ($manutencoes as $m) {
        foreach ($janelas_itaminas as $j) {
            $overlap_ini = max($m['ini'], $j['ini']);
            $overlap_fim = min($m['fim'], $j['fim']);

            if ($overlap_ini < $overlap_fim) {
                $dados[$m['cat'] . '_aprov'] += ($overlap_fim - $overlap_ini) / 60;
            }
        }
    }
    return $dados;
}

/**
 * Mix de Produção sincronizado com Qualidade e Horários de Retomada
 */
function calcularMixSincronizado($conn, $data, $turno_nome, $h_total_turno, $m3_hora_base) {
    $volumes = ['high' => 0, 'std' => 0, 'low' => 0];

    $sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
    $stmt_q = $conn->prepare($sql_q);
    $stmt_q->bind_param("s", $data);
    $stmt_q->execute();
    $amostras = $stmt_q->get_result()->fetch_all(MYSQLI_ASSOC);

    $tempo_atual = strtotime($data . ' 08:00:00');
    $fim_turno   = $tempo_atual + ($h_total_turno * 3600);

    if (empty($amostras)) {
        $volumes['low'] = $m3_hora_base * $h_total_turno;
        return $volumes;
    }

    $sql_p = "SELECT SUM(TIMESTAMPDIFF(MINUTE, p.hora_inicio,
                CASE WHEN p.horario_retomada IS NULL OR p.horario_retomada = '00:00:00' THEN p.hora_termino ELSE p.horario_retomada END))
              FROM rdo_paradas p
              JOIN rdo_mineracao r ON p.rdo_id = r.id
              WHERE r.data_rdo = ? AND r.turno = ? AND p.hora_inicio < ?
              AND (CASE WHEN p.horario_retomada = '00:00:00' OR p.horario_retomada IS NULL THEN p.hora_termino ELSE p.horario_retomada END) > ?";

    $st_p = $conn->prepare($sql_p);

    foreach ($amostras as $am) {
        $hora_amostra = strtotime($data . ' ' . $am['hora_amostra']);
        $fim_janela   = min($hora_amostra, $fim_turno);

        if ($fim_janela > $tempo_atual) {
            $h_fim_sql = date('H:i:s', $fim_janela);
            $h_ini_sql = date('H:i:s', $tempo_atual);

            $st_p->bind_param("ssss", $data, $turno_nome, $h_fim_sql, $h_ini_sql);
            $st_p->execute();
            $min_parados = $st_p->get_result()->fetch_row()[0] ?? 0;

            $vol_liquido = ($m3_hora_base * (($fim_janela - $tempo_atual) / 3600)) - (($min_parados / 60) * $m3_hora_base);
            $teor = (float)str_replace(',', '.', $am['concentrado_fe']);
            $cat = ($teor >= 62) ? 'high' : (($teor >= 60) ? 'std' : 'low');

            if ($vol_liquido > 0) $volumes[$cat] += $vol_liquido;
            $tempo_atual = $fim_janela;
        }
    }
    $st_p->close();
    return $volumes;
}

// -------------------------------------------------------------------------
// 3. ALERTAS (DP, ADM E ALMOXARIFADO)
// -------------------------------------------------------------------------
$exibir_alerta_experiencia = false;
$lista_alertas_experiencia = [];

$exibir_alerta = false; $lista_alertas = [];
if ($is_dp || $is_master) {
    // Adicionei os aliases (AS) para as colunas que o seu HTML espera receber
    $sql_experiencia = "SELECT
            nome_completo,
            DATE_ADD(data_contratacao, INTERVAL 90 DAY) as data_vencimento,
            DATEDIFF(DATE_ADD(data_contratacao, INTERVAL 90 DAY), '$hoje') as dias_para_vencer
        FROM usuarios
        WHERE status_conta = 'Ativo'
        AND experiencia_tratada = 0
        AND DATEDIFF(DATE_ADD(data_contratacao, INTERVAL 90 DAY), '$hoje') <= 7";

    $res = $conn->query($sql_experiencia);
    if($res && $res->num_rows > 0) {
        $exibir_alerta = true;
        while($r = $res->fetch_assoc()) $lista_alertas[] = $r;
    }
}



// Alerta de Assinaturas Pendentes (Para o Usuário Logado)
$pendentes_count = 0;
$res_user = $conn->query("SELECT matricula FROM usuarios WHERE id = $id_logado");
if($u = $res_user->fetch_assoc()){
    $mat = $u['matricula'];
    $sql_assinatura = "SELECT COUNT(*) FROM almoxarifado_movimentacao
                       WHERE usuario_matricula = '$mat'
                       AND status_assinatura = 'pendente'";
    $pendentes_count = $conn->query($sql_assinatura)->fetch_row()[0];
}

// -------------------------------------------------------------------------
// 4. METAS E PRODUÇÃO DO MÊS
// -------------------------------------------------------------------------
$metas = [];
$res_metas = $conn->query("SELECT tipo, valor_m3 FROM metas_producao");
while($m = $res_metas->fetch_assoc()) $metas[$m['tipo']] = $m['valor_m3'];

$prod_dia = 0; $prod_semana = 0; $prod_mes = 0;
$stmt_m = $conn->prepare("SELECT * FROM producao_mineracao WHERE MONTH(data_registro) = ? AND YEAR(data_registro) = ?");
$stmt_m->bind_param("ii", $mes_atual, $ano_atual);
$stmt_m->execute();
$res_master = $stmt_m->get_result();

while($row = $res_master->fetch_assoc()) {
    $mix = calcularMixSincronizado($conn, $row['data_registro'], $row['turno'], ($row['horas_totais_turno'] ?: 12), $row['concentrado_m3']);
    $total_item = array_sum($mix);
    if ($row['data_registro'] == $hoje) $prod_dia += $total_item;
    if (date('W', strtotime($row['data_registro'])) == date('W')) $prod_semana += $total_item;
    $prod_mes += $total_item;
}

$hoje = date('Y-m-d');

// Preparar cards de metas
$metas_cards = [];
foreach($metas as $tipo => $valor) {
    $pct = $valor > 0 ? ($prod_mes / $valor) * 100 : 0;
    $cor = $pct >= 100 ? 'success' : ($pct >= 80 ? 'warning' : 'danger');
    $metas_cards[] = [$tipo, $valor, $pct, $cor];
}

// Calcular mix de qualidade mensal
$vol_high = 0; $vol_std = 0; $vol_low = 0;
$stmt_mix = $conn->prepare("SELECT * FROM producao_mineracao WHERE MONTH(data_registro) = ? AND YEAR(data_registro) = ?");
$stmt_mix->bind_param("ii", $mes_atual, $ano_atual);
$stmt_mix->execute();
$res_mix = $stmt_mix->get_result();

while($row = $res_mix->fetch_assoc()) {
    $mix = calcularMixSincronizado($conn, $row['data_registro'], $row['turno'], ($row['horas_totais_turno'] ?: 12), $row['concentrado_m3']);
    $vol_high += $mix['high'] ?? 0;
    $vol_std += $mix['std'] ?? 0;
    $vol_low += $mix['low'] ?? 0;
}

// -------------------------------------------------------------------------
// 5. INDICADORES DO PERÍODO SELECIONADO (FILTRO)
// -------------------------------------------------------------------------
$per_dias_sel = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 7;
$per_data_ini = date('Y-m-d', strtotime("-$per_dias_sel days"));
$data_transicao_24h = "2026-05-05";

$per_min_cal = 0;
for ($i = 0; $i < $per_dias_sel; $i++) {
    $data_check = date('Y-m-d', strtotime("-$i days"));
    $base_minutos_dia = ($data_check >= $data_transicao_24h) ? 1440 : 720;

    if ($data_check < $hoje) {
        $per_min_cal += $base_minutos_dia;
    } else {
        // Tempo real dia atual
        $agora = new DateTime();
        if ($data_check >= $data_transicao_24h) {
            $inicio = new DateTime("00:00");
            $diff = $inicio->diff($agora);
            $minutos_passados = ($diff->h * 60) + $diff->i;
            $per_min_cal += min(1440, $minutos_passados);
        } else {
            $hora_atual = $agora->format('H:i');
            $limite = ($hora_atual > "20:00") ? "20:00" : ($hora_atual < "08:00" ? "08:00" : $hora_atual);
            $diff = (new DateTime("08:00"))->diff(new DateTime($limite));
            $per_min_cal += ($diff->h * 60) + $diff->i;
        }
    }
}

// Busca os dados
$sql_per = "SELECT p.* FROM rdo_paradas p
            INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
            WHERE r.data_rdo BETWEEN '$per_data_ini' AND '$hoje'";
$per_res = processarParadasUnificadas($conn->query($sql_per));

// --- CORREÇÃO DOS INDICADORES ---
if ($per_min_cal > 0) {
    // HM Total (Mec + Ele)
    $total_minutos_hm = $per_res['mecanica'] + $per_res['eletrica'];
    $per_hm_pct = ($total_minutos_hm / $per_min_cal) * 100;

    // DF: Disponibilidade Física (Calendário - Apenas o que foi HM Real e NÃO aproveitado)
    // Usamos 'manut_para_df' que a função deve retornar subtraindo os aproveitamentos
    $per_df_pct = (($per_min_cal - $per_res['manut_para_df']) / $per_min_cal) * 100;

    // P i (Operação) e P e (Itaminas)
    $per_p1_pct = ($per_res['p1'] / $per_min_cal) * 100;
    $per_p2_pct = ($per_res['p2'] / $per_min_cal) * 100;

    // Utilização Efetiva (O que sobrou de tempo produtivo real)
    // UT = (Calendário - P1 - P2 - HM_que_não_foi_aproveitado)
    $total_perdas = $per_res['p1'] + $per_res['p2'] + $per_res['manut_para_df'];
    $per_ut_pct = (max(0, $per_min_cal - $total_perdas)) / $per_min_cal * 100;
}

// Definir cor baseada na utilização efetiva
$per_cor_meta = 'danger';
if (isset($per_ut_pct)) {
    if ($per_ut_pct >= 80) $per_cor_meta = 'success';
    elseif ($per_ut_pct >= 60) $per_cor_meta = 'warning';
    else $per_cor_meta = 'danger';
}

// -------------------------------------------------------------------------
// 6. PROCESSAMENTO DO ÚLTIMO RDO (Dinâmico 12h/24h)
// -------------------------------------------------------------------------
$sql_last = "SELECT r.id, r.data_rdo
             FROM rdo_mineracao r
             INNER JOIN rdo_paradas p ON r.id = p.rdo_id
             ORDER BY r.data_rdo DESC, r.id DESC LIMIT 1";

$res_ult = $conn->query($sql_last);

if ($u = $res_ult->fetch_assoc()) {
    $ult_id = $u['id'];
    $ult_data = $u['data_rdo'];

    // Define se a base do último RDO é 12h ou 24h
    $base_ultimo_dia = ($ult_data >= $data_transicao_24h) ? 1440 : 720;

    // Se o último RDO for de hoje, usa o per_min_cal calculado no loop anterior para tempo real
    if ($ult_data == $hoje) {
        // Precisamos apenas dos minutos do dia de hoje
        $agora = new DateTime();
        if ($ult_data >= $data_transicao_24h) {
            $diff = (new DateTime("00:00"))->diff($agora);
            $ult_min_cal = ($diff->h * 60) + $diff->i;
        } else {
            $limite = (date('H:i') > "20:00") ? "20:00" : (date('H:i') < "08:00" ? "08:00" : date('H:i'));
            $diff = (new DateTime("08:00"))->diff(new DateTime($limite));
            $ult_min_cal = ($diff->h * 60) + $diff->i;
        }
    } else {
        $ult_min_cal = $base_ultimo_dia;
    }

    $sql_paradas = "SELECT * FROM rdo_paradas WHERE rdo_id = $ult_id";
    $query_paradas = $conn->query($sql_paradas);
    $ult_res = processarParadasUnificadas($query_paradas);
    $query_paradas->data_seek(0);

    if ($ult_min_cal > 0) {
        $ult_df_pct = (($ult_min_cal - $ult_res['manut_para_df']) / $ult_min_cal) * 100;
        $total_hm_minutos = $ult_res['mecanica'] + $ult_res['eletrica'] + $ult_res['processo'];
        $ult_hm_pct = ($total_hm_minutos / $ult_min_cal) * 100;

        $total_paradas_ult = $ult_res['p1'] + $ult_res['p2'] + $ult_res['manut_para_df'];
        $ult_ut_pct = (max(0, $ult_min_cal - $total_paradas_ult)) / $ult_min_cal * 100;

        $ult_p1_pct = ($ult_res['p1'] / $ult_min_cal) * 100;
        $ult_p2_pct = ($ult_res['p2'] / $ult_min_cal) * 100;
    }
}
// -------------------------------------------------------------------------
// 7. STATUS OPERACIONAL E CLIMA
// -------------------------------------------------------------------------
$hg_key = 'https://api.hgbrasil.com/weather?woeid=451592';
$cidade = 'Sarzedo,MG';
$url = "https://api.hgbrasil.com/weather?key={$hg_key}&city_name=" . urlencode($cidade);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 2);
$clima_json = curl_exec($ch);
curl_close($ch);

$dados_clima = json_decode($clima_json, true);
$temp_atual  = $dados_clima['results']['temp'] ?? '--';
$clima_desc  = $dados_clima['results']['description'] ?? 'N/I';
$rdo_status = $conn->query("SELECT obstrucao_bicos, mapa_obstrucao, data_rdo
                            FROM rdo_mineracao
                            ORDER BY data_rdo DESC, id DESC
                            LIMIT 1")->fetch_assoc();

// Verifica se existe algum RDO no banco antes de processar
if ($rdo_status) {
    $tem_obstrucao = (int)($rdo_status['obstrucao_bicos'] ?? 0) === 1;

    // Lógica de Limpeza Robusta:
    $mapa_bruto = $rdo_status['mapa_obstrucao'] ?? '';
    // Substitui | por vírgula, explode, e limpa espaços
    $mapa_bicos = array_filter(array_map('trim', explode(',', str_replace('|', ',', $mapa_bruto))));

    // Opcional: Você pode exibir a data da última atualização no alerta
    $data_ultima_rdo = date('d/m/Y', strtotime($rdo_status['data_rdo']));
} else {
    $tem_obstrucao = false;
    $mapa_bicos = [];
}


// -------------------------------------------------------------------------
// 8. ANÁLISE DE PARADAS (ÚLTIMOS 7 DIAS)
// -------------------------------------------------------------------------
$sql_areas = "SELECT p.area, COUNT(*) as total
              FROM rdo_paradas p
              INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
              WHERE r.data_rdo >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              GROUP BY p.area ORDER BY total DESC";

$res_areas = $conn->query($sql_areas);
$labels = []; $valores = [];

if ($res_areas && $res_areas->num_rows > 0) {
    while($row = $res_areas->fetch_assoc()){
        $labels[]  = !empty($row['area']) ? $row['area'] : "Operacional";
        $valores[] = (int)$row['total'];
    }
} else {
    $labels = ["Sem Ocorrências"]; $valores = [0];
}
?>