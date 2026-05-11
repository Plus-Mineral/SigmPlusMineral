<?php
function processarCalculoPonto($ponto, $turno_nome) {
    // Definição de Jornadas
    $config = [
        'Administrativo' => ['inicio' => '07:00', 'fim' => '16:00', 'intervalo_inicio' => '12:00', 'jornada_h' => 8], // 9h total com 1h intervalo
        'A' => ['inicio' => '08:00', 'fim' => '20:00', 'intervalo_inicio' => '12:00', 'jornada_h' => 11],
        'B' => ['inicio' => '08:00', 'fim' => '20:00', 'intervalo_inicio' => '12:00', 'jornada_h' => 11],
        'C' => ['inicio' => '20:00', 'fim' => '08:00', 'intervalo_inicio' => '22:00', 'jornada_h' => 11],
        'D' => ['inicio' => '20:00', 'fim' => '08:00', 'intervalo_inicio' => '22:00', 'jornada_h' => 11],
    ];

    $conf = $config[$turno_nome] ?? $config['Administrativo'];
    
    if (empty($ponto['entrada_1']) || empty($ponto['saida_2'])) return null;

    $e1 = new DateTime($ponto['entrada_1']);
    $s2 = new DateTime($ponto['saida_2']);
    
    // 1. Aplicar Tolerância de 10min na Entrada e Saída
    $inicio_previsto = new DateTime($conf['inicio']);
    $fim_previsto = new DateTime($conf['fim']);
    
    // Diferença em minutos para tolerância
    $diff_e1 = ($e1->getTimestamp() - $inicio_previsto->getTimestamp()) / 60;
    if (abs($diff_e1) <= 10) $e1 = clone $inicio_previsto;

    // 2. Cálculo de Horas Totais (menos 1h de intervalo)
    $intervalo = $e1->diff($s2);
    $horas_brutas = $intervalo->h + ($intervalo->i / 60);
    $horas_liquidas = max(0, $horas_brutas - 1); 

    // 3. Adicional Noturno (22:00 às 05:00)
    $horas_noturnas = 0;
    $inicio_noite = 22;
    $fim_noite = 5;
    
    $temp_scan = clone $e1;
    while ($temp_scan < $s2) {
        $hora = (int)$temp_scan->format('H');
        if ($hora >= $inicio_noite || $hora < $fim_noite) {
            $horas_noturnas += 0.25; // soma de 15 em 15 min para precisão
        }
        $temp_scan->modify('+15 minutes');
    }

    // 4. Horas Extras
    $he_total = max(0, $horas_liquidas - $conf['jornada_h']);
    
    return [
        'trabalhadas' => round($horas_liquidas, 2),
        'noturnas'    => round($horas_noturnas, 2),
        'extras'      => round($he_total + ($ponto['ajuste_manual'] ?? 0), 2)
    ];
}
?>