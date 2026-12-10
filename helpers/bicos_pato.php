<?php

function idsBicosPato(): array
{
    $ids = [];
    for ($fileira = 1; $fileira <= 22; $fileira++) {
        foreach (['L', 'R'] as $lado) {
            for ($bico = 1; $bico <= 11; $bico++) {
                $ids[] = sprintf('F%02d%s-B%02d', $fileira, $lado, $bico);
            }
        }
    }

    return $ids;
}

function idsBicosPatoLegado(): array
{
    $ids = [];
    for ($coluna = 1; $coluna <= 11; $coluna++) {
        foreach (['L', 'R'] as $lado) {
            for ($bico = 1; $bico <= 11; $bico++) {
                $ids[] = "C{$coluna}{$lado}-B{$bico}";
            }
        }
    }

    return $ids;
}

function mapaBicosPatoFormatoAtual(array $mapaBruto): bool
{
    foreach (idsBicosPato() as $idBico) {
        if (array_key_exists($idBico, $mapaBruto)) {
            return true;
        }
    }

    return false;
}

function direcoesBicosPato(): array
{
    return [
        'N' => '↑',
        'NE' => '↗',
        'E' => '→',
        'SE' => '↘',
        'S' => '↓',
        'SW' => '↙',
        'W' => '←',
        'NW' => '↖',
    ];
}

function normalizarMapaBicosPato(array $mapaBruto): array
{
    $direcoes = direcoesBicosPato();
    $mapa = [];

    foreach (idsBicosPato() as $idBico) {
        $valor = $mapaBruto[$idBico] ?? null;
        if (is_array($valor)) {
            $estado = $valor['estado'] ?? '';
            $direcao = $valor['direcao'] ?? null;
        } elseif ($valor === 'aberto-pendente') {
            $estado = 'aberto';
            $direcao = null;
        } elseif (is_string($valor) && str_contains($valor, ':')) {
            [$estado, $direcao] = explode(':', $valor, 2);
        } else {
            $estado = is_string($valor) ? $valor : '';
            $direcao = null;
        }

        if (!in_array($estado, ['aberto', 'fechado'], true)) {
            $mapa[$idBico] = ['estado' => '', 'direcao' => null];
            continue;
        }

        $mapa[$idBico] = [
            'estado' => $estado,
            'direcao' => $estado === 'aberto' && isset($direcoes[$direcao]) ? $direcao : null,
        ];
    }

    return $mapa;
}

function normalizarMapaBicosPatoLegado(array $mapaBruto): array
{
    $direcoes = direcoesBicosPato();
    $mapa = [];

    foreach (idsBicosPatoLegado() as $idBico) {
        $valor = $mapaBruto[$idBico] ?? null;
        if (is_array($valor)) {
            $estado = $valor['estado'] ?? '';
            $direcao = $valor['direcao'] ?? null;
        } elseif ($valor === 'aberto-pendente') {
            $estado = 'aberto';
            $direcao = null;
        } elseif (is_string($valor) && str_contains($valor, ':')) {
            [$estado, $direcao] = explode(':', $valor, 2);
        } else {
            $estado = is_string($valor) ? $valor : '';
            $direcao = null;
        }

        if (!in_array($estado, ['aberto', 'fechado'], true)) {
            $mapa[$idBico] = ['estado' => '', 'direcao' => null];
            continue;
        }

        $mapa[$idBico] = [
            'estado' => $estado,
            'direcao' => $estado === 'aberto' && isset($direcoes[$direcao]) ? $direcao : null,
        ];
    }

    return $mapa;
}

function obterUltimoMapaBicosPato(mysqli $conn): array
{
    $stmt = $conn->prepare(
        "SELECT mapa_json, versao FROM rdo_bicos_pato_global_historico
         ORDER BY versao DESC LIMIT 1"
    );
    $stmt->execute();
    $registro = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($registro) {
        $mapa = json_decode((string)$registro['mapa_json'], true);
        if (is_array($mapa) && mapaBicosPatoFormatoAtual($mapa)) {
            return [
                'mapa' => normalizarMapaBicosPato($mapa),
                'origem_global_versao' => (int)$registro['versao'],
            ];
        }
    }

    $stmt = $conn->prepare(
        "SELECT mapa_json, rdo_id FROM rdo_bicos_pato_historico
         ORDER BY criado_em DESC, id DESC LIMIT 100"
    );
    $stmt->execute();
    $historicos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($historicos as $historico) {
        $mapa = json_decode((string)$historico['mapa_json'], true);
        if (is_array($mapa) && mapaBicosPatoFormatoAtual($mapa)) {
            return [
                'mapa' => normalizarMapaBicosPato($mapa),
                'origem_global_versao' => null,
                'origem_rdo_id' => (int)$historico['rdo_id'],
            ];
        }
    }

    return ['mapa' => [], 'origem_global_versao' => null];
}

