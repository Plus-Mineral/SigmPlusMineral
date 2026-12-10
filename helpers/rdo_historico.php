<?php

function capturarSnapshotRdo(mysqli $conn, int $rdoId): array
{
    $snapshot = [
        'rdo' => null,
        'paradas' => [],
        'densidades' => [],
        'presenca' => [],
        'midias' => [],
    ];

    $stmt = $conn->prepare("SELECT * FROM rdo_mineracao WHERE id = ?");
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $snapshot['rdo'] = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$snapshot['rdo']) {
        throw new RuntimeException('RDO não encontrado para registrar o histórico.');
    }

    $tabelas = [
        'paradas' => 'SELECT * FROM rdo_paradas WHERE rdo_id = ? ORDER BY id',
        'densidades' => 'SELECT * FROM rdo_densidades WHERE rdo_id = ? ORDER BY horario_amostra, tipo',
        'presenca' => 'SELECT * FROM rdo_presenca WHERE rdo_id = ? ORDER BY usuario_id',
        'midias' => 'SELECT * FROM rdo_fotos WHERE rdo_id = ? ORDER BY id',
    ];
    foreach ($tabelas as $chave => $sql) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $rdoId);
        $stmt->execute();
        $snapshot[$chave] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    return $snapshot;
}

function registrarVersaoRdo(mysqli $conn, int $rdoId, string $acao, ?int $usuarioId, ?string $justificativa = null): int
{
    $stmt = $conn->prepare(
        "SELECT COALESCE(MAX(versao), 0) AS ultima_versao
         FROM rdo_historico_edicoes WHERE rdo_id = ?"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $versao = (int)$stmt->get_result()->fetch_assoc()['ultima_versao'] + 1;
    $stmt->close();

    $snapshotJson = json_encode(
        capturarSnapshotRdo($conn, $rdoId),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
    $justificativa = $justificativa !== null ? trim($justificativa) : null;
    $justificativa = $justificativa !== '' ? $justificativa : null;

    $stmt = $conn->prepare(
        "INSERT INTO rdo_historico_edicoes
            (rdo_id, versao, usuario_id, acao, justificativa, snapshot_json)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iiisss', $rdoId, $versao, $usuarioId, $acao, $justificativa, $snapshotJson);
    $stmt->execute();
    $stmt->close();

    return $versao;
}

function garantirVersaoInicialRdo(mysqli $conn, int $rdoId): void
{
    $stmt = $conn->prepare("SELECT 1 FROM rdo_historico_edicoes WHERE rdo_id = ? LIMIT 1");
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $existe = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existe) {
        registrarVersaoRdo($conn, $rdoId, 'criacao', null, null);
    }
}
