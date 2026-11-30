<?php

function obterParametrosEquipamentoRdo(mysqli $conn, int $rdoId): array
{
    $stmt = $conn->prepare(
        "SELECT nivel_agua_ok, calha_obstruida, nivel_comportas, obstrucao_bicos, mapa_obstrucao
         FROM rdo_mineracao WHERE id = ?"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $parametros = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$parametros) {
        throw new RuntimeException('RDO não encontrado para registrar os parâmetros.');
    }

    $mapaObstrucao = (int)$parametros['obstrucao_bicos'] === 1
        ? array_filter(explode('|', (string)($parametros['mapa_obstrucao'] ?? '')))
        : [];
    $mapaObstrucao = array_values(array_unique($mapaObstrucao));
    sort($mapaObstrucao, SORT_NATURAL);

    return [
        'nivel_agua_ok' => (int)$parametros['nivel_agua_ok'],
        'calha_obstruida' => (int)$parametros['calha_obstruida'],
        'nivel_comportas' => (string)($parametros['nivel_comportas'] ?? ''),
        'obstrucao_bicos' => (int)$parametros['obstrucao_bicos'],
        'mapa_obstrucao' => implode('|', $mapaObstrucao),
    ];
}

function registrarHistoricoEquipamentoRdo(
    mysqli $conn,
    int $rdoId,
    string $origem,
    ?int $usuarioId
): bool {
    if (!in_array($origem, ['rdo', 'modulo'], true)) {
        throw new InvalidArgumentException('Origem inválida para o histórico de equipamento.');
    }

    $parametros = obterParametrosEquipamentoRdo($conn, $rdoId);
    $snapshot = json_encode($parametros, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    $stmt = $conn->prepare(
        "SELECT versao, parametros_json
         FROM rdo_equipamento_historico
         WHERE rdo_id = ?
         ORDER BY versao DESC
         LIMIT 1"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $ultimo = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($ultimo) {
        $parametrosAnteriores = json_decode((string)$ultimo['parametros_json'], true);
        $parametrosAtuais = json_decode($snapshot, true);
        if (is_array($parametrosAnteriores)) {
            $mapaAnterior = (int)($parametrosAnteriores['obstrucao_bicos'] ?? 0) === 1
                ? array_filter(explode('|', (string)($parametrosAnteriores['mapa_obstrucao'] ?? '')))
                : [];
            $mapaAnterior = array_values(array_unique($mapaAnterior));
            sort($mapaAnterior, SORT_NATURAL);
            $parametrosAnteriores['mapa_obstrucao'] = implode('|', $mapaAnterior);
        }
        if ($parametrosAnteriores === $parametrosAtuais) {
            return false;
        }
    }

    $versao = $ultimo ? (int)$ultimo['versao'] + 1 : 1;
    $stmt = $conn->prepare(
        "INSERT INTO rdo_equipamento_historico
            (rdo_id, versao, origem, usuario_id, parametros_json)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iisis', $rdoId, $versao, $origem, $usuarioId, $snapshot);
    $stmt->execute();
    $stmt->close();

    return true;
}
