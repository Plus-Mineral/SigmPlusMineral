<?php
/**
 * DashboardHelper.php
 *
 * Centraliza funções de processamento e métricas do dashboard.
 */

class DashboardHelper {
    public static function processarParadasUnificadas(mysqli_result $result_set): array {
        $dados = [
            'p1' => 0,
            'p2' => 0,
            'hm' => 0,
            'manut_para_df' => 0,
            'mecanica' => 0,
            'eletrica' => 0,
            'processo' => 0,
            'mecanica_aprov' => 0,
            'eletrica_aprov' => 0,
            'processo_aprov' => 0,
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

            if (strpos($area, 'itaminas') !== false) {
                $dados['p2'] += $minutos;
                $janelas_itaminas[] = ['ini' => $h_ini, 'fim' => $h_fim];
            } elseif (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false ||
                      strpos($area, 'eletrica') !== false || strpos($area, 'elétrica') !== false) {
                $cat = (strpos($area, 'mecanica') !== false || strpos($area, 'mecânica') !== false) ? 'mecanica' : 'eletrica';

                $dados['hm'] += $minutos;
                $dados[$cat] += $minutos;
                $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => $cat];

                if ($h_fim > $h_ini) {
                    $dados['manut_para_df'] += ($h_fim - $h_ini) / 60;
                }
            } else {
                $dados['p1'] += $minutos;
                if (strpos($area, 'processo') !== false) {
                    $dados['processo'] += $minutos;
                    $manutencoes[] = ['ini' => $h_ini, 'fim' => $h_fim, 'cat' => 'processo'];
                }
            }
        }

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

    public static function calcularMixSincronizado(mysqli $conn, string $data, string $turno_nome, int $h_total_turno, float $m3_hora_base): array {
        $volumes = ['high' => 0, 'std' => 0, 'low' => 0];

        $sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
        $stmt_q = $conn->prepare($sql_q);
        $stmt_q->bind_param('s', $data);
        $stmt_q->execute();
        $amostras = $stmt_q->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_q->close();

        $tempo_atual = strtotime($data . ' 08:00:00');
        $fim_turno = $tempo_atual + ($h_total_turno * 3600);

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
            $fim_janela = min($hora_amostra, $fim_turno);

            if ($fim_janela > $tempo_atual) {
                $h_fim_sql = date('H:i:s', $fim_janela);
                $h_ini_sql = date('H:i:s', $tempo_atual);

                $st_p->bind_param('ssss', $data, $turno_nome, $h_fim_sql, $h_ini_sql);
                $st_p->execute();
                $min_parados = $st_p->get_result()->fetch_row()[0] ?? 0;

                $vol_liquido = ($m3_hora_base * (($fim_janela - $tempo_atual) / 3600)) - (($min_parados / 60) * $m3_hora_base);
                $teor = (float) str_replace(',', '.', $am['concentrado_fe']);
                $cat = ($teor >= 62) ? 'high' : (($teor >= 60) ? 'std' : 'low');

                if ($vol_liquido > 0) {
                    $volumes[$cat] += $vol_liquido;
                }

                $tempo_atual = $fim_janela;
            }
        }

