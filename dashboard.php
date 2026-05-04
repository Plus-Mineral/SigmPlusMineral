<?php
/**
 * SIGM - SISTEMA INTEGRADO DE GESTÃO MINERAL
 * DASHBOARD PRINCIPAL - ESTRUTURA REORGANIZADA E CORRIGIDA
 */

// -------------------------------------------------------------------------
// 1. CONFIGURAÇÕES, SEGURANÇA E SESSÃO
// -------------------------------------------------------------------------
require_once('auth.php'); // Certifique-se que session_start() está aqui
require_once(__DIR__ . '/../config.php');
date_default_timezone_set('America/Sao_Paulo');

$id_logado   = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$nome_user    = $_SESSION['nome'] ?? 'Usuário';
$cargo_user   = $_SESSION['funcao'] ?? 'Não Definido';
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




<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
    /* 1. VARIÁVEIS E BASE */
    :root { 
        --sidebar-width: 280px; 
        --plus-dark: #073532; 
        --plus-gold: #c5a059; 
        --plus-accent: #0a4d49; 
        --bg-body: #f4f7f6;
    }

    body { 
        background-color: var(--bg-body); 
        font-family: 'Inter', sans-serif; 
        overflow-x: hidden; 
    }

    /* 2. ESTRUTURA DAS SIDEBARS (COMUM) */
    .sidebar-common {
        position: fixed;
        top: 0;
        height: 100vh;
        width: var(--sidebar-width);
        background: var(--plus-dark);
        z-index: 1100;
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    /* Esquerda (Menu Principal) */
    .left-sidebar {
        left: 0;
        transform: translateX(-100%);
        border-right: 1px solid rgba(255,255,255,0.1);
    }
    
    /* Direita (Perfil) */
    .right-sidebar {
        right: 0;
        transform: translateX(100%);
        border-left: 1px solid rgba(255,255,255,0.1);
    }

    /* Estado Ativo para ambas */
    .sidebar-common.active { transform: translateX(0); }

    /* 3. ELEMENTOS INTERNOS DA SIDEBAR */
    .flex-grow-1 {
        flex-grow: 1;
        overflow-y: auto;
        overflow-x: hidden;
    }

    .flex-shrink-0 { flex-shrink: 0; }

    .nav-link { 
        color: rgba(255,255,255,0.7) !important; 
        padding: 12px 20px !important; 
        margin: 2px 15px; 
        border-radius: 8px; 
        font-size: 0.85rem; 
        display: flex; 
        align-items: center; 
        text-decoration: none; 
        transition: 0.2s;
    }

    .nav-link i { margin-right: 10px; font-size: 1.1rem; }
    .nav-link:hover { background: var(--plus-accent); color: #fff !important; }
    .nav-link.active { 
        background: var(--plus-gold) !important; 
        color: #fff !important; 
        box-shadow: 0 4px 12px rgba(197, 160, 89, 0.3); 
    }

    .section-header {
        font-size: 0.65rem;
        color: var(--plus-gold);
        font-weight: 700;
        padding: 20px 0 5px 20px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    /* 4. CABEÇALHO E CONTEÚDO */
    .mobile-header { 
        display: none; 
        background: var(--plus-dark); 
        color: white; 
        height: 60px;
        padding: 0 15px; 
        justify-content: space-between; 
        align-items: center; 
        position: sticky; 
        top: 0; 
        z-index: 1000; 
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }

    #content { 
        padding: 20px; 
        transition: margin 0.3s ease; 
    }

    /* Overlay */
    .sidebar-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0,0,0,0.6);
        z-index: 1050;
        display: none;
        backdrop-filter: blur(2px);
    }
    .sidebar-overlay.active { display: block; }

    /* 5. ELEMENTOS GRÁFICOS (ESPINHA/BICOS) */
    #container-espinha {
        display: flex !important;
        gap: 6px;
        padding: 20px;
        background: #fff;
        border-radius: 12px;
        justify-content: center;
        width: fit-content;
        margin: 0 auto;
    }

    .bico-mapa {
        width: 16px;
        height: 16px;
        background-color: #e9ecef;
        border: 1px solid #dee2e6;
        border-radius: 2px;
    }

    .bico-mapa.obstruido {
        background-color: #ff0000 !important;
        border-color: #900000 !important;
        box-shadow: 0 0 6px rgba(255, 0, 0, 0.7);
    }

    /* 6. RESPONSIVIDADE (TABLETS E CELULARES) */
    @media (max-width: 992px) {
        .mobile-header { display: flex; }
        #content { margin-left: 0 !important; }
    }

    /* Desktop View (Sidebar Esquerda Fixa) */
    @media (min-width: 993px) {
        .left-sidebar { transform: translateX(0); }
        #content { margin-left: var(--sidebar-width); }
        #sidebar-left .btn-close-sidebar { display: none; } /* Esconde X na esquerda se fixo */
    }

    /* Custom Scrollbar */
    .custom-scrollbar::-webkit-scrollbar { width: 4px; }
    .custom-scrollbar::-webkit-scrollbar-thumb {
        background: rgba(255,255,255,0.1);
        border-radius: 10px;
    }
</style>
</head>
<body>

<div id="overlay-left" class="sidebar-overlay" onclick="toggleLeft()"></div>
<div id="overlay-right" class="sidebar-overlay" onclick="toggleRight()"></div>

<div class="mobile-header shadow d-flex align-items-center justify-content-between px-3">
    <button class="btn text-white p-0" onclick="toggleLeft()"><i class="bi bi-list fs-2"></i></button>
    
    <h5 class="mb-0 fw-bold text-white">PLUS <span style="color: var(--plus-gold)">MINERAL</span></h5>
    
    <button class="btn text-white p-0" onclick="toggleRight()"><i class="bi bi-person-circle fs-3"></i></button>
</div>



