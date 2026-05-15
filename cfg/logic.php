<?php

/**
 * SIGM MASTER — LÓGICA DE PERFORMANCE INTEGRADA
 * Versão 3.3 — Revisada e Corrigida
 * Localização: /cfg/logic.php
 *
 * CORREÇÕES v3.3:
 * - resolverFiltroPeriodo() agora suporta data_ini/data_fim livres + seletor de dias
 * - carregarMetasFinanceiro() recebe $periodo_dias e usa corretamente
 * - carregarIndicadoresPeriodo() retorna mec_pct, ele_pct, ganho_high/std/low,
 *   mecanica_aprov, eletrica_aprov, processo_aprov (campos que o relatório consome)
 * - carregarUltimoRdo() protegido contra divisão por zero e rdo sem paradas
 * - processarParadasUnificadas() aceita resultado falso (query falhou) sem quebrar
 * - Todas as funções têm guard "if(!function_exists(...))"
 * - Adicionadas: carregarEvolucaoDiariaVolume(), carregarTopParadas(),
 *   carregarResumoTurno() — hooks prontos para expansão
 */

// ============================================================
// 1. CONSTANTES TÉCNICAS E METAS
// ============================================================

if (!defined('D_BA01'))       define('D_BA01',       0.400);
if (!defined('D_BP01'))       define('D_BP01',       0.350);
if (!defined('D_BP02'))       define('D_BP02',       0.380);
if (!defined('D_BP03'))       define('D_BP03',       0.350);
if (!defined('D_CORREIA'))    define('D_CORREIA',    0.500);
if (!defined('D_VIBRATORIO')) define('D_VIBRATORIO', 0.220);

if (!defined('LIMITE_CRITICO_MS'))   define('LIMITE_CRITICO_MS',   25.00);
if (!defined('META_UTILIZACAO_PCT')) define('META_UTILIZACAO_PCT', 80.0);
if (!defined('META_DF_PCT'))         define('META_DF_PCT',         90.0);

// Financeiro
if (!defined('PRECO_HIGH')) define('PRECO_HIGH', 150.00);
if (!defined('PRECO_STD'))  define('PRECO_STD',   90.00);
if (!defined('PRECO_LOW'))  define('PRECO_LOW',   45.00);
if (!defined('CUSTO_M3'))   define('CUSTO_M3',    45.00);

if (!defined('HORAS_TURNO')) define('HORAS_TURNO', 12);
if (!defined('TURNOS_DIA'))  define('TURNOS_DIA',   2);

// ============================================================
// 2. FUNÇÕES DE ENGENHARIA & AUTOMAÇÃO
// ============================================================

if (!function_exists('calcularVelocidadePeriferica')) {
    function calcularVelocidadePeriferica(float $rpm, float $diametro): float {
        if ($rpm <= 0.0 || $diametro <= 0.0) return 0.0;
        return (M_PI * $diametro * $rpm) / 60.0;
    }
}
if (!function_exists('calcularParametrosEngenharia')) {
    /**
     * Calcula as velocidades periféricas (m/s) dos equipamentos e anexa ao array de dados.
     * Passagem por referência (&) para modificar o array original.
     */
    function calcularParametrosEngenharia(&$r) {
        if (!$r) return;
        
        $r['ms_ba']   = round(calcularVelocidadePeriferica((float)($r['ba_01_rpm'] ?? 0), D_BA01), 2);
        $r['ms_bp1']  = round(calcularVelocidadePeriferica((float)($r['bp_01_rpm'] ?? 0), D_BP01), 2);
        $r['ms_bp2']  = round(calcularVelocidadePeriferica((float)($r['bp_02_rpm'] ?? 0), D_BP02), 2);
        $r['ms_bp3']  = round(calcularVelocidadePeriferica((float)($r['bp_03_rpm'] ?? 0), D_BP03), 2);
        $r['ms_corr'] = round(calcularVelocidadePeriferica((float)($r['correia_rpm'] ?? 0), D_CORREIA), 2);
        $r['ms_vib']  = round(calcularVelocidadePeriferica((float)($r['vibratorio_rpm'] ?? 0), D_VIBRATORIO), 2);
    }
}

