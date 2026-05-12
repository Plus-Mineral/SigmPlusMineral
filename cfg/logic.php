<?php
/**
 * SIGM - LÓGICA COMPARTILHADA DE RELATÓRIOS
 * logic.php — Centraliza todas as queries, funções e cálculos reutilizáveis.
 * Incluir em qualquer relatório com: require_once('logic.php');
 */

// ============================================================
// 1. CONFIGURAÇÕES TÉCNICAS (DIÂMETROS EM METROS)
// ============================================================
define('D_BA01',       0.400); // Bomba de Alimentação
define('D_BP01',       0.350); // Bomba de Polpa 01
define('D_BP02',       0.380); // Bomba de Polpa 02
define('D_BP03',       0.350); // Bomba de Polpa 03
define('D_CORREIA',    0.500); // Tambor de Acionamento
define('D_VIBRATORIO', 0.220); // Eixo excêntrico
define('LIMITE_CRITICO_MS', 25.00);
define('META_UTILIZACAO_PCT', 80.0);

// ============================================================
// 2. FUNÇÕES DE ENGENHARIA
// ============================================================

if (!function_exists('calcularVelocidadePeriferica')) {
    /**
     * Calcula velocidade periférica em m/s.
     * @param float $rpm      Rotações por minuto
     * @param float $diametro Diâmetro em metros
     * @return float Velocidade em m/s
     */
    function calcularVelocidadePeriferica(float $rpm, float $diametro): float {
        if ($rpm <= 0) return 0.0;
        return (M_PI * $diametro * $rpm) / 60;
    }
}

if (!function_exists('getStatusCorMs')) {
    /**
     * Retorna classe CSS Bootstrap conforme a velocidade periférica.
     */
    function getStatusCorMs(float $ms): string {
        if ($ms <= 0)                              return 'text-muted';
        if ($ms > LIMITE_CRITICO_MS)               return 'text-danger';
        if ($ms > LIMITE_CRITICO_MS * 0.80)        return 'text-warning';
        return 'text-success';
    }
}

if (!function_exists('calcularParametrosEngenharia')) {
    /**
     * Anexa ao array $row todos os campos de velocidade periférica calculados.
     */
    function calcularParametrosEngenharia(array &$row): void {
        $row['ms_ba']   = calcularVelocidadePeriferica((float)($row['ba_01_rpm']       ?? 0), D_BA01);
        $row['ms_bp1']  = calcularVelocidadePeriferica((float)($row['bp_01_rpm']       ?? 0), D_BP01);
        $row['ms_bp2']  = calcularVelocidadePeriferica((float)($row['bp_02_rpm']       ?? 0), D_BP02);
        $row['ms_bp3']  = calcularVelocidadePeriferica((float)($row['bp_03_rpm']       ?? 0), D_BP03);
        $row['ms_corr'] = calcularVelocidadePeriferica((float)($row['correia_rpm']     ?? 0), D_CORREIA);
        $row['ms_vib']  = calcularVelocidadePeriferica((float)($row['vibratorio_rpm']  ?? 0), D_VIBRATORIO);
    }
}

// ============================================================
// 3. FUNÇÕES DE QUALIDADE / VOLUME CRONOLÓGICO
// ============================================================