<nav id="sidebar-left" class="sidebar-common left-sidebar d-flex flex-column">
    <div class="p-4 text-center border-bottom border-secondary border-opacity-10 flex-shrink-0">
        <h3 class="fw-bold text-primary mb-0">Plus Mineral S.A.</h3>
    </div>

    <div class="flex-grow-1 py-3 overflow-y-auto custom-scrollbar">
        <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Principal</div>
        <a href="dashboard.php" class="nav-link active"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>

        <?php if (in_array($cargo_user, array_merge($acesso_operacional, $acesso_logistico, $acesso_gerencial, $acesso_supervisao))): ?>
            <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Operacional</div>
            <a href="producao.php" class="nav-link"><i class="bi bi-hammer"></i><span>Produção</span></a>
            <a href="listar_rdos.php" class="nav-link"><i class="bi bi-journal-text"></i><span>RDO Digital</span></a>
			<a href="manutencao/solicitar_servico.php" class="nav-link"><i class="bi bi-journal-text"></i><span>Solicitar Manutenção</span></a>
			            
            <?php if (in_array($cargo_user, $acesso_qualidade)): ?>
                <a href="dashboard_qualidade.php" class="nav-link"><i class="bi bi-shield-check"></i><span>Qualidade</span></a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (in_array($cargo_user, $acesso_supervisao)): ?>
            <a href="relatorios.php" class="nav-link"><i class="bi bi-bar-chart-line"></i><span>Relatórios BI</span></a>
        <?php endif; ?>
        
        <?php if (in_array($cargo_user, array_merge($acesso_tecnico, $acesso_mecanica, $acesso_eletrica))): ?>
        <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Ordem de Serviço</div>
        <a href="manutencao/executar_os.php" class="nav-link">
        <i class="bi bi-tools me-2 text-warning"></i>
        <span>Ordens</span>
    </a>
        
        <?php endif; ?>
<?php if (in_array($cargo_user, $acesso_tecnico)): ?>
<div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Manuntenção</div>
            
<a href="manutencao/gerenciar_os.php" class="nav-link">
        <i class="bi bi-gear-wide-connected"></i>
        <span>Gestão de Manutenção</span>
    </a>
<?php endif; ?>

        <?php if (in_array($cargo_user, $acesso_logistico)): ?>
            <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Logística</div>
            <a href="frotas/frota.php" class="nav-link"><i class="bi bi-truck"></i><span>Controle de Frotas</span></a>
            <a href="frotas/lancar_abastecimento.php" class="nav-link"><i class="bi bi-fuel-pump-fill"></i><span>Abastecimento</span></a>
        <?php endif; ?>
		
		<?php if ($is_almoxarife || in_array($cargo_user, $acesso_almoxarife)): ?>
    <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Suprimentos</div>
    <a href="almoxarifado/almoxarifado_dashboard.php" class="nav-link">
        <i class="bi bi-box-seam-fill"></i>
        <span>Almoxarifado</span>
    </a>
<?php endif; ?>
<?php if (in_array($cargo_user, $acesso_administrativo)): ?>
<a href="Compras/facilities.php" class="nav-link">
        <i class="bi bi-box-seam-fill"></i>
        <span>Facilities</span>
    </a>
<?php endif; ?>

<?php if ($is_seguranca || in_array($cargo_user, $acesso_seguranca)): ?>
    <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Segurança</div>
    <a href="seguranca/seguranca_dashboard.php" class="nav-link">
        <i class="bi bi-shield-shaded"></i>
        <span>SSMA</span>
    </a>
<?php endif; ?>

<?php if ($is_logistico || in_array($cargo_user, $acesso_logistico)): ?>
    <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">
        Segurança
    </div>

    <a href="seguranca/visualizar_credencial.php?matricula=<?= $mat ?>" 
       target="_blank" 
       class="nav-link d-flex align-items-center mt-2" 
       style="padding: 10px 20px; color: #fff; text-decoration: none; transition: 0.3s; background: rgba(212, 175, 55, 0.05); border-left: 3px solid transparent;"
       onmouseover="this.style.borderLeft='3px solid #D4AF37'; this.style.background='rgba(212, 175, 55, 0.1)'"
       onmouseout="this.style.borderLeft='3px solid transparent'; this.style.background='rgba(212, 175, 55, 0.05)'">
        
        <i class="bi bi-shield-shaded me-3" style="color: #D4AF37; font-size: 1.1rem;"></i>
        <span style="font-size: 0.85rem; font-weight: 500;">Credencial Digital</span>
        
        <span class="badge ms-auto" style="font-size: 0.6rem; background: rgba(212, 175, 55, 0.2); color: #D4AF37; border: 1px solid rgba(212, 175, 55, 0.3);">VIEW</span>
    </a>
<?php endif; ?>

        <?php if (in_array($cargo_user, $acesso_dp)): ?>
            <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Recursos Humanos</div>
            <a href="dp/gestao_dp.php" class="nav-link"><i class="bi bi-people-fill"></i><span>Gestão de Pessoal (DP)</span></a>
        <?php endif; ?>
        
        <?php if (in_array($cargo_user, $acesso_gerencial)): ?>
    <div class="section-header mt-4 text-uppercase" style="font-size: 0.65rem; color: #D4AF37; font-weight: 700; padding-left: 20px; letter-spacing: 1px; text-shadow: 0px 0px 5px rgba(212, 175, 55, 0.2);">Gerência</div>
    <a href="configuracoes_metas.php" class="nav-link"><i class="bi bi-sliders text-warning"></i><span>Metas do Sistema</span></a>
    
    <a href="../relatorios/relatorio_executivo.php" class="nav-link">
        <i class="bi bi-bar-chart-line"></i><span> Relatório Executivo</span>
    </a>
    
    <a href="../relatorios/calendario.php" class="nav-link">
        <i class="bi bi-calendar3"></i><span> Calendário</span>
    </a>