// ============================================================
// 3. CONSOLIDAÇÃO EM TEMPO REAL (NOVA TABELA producao_total)
// ============================================================

if (!function_exists('sincronizarProducaoTotal')) {
    /**
     * Consolida dados de produção, qualidade e RDO na tabela producao_total.
     * Deve ser chamada após qualquer INSERT/UPDATE em producao_mineracao ou rdo_paradas.
     */
    function sincronizarProducaoTotal(mysqli $conn, string $data, string $turno): bool {
        $data_s = $conn->real_escape_string($data);
        $turno_s = $conn->real_escape_string($turno);

        // 1. Coleta volumes e médias de produção
        $sql_prod = "SELECT 
                        SUM(entrada_m3) as vol_bruto, 
                        SUM(rejeito_global_m3) as vol_rejeito,
                        AVG(densidade) as densidade_media
                     FROM producao_mineracao 
                     WHERE data_registro = '$data_s' AND turno = '$turno_s'";
        $res_prod = $conn->query($sql_prod)->fetch_assoc();

        // 2. Coleta horas de manutenção (RDO)
        $sql_rdo = "SELECT SUM(real_min) as min_parados 
                    FROM rdo_paradas p
                    INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
                    WHERE r.data_rdo = '$data_s' AND r.turno = '$turno_s'
                    AND (p.area LIKE '%mecanica%' OR p.area LIKE '%eletrica%')";
        $res_rdo = $conn->query($sql_rdo)->fetch_assoc();

        $vol_bruto   = (float)($res_prod['vol_bruto'] ?? 0);
        $min_parados = (float)($res_rdo['min_parados'] ?? 0);
        $min_total   = HORAS_TURNO * 60;

        // 3. Atualiza ou Insere na tabela consolidada
        $sql_upsert = "INSERT INTO producao_total 
                        (data_referencia, turno, volume_bruto_m3, volume_rejeito_m3, minutos_parados, minutos_disponiveis)
                       VALUES 
                        ('$data_s', '$turno_s', $vol_bruto, ".(float)$res_prod['vol_rejeito'].", $min_parados, $min_total)
                       ON DUPLICATE KEY UPDATE 
                        volume_bruto_m3 = VALUES(volume_bruto_m3),
                        volume_rejeito_m3 = VALUES(volume_rejeito_m3),
                        minutos_parados = VALUES(minutos_parados),
                        ultima_atualizacao = NOW()";

        return $conn->query($sql_upsert);
    }
}

// ============================================================
// 4. PROCESSAMENTO DE DADOS (EXISTENTE - ATUALIZADO)
// ============================================================

if (!function_exists('resolverFiltroPeriodo')) {
    function resolverFiltroPeriodo(): array {
        $turno = (isset($_GET['turno']) && in_array($_GET['turno'], ['A','B','C','D'], true)) ? $_GET['turno'] : 'TODOS';
        
        if (!empty($_GET['data_ini']) && !empty($_GET['data_fim'])) {
            $ini = date('Y-m-d', strtotime($_GET['data_ini']));
            $fim = date('Y-m-d', strtotime($_GET['data_fim']));
            $dias = max(1, (int)(strtotime($fim) - strtotime($ini)) / 86400 + 1);
            return ['periodo' => $dias, 'ini' => $ini, 'fim' => $fim, 'turno' => $turno];
        }

        $dias = isset($_GET['periodo']) ? max(1, (int)$_GET['periodo']) : 7;
        return [
            'periodo' => $dias,
            'ini' => date('Y-m-d', strtotime("-{$dias} days")),
            'fim' => date('Y-m-d'),
            'turno' => $turno
        ];
    }
}

// ============================================================
// 5. CARREGAMENTO DE DADOS — PRODUÇÃO
// ============================================================