if (!function_exists('calcularVolumesCronologicos')) {
    /**
     * Distribui o volume produzido em high/std/low conforme amostras de qualidade
     * e desconta paradas por janela cronológica, com merge de intervalos sobrepostos.
     *
     * @param mysqli $conn
     * @param string $data         'Y-m-d'
     * @param string $turno        'A'|'B'|'C'|'D'
     * @param float  $m3_hora_base Taxa nominal de produção (m³/h)
     * @param float  $h_total      Horas totais do turno
     * @return array{high:float, std:float, low:float, total_paradas:float}
     */
    function calcularVolumesCronologicos(
        mysqli $conn,
        string $data,
        string $turno,
        float  $m3_hora_base,
        float  $h_total = 12.0
    ): array {
        $volumes = ['high' => 0.0, 'std' => 0.0, 'low' => 0.0, 'total_paradas' => 0.0];

        $st = $conn->prepare(
            "SELECT hora_amostra, concentrado_fe FROM qualidade
             WHERE data_amostra = ? ORDER BY hora_amostra ASC"
        );
        $st->bind_param("s", $data);
        $st->execute();
        $amostras = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        $t_inicio  = strtotime("$data 08:00:00");
        $t_fim_tur = $t_inicio + (int)($h_total * 3600);
        $t_atual   = $t_inicio;

        if (empty($amostras)) {
            $volumes['low'] = $m3_hora_base * $h_total;
            return $volumes;
        }

        // Adiciona sentinela final para processar sobra depois da última amostra
        $amostras[] = ['hora_amostra' => date('H:i:s', $t_fim_tur), 'concentrado_fe' => end($amostras)['concentrado_fe']];

        foreach ($amostras as $am) {
            $t_amostra  = strtotime("$data {$am['hora_amostra']}");
            $t_fim_jan  = min($t_amostra, $t_fim_tur);

            if ($t_fim_jan <= $t_atual) continue;

            $horas_jan = ($t_fim_jan - $t_atual) / 3600;

            // Buscar paradas sobrepostas à janela
            $st_p = $conn->prepare(
                "SELECT p.hora_inicio,
                        CASE
                            WHEN p.horario_retomada IS NULL OR p.horario_retomada = '00:00:00'
                                THEN p.hora_termino
                            ELSE p.horario_retomada
                        END AS hora_fim_real
                 FROM rdo_paradas p
                 JOIN rdo_mineracao r ON p.rdo_id = r.id
                 WHERE r.data_rdo = ? AND r.turno = ?
                   AND p.hora_inicio < ?
                   AND (CASE WHEN p.horario_retomada = '00:00:00' THEN p.hora_termino ELSE p.horario_retomada END) > ?
                 ORDER BY p.hora_inicio ASC"
            );
            $h_fim_sql = date('H:i:s', $t_fim_jan);
            $h_ini_sql = date('H:i:s', $t_atual);
            $st_p->bind_param("ssss", $data, $turno, $h_fim_sql, $h_ini_sql);
            $st_p->execute();
            $res_p = $st_p->get_result();
            $st_p->close();

            // Montar e mesclar intervalos (evitar dupla-contagem)
            $intervalos = [];
            while ($p = $res_p->fetch_assoc()) {
                $s = max(strtotime("$data {$p['hora_inicio']}"),    $t_atual);
                $e = min(strtotime("$data {$p['hora_fim_real']}"),  $t_fim_jan);
                if ($s < $e) $intervalos[] = ['s' => $s, 'e' => $e];
            }

            $min_parados = 0.0;
            if (!empty($intervalos)) {
                usort($intervalos, fn($a, $b) => $a['s'] <=> $b['s']);
                $merged = [$intervalos[0]];
                for ($i = 1; $i < count($intervalos); $i++) {
                    $last = &$merged[count($merged) - 1];
                    if ($intervalos[$i]['s'] <= $last['e']) {
                        $last['e'] = max($last['e'], $intervalos[$i]['e']);
                    } else {
                        $merged[] = $intervalos[$i];
                    }
                }
                foreach ($merged as $m) $min_parados += ($m['e'] - $m['s']) / 60;
            }

            $volumes['total_paradas'] += $min_parados;
            $vol = max(0.0, ($m3_hora_base * $horas_jan) - (($min_parados / 60) * $m3_hora_base));
            $fe  = (float)$am['concentrado_fe'];
            $cat = $fe >= 62 ? 'high' : ($fe >= 60 ? 'std' : 'low');
            $volumes[$cat] += $vol;
            $t_atual = $t_fim_jan;
        }

        return $volumes;
    }
}