<?php endif; ?>

        <?php if (in_array($cargo_user, $acesso_master)): ?>
            <div class="section-header mt-4 text-warning text-uppercase" style="font-size: 0.65rem; padding-left: 20px; letter-spacing: 1px;">Configurações Master</div>
            <a href="admin_usuarios.php" class="nav-link"><i class="bi bi-shield-lock-fill text-warning"></i><span>Gerenciar Usuários</span></a>
            <a href="logs_sistema.php" class="nav-link"><i class="bi bi-terminal text-warning"></i><span>Logs de Erros</span></a>
        <?php endif; ?>
        
        <div class="mb-4"></div>
    </div>

    
</nav>

<div id="sidebar-right" class="sidebar-common right-sidebar bg-dark d-flex flex-column">
    <div class="sidebar-header p-3 d-flex justify-content-between align-items-center border-bottom border-secondary border-opacity-10">
        <h6 class="text-white mb-0 fw-bold">PERFIL & ACESSOS</h6>
        <button class="btn btn-sm text-white-50" onclick="toggleRight()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="p-3 border-top border-secondary border-opacity-10 flex-shrink-0 bg-dark">
        <a href="perfil.php" class="btn btn-outline-light w-100 mb-2 d-flex align-items-center justify-content-start p-2 rounded-3 border-opacity-10">
            <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 32px; height: 32px;">
                <i class="bi bi-person-fill text-white"></i>
            </div>
            <div class="text-start overflow-hidden">
                <div class="fw-bold text-white small text-truncate"><?= explode(' ', $nome_user)[0] ?></div>
                <div class="text-white-50 text-truncate" style="font-size: 0.6rem;"><?= $cargo_user ?></div>
            </div>
        </a>
        <a href="logout.php" class="btn btn-danger w-100 btn-sm p-2 border-0" style="background: rgba(220, 53, 69, 0.2); color: #ea868f;">
            <i class="bi bi-box-arrow-left me-2"></i> SAIR
        </a>
    </div>
</div>


<main id="content">
   <header class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
    <div>
        <h4 class="fw-bold mb-0 text-dark">Painel Operacional</h4>
        <p class="text-muted small mb-0"><?= $nome_user ?> | <?= $cargo_user ?></p>
    </div>
    
    <div class="d-flex align-items-center justify-content-between justify-content-md-end gap-2 gap-md-3 bg-white p-2 p-md-3 rounded-4 rounded-pill-md shadow-sm border w-100 w-md-auto">
        <div class="d-flex align-items-center border-end pe-2 pe-md-3 text-dark">
            <i class="bi bi-clock-fill text-primary me-2"></i>
            <span id="relogio_vivo" class="fw-bold fs-6 fs-md-5">00:00:00</span>
        </div>

        <div class="d-flex align-items-center border-end pe-2 pe-md-3">
            <i class="bi bi-thermometer-half text-danger me-1"></i>
            <span class="fw-bold small"><?= $temp_atual ?>°C</span>
        </div>

        <div class="d-flex align-items-center">
            <i class="bi bi-cloud-sun-fill text-warning me-2"></i>
            <span class="text-muted fw-bold text-uppercase d-none d-sm-inline" style="font-size: 0.7rem;"><?= $clima_desc ?></span>
            <span class="d-inline d-sm-none text-muted fw-bold" style="font-size: 0.7rem;">CLIMA</span>
        </div>
    </div>
</header>
	
	<?php if ($tem_obstrucao): ?>
<div class="alert alert-danger shadow-sm border-start border-5 border-danger mb-4 p-4" role="alert">
    <div class="d-flex align-items-center mb-3">
        <i class="bi bi-exclamation-octagon-fill fs-2 me-3"></i>
        <div>
            <h5 class="alert-heading fw-bold mb-0">ALERTA: OBSTRUÇÃO NA ESPINHA DE PEIXE</h5>
            <small>Identificada falha na distribuição de água nos bicos de pato.</small>
			<div class="text-end" style="font-size: 0.65rem;">
            Última atualização: <strong><?= $data_ultima_rdo ?></strong>
        </div>
        </div>
    </div>
    
    <hr>
    
    <div class="row align-items-center">
        <div class="col-md-6">
            <p class="mb-2 fw-bold small text-uppercase">Mapa de Localização:</p>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($mapa_bicos as $bico): ?>
                    <span class="badge bg-danger p-2 shadow-sm">
                        <i class="bi bi-water me-1"></i> Bico <?= htmlspecialchars($bico) ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-md-6 text-md-end mt-3 mt-md-0">
            <button class="btn btn-outline-danger btn-sm fw-bold" onclick="toggleEspinha(true)">
                <i class="bi bi-geo-alt me-1"></i> VER MAPA COMPLETO </button>
        </div>
    </div>
</div>
<?php endif; ?>
<div class="modal fade" id="modalMapaEspinha" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-geo-alt me-2"></i>Mapa de Obstrução - Espinha de Peixe</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light text-center p-0">
    <div class="table-responsive p-3"> <div id="container-espinha" class="d-inline-flex p-4 border rounded bg-white shadow-sm">
            </div>
    </div>
    <div class="pb-3 mt-2 small text-muted">
        <span class="badge bg-danger me-2">●</span> Bicos com obstrução detectada
    </div>
</div>
        </div>
    </div>
</div>