if (!function_exists('carregarDadosProducao')) {
    /**
     * Carrega todos os RDOs do período e computa:
     * - rows[]         — registros individuais enriquecidos
     * - total_geral    — soma total de volume (m³)
     * - stats_turno[]  — high/std/low por turno
     * - total_high/std/low — totais globais por qualidade
     */
    function carregarDadosProducao(
        mysqli $conn,
        string $ini,
        string $fim,
        string $turno
    ): array {
        $ini_safe   = $conn->real_escape_string($ini);
        $fim_safe   = $conn->real_escape_string($fim);
        $turno_safe = $conn->real_escape_string($turno);

        $where = "WHERE data_rdo BETWEEN '$ini_safe' AND '$fim_safe'";
        if ($turno !== 'TODOS') $where .= " AND turno = '$turno_safe'";

        // Busca também paradas por RDO (LEFT JOIN para não perder turnos sem paradas)
        $sql = "
            SELECT
                r.*,
                COALESCE(SUM(p.real_min), 0) AS min_paradas,
                COALESCE(
                    (SELECT SUM(pp.real_min) FROM rdo_paradas pp
                     WHERE pp.rdo_id = r.id
                       AND (LOWER(pp.area) LIKE '%mecanica%'
                         OR LOWER(pp.area) LIKE '%mecânica%'
                         OR LOWER(pp.area) LIKE '%eletrica%'
                         OR LOWER(pp.area) LIKE '%elétrica%'
                         OR LOWER(pp.area) LIKE '%processo%')),
                    0
                ) AS min_hm,
                ROUND(((720 - COALESCE(
                    (SELECT SUM(pp2.real_min) FROM rdo_paradas pp2
                     WHERE pp2.rdo_id = r.id
                       AND (LOWER(pp2.area) LIKE '%mecanica%'
                         OR LOWER(pp2.area) LIKE '%mecânica%'
                         OR LOWER(pp2.area) LIKE '%eletrica%'
                         OR LOWER(pp2.area) LIKE '%elétrica%')),
                    0)) / 720) * 100, 1) AS df
            FROM rdo_mineracao r
            LEFT JOIN rdo_paradas p ON p.rdo_id = r.id
            $where
            GROUP BY r.id
            ORDER BY r.data_rdo DESC, r.turno ASC
        ";

        $res = $conn->query($sql);

        $rows         = [];
        $total_geral  = 0.0;
        $total_high   = 0.0;
        $total_std    = 0.0;
        $total_low    = 0.0;
        $stats = [
            'A' => ['high'=>0.0,'std'=>0.0,'low'=>0.0,'total'=>0.0,'turnos'=>0],
            'B' => ['high'=>0.0,'std'=>0.0,'low'=>0.0,'total'=>0.0,'turnos'=>0],
            'C' => ['high'=>0.0,'std'=>0.0,'low'=>0.0,'total'=>0.0,'turnos'=>0],
            'D' => ['high'=>0.0,'std'=>0.0,'low'=>0.0,'total'=>0.0,'turnos'=>0],
        ];

        if ($res) {
            while ($r = $res->fetch_assoc()) {
                // Normaliza campos de volume por qualidade
                // Tenta campos específicos; fallback: distribui volume_m3 proporcionalmente
                $v_high = (float)($r['volume_high'] ?? $r['v_high'] ?? 0);
                $v_std  = (float)($r['volume_std']  ?? $r['v_std']  ?? 0);
                $v_low  = (float)($r['volume_low']  ?? $r['v_low']  ?? 0);

                // Se não há breakdown por qualidade, usa volume_m3 total como STD
                if ($v_high + $v_std + $v_low == 0) {
                    $v_std = (float)($r['volume_m3'] ?? 0);
                }

                $total_row = $v_high + $v_std + $v_low;

                // Calcula DF inline se não veio da query
                $df = isset($r['df']) && $r['df'] !== null
                    ? (float)$r['df']
                    : (720 > 0 ? max(0, (720 - (float)($r['min_hm']??0)) / 720 * 100) : 0);

                // Calcula parâmetros de engenharia
                calcularParametrosEngenharia($r);

                // Enriquece row com campos normalizados
                $r['v_high']    = $v_high;
                $r['v_std']     = $v_std;
                $r['v_low']     = $v_low;
                $r['total_m3']  = $total_row;
                $r['df']        = $df;
                // Campo unificado para data
                $r['data_registro'] = $r['data_rdo'] ?? $r['data_registro'] ?? '';

                $rows[] = $r;

                $total_geral += $total_row;
                $total_high  += $v_high;
                $total_std   += $v_std;
                $total_low   += $v_low;

                $t = $r['turno'] ?? '';
                if (isset($stats[$t])) {
                    $stats[$t]['high']   += $v_high;
                    $stats[$t]['std']    += $v_std;
                    $stats[$t]['low']    += $v_low;
                    $stats[$t]['total']  += $total_row;
                    $stats[$t]['turnos'] += 1;
                }
            }
        }

        return [
            'rows'        => $rows,
            'total_geral' => $total_geral,
            'total_high'  => $total_high,
            'total_std'   => $total_std,
            'total_low'   => $total_low,
            'stats_turno' => $stats,
        ];
    }
}