        $st_p->close();
        return $volumes;
    }

    public static function getAlertasExperiencia(mysqli $conn, string $hoje, bool $is_dp, bool $is_master): array {
        $resultado = ['exibir_alerta' => false, 'lista_alertas' => []];

        if (!$is_dp && !$is_master) {
            return $resultado;
        }

        $sql = "SELECT
                    nome_completo,
                    DATE_ADD(data_contratacao, INTERVAL 90 DAY) AS data_vencimento,
                    DATEDIFF(DATE_ADD(data_contratacao, INTERVAL 90 DAY), ?) AS dias_para_vencer
                FROM usuarios
                WHERE status_conta = 'Ativo'
                  AND experiencia_tratada = 0
                  AND DATEDIFF(DATE_ADD(data_contratacao, INTERVAL 90 DAY), ?) <= 7";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $hoje, $hoje);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows > 0) {
            $resultado['exibir_alerta'] = true;
            while ($row = $res->fetch_assoc()) {
                $resultado['lista_alertas'][] = $row;
            }
        }

        $stmt->close();
        return $resultado;
    }

    public static function getPendentesCount(mysqli $conn, int $usuario_id): int {
        $sql = "SELECT COUNT(m.id) AS pendentes
                FROM almoxarifado_movimentacao m
                INNER JOIN usuarios u
                    ON u.matricula COLLATE utf8mb4_unicode_ci
                     = m.usuario_matricula COLLATE utf8mb4_unicode_ci
                WHERE u.id = ?
                  AND m.status_assinatura = 'pendente'";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $count = 0;

        if ($result && ($row = $result->fetch_assoc())) {
            $count = (int)$row['pendentes'];
        }

        $stmt->close();
        return $count;
    }

    public static function getMetasProducao(mysqli $conn): array {
        $metas = [];
        $sql = "SELECT tipo, valor_m3 FROM metas_producao";
        $res = $conn->query($sql);

        while ($res && $row = $res->fetch_assoc()) {
            $metas[$row['tipo']] = (float)$row['valor_m3'];
        }

        return $metas;
    }

    public static function calcularProducaoMensal(mysqli $conn, int $mes_atual, int $ano_atual, string $hoje): array {
        $prod_dia = 0;
        $prod_semana = 0;
        $prod_mes = 0;
        $vol_high = 0;
        $vol_std = 0;
        $vol_low = 0;

        $sql = "SELECT id, data_registro, turno, horas_totais_turno, concentrado_m3
                FROM producao_mineracao
                WHERE MONTH(data_registro) = ?
                  AND YEAR(data_registro) = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ii', $mes_atual, $ano_atual);
        $stmt->execute();
        $res = $stmt->get_result();

        $semana_atual = date('W');

        while ($row = $res->fetch_assoc()) {
            $mix = self::calcularMixSincronizado(
                $conn,
                $row['data_registro'],
                $row['turno'],
                ($row['horas_totais_turno'] ?: 12),
                (float)$row['concentrado_m3']
            );

            $total_item = array_sum($mix);
            if ($row['data_registro'] === $hoje) {
                $prod_dia += $total_item;
            }

            if (date('W', strtotime($row['data_registro'])) === $semana_atual) {
                $prod_semana += $total_item;
            }

            $prod_mes += $total_item;
            $vol_high += $mix['high'] ?? 0;
            $vol_std += $mix['std'] ?? 0;
            $vol_low += $mix['low'] ?? 0;
        }

        $stmt->close();

        return [
            'prod_dia' => $prod_dia,
            'prod_semana' => $prod_semana,
            'prod_mes' => $prod_mes,
            'vol_high' => $vol_high,
            'vol_std' => $vol_std,
            'vol_low' => $vol_low,
        ];
    }

    public static function gerarMetasCards(array $metas, float $prod_mes): array {
        $cards = [];

        foreach ($metas as $tipo => $valor) {
            $pct = $valor > 0 ? ($prod_mes / $valor) * 100 : 0;
            $cor = $pct >= 100 ? 'success' : ($pct >= 80 ? 'warning' : 'danger');
            $cards[] = [$tipo, $valor, $pct, $cor];
        }

        return $cards;
    }

    public static function calcularPeriodoIndicadores(mysqli $conn, string $per_data_ini, string $hoje, int $per_dias_sel, string $data_transicao_24h): array {
        $per_min_cal = 0;
        for ($i = 0; $i < $per_dias_sel; $i++) {
            $data_check = date('Y-m-d', strtotime("-$i days"));
            $base_minutos_dia = ($data_check >= $data_transicao_24h) ? 1440 : 720;

            if ($data_check < $hoje) {
                $per_min_cal += $base_minutos_dia;
            } else {
                $agora = new DateTime();
                if ($data_check >= $data_transicao_24h) {
                    $diff = (new DateTime('00:00'))->diff($agora);
                    $per_min_cal += min(1440, ($diff->h * 60) + $diff->i);
                } else {
                    $hora_atual = $agora->format('H:i');
                    $limite = ($hora_atual > '20:00') ? '20:00' : ($hora_atual < '08:00' ? '08:00' : $hora_atual);
                    $diff = (new DateTime('08:00'))->diff(new DateTime($limite));
                    $per_min_cal += ($diff->h * 60) + $diff->i;
                }
            }
        }

        $sql = "SELECT p.* FROM rdo_paradas p
                INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
                WHERE r.data_rdo BETWEEN ? AND ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $per_data_ini, $hoje);
        $stmt->execute();
        $res = $stmt->get_result();
        $stmt->close();

        $per_res = $res ? self::processarParadasUnificadas($res) : self::buildParadasPadrao();

        $indicadores = [
            'per_min_cal' => $per_min_cal,
            'per_res' => $per_res,
            'per_hm_pct' => 0,
            'per_df_pct' => 0,
            'per_p1_pct' => 0,
            'per_p2_pct' => 0,
            'per_ut_pct' => 0,
            'per_cor_meta' => 'danger',
        ];

        if ($per_min_cal > 0) {
            $total_minutos_hm = $per_res['mecanica'] + $per_res['eletrica'];
            $indicadores['per_hm_pct'] = ($total_minutos_hm / $per_min_cal) * 100;
            $indicadores['per_df_pct'] = (($per_min_cal - $per_res['manut_para_df']) / $per_min_cal) * 100;
            $indicadores['per_p1_pct'] = ($per_res['p1'] / $per_min_cal) * 100;
            $indicadores['per_p2_pct'] = ($per_res['p2'] / $per_min_cal) * 100;
            $total_perdas = $per_res['p1'] + $per_res['p2'] + $per_res['manut_para_df'];
            $indicadores['per_ut_pct'] = (max(0, $per_min_cal - $total_perdas) / $per_min_cal) * 100;

            if ($indicadores['per_ut_pct'] >= 80) {
                $indicadores['per_cor_meta'] = 'success';
            } elseif ($indicadores['per_ut_pct'] >= 60) {
                $indicadores['per_cor_meta'] = 'warning';
            }
        }

        return $indicadores;
    }

    public static function calcularUltimoRdoIndicadores(mysqli $conn, string $hoje, string $data_transicao_24h, int $per_min_cal): array {
        $indicadores = [
            'ult_id' => null,
            'ult_data' => null,
            'ult_min_cal' => 0,
            'ult_res' => self::buildParadasPadrao(),
            'ult_df_pct' => 0,
            'ult_hm_pct' => 0,
            'ult_ut_pct' => 0,
            'ult_p1_pct' => 0,
            'ult_p2_pct' => 0,
            'query_paradas' => null,
        ];
        $sql = "SELECT r.id, r.data_rdo
                FROM rdo_mineracao r
                ORDER BY r.data_rdo DESC, r.id DESC
                LIMIT 1";

        $res = $conn->query($sql);
        $ultimo = $res ? $res->fetch_assoc() : null;

        if (!$ultimo) {
            return $indicadores;
        }

        $ult_data = $ultimo['data_rdo'];
        $indicadores['ult_id'] = (int)$ultimo['id'];
        $indicadores['ult_data'] = $ult_data;
        $base_ultimo_dia = ($ult_data >= $data_transicao_24h) ? 1440 : 720;

        if ($ult_data === $hoje) {
            $agora = new DateTime();
            if ($ult_data >= $data_transicao_24h) {
                $ult_min_cal = ($agora->diff(new DateTime('00:00'))->h * 60) + $agora->diff(new DateTime('00:00'))->i;
            } else {
                $limite = (date('H:i') > '20:00') ? '20:00' : (date('H:i') < '08:00' ? '08:00' : date('H:i'));
                $diff = (new DateTime('08:00'))->diff(new DateTime($limite));
                $ult_min_cal = ($diff->h * 60) + $diff->i;
            }
        } else {
            $ult_min_cal = $base_ultimo_dia;
        }

        $sql_paradas = "SELECT * FROM rdo_paradas WHERE rdo_id = ?";
        $stmt = $conn->prepare($sql_paradas);
        $stmt->bind_param('i', $ultimo['id']);
        $stmt->execute();
        $res_paradas = $stmt->get_result();
        $stmt->close();

        $ult_res = $res_paradas ? self::processarParadasUnificadas($res_paradas) : self::buildParadasPadrao();
        if ($res_paradas) {
            $res_paradas->data_seek(0);
        }
        $indicadores['ult_min_cal'] = $ult_min_cal;
        $indicadores['ult_res'] = $ult_res;
        $indicadores['query_paradas'] = $res_paradas;

        if ($ult_min_cal <= 0) {
            return $indicadores;
        }

        $total_hm_minutos = $ult_res['mecanica'] + $ult_res['eletrica'] + $ult_res['processo'];
        $ult_df_pct = (($ult_min_cal - $ult_res['manut_para_df']) / $ult_min_cal) * 100;
        $ult_hm_pct = ($total_hm_minutos / $ult_min_cal) * 100;
        $total_paradas_ult = $ult_res['p1'] + $ult_res['p2'] + $ult_res['manut_para_df'];
        $ult_ut_pct = (max(0, $ult_min_cal - $total_paradas_ult) / $ult_min_cal) * 100;
        $ult_p1_pct = ($ult_res['p1'] / $ult_min_cal) * 100;
        $ult_p2_pct = ($ult_res['p2'] / $ult_min_cal) * 100;

        return array_merge($indicadores, [
            'ult_min_cal' => $ult_min_cal,
            'ult_df_pct' => $ult_df_pct,
            'ult_hm_pct' => $ult_hm_pct,
            'ult_ut_pct' => $ult_ut_pct,
            'ult_p1_pct' => $ult_p1_pct,
            'ult_p2_pct' => $ult_p2_pct,
        ]);
    }

    public static function buscarClima(string $cidade): array {
        $hg_key = 'https://api.hgbrasil.com/weather?woeid=451592';
        $url = "https://api.hgbrasil.com/weather?key={$hg_key}&city_name=" . urlencode($cidade);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        $clima_json = curl_exec($ch);
        curl_close($ch);

        $dados_clima = json_decode($clima_json, true);

        return [
            'temp_atual' => $dados_clima['results']['temp'] ?? '--',
            'clima_desc' => $dados_clima['results']['description'] ?? 'N/I',
        ];
    }

    public static function buscarStatusOperacionalAtual(mysqli $conn): array {
        $sql = "SELECT id, obstrucao_bicos, mapa_obstrucao, data_rdo
                FROM rdo_mineracao
                ORDER BY data_rdo DESC, id DESC
                LIMIT 1";

        $res = $conn->query($sql);
        $registro = $res ? $res->fetch_assoc() : null;

        if (!$registro) {
            return ['tem_obstrucao' => false, 'mapa_bicos' => [], 'mapa_configurado' => [], 'rdo_id' => null, 'data_ultima_rdo' => null];
        }

        $mapa_bruto = $registro['mapa_obstrucao'] ?? '';
        $mapa_bicos = array_filter(array_map('trim', explode(',', str_replace('|', ',', $mapa_bruto))));

        $mapa_configurado = [];
        $rdo_id = (int)$registro['id'];
        $stmt = $conn->prepare(
            "SELECT mapa_json FROM rdo_bicos_pato_historico
             WHERE rdo_id = ?
             ORDER BY versao DESC LIMIT 1"
        );
        $stmt->bind_param('i', $rdo_id);
        $stmt->execute();
        $historico = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$historico) {
            $stmt = $conn->prepare(
                "SELECT mapa_json FROM rdo_bicos_pato_global_historico
                 ORDER BY versao DESC LIMIT 1"
            );
            $stmt->execute();
            $historico = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if ($historico) {
            $mapa_decodificado = json_decode((string)$historico['mapa_json'], true);
            if (is_array($mapa_decodificado)) {
                $mapa_configurado = $mapa_decodificado;
            }
        }

        return [
            'tem_obstrucao' => ((int)($registro['obstrucao_bicos'] ?? 0) === 1),
            'mapa_bicos' => $mapa_bicos,
            'mapa_configurado' => $mapa_configurado,
            'rdo_id' => $rdo_id,
            'data_ultima_rdo' => $registro['data_rdo'] ? date('d/m/Y', strtotime($registro['data_rdo'])) : null,
        ];
    }

    public static function buscarAnaliseParadas(mysqli $conn, int $dias): array {
        $sql = "SELECT p.area, COUNT(*) AS total
                FROM rdo_paradas p
                INNER JOIN rdo_mineracao r ON p.rdo_id = r.id
                WHERE r.data_rdo >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY p.area
                ORDER BY total DESC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $dias);
        $stmt->execute();
        $res = $stmt->get_result();

        $labels = [];
        $values = [];

        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $labels[] = !empty($row['area']) ? $row['area'] : 'Operacional';
                $values[] = (int)$row['total'];
            }
        } else {
            $labels = ['Sem Ocorrências'];
            $values = [0];
        }

        $stmt->close();
        return ['labels' => $labels, 'values' => $values];
    }

    private static function buildParadasPadrao(): array {
        return [
            'p1' => 0,
            'p2' => 0,
            'hm' => 0,
            'manut_para_df' => 0,
            'mecanica' => 0,
            'eletrica' => 0,
            'processo' => 0,
            'mecanica_aprov' => 0,
            'eletrica_aprov' => 0,
            'processo_aprov' => 0,
        ];
    }
}
