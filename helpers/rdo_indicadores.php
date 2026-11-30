<?php

function minutosAteRetomadaRDO(array $parada): int
{
    $termino = $parada['hora_termino'] ?? null;
    $retomada = $parada['horario_retomada'] ?? null;

    if (!$termino || !$retomada || $retomada === '00:00:00') {
        return 0;
    }

    $segundosTermino = strtotime('1970-01-01 ' . $termino);
    $segundosRetomada = strtotime('1970-01-01 ' . $retomada);
    if ($segundosTermino === false || $segundosRetomada === false) {
        throw new RuntimeException('Horario invalido no registro de parada do RDO.');
    }

    $diferencaSegundos = $segundosRetomada - $segundosTermino;
    if ($diferencaSegundos < 0) {
        $diferencaSegundos += 86400;
    }

    return intdiv($diferencaSegundos, 60);
}

function calcularIndicadoresParadasRDO(array $paradas, int $minCal = 720): array
{
    $p1 = 0;
    $p2 = 0;
    $hmReal = 0;
    $mecanica = 0;
    $eletrica = 0;
    $processo = 0;
    $perdaAteRetomada = 0;

    foreach ($paradas as $row) {
        $minutosReais = (int)$row['real_min'];
        $area = mb_strtolower($row['area'] ?? '', 'UTF-8');
        $minutosRetomada = minutosAteRetomadaRDO($row);
        $perdaAteRetomada += $minutosRetomada;
        $processo += $minutosRetomada;

        if (strpos($area, 'itaminas') !== false) {
            $p2 += $minutosReais;
        } elseif (strpos($area, 'mec') !== false || strpos($area, 'ele') !== false) {
            $hmReal += $minutosReais;
            if (strpos($area, 'mec') !== false) {
                $mecanica += $minutosReais;
            } else {
                $eletrica += $minutosReais;
            }
        } else {
            $p1 += $minutosReais;
            if (strpos($area, 'processo') !== false) {
                $processo += $minutosReais;
            }
        }
    }

    $df = (($minCal - $hmReal) / $minCal) * 100;
    $ut = (max(0, $minCal - ($p1 + $p2 + $hmReal + $perdaAteRetomada)) / $minCal) * 100;

    return [
        'df' => $df,
        'ut' => $ut,
        'p1' => $p1,
        'p2' => $p2,
        'mec' => $mecanica,
        'ele' => $eletrica,
        'proc' => $processo,
        'retomada' => $perdaAteRetomada,
        'cal' => $minCal,
    ];
}

function calcularIndicadoresRDO(mysqli $conn, int $rdoId, int $minCal = 720): array
{
    $stmt = $conn->prepare(
        'SELECT area, real_min, hora_termino, horario_retomada
         FROM rdo_paradas
         WHERE rdo_id = ?'
    );
    if (!$stmt) {
        throw new RuntimeException('Nao foi possivel consultar as paradas do RDO.');
    }

    $stmt->bind_param('i', $rdoId);
    if (!$stmt->execute()) {
        throw new RuntimeException('Nao foi possivel carregar as paradas do RDO.');
    }

    $resultado = $stmt->get_result();
    $paradas = [];
    while ($row = $resultado->fetch_assoc()) {
        $paradas[] = $row;
    }
    $stmt->close();

    return calcularIndicadoresParadasRDO($paradas, $minCal);
}
