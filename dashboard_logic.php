<?php
/**
 * SIGM - SISTEMA INTEGRADO DE GESTÃO MINERAL
 * DASHBOARD LOGIC - LÓGICA SEPARADA DO DASHBOARD
 */

// -------------------------------------------------------------------------
// 1. CONFIGURAÇÕES, SEGURANÇA E SESSÃO
// -------------------------------------------------------------------------
require_once('auth.php'); // Certifique-se que session_start() está aqui
require_once(__DIR__ . '/helpers/DashboardHelper.php');

date_default_timezone_set('America/Sao_Paulo');

$id_logado   = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$nome_usuario = $_SESSION['nome'] ?? 'Usuário';
$cargo_usuario = $_SESSION['funcao'] ?? 'Não Definido';
$hoje         = date('Y-m-d');
$mes_atual    = date('m');
$ano_atual    = date('Y');

// -------------------------------------------------------------------------
// 2. ALERTAS, ASSINATURAS E METAS
// -------------------------------------------------------------------------
$alertas_experiencia = DashboardHelper::getAlertasExperiencia($conn, $hoje, $is_dp, $is_master);
$exibir_alerta = $alertas_experiencia['exibir_alerta'];
$lista_alertas = $alertas_experiencia['lista_alertas'];

$pendentes_count = DashboardHelper::getPendentesCount($conn, $id_logado);

$metas = DashboardHelper::getMetasProducao($conn);
$producao = DashboardHelper::calcularProducaoMensal($conn, $mes_atual, $ano_atual, $hoje);
$prod_dia = $producao['prod_dia'];
$prod_semana = $producao['prod_semana'];
$prod_mes = $producao['prod_mes'];
$vol_high = $producao['vol_high'];
$vol_std = $producao['vol_std'];
$vol_low = $producao['vol_low'];

$metas_cards = DashboardHelper::gerarMetasCards($metas, $prod_mes);



// -------------------------------------------------------------------------
// 3. INDICADORES DO PERÍODO SELECIONADO (FILTRO)
// -------------------------------------------------------------------------
$per_dias_sel = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 7;
$per_data_ini = date('Y-m-d', strtotime("-$per_dias_sel days"));
$data_transicao_24h = "2026-05-05";

// --- CORREÇÃO DOS INDICADORES ---
$periodo_indicadores = DashboardHelper::calcularPeriodoIndicadores(
    $conn,
    $per_data_ini,
    $hoje,
    $per_dias_sel,
    $data_transicao_24h
);

$per_min_cal = $periodo_indicadores['per_min_cal'];
$per_hm_pct = $periodo_indicadores['per_hm_pct'];
$per_df_pct = $periodo_indicadores['per_df_pct'];
$per_p1_pct = $periodo_indicadores['per_p1_pct'];
$per_p2_pct = $periodo_indicadores['per_p2_pct'];
$per_ut_pct = $periodo_indicadores['per_ut_pct'];
$per_cor_meta = $periodo_indicadores['per_cor_meta'];

// -------------------------------------------------------------------------
// 4. PROCESSAMENTO DO ÚLTIMO RDO (Dinâmico 12h/24h)
// -------------------------------------------------------------------------
$ultimo_rdo_indicadores = DashboardHelper::calcularUltimoRdoIndicadores(
    $conn,
    $hoje,
    $data_transicao_24h,
    $per_min_cal
);

$ult_df_pct = $ultimo_rdo_indicadores['ult_df_pct'] ?? null;
$ult_hm_pct = $ultimo_rdo_indicadores['ult_hm_pct'] ?? null;
$ult_ut_pct = $ultimo_rdo_indicadores['ult_ut_pct'] ?? null;
$ult_p1_pct = $ultimo_rdo_indicadores['ult_p1_pct'] ?? null;
$ult_p2_pct = $ultimo_rdo_indicadores['ult_p2_pct'] ?? null;

// -------------------------------------------------------------------------
// 5. STATUS OPERACIONAL E CLIMA
// -------------------------------------------------------------------------
$cidade = 'Sarzedo,MG';
$clima = DashboardHelper::buscarClima($cidade);
$temp_atual = $clima['temp_atual'];
$clima_desc = $clima['clima_desc'];

$status_operacional = DashboardHelper::buscarStatusOperacionalAtual($conn);
$tem_obstrucao = $status_operacional['tem_obstrucao'];
$mapa_bicos = $status_operacional['mapa_bicos'];
$data_ultima_rdo = $status_operacional['data_ultima_rdo'];

// -------------------------------------------------------------------------
// 6. ANÁLISE DE PARADAS (ÚLTIMOS 7 DIAS)
// -------------------------------------------------------------------------
$analise_paradas = DashboardHelper::buscarAnaliseParadas($conn, 7);
$labels = $analise_paradas['labels'];
$valores = $analise_paradas['values'];
?>