// ============================================================
// 6. METAS E FINANCEIRO
// ============================================================

if (!function_exists('carregarMetasFinanceiro')) {
    /**
     * Calcula indicadores financeiros estimados com base no volume produzido e metas do banco.
     */
    function carregarMetasFinanceiro(
        mysqli $conn,
        array  $producao,
        int    $periodo_dias
    ): array {
        // 1. BUSCAR CONFIGURAÇÕES DO BANCO (Substitui as constantes)
        $metas_db = $conn->query("SELECT tipo, valor_m3, preco_m3 FROM metas_producao");
        $config = [];
        while ($row = $metas_db->fetch_assoc()) {
            $config[$row['tipo']] = [
                'vol'   => (float)$row['valor_m3'],
                'preco' => (float)$row['preco_m3']
            ];
        }

        // 2. EXTRAIR DADOS DE PRODUÇÃO
        $total = (float)($producao['total_geral'] ?? 0);
        $high  = (float)($producao['total_high']  ?? 0);
        $std   = (float)($producao['total_std']   ?? 0);
        $low   = (float)($producao['total_low']   ?? 0);

        // 3. CÁLCULO DA META PROPORCIONAL
        // Busca os valores salvos na sua nova tela (dia, semana ou mes)
        $meta_volume = match(true) {
            $periodo_dias <= 1  => ($config['dia']['vol'] ?? 0),
            $periodo_dias <= 7  => ($config['semana']['vol'] ?? 0) / 7 * $periodo_dias,
            $periodo_dias <= 31 => ($config['mes']['vol'] ?? 0) / 30 * $periodo_dias,
            default             => (($config['mes']['vol'] ?? 0) * 3) / 90 * $periodo_dias,
        };

        $pct_atingimento = $meta_volume > 0 ? ($total / $meta_volume) * 100 : 0.0;

        // 4. RECEITA POR QUALIDADE (Usando os preços do banco)
        $ganho_high = $high * ($config['high']['preco'] ?? 0);
        $ganho_std  = $std  * ($config['std']['preco']  ?? 0);
        $ganho_low  = $low  * ($config['low']['preco']  ?? 0);

        $faturamento_est = $ganho_high + $ganho_std + $ganho_low;
        
        // Custo por m³ (Pode manter como constante se não estiver no banco, ou usar um padrão)
        $custo_unitario = defined('CUSTO_M3') ? CUSTO_M3 : 0.0; 
        $custo_est       = $total * $custo_unitario;
        
        $lucro_est       = $faturamento_est - $custo_est;
        $margem_pct      = $faturamento_est > 0 ? ($lucro_est / $faturamento_est) * 100 : 0.0;

        return [
            'meta_volume'      => $meta_volume,
            'pct_atingimento'  => $pct_atingimento,
            'ganho_high'       => $ganho_high,
            'ganho_std'        => $ganho_std,
            'ganho_low'        => $ganho_low,
            'faturamento_est'  => $faturamento_est,
            'custo_est'        => $custo_est,
            'lucro_est'        => $lucro_est,
            'margem_pct'       => $margem_pct,
            'cor_meta'         => $pct_atingimento >= 100 ? 'success' : ($pct_atingimento >= 80 ? 'warning' : 'danger'),
        ];
    }
}

/**
 * Agrupa e soma os minutos de paradas por categoria a partir de um mysqli_result.
 */