<div class="container mt-3">
    
    <?php if ($pendentes_count > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center p-3 animate__animated animate__pulse animate__infinite" role="alert" style="border-left: 5px solid #ffc107 !important;">
        <div class="flex-shrink-0">
            <div class="bg-warning text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                <i class="bi bi-pen-fill fs-4"></i>
            </div>
        </div>
        <div class="flex-grow-1 ms-3">
            <h6 class="alert-heading fw-bold mb-1">Assinaturas Pendentes!</h6>
            <p class="mb-0 small text-dark">Você possui <strong><?= $pendentes_count ?></strong> entrega(s) de EPI aguardando sua conferência e assinatura digital.</p>
        </div>
        <div class="ms-auto">
            <a href="perfil.php" class="btn btn-warning fw-bold text-uppercase btn-sm px-3 shadow-sm">
                Assinar Agora <i class="bi bi-arrow-right-short"></i>
            </a>
        </div>
    </div>
    <?php endif; ?>

<?php if (($is_admin || $is_master) && $exibir_alerta_unificado): 
    // Fechamos o parêntese da condição e os dois pontos ":" iniciam o bloco HTML
    
    $tem_vencido = false;
    foreach($alertas_gerais as $c) { 
        if($c['dias'] < 0) { $tem_vencido = true; break; } 
    }
    
    $box_class = $tem_vencido ? 'alert-danger' : 'alert-warning';
    $titulo = $tem_vencido ? '⚠️ ALERTA CRÍTICO: Pendências Vencidas' : '⚠️ Atenção: Vencimentos Próximos';
?>
    <div class="alert <?= $box_class ?> border-0 shadow-sm d-flex align-items-start mb-3" role="alert">
        <div class="flex-grow-1">
            <h6 class="alert-heading fw-bold mb-2"><?= $titulo ?></h6>
            <ul class="mb-0 small list-unstyled">
                <?php foreach ($alertas_gerais as $item): 
                    $is_vencido = ($item['dias'] < 0);
                    $cor_texto = $is_vencido ? 'text-danger fw-bold' : 'text-dark';
                    // Ícone dinâmico por tipo
                    $icone = ($item['tipo'] == 'Vistoria') ? 'bi-shield-exclamation' : 'bi-file-earmark-text';
                ?>
                    <li class="mb-1 border-bottom border-white border-opacity-25 pb-1">
                        <i class="bi <?= $icone ?> me-1"></i>
                        <span class="<?= $cor_texto ?>">
                            <strong>[<?= strtoupper($item['tipo']) ?>]</strong> 
                            <?= $item['modelo'] ?> - <?= $item['prefixo'] ?> 
                            (Venc: <?= date('d/m/Y', strtotime($item['data_venc'])) ?>)
                        </span>
                        
                        <?php if($is_vencido): ?>
                            <span class="badge bg-danger ms-1">VENCIDO HÁ <?= abs($item['dias']) ?> DIAS</span>
                        <?php else: ?>
                            <span class="badge bg-dark ms-1">Faltam <?= $item['dias'] ?> dias</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <a href="frota.php" class="btn btn-sm <?= $tem_vencido ? 'btn-danger' : 'btn-dark' ?> fw-bold ms-3 shadow-sm">
            Ver Frota
        </a>
    </div>
<?php endif; ?>

<?php if (($is_dp || $is_master) && $exibir_alerta): ?>
<div class="container mt-4 px-2 px-md-3"> <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="d-flex flex-column flex-sm-row"> <div style="width: 10px; min-height: 10px; background: #b08d57;" class="d-none d-sm-block"></div>
            <div style="height: 10px; background: #b08d57;" class="d-block d-sm-none w-100"></div> 
            
            <div class="card-body bg-white p-3 p-md-4"> <div class="d-flex align-items-center mb-3">
                    <div class="rounded-circle bg-warning bg-opacity-10 p-2 me-3">
                        <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem;">Atenção DP: Contratos de Experiência</h5>
                        <p class="text-muted small mb-0">Pendências de efetivação para os próximos 7 dias:</p>
                    </div>
                </div>

                <div class="row g-2 g-md-3"> <?php foreach($lista_alertas as $f): 
                        $cor_vencido = ($f['dias_para_vencer'] < 0) ? 'text-danger' : 'text-dark';
                        $bg_badge = ($f['dias_para_vencer'] < 0) ? 'bg-danger' : 'bg-warning text-dark';
                    ?>
                    <div class="col-12 col-sm-6 col-md-4"> <div class="p-3 border rounded-3 bg-light bg-opacity-50 h-100">
                            <div class="fw-bold <?= $cor_vencido ?> text-truncate"><?= $f['nome_completo'] ?></div>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <small class="text-muted"><i class="bi bi-calendar-check me-1"></i> <?= date('d/m/Y', strtotime($f['data_vencimento'])) ?></small>
                                <span class="badge <?= $bg_badge ?> rounded-pill" style="font-size: 0.65rem;">
                                    <?= ($f['dias_para_vencer'] < 0) ? 'Vencido' : 'Em ' . $f['dias_para_vencer'] . ' dias' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-3 pt-3 border-top text-center text-md-end"> <a href="dp/gestao_dp.php" class="btn btn-sm btn-outline-dark rounded-pill px-4 fw-bold w-100 w-md-auto">
                        Tratar no Painel de RH <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<br>

<div class="d-flex justify-content-end mb-3">
    <div class="btn-group shadow-sm">
        <a href="?periodo=7" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 7 ? 'active' : '' ?>">7 Dias</a>
        <a href="?periodo=15" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 15 ? 'active' : '' ?>">15 Dias</a>
        <a href="?periodo=30" class="btn btn-sm btn-outline-secondary <?= $per_dias_sel == 30 ? 'active' : '' ?>">30 Dias</a>
    </div>
</div>

<div class="card border-0 shadow-sm p-3 mb-4">
    <div class="row text-center align-items-center">
        <!-- Horas Calendário -->
        <div class="col border-end">
            <small class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">Horas Calendário</small>
            <h4 class="fw-bold mb-0"><?= number_format($per_min_cal / 60, 1, ',', '.') ?>h</h4>
        </div>

        <!-- DF -->
        <div class="col border-end">
            <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">Disp. Física (DF)</h6>
            <h4 class="fw-bold mb-0 text-success"><?= number_format($per_df_pct, 1) ?>%</h4>
            <small class="text-muted" style="font-size: 0.55rem;">Disp: <?= number_format(($per_min_cal - $per_res['manut_para_df']) / 60, 1) ?>h</small>
        </div>

        <!-- HM -->
        <div class="col border-end">
            <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">HM - Manutenção</h6>
            <h5 class="fw-bold mb-0 text-danger"><?= number_format($per_hm_pct, 1) ?>% <span class="fw-normal" style="font-size: 0.7rem;">(<?= number_format($total_minutos_hm / 60, 1) ?>h)</span></h5>
            <div class="d-flex justify-content-center gap-2" style="font-size: 0.55rem;">
                <span class="text-muted">M: <?= number_format($per_res['mecanica']/60, 1) ?>h</span>
                <span class="text-muted">E: <?= number_format($per_res['eletrica']/60, 1) ?>h</span>
            </div>
        </div>

        <!-- Operação e Itaminas -->
        <div class="col border-end">
            <div class="row g-0">
                <div class="col border-end">
                    <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">P i - Operação</h6>
                    <h5 class="fw-bold mb-0 text-primary"><?= number_format($per_p1_pct, 1) ?>%</h5>
                    <small class="text-muted" style="font-size: 0.55rem;"><?= number_format($per_res['p1'] / 60, 1) ?>h</small>
                </div>
                <div class="col">
                    <h6 class="text-muted fw-bold small text-uppercase" style="font-size: 0.6rem;">P e - Itaminas</h6>
                    <h5 class="fw-bold mb-0 text-warning"><?= number_format($per_p2_pct, 1) ?>%</h5>
                    <small class="text-muted" style="font-size: 0.55rem;"><?= number_format($per_res['p2'] / 60, 1) ?>h</small>
                </div>
            </div>
        </div>

        <!-- Utilização -->
        <div class="col bg-light rounded py-2 border-top border-4 border-<?= $per_cor_meta ?>">
            <h6 class="text-dark fw-bold small text-uppercase" style="font-size: 0.65rem;">Utilização Efetiva</h6>
            <h3 class="fw-bold mb-0 text-<?= $per_cor_meta ?>"><?= number_format($per_ut_pct, 1, ',', '.') ?>%</h3>
            <div class="progress mt-2 mx-auto" style="height: 6px; width: 80%;">
                <div class="progress-bar bg-<?= $per_cor_meta ?>" style="width: <?= min(100, $per_ut_pct) ?>%"></div>
            </div>
        </div>
    </div>
</div>

    <div class="row mt-3 border-top pt-2 g-2">
        <div class="col-12">
            <small class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.55rem;">
                <i class="fas fa-tools me-1"></i> HM Aproveitado em Janela P e (Manutenção Preventiva Oportunista)
            </small>
            <div class="d-flex gap-4 justify-content-center">
                <div class="small">
                    <span class="text-secondary" style="font-size: 0.6rem;">Mecânica:</span> 
                    <b class="text-dark"><?= round($per_res['mecanica_aprov'] / 60, 1) ?>h</b>
                </div>
                <div class="small border-start ps-3">
                    <span class="text-secondary" style="font-size: 0.6rem;">Elétrica:</span> 
                    <b class="text-dark"><?= round($per_res['eletrica_aprov'] / 60, 1) ?>h</b>
                </div>
                <div class="small border-start ps-3">
                    <span class="text-secondary" style="font-size: 0.6rem;">Processo:</span> 
                    <b class="text-dark"><?= round($per_res['processo_aprov'] / 60, 1) ?>h</b>
                </div>
            </div>
        </div>
    </div>
</div>



<div class="card shadow-sm border-0 mb-3">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-chart-line mr-2"></i>Indicadores: Último RDO 
            <small class="text-muted ml-2">(ID: #<?= $ult_id ?> | Data: <?= date('d/m/Y', strtotime($ult_data)) ?>)</small>
        </h6>
        <?php $ult_cor = ($ult_ut_pct >= 80) ? 'success' : 'warning'; ?>
        <span class="badge badge-<?= $ult_cor ?> px-3 py-2">
            <?= ($ult_ut_pct >= 80) ? 'Dentro da Meta' : 'Abaixo da Meta' ?>
        </span>
    </div>
    
    <div class="card-body">
        <div class="row text-center">
            <div class="col-md-4 mb-3 border-right">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Disp. Física (DF)</div>
                <div class="h4 mb-0 font-weight-bold text-dark"><?= number_format($ult_df_pct, 1) ?>%</div>
                <div class="progress progress-sm mt-2">
                    <div class="progress-bar bg-success" style="width: <?= $ult_df_pct ?>%"></div>
                </div>
                <small class="text-muted" style="font-size: 0.6rem;">Impacto apenas de Manutenção (HM)</small>
            </div>

            <div class="col-md-4 mb-3 border-right">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Utilização (UT)</div>
                <div class="h4 mb-0 font-weight-bold text-<?= $ult_cor ?>"><?= number_format($ult_ut_pct, 1) ?>%</div>
                <div class="progress progress-sm mt-2">
                    <div class="progress-bar bg-<?= $ult_cor ?>" style="width: <?= $ult_ut_pct ?>%"></div>
                </div>
                <small class="text-muted" style="font-size: 0.6rem;">Meta: 80.0% (Descontado P i, P e e HM)</small>
            </div>

            <div class="col-md-4 mb-3">
                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Tempo Calendário</div>
                <div class="h4 mb-0 font-weight-bold text-dark"><?= round($ult_min_cal / 60, 1) ?>h</div>
                <p class="text-muted small mt-2 mb-0">Base: 08:00 às 20:00</p>
                <small class="badge badge-light border text-dark font-weight-normal">
                    <?= ($ult_data == date('Y-m-d')) ? 'Turno em andamento' : 'Turno Encerrado' ?>
                </small>
            </div>
        </div>

        <hr>

        <div class="row mt-3">
            <div class="col-6">
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Paradas P i (Operação)</div>
                <div class="d-flex align-items-center justify-content-between">
                    <span class="h5 mb-0 font-weight-bold text-gray-800"><?= round($ult_res['p1'] / 60, 1) ?>h</span>
                    <span class="badge badge-primary-soft text-primary" style="background-color: #e0e7ff;"><?= number_format($ult_p1_pct, 1) ?>%</span>
                </div>
                <div class="progress progress-sm mt-2" style="height: 4px;">
                    <div class="progress-bar bg-primary" style="width: <?= $ult_p1_pct ?>%"></div>
                </div>
            </div>

            <div class="col-6 border-left">
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Paradas P e (Itaminas)</div>
                <div class="d-flex align-items-center justify-content-between">
                    <span class="h5 mb-0 font-weight-bold text-gray-800"><?= round($ult_res['p2'] / 60, 1) ?>h</span>
                    <span class="badge badge-warning-soft text-warning" style="background-color: #fef3c7;"><?= number_format($ult_p2_pct, 1) ?>%</span>
                </div>
                <div class="progress progress-sm mt-2" style="height: 4px;">
                    <div class="progress-bar bg-warning" style="width: <?= $ult_p2_pct ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-6 mb-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3">
                <h6 class="text-muted fw-bold small text-uppercase mb-3" style="font-size: 0.65rem;">
                    <i class="fas fa-tools me-2 text-primary"></i>Manutenção Realizada (Total RDO)
                </h6>
                <div class="row text-center">
                    <div class="col border-end">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">MECÂNICA</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['mecanica'] / 60, 1) ?>h</h5>
                    </div>
                    <div class="col border-end">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">ELÉTRICA</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['eletrica'] / 60, 1) ?>h</h5>
                    </div>
                    <div class="col">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;">PROCESSO</small>
                        <h5 class="fw-bold mb-0 text-dark"><?= round($ult_res['processo'] / 60, 1) ?>h</h5>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <div class="card border-0 shadow-sm bg-light h-100 border-start border-warning" style="border-width: 4px !important;">
            <div class="card-body p-3">
                <h6 class="text-warning fw-bold small text-uppercase mb-3" style="font-size: 0.65rem;">
                    <i class="fas fa-clock me-2"></i>Aproveitado em Janela Itaminas (P e)
                </h6>
                <div class="row text-center">
                    <?php 
                    $manuts = [
                        'MEC (P2)' => ['total' => $ult_res['mecanica'], 'aprov' => $ult_res['mecanica_aprov']],
                        'ELE (P2)' => ['total' => $ult_res['eletrica'], 'aprov' => $ult_res['eletrica_aprov']],
                        'PROC (P2)' => ['total' => $ult_res['processo'], 'aprov' => $ult_res['processo_aprov']]
                    ];
                    
                    foreach($manuts as $label => $dados): 
                        // O cálculo assume que 'total' está em minutos e 'aprov' em horas decimais (conforme função revisada)
                        // Se 'aprov' já for retornado em horas, não dividimos por 60.
                        $total_horas = $dados['total'] / 60;
                        $pct_aprov = ($total_horas > 0) ? ($dados['aprov'] / $total_horas) * 100 : 0;
                    ?>
                    <div class="col">
                        <small class="text-muted d-block mb-1" style="font-size: 0.55rem;"><?= $label ?></small>
                        <h5 class="fw-bold mb-0 text-warning"><?= round($dados['aprov'], 1) ?> Min</h5>
                        <div class="progress mt-1" style="height: 3px; width: 50%; margin: 0 auto;">
                            <div class="progress-bar bg-warning" style="width: <?= min(100, $pct_aprov) ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3 shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size: 0.75rem;">
                <thead class="bg-light text-muted text-uppercase">
                    <tr>
                        <th class="ps-3 py-2">Área / Tipo</th>
                        <th class="py-2">Início</th>
                        <th class="py-2">Término</th>
                        <th class="py-2">Duração</th>
                        <th class="py-2">Motivo</th>
                        <th class="pe-3 py-2 text-end">Aprov. P E</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Supondo que você use a variável $query_paradas para a listagem
                    if ($query_paradas && $query_paradas->num_rows > 0):
                        $query_paradas->data_seek(0);
                        while($p = $query_paradas->fetch_assoc()): 
                            $cor_badge = (strpos(mb_strtolower($p['area']), 'itaminas') !== false) ? 'bg-warning text-dark' : 'bg-primary';
                            if(strpos(mb_strtolower($p['area']), 'mecanica') !== false || strpos(mb_strtolower($p['area']), 'eletrica') !== false) $cor_badge = 'bg-danger';
                    ?>
                    <tr class="align-middle">
                        <td class="ps-3">
                            <span class="badge <?= $cor_badge ?> rounded-pill" style="font-size: 0.6rem;">
                                <?= htmlspecialchars($p['area']) ?>
                            </span>
                        </td>
                        <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                        <td><?= (!empty($p['horario_retomada']) && $p['horario_retomada'] != '00:00:00') ? date('H:i', strtotime($p['horario_retomada'])) : date('H:i', strtotime($p['hora_termino'])) ?></td>
                        <td class="fw-bold"><?= round($p['real_min'] / 60, 1) ?>h</td>
                        <td class="text-muted"><?= htmlspecialchars($p['motivo']) ?></td>
                        <td class="pe-3 text-end">
                            <?php if(isset($p['aproveitado_p2']) && $p['aproveitado_p2'] == 'Sim'): ?>
                                <i class="fas fa-check-circle text-success" title="Aproveitado"></i>
                            <?php else: ?>
                                <span class="text-light">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="6" class="text-center py-3 text-muted">Nenhum registro encontrado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

    <div class="row g-3 mb-4">
        <?php foreach($metas_cards as $meta): ?>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm p-3 rounded-4 h-100 card-stat">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted fw-bold small text-uppercase">Produção <?= $meta[0] ?></span>
                    <span class="badge <?= $meta[3] >= 100 ? 'bg-success' : 'bg-dark' ?>"><?= round($meta[3]) ?>%</span>
                </div>
                <h3 class="fw-bold mb-1 fs-4"><?= number_format($meta[1], 1, ',', '.') ?> m³</h3>
                <small class="text-muted d-block mb-2">Meta: <?= number_format($meta[2], 0, ',', '.') ?> m³</small>
                <div class="progress" style="height: 6px;"><div class="progress-bar" style="width: <?= min($meta[3], 100) ?>%"></div></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
    <div class="col-12 col-lg-7">
        <div class="card p-3 border-0 shadow-sm h-100 rounded-4">
            <h6 class="fw-bold mb-3 text-uppercase small text-muted">Mix de Qualidade (Mês)</h6>
            <div class="row align-items-center">
                <div class="col-12 col-md-4 text-center mb-3 mb-md-0">
                    <div class="mb-2"><span class="badge bg-success w-100">+ 62%</span> <h5 class="fw-bold mt-1 mb-0"><?= number_format($vol_high, 0, ',', '.') ?></h5></div>
                    <div class="mb-2"><span class="badge bg-warning text-dark w-100">60-62%</span> <h5 class="fw-bold mt-1 mb-0"><?= number_format($vol_std, 0, ',', '.') ?></h5></div>
                    <div><span class="badge bg-danger w-100">- 60%</span> <h5 class="fw-bold mt-1 mb-0"><?= number_format($vol_low, 0, ',', '.') ?></h5></div>
                </div>
                <div class="col-12 col-md-8">
                    <div style="height: 200px;"><canvas id="chartMix"></canvas></div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-12 col-lg-5">
        <div class="card p-4 border-0 shadow-sm h-100 bg-dark text-white text-center d-flex flex-column justify-content-center rounded-4">
            <h6 class="opacity-75 small text-uppercase">Produtividade Efetiva Hoje</h6>
            <h1 class="display-4 fw-bold text-warning my-2"><?= number_format($m3_hora_efetivo, 1, ',', '.') ?></h1>
            <span class="small">m³/h Líquido</span>
            <hr class="opacity-25 my-3">
            <div class="d-flex justify-content-between px-2">
                <span class="small">Disponibilidade:</span>
                <span class="fw-bold <?= $df_valor < 85 ? 'text-danger' : 'text-success' ?>"><?= number_format($df_valor, 1) ?>%</span>
            </div>
        </div>
    </div>
</div>

    <div class="row g-4">
        <div class="col-12 col-xl-5">
    <div class="card border-0 shadow-sm rounded-4 p-4 h-100">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h6 class="fw-bold mb-0">
                <i class="bi bi-pie-chart-fill me-2 text-primary"></i>Áreas Afetadas (7d)
            </h6>
        </div>
        <div style="position: relative; height: 250px;">
            <canvas id="chartAreas"></canvas>
        </div>
        <div id="legenda-ia" class="mt-3 small text-muted text-center">
            <i class="bi bi-lightbulb text-warning"></i> 
            <span id="insight-texto">Analisando tendências de falhas...</span>
        </div>
    </div>
</div>
       <div class="table-responsive">
    <table class="table align-middle mb-0 small">
        <thead class="bg-light">
            <tr>
                <th class="ps-3">Data</th>
                <th>Turno</th>
                <th>Líder</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            // 1. Buscamos as RDOs e as áreas de paradas agregadas via Subquery
            $sql_rdo = "SELECT r.*, 
                       (SELECT GROUP_CONCAT(DISTINCT area) FROM rdo_paradas WHERE rdo_id = r.id) as areas_paradas 
                       FROM rdo_mineracao r 
                       ORDER BY r.id DESC LIMIT 5";
            $rec = $conn->query($sql_rdo);

            while($r = $rec->fetch_assoc()): 
                // 2. INÍCIO DA LÓGICA DE ALERTAS (DENTRO DO LOOP)
                $alertas_rdo = [];

                // Verificação: Nível de Água (0 = Problema)
                if (isset($r['nivel_agua_ok']) && $r['nivel_agua_ok'] == 0) {
                    $alertas_rdo[] = "Nível de Água Baixo";
                }

                // Verificação: Obstrução de Bicos (1 = Obstruído)
                if (isset($r['obstrucao_bicos']) && $r['obstrucao_bicos'] == 1) {
                    $alertas_rdo[] = "Bico Obstruído";
                }

                // Verificação: Queda de Energia
                if (isset($r['queda_energia']) && $r['queda_energia'] == 1) {
                    $alertas_rdo[] = "Queda de Energia";
                }

                // Verificação: Áreas de Paradas (Mecânica, Elétrica, etc)
                if (!empty($r['areas_paradas'])) {
                    $areas = explode(',', $r['areas_paradas']);
                    foreach ($areas as $area) {
                        if(!empty(trim($area))) {
                            $alertas_rdo[] = "Parada " . ucfirst(strtolower(trim($area)));
                        }
                    }
                }
                
                // Limpa duplicatas para este RDO específico
                $alertas_rdo = array_unique($alertas_rdo);
            ?>
            
            <tr>
                <td class="ps-3"><strong><?= date('d/m/Y', strtotime($r['data_rdo'])) ?></strong></td>
                <td>T-<?= $r['turno'] ?></td>
                <td><?= explode(' ', $r['lider_turno'])[0] ?></td>
                <td class="text-center">
                    <?php if (empty($alertas_rdo)): ?>
                        <span class="badge bg-success" style="padding: 6px 10px;">
                            <i class="bi bi-check-circle me-1"></i> Operação Normal
                        </span>
                    <?php else: ?>
                        <div class="d-flex flex-wrap gap-1 justify-content-center">
                            <?php foreach ($alertas_rdo as $alerta): ?>
                                <span class="badge bg-danger" style="font-size: 0.7rem; padding: 5px 8px;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= $alerta ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>

            <?php endwhile; ?>
			
        </tbody>
    </table>
</div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ==============================================================
// 1. RELÓGIO E INTERFACE (UX/UI)
// ==============================================================

/**
 * Mantém o relógio do cabeçalho atualizado segundo a segundo
 */
function atualizarRelogio() {
    const agora = new Date();
    const horas = String(agora.getHours()).padStart(2, '0');
    const minutos = String(agora.getMinutes()).padStart(2, '0');
    const segundos = String(agora.getSeconds()).padStart(2, '0');
    
    const display = document.getElementById('relogio_vivo');
    if (display) {
        display.textContent = `${horas}:${minutos}:${segundos}`;
    }
}

/**
 * Controla a abertura/fechamento do menu lateral (Sidebar)
 */
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    
    if (sidebar && overlay) {
        sidebar.classList.toggle('active');
        overlay.classList.toggle('active');
    }
}

// Inicia o relógio imediatamente
setInterval(atualizarRelogio, 1000);
atualizarRelogio();


// ==============================================================
// 2. INICIALIZAÇÃO DE GRÁFICOS (CHART.JS)
// ==============================================================

document.addEventListener('DOMContentLoaded', function() {
    
    // --- GRÁFICO 01: MIX DE QUALIDADE (MÊS ATUAL) ---
    const ctxMix = document.getElementById('chartMix');
    if (ctxMix) {
        new Chart(ctxMix, {
            type: 'doughnut',
            data: {
                labels: ['High', 'Std', 'Low'],
                datasets: [{
                    data: [<?= (float)$vol_high ?>, <?= (float)$vol_std ?>, <?= (float)$vol_low ?>],
                    backgroundColor: ['#198754', '#ffc107', '#dc3545'], // Verde, Amarelo, Vermelho
                    borderWidth: 0
                }]
            },
            options: { 
                maintainAspectRatio: false, 
                cutout: '75%', 
                plugins: { 
                    legend: { position: 'bottom', labels: { boxWidth: 12, padding: 20 } } 
                } 
            }
        });
    }

    // --- GRÁFICO 02: OCORRÊNCIAS POR ÁREA (ÚLTIMOS 7 DIAS) ---
    const ctxAreas = document.getElementById('chartAreas');
    if (ctxAreas) {
        const dadosValores = <?= json_encode($valores) ?>;
        const dadosLabels  = <?= json_encode($labels) ?>;

        new Chart(ctxAreas, {
            type: 'doughnut',
            data: {
                labels: dadosLabels,
                datasets: [{
                    data: dadosValores,
                    backgroundColor: ['#073532', '#b08d57', '#28a745', '#dc3545', '#ffc107'],
                    hoverOffset: 15,
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '75%',
                plugins: {
                    legend: { 
                        position: 'bottom', 
                        labels: { usePointStyle: true, padding: 20 } 
                    }
                }
            }
        });

        // --- LÓGICA DE INSIGHT (IA) ---
        // Identifica automaticamente a área crítica para exibir no alerta do dashboard
        gerarInsightAutomatico(dadosLabels, dadosValores);
    }
});

/**
 * Analisa os dados das áreas e gera uma mensagem de atenção automática
 */
function gerarInsightAutomatico(labels, valores) {
    const maxVal = Math.max(...valores);
    const insightEl = document.getElementById('insight-texto');

    if (insightEl && maxVal > 0) {
        const index = valores.indexOf(maxVal);
        insightEl.innerText = `Análise Crítica: A área de ${labels[index]} concentra o maior volume de paradas recentemente.`;
    } else if (insightEl) {
        insightEl.innerText = "Operação estável: Nenhuma área crítica identificada nos últimos 7 dias.";
    }
}
//Espinha de Peixe
/**
 * Abre o modal e inicia a construção da grade
 */
function toggleEspinha(show) {
    if (show) {
        const modalEl = document.getElementById('modalMapaEspinha');
        const bscModal = new bootstrap.Modal(modalEl);
        
        gerarGradeVisualDashboard();
        bscModal.show();
    }
}

function gerarGradeVisualDashboard() {
    const grid = document.getElementById('container-espinha');
    if (!grid) return;
    grid.innerHTML = '';
    
    // Pega a string do PHP: "C3L-B5|C10R-B4|C6R-B9|C5R-B4"
    const mapaBruto = "<?= $rdo_status['mapa_obstrucao'] ?? '' ?>";
    
    // Transforma em array usando o pipe (|) como separador
    const bicosObstruidos = mapaBruto ? mapaBruto.split('|').map(s => s.trim()) : [];
    
    console.log("Bicos extraídos do banco:", bicosObstruidos);

    const criarEstruturaColuna = (i, lado) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'coluna-wrapper';

        const colBicos = document.createElement('div');
        colBicos.className = 'coluna-bicos-dash';
        
        for (let j = 1; j <= 11; j++) {
            const bico = document.createElement('div');
            
            // Geramos o ID SEM zero à esquerda para bater com seu banco (ex: C3L-B5)
            const idBico = `C${i}${lado}-B${j}`;
            
            // Verifica se o ID gerado está na lista
            const estaObstruido = bicosObstruidos.includes(idBico);
            
            bico.className = estaObstruido ? 'bico-mapa obstruido' : 'bico-mapa';
            bico.title = idBico;
            
            colBicos.appendChild(bico);
        }

        // Legenda visual com zero (apenas para estética: C01, C02...)
        const label = document.createElement('div');
        label.className = 'label-coluna';
        label.innerText = `C${String(i).padStart(2, '0')}${lado}`;

        wrapper.appendChild(colBicos);
        wrapper.appendChild(label);
        return wrapper;
    };

    // Monta o grid
    for (let i = 1; i <= 11; i++) grid.appendChild(criarEstruturaColuna(i, 'L'));
    
    const divisor = document.createElement('div');
    divisor.style.cssText = "width: 5px; height: 210px; background: #b08d57; margin: 0 10px; border-radius: 5px; box-shadow: inset 1px 1px 3px rgba(0,0,0,0.3);";
    grid.appendChild(divisor);

    for (let i = 11; i >= 1; i--) grid.appendChild(criarEstruturaColuna(i, 'R'));
}
function toggleLeft() {
    document.getElementById('sidebar-left').classList.toggle('active');
    document.getElementById('overlay-left').classList.toggle('active');
}

function toggleRight() {
    document.getElementById('sidebar-right').classList.toggle('active');
    document.getElementById('overlay-right').classList.toggle('active');
}

// Fecha tudo se clicar no overlay ou redimensionar a tela
window.addEventListener('resize', function() {
    if (window.innerWidth > 992) {
        document.querySelectorAll('.sidebar-common, .sidebar-overlay').forEach(el => el.classList.remove('active'));
    }
});
</script>
</body>
</html>