// ============================================================
// 4. FUNÇÃO DE PARADAS UNIFICADA (DF / HM / P1 / P2)
// ============================================================

if (!function_exists('processarParadasUnificadas')) {
    /**
     * Classifica paradas em P1 (Operação), P2 (Itaminas) e HM (Manutenção).
     * Calcula sobreposição HM × janela Itaminas (aproveitamento oportunista).
     *
     * @param mysqli_result $result_set Resultado de SELECT em rdo_paradas
     * @return array Totais em minutos (ou horas para _aprov)
     */
    function processarParadasUnificadas($result_set): array {
        $dados = [
            'p1' => 0, 'p2' => 0, 'hm' => 0,
            'manut_para_df' => 0.0,
            'mecanica' => 0, 'eletrica' => 0, 'processo' => 0,
            'mecanica_aprov' => 0.0, 'eletrica_aprov' => 0.0, 'processo_aprov' => 0.0,
        ];

        $manutencoes     = [];
        $janelas_itaminas = [];

        while ($row = $result_set->fetch_assoc()) {
            $min  = (int)($row['real_min'] ?? 0);
            $area = mb_strtolower($row['area'] ?? '', 'UTF-8');

            $h_ini = strtotime($row['hora_inicio'] ?? '00:00:00');
            $h_fim = (!empty($row['horario_retomada']) && $row['horario_retomada'] !== '00:00:00')
                     ? strtotime($row['horario_retomada'])
                     : strtotime($row['hora_termino'] ?? '00:00:00');

            if (str_contains($area, 'itaminas')) {
                $dados['p2'] += $min;
                $janelas_itaminas[] = ['ini' => $h_ini, 'fim' => $h_fim];

            } elseif (str_contains($area, 'mecanica') || str_contains($area, 'mecânica')
                   || str_contains($area, 'eletrica') || str_contains($area, 'elétrica')) {

                $cat = (str_contains($area, 'mecanica') || str_contains($area, 'mecânica')) ? 'mecanica' : 'eletrica';
                $dados['hm']   += $min;
                $dados[$cat]   += $min;
                if ($h_fim > $h_ini) $dados['manut_para_df'] += ($h_fim - $h_ini) / 60;
                $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => $cat];

            } else {
                $dados['p1'] += $min;
                if (str_contains($area, 'processo')) {
                    $dados['processo'] += $min;
                    $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => 'processo'];
                }
            }
        }

        // Calcula aproveitamento HM dentro de janelas Itaminas
        foreach ($manutencoes as $m) {
            foreach ($janelas_itaminas as $j) {
                $ov_ini = max($m['ini'], $j['ini']);
                $ov_fim = min($m['fim'], $j['fim']);
                if ($ov_ini < $ov_fim) {
                    $dados[$m['cat'] . '_aprov'] += ($ov_fim - $ov_ini) / 60;
                }
            }
        }

        return $dados;
    }
}

// ============================================================
// 5. FILTROS DE PERÍODO (lê $_GET e define $data_inicio/$data_fim)
// ============================================================