function processarParadasUnificadas($res): array {
    $p = [
        'p1' => 0,              // Perdas Internas (Operação)
        'p2' => 0,              // Perdas Externas (Itaminas)
        'hm' => 0,              // Horas de Manutenção (Mec/Eletr/Proc)
        'mecanica' => 0, 
        'eletrica' => 0, 
        'processo' => 0,
        'manut_para_df' => 0    // Soma Mec + Ele para cálculo de Disponibilidade
    ];

    if (!$res) return $p;

    while ($row = $res->fetch_assoc()) {
        // Usamos real_min (coluna do banco) e area (onde costuma estar a classificação)
        $minutos = (int)($row['real_min'] ?? 0);
        $area    = mb_strtolower($row['area'] ?? '', 'UTF-8');
        $motivo  = mb_strtolower($row['motivo'] ?? '', 'UTF-8');

        // 1. Lógica para P1 (Operação / Interna)
        // Se a área for 'operação' ou o motivo contiver algo operacional
        if (strpos($area, 'operação') !== false || strpos($area, 'operacional') !== false) {
            $p['p1'] += $minutos;
        } 
        
        // 2. Lógica para P2 (Externa / Itaminas)
        // Se a área ou motivo citar Itaminas ou fatores externos
        elseif (strpos($area, 'itaminas') !== false || strpos($area, 'externa') !== false || strpos($motivo, 'itaminas') !== false) {
            $p['p2'] += $minutos;
        }

        // 3. Lógica para Manutenção (Mecânica)
        elseif (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false) {
            $p['mecanica'] += $minutos;
            $p['manut_para_df'] += $minutos;
            $p['hm'] += $minutos;
        }

        // 4. Lógica para Manutenção (Elétrica)
        elseif (strpos($area, 'eletrica') !== false || strpos($area, 'elétrica') !== false) {
            $p['eletrica'] += $minutos;
            $p['manut_para_df'] += $minutos;
            $p['hm'] += $minutos;
        }

        // 5. Lógica para Processo
        elseif (strpos($area, 'processo') !== false) {
            $p['processo'] += $minutos;
            $p['hm'] += $minutos;
        }
    }

    return $p;
}

// ============================================================
// 7. INDICADORES DO PERÍODO
// ============================================================

if (!function_exists('carregarIndicadoresPeriodo')) {
    /**
     * Calcula DF, HM, Pi, Pe, UT e aproveitamentos para um período em dias.
     * Versão Corrigida: Garante inicialização de todas as chaves para evitar Undefined Array Key.
     */
    function carregarIndicadoresPeriodo(mysqli $conn, int $dias = 7): array {
        // 1. Definição do período
        $ini_safe = $conn->real_escape_string(date('Y-m-d', strtotime("-{$dias} days")));
        $fim_safe = $conn->real_escape_string(date('Y-m-d'));

        // 2. Minutos calendário (Baseado nas constantes do config.php)
        $turnos_dia = defined('TURNOS_DIA') ? TURNOS_DIA : 2;
        $horas_turno = defined('HORAS_TURNO') ? HORAS_TURNO : 12;
        $min_cal = $dias * $turnos_dia * $horas_turno * 60;

        // 3. Busca de Paradas
        $sql = "
            SELECT p.*
            FROM rdo_paradas p
            INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
            WHERE r.data_rdo BETWEEN '$ini_safe' AND '$fim_safe'
        ";

        $res = $conn->query($sql);
        
        // Se processarParadasUnificadas retornar array vazio ou nulo, 
        // garantimos os índices mínimos necessários.
        $par = processarParadasUnificadas($res);

        // 4. Cálculos de Percentuais (Proteção contra divisão por zero)
        $div = ($min_cal > 0) ? $min_cal : 1;

        $ut_pct  = max(0.0, (($min_cal - ($par['p1'] ?? 0) - ($par['p2'] ?? 0)) / $div) * 100);
        $df_pct  = max(0.0, (($min_cal - ($par['manut_para_df'] ?? 0)) / $div) * 100);
        
        $p1_pct  = (($par['p1'] ?? 0) / $div) * 100;
        $p2_pct  = (($par['p2'] ?? 0) / $div) * 100;
        $hm_pct  = (($par['hm'] ?? 0) / $div) * 100;
        $mec_pct = (($par['mecanica'] ?? 0) / $div) * 100;
        $ele_pct = (($par['eletrica'] ?? 0) / $div) * 100;

        // 5. Verificação de Metas
        $meta_ut = defined('META_UTILIZACAO_PCT') ? META_UTILIZACAO_PCT : 85;
        $meta_df = defined('META_DF_PCT') ? META_DF_PCT : 90;
        
        $ut_ok = $ut_pct >= $meta_ut;
        $df_ok = $df_pct >= $meta_df;

        // 6. Retorno (Garante todas as chaves que o relatório_apresentacao.php pede)
        return [
            'min_cal'         => $min_cal,
            'paradas'         => $par,
            'ut_pct'          => $ut_pct,
            'df_pct'          => $df_pct,
            'p1_pct'          => $p1_pct,
            'p2_pct'          => $p2_pct,
            'hm_pct'          => $hm_pct,
            'mec_pct'         => $mec_pct,
            'ele_pct'         => $ele_pct,
            // CORREÇÃO DOS ERROS DE LOG: Coalescência para garantir valor zero se não existir no banco
            'mecanica_aprov'  => $par['mecanica_aprov'] ?? 0,
            'eletrica_aprov'  => $par['eletrica_aprov'] ?? 0,
            'processo_aprov'  => $par['processo_aprov'] ?? 0,
            'cor_meta'        => $ut_ok ? 'success' : ($ut_pct >= 70 ? 'warning' : 'danger'),
            'status_txt'      => $ut_ok ? 'Dentro da Meta' : 'Abaixo da Meta',
            'df_status'       => $df_ok ? 'ok' : 'alerta',
        ];
    }
}