function obterMapaBicosPatoRdo(mysqli $conn, int $rdoId): array
{
    $stmt = $conn->prepare(
        "SELECT mapa_json FROM rdo_bicos_pato_historico
         WHERE rdo_id = ?
         ORDER BY versao DESC LIMIT 1"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $registro = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$registro) {
        return [];
    }

    $mapa = json_decode((string)$registro['mapa_json'], true);
    return is_array($mapa) && mapaBicosPatoFormatoAtual($mapa)
        ? normalizarMapaBicosPato($mapa)
        : [];
}

function obterContextoBicosPato(mysqli $conn, array $rdo): array
{
    $rdoId = (int)$rdo['id'];
    $stmt = $conn->prepare(
        "SELECT horario_amostra, tipo, valor_densidade, vazao_m3h
         FROM rdo_densidades WHERE rdo_id = ?
         ORDER BY horario_amostra, tipo"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $densidades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $dataRdo = (string)$rdo['data_rdo'];
    $stmt = $conn->prepare(
        "SELECT hora_amostra, alimentacao_fe, alimentacao_si, concentrado_fe,
                concentrado_si, rejeito_fe, rejeito_si
         FROM qualidade WHERE data_amostra = ?
         ORDER BY hora_amostra"
    );
    $stmt->bind_param('s', $dataRdo);
    $stmt->execute();
    $amostras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return [
        'operacao' => [
            'rdo_id' => $rdoId,
            'data' => $dataRdo,
            'turno' => (string)($rdo['turno'] ?? ''),
            'lider_turno' => (string)($rdo['lider_turno'] ?? ''),
            'nivel_agua_ok' => (int)($rdo['nivel_agua_ok'] ?? 0),
            'calha_obstruida' => (int)($rdo['calha_obstruida'] ?? 0),
            'nivel_comportas' => (string)($rdo['nivel_comportas'] ?? ''),
            'obstrucao_bicos' => (int)($rdo['obstrucao_bicos'] ?? 0),
            'mapa_obstrucao' => (string)($rdo['mapa_obstrucao'] ?? ''),
        ],
        'densidades' => $densidades,
        'amostras' => $amostras,
    ];
}

function registrarMapaBicosPatoOperacao(
    mysqli $conn,
    int $rdoId,
    array $mapa,
    ?int $usuarioId,
    ?string $observacao,
    array $contextoAdicional = []
): void {
    $stmt = $conn->prepare(
        "SELECT COALESCE(MAX(versao), 0) AS ultima_versao
         FROM rdo_bicos_pato_historico WHERE rdo_id = ?"
    );
    $stmt->bind_param('i', $rdoId);
    $stmt->execute();
    $versao = (int)$stmt->get_result()->fetch_assoc()['ultima_versao'] + 1;
    $stmt->close();

    $mapaJson = json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $rdoStmt = $conn->prepare(
        "SELECT id, data_rdo, turno, lider_turno, nivel_agua_ok, calha_obstruida,
                nivel_comportas, obstrucao_bicos, mapa_obstrucao
         FROM rdo_mineracao WHERE id = ?"
    );
    $rdoStmt->bind_param('i', $rdoId);
    $rdoStmt->execute();
    $rdo = $rdoStmt->get_result()->fetch_assoc();
    $rdoStmt->close();

    if (!$rdo) {
        throw new RuntimeException('RDO não encontrado para registrar o mapa de bicos.');
    }

    $contexto = array_merge(obterContextoBicosPato($conn, $rdo), $contextoAdicional);
    $contextoJson = json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $stmt = $conn->prepare(
        "INSERT INTO rdo_bicos_pato_historico
            (rdo_id, versao, usuario_id, mapa_json, contexto_json, observacao)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iiisss', $rdoId, $versao, $usuarioId, $mapaJson, $contextoJson, $observacao);
    $stmt->execute();
    $stmt->close();
}