if (!function_exists('resolverFiltroPeriodo')) {
    /**
     * Resolve datas de início e fim com base no parâmetro GET 'periodo'.
     * @return array{periodo:string, data_inicio:string, data_fim:string, turno:string}
     */
    function resolverFiltroPeriodo(): array {
        $periodo = $_GET['periodo'] ?? 'semana';
        $turno   = $_GET['filtro_turno'] ?? '';

        switch ($periodo) {
            case 'hoje':
                $ini = $fim = date('Y-m-d');
                break;
            case 'mes':
                $ini = date('Y-m-01');
                $fim = date('Y-m-t');
                break;
            case 'semana':
                $ini = date('Y-m-d', strtotime('monday this week'));
                $fim = date('Y-m-d', strtotime('sunday this week'));
                break;
            default: // custom
                $ini = $_GET['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
                $fim = $_GET['data_fim']    ?? date('Y-m-d');
                $periodo = 'custom';
                break;
        }

        return compact('periodo', 'ini', 'fim', 'turno');
    }
}

// ============================================================
// 6. QUERY PRINCIPAL DE PRODUÇÃO (retorna array $rows + $stats_turno + $total_geral)
// ============================================================

if (!function_exists('carregarDadosProducao')) {
    /**
     * Executa a query de producao_mineracao, calcula volumes e engenharia,
     * e retorna tudo organizado.
     *
     * @param mysqli $conn
     * @param string $data_inicio 'Y-m-d'
     * @param string $data_fim    'Y-m-d'
     * @param string $turno       'A'|'B'|'C'|'D'|''
     * @return array{rows:array, stats_turno:array, total_geral:array}
     */
    function carregarDadosProducao(mysqli $conn, string $data_inicio, string $data_fim, string $turno = ''): array {
        $sql = "SELECT p.*, u.nome_completo AS operador
                FROM producao_mineracao p
                LEFT JOIN usuarios u ON p.operador_id = u.id
                WHERE p.data_registro BETWEEN ? AND ?";
        if ($turno) $sql .= " AND p.turno = ?";
        $sql .= " ORDER BY p.data_registro DESC, p.turno ASC";

        $stmt = $conn->prepare($sql);
        $turno ? $stmt->bind_param("sss", $data_inicio, $data_fim, $turno)
               : $stmt->bind_param("ss",  $data_inicio, $data_fim);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();

        $rows        = [];
        $stats_turno = ['A' => ['high'=>0,'std'=>0,'low'=>0], 'B' => ['high'=>0,'std'=>0,'low'=>0],
                        'C' => ['high'=>0,'std'=>0,'low'=>0], 'D' => ['high'=>0,'std'=>0,'low'=>0]];
        $total_geral = ['high' => 0.0, 'std' => 0.0, 'low' => 0.0];

        while ($r = $result->fetch_assoc()) {
            $h_turno = max(1, (float)($r['horas_totais_turno'] ?? 12));
            $v = calcularVolumesCronologicos($conn, $r['data_registro'], $r['turno'], (float)$r['concentrado_m3'], $h_turno);

            $r['v_high']      = $v['high'];
            $r['v_std']       = $v['std'];
            $r['v_low']       = $v['low'];
            $r['min_paradas'] = $v['total_paradas'];
            $r['total_m3']    = $v['high'] + $v['std'] + $v['low'];
            $r['df']          = ($r['concentrado_m3'] > 0)
                                ? (($r['total_m3'] / $r['concentrado_m3']) / $h_turno) * 100
                                : 0.0;

            calcularParametrosEngenharia($r);

            if (isset($stats_turno[$r['turno']])) {
                $stats_turno[$r['turno']]['high'] += $v['high'];
                $stats_turno[$r['turno']]['std']  += $v['std'];
                $stats_turno[$r['turno']]['low']  += $v['low'];
            }
            $total_geral['high'] += $v['high'];
            $total_geral['std']  += $v['std'];
            $total_geral['low']  += $v['low'];

            $rows[] = $r;
        }

        return compact('rows', 'stats_turno', 'total_geral');
    }
}

// ============================================================
// 7. METAS E FINANCEIRO
// ============================================================

if (!function_exists('carregarMetasFinanceiro')) {
    /**
     * Carrega metas e preços e calcula ganhos estimados.
     *
     * @return array{metas:array, precos:array, meta_ref:float, pct_atingimento:float,
     *               ganho_high:float, ganho_std:float, ganho_low:float, ganho_total:float}
     */
    function carregarMetasFinanceiro(mysqli $conn, array $total_geral, string $periodo): array {
        $res   = $conn->query("SELECT * FROM metas_producao");
        $metas = $precos = [];
        while ($m = $res->fetch_assoc()) {
            $metas[$m['tipo']]  = (float)$m['valor_m3'];
            $precos[$m['tipo']] = (float)$m['preco_m3'];
        }

        $meta_ref       = $metas[$periodo] ?? $metas['semana'] ?? 1.0;
        $total_prod     = array_sum($total_geral);
        $pct_atingimento = ($meta_ref > 0) ? ($total_prod / $meta_ref) * 100 : 0.0;

        $ganho_high  = $total_geral['high'] * ($precos['high'] ?? 0);
        $ganho_std   = $total_geral['std']  * ($precos['std']  ?? 0);
        $ganho_low   = $total_geral['low']  * ($precos['low']  ?? 0);
        $ganho_total = $ganho_high + $ganho_std + $ganho_low;

        return compact('metas', 'precos', 'meta_ref', 'pct_atingimento', 'ganho_high', 'ganho_std', 'ganho_low', 'ganho_total');
    }
}

// ============================================================
// 8. INDICADORES DO PERÍODO (DF / HM / UT / P1 / P2)
// ============================================================

if (!function_exists('carregarIndicadoresPeriodo')) {
    /**
     * Calcula horas calendário e todos os percentuais de disponibilidade
     * para um intervalo de dias a partir de hoje.
     *
     * @param mysqli $conn
     * @param int    $dias   Número de dias a avaliar
     * @return array
     */
    function carregarIndicadoresPeriodo(mysqli $conn, int $dias = 7): array {
        $hoje     = date('Y-m-d');
        $data_ini = date('Y-m-d', strtotime("-$dias days"));

        // Horas calendário (08:00–20:00 para dias passados; até agora para hoje)
        $min_cal = 0;
        for ($i = 0; $i < $dias; $i++) {
            $d = date('Y-m-d', strtotime("-$i days"));
            if ($d < $hoje) {
                $min_cal += 720;
            } else {
                $hora = date('H:i');
                $lim  = ($hora > '20:00') ? '20:00' : ($hora < '08:00' ? '08:00' : $hora);
                $diff = (new DateTime('08:00'))->diff(new DateTime($lim));
                $min_cal += ($diff->h * 60) + $diff->i;
            }
        }

        $sql = "SELECT p.* FROM rdo_paradas p
                INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
                WHERE r.data_rdo BETWEEN ? AND ?
                ORDER BY r.data_rdo DESC";
        $st  = $conn->prepare($sql);
        $st->bind_param("ss", $data_ini, $hoje);
        $st->execute();
        $res_set = $st->get_result();
        $st->close();

        $res = processarParadasUnificadas($res_set);

        $indicadores = ['min_cal' => $min_cal, 'paradas' => $res];

        if ($min_cal > 0) {
            $total_hm    = $res['mecanica'] + $res['eletrica'];
            $total_todas = $res['p1'] + $res['p2'] + $res['hm'];

            $indicadores['df_pct'] = (($min_cal - $res['manut_para_df']) / $min_cal) * 100;
            $indicadores['hm_pct'] = ($total_hm / $min_cal) * 100;
            $indicadores['ut_pct'] = max(0, $min_cal - $total_todas) / $min_cal * 100;
            $indicadores['p1_pct'] = ($res['p1'] / $min_cal) * 100;
            $indicadores['p2_pct'] = ($res['p2'] / $min_cal) * 100;
            $indicadores['mec_pct'] = ($res['mecanica'] / $min_cal) * 100;
            $indicadores['ele_pct'] = ($res['eletrica'] / $min_cal) * 100;
        } else {
            $indicadores += ['df_pct'=>100,'hm_pct'=>0,'ut_pct'=>0,'p1_pct'=>0,'p2_pct'=>0,'mec_pct'=>0,'ele_pct'=>0];
        }

        $indicadores['cor_meta']   = ($indicadores['ut_pct'] >= META_UTILIZACAO_PCT) ? 'success' : 'warning';
        $indicadores['status_txt'] = ($indicadores['ut_pct'] >= META_UTILIZACAO_PCT) ? 'Dentro da Meta' : 'Abaixo da Meta';

        return $indicadores;
    }
}

// ============================================================
// 9. ÚLTIMO RDO
// ============================================================

if (!function_exists('carregarUltimoRdo')) {
    /**
     * Busca o último RDO com paradas e processa seus indicadores.
     * @return array|null  null se não houver RDO com paradas.
     */
    function carregarUltimoRdo(mysqli $conn): ?array {
        $hoje   = date('Y-m-d');
        $res    = $conn->query(
            "SELECT r.id, r.data_rdo FROM rdo_mineracao r
             INNER JOIN rdo_paradas p ON r.id = p.rdo_id
             ORDER BY r.data_rdo DESC, r.id DESC LIMIT 1"
        );

        if (!$u = $res->fetch_assoc()) return null;

        $id   = $u['id'];
        $data = $u['data_rdo'];

        // Horas calendário do dia do RDO
        $min_cal = ($data < $hoje) ? 720 : (function() {
            $hora = date('H:i');
            $lim  = ($hora > '20:00') ? '20:00' : ($hora < '08:00' ? '08:00' : $hora);
            $diff = (new DateTime('08:00'))->diff(new DateTime($lim));
            return ($diff->h * 60) + $diff->i;
        })();

        $st = $conn->prepare("SELECT * FROM rdo_paradas WHERE rdo_id = ?");
        $st->bind_param("i", $id);
        $st->execute();
        $res_paradas = $st->get_result();
        // Guarda para reutilização na tabela de detalhes
        $all_paradas = $res_paradas->fetch_all(MYSQLI_ASSOC);
        $st->close();

        // Reconstrói result-set simulado como array para processarParadasUnificadas
        // Workaround: cria um ArrayIterator-like via closure
        $fake_result = new class($all_paradas) {
            private array $data;
            private int   $pos = 0;
            public function __construct(array $data) { $this->data = $data; }
            public function fetch_assoc(): ?array { return $this->data[$this->pos++] ?? null; }
            public function data_seek(int $p): void { $this->pos = $p; }
            public int $num_rows;
            public function __get($name) { if ($name==='num_rows') return count($this->data); return null; }
        };

        $paradas_res = processarParadasUnificadas($fake_result);

        $dados = [
            'id'        => $id,
            'data'      => $data,
            'min_cal'   => $min_cal,
            'paradas'   => $all_paradas,   // para iterar na view
            'res'       => $paradas_res,
            'em_andamento' => $data === $hoje,
        ];

        if ($min_cal > 0) {
            $total_hm  = $paradas_res['mecanica'] + $paradas_res['eletrica'] + $paradas_res['processo'];
            $total_par = $paradas_res['p1'] + $paradas_res['p2'] + $paradas_res['manut_para_df'];

            $dados['df_pct'] = (($min_cal - $paradas_res['manut_para_df']) / $min_cal) * 100;
            $dados['hm_pct'] = ($total_hm / $min_cal) * 100;
            $dados['ut_pct'] = max(0, $min_cal - $total_par) / $min_cal * 100;
            $dados['p1_pct'] = ($paradas_res['p1'] / $min_cal) * 100;
            $dados['p2_pct'] = ($paradas_res['p2'] / $min_cal) * 100;
        } else {
            $dados += ['df_pct'=>0,'hm_pct'=>0,'ut_pct'=>0,'p1_pct'=>0,'p2_pct'=>0];
        }

        $dados['cor_meta']   = ($dados['ut_pct'] >= META_UTILIZACAO_PCT) ? 'success' : 'warning';
        $dados['status_txt'] = ($dados['ut_pct'] >= META_UTILIZACAO_PCT) ? 'Dentro da Meta' : 'Abaixo da Meta';

        return $dados;
    }
}