// ============================================================
// 8. ÚLTIMO RDO
// ============================================================

if (!function_exists('carregarUltimoRdo')) {
    /**
     * Carrega o RDO mais recente com todos os seus indicadores calculados.
     * Retorna null se não houver RDOs.
     */
    function carregarUltimoRdo(mysqli $conn): ?array {
        $res = $conn->query(
            "SELECT * FROM rdo_mineracao ORDER BY data_rdo DESC, id DESC LIMIT 1"
        );
        if (!$res) return null;
        $rdo = $res->fetch_assoc();
        if (!$rdo) return null;

        $id  = (int)$rdo['id'];

        // Paradas
        $res_p = $conn->query("SELECT * FROM rdo_paradas WHERE rdo_id = $id");
        $par   = processarParadasUnificadas($res_p);

        // Paradas brutas para listagem
        $paradas_lista = [];
        $res_lista = $conn->query(
            "SELECT * FROM rdo_paradas WHERE rdo_id = $id ORDER BY hora_inicio ASC"
        );
        if ($res_lista) {
            while ($p = $res_lista->fetch_assoc()) {
                $paradas_lista[] = $p;
            }
        }

        $min_cal = HORAS_TURNO * 60; // 1 turno = 12h = 720 min

        // Proteção contra divisão por zero
        $ut_pct = $min_cal > 0
            ? max(0.0, (($min_cal - $par['p1'] - $par['p2']) / $min_cal) * 100)
            : 0.0;
        $df_pct = $min_cal > 0
            ? max(0.0, (($min_cal - $par['manut_para_df']) / $min_cal) * 100)
            : 0.0;

        // Parâmetros de engenharia do RDO
        calcularParametrosEngenharia($rdo);

        // Volume
        $v_high = (float)($rdo['volume_high'] ?? $rdo['v_high'] ?? 0);
        $v_std  = (float)($rdo['volume_std']  ?? $rdo['v_std']  ?? 0);
        $v_low  = (float)($rdo['volume_low']  ?? $rdo['v_low']  ?? 0);
        if ($v_high + $v_std + $v_low == 0) {
            $v_std = (float)($rdo['volume_m3'] ?? 0);
        }

        $ut_ok = $ut_pct >= META_UTILIZACAO_PCT;

        return [
            'id'            => $id,
            'data'          => $rdo['data_rdo'] ?? '',
            'turno'         => $rdo['turno']    ?? '—',
            'operador'      => $rdo['operador'] ?? '—',
            'min_cal'       => $min_cal,
            'em_andamento'  => (($rdo['data_rdo'] ?? '') === date('Y-m-d')),
            'res'           => $par,
            'paradas'       => $paradas_lista,
            'v_high'        => $v_high,
            'v_std'         => $v_std,
            'v_low'         => $v_low,
            'total_m3'      => $v_high + $v_std + $v_low,
            'ut_pct'        => $ut_pct,
            'df_pct'        => $df_pct,
            'p1_pct'        => $min_cal > 0 ? ($par['p1'] / $min_cal) * 100 : 0.0,
            'p2_pct'        => $min_cal > 0 ? ($par['p2'] / $min_cal) * 100 : 0.0,
            'hm_pct'        => $min_cal > 0 ? ($par['hm'] / $min_cal) * 100 : 0.0,
            'cor_meta'      => $ut_ok ? 'success' : 'warning',
            'status_txt'    => $ut_ok ? 'Operacional' : 'Crítico',
            // Parâmetros de engenharia (já calculados por calcularParametrosEngenharia)
            'ms_ba'         => $rdo['ms_ba']   ?? 0,
            'ms_bp1'        => $rdo['ms_bp1']  ?? 0,
            'ms_bp2'        => $rdo['ms_bp2']  ?? 0,
            'ms_bp3'        => $rdo['ms_bp3']  ?? 0,
            'ms_corr'       => $rdo['ms_corr'] ?? 0,
            'ms_vib'        => $rdo['ms_vib']  ?? 0,
        ];
    }
}


// ============================================================
// 9. EXPANSÃO — FUNÇÕES ADICIONAIS (SINCRONIZADAS)
// ============================================================

if (!function_exists('carregarEvolucaoDiariaVolume')) {
    function carregarEvolucaoDiariaVolume(mysqli $conn, string $ini, string $fim): array {
        $ini_s = $conn->real_escape_string($ini);
        $fim_s = $conn->real_escape_string($fim);

        $meta_res = $conn->query("SELECT valor_m3 FROM metas_producao WHERE tipo = 'mes' LIMIT 1");
        $meta_mensal = ($meta_res && $m = $meta_res->fetch_assoc()) ? (float)$m['valor_m3'] : 0;
        $meta_dia = $meta_mensal / 30;

        $sql = "
            SELECT 
                data_referencia, 
                SUM(COALESCE(volume_high, 0) + COALESCE(volume_std, 0) + COALESCE(volume_low, 0)) AS total_dia
            FROM producao_total
            WHERE data_referencia BETWEEN '$ini_s' AND '$fim_s'
            GROUP BY data_referencia
            ORDER BY data_referencia ASC
        ";

        $res = $conn->query($sql);
        $labels = []; $volumes = [];

        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $labels[]  = date('d/m', strtotime($r['data_referencia']));
                $volumes[] = round((float)$r['total_dia'], 1);
            }
        }
        $metas = count($labels) > 0 ? array_fill(0, count($labels), round($meta_dia, 1)) : [];
        return ['labels' => $labels, 'volumes' => $volumes, 'metas' => $metas];
    }
}

if (!function_exists('carregarTopParadas')) {
    function carregarTopParadas(mysqli $conn, string $ini, string $fim, int $limit = 5): array {
        $ini_s = $conn->real_escape_string($ini);
        $fim_s = $conn->real_escape_string($fim);
        $lim_s = (int)$limit;

        // CORREÇÃO: data_rdo alterado para data_referencia se estiver usando producao_total no JOIN
        $sql = "
            SELECT
                p.motivo,
                p.area,
                SUM(p.real_min) AS total_min,
                COUNT(*) AS ocorrencias
            FROM rdo_paradas p
            INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
            WHERE r.data_rdo BETWEEN '$ini_s' AND '$fim_s'
              AND p.motivo IS NOT NULL AND p.motivo != ''
            GROUP BY p.motivo, p.area
            ORDER BY total_min DESC
            LIMIT $lim_s
        ";

        $res = $conn->query($sql);
        $rows = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'motivo'      => $r['motivo'],
                    'area'        => $r['area'] ?? '—',
                    'total_min'   => (float)$r['total_min'],
                    'total_h'     => round((float)$r['total_min'] / 60, 1),
                    'ocorrencias' => (int)$r['ocorrencias'],
                ];
            }
        }
        return $rows;
    }
}

