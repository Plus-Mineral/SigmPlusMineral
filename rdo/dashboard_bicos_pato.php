<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizarIdObstrucao(string $id): ?string
{
    if (preg_match('/^F(\d{2})([LR])-B(\d{2})$/', $id, $partes) === 1) {
        $fileira = (int)$partes[1];
        $bico = (int)$partes[3];
        return $fileira >= 1 && $fileira <= 22 && $bico >= 1 && $bico <= 11
            ? sprintf('F%02d%s-B%02d', $fileira, $partes[2], $bico)
            : null;
    }

    if (preg_match('/^F(\d{2})C$/', $id, $partes) === 1) {
        $fileira = (int)$partes[1];
        return $fileira >= 1 && $fileira <= 22 ? sprintf('F%02dC', $fileira) : null;
    }

    if (preg_match('/^C([1-9]|1[01])([LR])-B([1-9]|1[01])$/', $id, $partes) === 1) {
        return sprintf('F%02d%s-B%02d', (int)$partes[1], $partes[2], (int)$partes[3]);
    }

    return null;
}

$mensagens = [
    'success' => ['success', 'Mapa global salvo no histórico.'],
    'invalid' => ['error', 'Não foi possível salvar. Selecione um estado para todos os bicos e confira a observação.'],
];
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isResolveObstruction = ($_POST['action'] ?? '') === 'resolve_obstruction';
    if (
        !isset($_POST['csrf_token'])
        || !is_string($_POST['csrf_token'])
        || !validateCsrfToken($_POST['csrf_token'])
    ) {
        http_response_code(400);
        if ($isResolveObstruction) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Token de segurança inválido.']);
            exit;
        }
        exit('Token CSRF inválido.');
    }

    if ($isResolveObstruction) {
        header('Content-Type: application/json; charset=utf-8');
        $rdoId = filter_var($_POST['rdo_id'] ?? null, FILTER_VALIDATE_INT);
        $nozzleId = isset($_POST['bico_id']) && is_string($_POST['bico_id'])
            ? normalizarIdObstrucao(trim($_POST['bico_id']))
            : null;
        $observacao = isset($_POST['observacao']) && is_string($_POST['observacao'])
            ? trim($_POST['observacao'])
            : '';

        if (!$rdoId || !$nozzleId || mb_strlen($observacao, 'UTF-8') > 500) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Dados da ocorrência inválidos.']);
            exit;
        }

        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare(
                "SELECT mapa_obstrucao, obstrucao_bicos
                 FROM rdo_mineracao WHERE id = ? FOR UPDATE"
            );
            $stmt->bind_param('i', $rdoId);
            $stmt->execute();
            $rdoOcorrencia = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$rdoOcorrencia || (int)$rdoOcorrencia['obstrucao_bicos'] !== 1) {
                throw new DomainException('A ocorrência de obstrução não foi encontrada.');
            }

            $bicosRegistrados = [];
            foreach (explode('|', (string)$rdoOcorrencia['mapa_obstrucao']) as $idRegistrado) {
                $idNormalizado = normalizarIdObstrucao(trim($idRegistrado));
                if ($idNormalizado !== null) {
                    $bicosRegistrados[] = $idNormalizado;
                }
            }
            if (!in_array($nozzleId, $bicosRegistrados, true)) {
                throw new DomainException('Este bico não consta na ocorrência selecionada.');
            }

            $stmt = $conn->prepare(
                "SELECT id FROM rdo_bicos_pato_auditoria
                 WHERE rdo_id = ? AND nozzle_id = ? AND acao = 'desobstruido'
                 LIMIT 1"
            );
            $stmt->bind_param('is', $rdoId, $nozzleId);
            $stmt->execute();
            $jaResolvido = (bool)$stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($jaResolvido) {
                $conn->rollback();
                http_response_code(409);
                echo json_encode(['ok' => false, 'message' => 'Esta ocorrência já foi registrada como desobstruída.']);
                exit;
            }

            $usuarioId = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null;
            $observacaoDb = $observacao !== '' ? $observacao : null;
            $stmt = $conn->prepare(
                "INSERT INTO rdo_bicos_pato_auditoria
                    (rdo_id, nozzle_id, acao, estado_anterior, estado_novo, usuario_id, observacao)
                 VALUES (?, ?, 'desobstruido', 'obstruido', 'desobstruido', ?, ?)"
            );
            $stmt->bind_param('isis', $rdoId, $nozzleId, $usuarioId, $observacaoDb);
            $stmt->execute();
            $stmt->close();
            $conn->commit();

            echo json_encode([
                'ok' => true,
                'message' => 'Desobstrução registrada no histórico de auditoria.',
                'audit' => [
                    'rdo_id' => (int)$rdoId,
                    'nozzle_id' => $nozzleId,
                    'usuario' => (string)($_SESSION['nome'] ?? ('Usuário #' . $usuarioId)),
                    'criado_em' => date('d/m/Y H:i:s'),
                    'observacao' => $observacaoDb,
                ],
            ]);
            exit;
        } catch (DomainException $e) {
            $conn->rollback();
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Falha ao registrar desobstrução de bico: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Não foi possível registrar a desobstrução.']);
            exit;
        }
    }

    $mapaEnviado = $_POST['mapa_bicos'] ?? null;
    $idsEsperados = idsBicosPato();
    $direcoesPermitidas = array_keys(direcoesBicosPato());
    $idsCentrais = [];
    for ($fileira = 1; $fileira <= 22; $fileira++) {
        $idsCentrais[] = sprintf('F%02dC', $fileira);
    }
    $idsEsperados = array_merge($idsEsperados, $idsCentrais);
    $mapaValido = is_array($mapaEnviado)
        && count($mapaEnviado) === count($idsEsperados)
        && count(array_diff(array_keys($mapaEnviado), $idsEsperados)) === 0;
    $mapa = [];
    if ($mapaValido) {
        foreach ($idsEsperados as $idBico) {
            $valor = $mapaEnviado[$idBico] ?? null;
            if (!is_string($valor)) {
                $mapaValido = false;
                break;
            }
            if ($valor === 'fechado' || $valor === 'sem_bico') {
                $mapa[$idBico] = ['estado' => $valor, 'direcao' => null];
                continue;
            }
            if ($valor === 'aberto') {
                $mapa[$idBico] = ['estado' => 'aberto', 'direcao' => null];
                continue;
            }
            if (in_array($idBico, $idsCentrais, true)) {
                $mapaValido = false;
                break;
            }
            if (preg_match('/^aberto:(N|NE|E|SE|S|SW|W|NW)$/', $valor, $partes) !== 1
                || !in_array($partes[1], $direcoesPermitidas, true)
            ) {
                $mapaValido = false;
                break;
            }
            $mapa[$idBico] = ['estado' => 'aberto', 'direcao' => $partes[1]];
        }
    }

    $observacaoEnviada = $_POST['observacao'] ?? '';
    $observacaoValida = is_string($observacaoEnviada);
    $observacao = $observacaoValida ? trim($observacaoEnviada) : '';
    if (!$mapaValido || !$observacaoValida || mb_strlen($observacao, 'UTF-8') > 500) {
        $flash = $mensagens['invalid'];
    } else {
        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare(
                "SELECT versao, mapa_json FROM rdo_bicos_pato_global_historico
                 ORDER BY versao DESC LIMIT 1 FOR UPDATE"
            );
            $stmt->execute();
            $ultimaVersao = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $versao = $ultimaVersao ? (int)$ultimaVersao['versao'] + 1 : 1;
            $mapaAnterior = $ultimaVersao ? json_decode((string)$ultimaVersao['mapa_json'], true) : [];
            $mapaAnterior = is_array($mapaAnterior) ? $mapaAnterior : [];
            $mapaJson = json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $usuarioId = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null;
            $observacaoDb = $observacao !== '' ? $observacao : null;
            $stmt = $conn->prepare(
                "INSERT INTO rdo_bicos_pato_global_historico
                    (versao, usuario_id, mapa_json, observacao)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param('iiss', $versao, $usuarioId, $mapaJson, $observacaoDb);
            $stmt->execute();
            $stmt->close();

            $rdoAuditId = null;
            $acaoAuditoria = 'mapa_alterado';
            $stmtAuditoria = $conn->prepare(
                "INSERT INTO rdo_bicos_pato_auditoria
                    (rdo_id, mapa_versao, nozzle_id, acao, estado_anterior, estado_novo, usuario_id, observacao)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($mapa as $idBico => $novo) {
                $anterior = $mapaAnterior[$idBico] ?? null;
                if (is_array($anterior)) {
                    $estadoAnterior = (string)($anterior['estado'] ?? '');
                    $direcaoAnterior = $anterior['direcao'] ?? null;
                } elseif (is_string($anterior) && strpos($anterior, ':') !== false) {
                    [$estadoAnterior, $direcaoAnterior] = explode(':', $anterior, 2);
                } else {
                    $estadoAnterior = is_string($anterior) ? $anterior : '';
                    $direcaoAnterior = null;
                }
                $estadoAnteriorLog = $estadoAnterior !== ''
                    ? $estadoAnterior . ($estadoAnterior === 'aberto' && $direcaoAnterior ? ':' . $direcaoAnterior : '')
                    : 'não registrado';
                $estadoNovoLog = $novo['estado']
                    . ($novo['estado'] === 'aberto' && $novo['direcao'] ? ':' . $novo['direcao'] : '');

                if ($estadoAnteriorLog === $estadoNovoLog) {
                    continue;
                }

                $stmtAuditoria->bind_param(
                    'iissssis',
                    $rdoAuditId,
                    $versao,
                    $idBico,
                    $acaoAuditoria,
                    $estadoAnteriorLog,
                    $estadoNovoLog,
                    $usuarioId,
                    $observacaoDb
                );
                $stmtAuditoria->execute();
            }
            $stmtAuditoria->close();
            $conn->commit();

            header('Location: dashboard_bicos_pato.php?msg=success');
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Falha ao salvar mapa global de bicos de pato: ' . $e->getMessage());
            $flash = $mensagens['invalid'];
        }
    }
}

$mensagem = $_GET['msg'] ?? '';
if (isset($mensagens[$mensagem])) {
    $flash = $mensagens[$mensagem];
}

$stmt = $conn->prepare(
    "SELECT h.versao, h.mapa_json, h.observacao, h.criado_em, u.nome_completo
     FROM rdo_bicos_pato_global_historico h
     LEFT JOIN usuarios u ON u.id = h.usuario_id
     ORDER BY h.versao DESC LIMIT 30"
);
$stmt->execute();
$historicoGlobal = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$registroAtual = $historicoGlobal[0] ?? null;
$mapaGlobalBruto = $registroAtual ? json_decode($registroAtual['mapa_json'], true) : [];
$mapaGlobalBruto = is_array($mapaGlobalBruto) ? $mapaGlobalBruto : [];
$registroAtualFormatoAtual = mapaBicosPatoFormatoAtual($mapaGlobalBruto);
$direcoes = direcoesBicosPato();

// ---------------------------------------------------------------------------
// Vista superior da calha (22 fileiras x 11 bicos por lado = 484 bicos).
// Baseline: planilha "Fluxo" atualizada em 03/11/2026. Se o mapa global salvo
// tiver chaves no formato F{fileira}{L|R}-B{bico} (ex.: F07L-B01), elas
// substituem o baseline. Chaves do formato antigo (C1L-B1...) são ignoradas aqui.
// Direções seguem os códigos já existentes: E = aponta para a direita (→),
// W = aponta para a esquerda (←).
// ---------------------------------------------------------------------------
$vsBlocos = [
    ['id' => 1, 'nome' => 'Bloco 01', 'altura' => 15, 'ini' => 1,  'fim' => 7],
    ['id' => 2, 'nome' => 'Bloco 02', 'altura' => 10, 'ini' => 8,  'fim' => 14],
    ['id' => 3, 'nome' => 'Bloco 03', 'altura' => 7,  'ini' => 15, 'fim' => 22],
];
// Fileiras em que o bico 1 aponta para o centro (nas demais aponta para o lado externo).
$vsFileirasParaCentro = [1, 2, 3, 4, 5, 7, 9];
$vsMapa = [];
for ($f = 1; $f <= 22; $f++) {
    foreach (['L', 'R'] as $lado) {
        for ($b = 1; $b <= 11; $b++) {
            $idVs = sprintf('F%02d%s-B%02d', $f, $lado, $b);
            if ($b === 1) {
                $paraCentro = in_array($f, $vsFileirasParaCentro, true);
                $dirVs = $lado === 'L' ? ($paraCentro ? 'E' : 'W') : ($paraCentro ? 'W' : 'E');
                $vsMapa[$idVs] = ['aberto', $dirVs];
            } elseif ($b === 2) {
                $vsMapa[$idVs] = ['aberto', null]; // aberto; a planilha não informa seta
            } else {
                $vsMapa[$idVs] = ['fechado', null];
            }
        }
    }
}
$vsBrutos = $registroAtual ? json_decode($registroAtual['mapa_json'], true) : null;
$vsSubstituidos = 0;
if (is_array($vsBrutos)) {
    $vsDirecoesValidas = array_keys($direcoes);
    foreach ($vsBrutos as $idBruto => $bruto) {
        if (!is_string($idBruto) || !isset($vsMapa[$idBruto]) || !is_array($bruto)) {
            continue;
        }
        $estadoBruto = $bruto['estado'] ?? '';
        if (!in_array($estadoBruto, ['aberto', 'fechado', 'sem_bico'], true)) {
            continue;
        }
        $dirBruta = $bruto['direcao'] ?? null;
        $vsMapa[$idBruto] = [
            $estadoBruto,
            ($estadoBruto === 'aberto' && is_string($dirBruta) && in_array($dirBruta, $vsDirecoesValidas, true))
                ? $dirBruta
                : null,
        ];
        $vsSubstituidos++;
    }
}
$vsMapaCentral = [];
for ($fileira = 1; $fileira <= 22; $fileira++) {
    $vsMapaCentral[sprintf('F%02dC', $fileira)] = 'aberto';
}
if (is_array($vsBrutos)) {
    foreach ($vsMapaCentral as $idCentral => $estadoCentral) {
        $estadoSalvo = $vsBrutos[$idCentral]['estado'] ?? null;
        if (in_array($estadoSalvo, ['aberto', 'fechado', 'sem_bico'], true)) {
            $vsMapaCentral[$idCentral] = $estadoSalvo;
        }
    }
}
if (is_array($_POST['mapa_bicos'] ?? null)) {
    foreach ($_POST['mapa_bicos'] as $idEnviado => $valorEnviado) {
        if (!is_string($idEnviado) || !is_string($valorEnviado)) {
            continue;
        }
        if (isset($vsMapaCentral[$idEnviado])) {
            $vsMapaCentral[$idEnviado] = $valorEnviado;
            continue;
        }
        if (!isset($vsMapa[$idEnviado])) {
            continue;
        }
        if ($valorEnviado === 'fechado' || $valorEnviado === 'sem_bico') {
            $vsMapa[$idEnviado] = [$valorEnviado, null];
        } elseif ($valorEnviado === 'aberto') {
            $vsMapa[$idEnviado] = ['aberto', null];
        } elseif (preg_match('/^aberto:(N|NE|E|SE|S|SW|W|NW)$/', $valorEnviado, $partes) === 1) {
            $vsMapa[$idEnviado] = ['aberto', $partes[1]];
        }
    }
}
$vsFonte = $vsSubstituidos === 0 ? 'planilha' : ($vsSubstituidos === count($vsMapa) ? 'banco' : 'misto');
$vsDados = [
    'fonte'         => $vsFonte,
    'versao'        => $registroAtual ? (int)$registroAtual['versao'] : null,
    'referencia'    => '03/11/2026',
    'blocos'        => $vsBlocos,
    'alturaCentral' => 5,
    'porLado'       => 11,
    'fileiras'      => 22,
    // 'f' = fechado | 's' = aberto sem bico | 'a' = aberto sem direção | 'a:E' = aberto com direção
    'bicos'         => array_map(
        static fn(array $v): string => $v[0] === 'fechado' ? 'f' : ($v[0] === 'sem_bico' ? 's' : ($v[1] !== null ? 'a:' . $v[1] : 'a')),
        $vsMapa
    ),
    'centrais'      => array_map(
        static fn(string $estado): string => $estado === 'fechado' ? 'f' : ($estado === 'sem_bico' ? 's' : 'a'),
        $vsMapaCentral
    ),
];
$vsJson = json_encode(
    $vsDados,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);

$stmt = $conn->prepare(
    "SELECT h.rdo_id, h.versao, h.mapa_json, h.contexto_json, h.criado_em,
            r.data_rdo, r.turno,
            (SELECT COUNT(*) FROM qualidade q WHERE q.data_amostra = r.data_rdo) AS amostras_dia,
            (SELECT AVG(q.concentrado_fe) FROM qualidade q WHERE q.data_amostra = r.data_rdo) AS fe_medio_dia
     FROM rdo_bicos_pato_historico h
     INNER JOIN rdo_mineracao r ON r.id = h.rdo_id
     ORDER BY h.criado_em DESC, h.id DESC LIMIT 100"
);
$stmt->execute();
$historicoOperacoes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare(
    "SELECT id, data_rdo, turno, lider_turno, mapa_obstrucao
     FROM rdo_mineracao
     WHERE obstrucao_bicos = 1
       AND mapa_obstrucao IS NOT NULL
       AND mapa_obstrucao <> ''
     ORDER BY data_rdo DESC, id DESC"
);
$stmt->execute();
$rdosObstruidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare(
    "SELECT rdo_id, nozzle_id
     FROM rdo_bicos_pato_auditoria
     WHERE acao = 'desobstruido'"
);
$stmt->execute();
$resolucoesObstrucao = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$obstrucoesResolvidas = [];
foreach ($resolucoesObstrucao as $resolucao) {
    $obstrucoesResolvidas[(int)$resolucao['rdo_id'] . '|' . $resolucao['nozzle_id']] = true;
}

$casosObstrucao = [];
foreach ($rdosObstruidos as $rdoObstruido) {
    foreach (array_filter(array_map('trim', explode('|', (string)$rdoObstruido['mapa_obstrucao']))) as $idObstruido) {
        $idObstruido = normalizarIdObstrucao($idObstruido);
        if ($idObstruido === null) {
            continue;
        }
        if (isset($obstrucoesResolvidas[(int)$rdoObstruido['id'] . '|' . $idObstruido])) {
            continue;
        }
        if (!isset($casosObstrucao[$idObstruido])) {
            $casosObstrucao[$idObstruido] = [];
        }
        $casosObstrucao[$idObstruido][] = [
            'rdo_id' => (int)$rdoObstruido['id'],
            'data' => date('d/m/Y', strtotime($rdoObstruido['data_rdo'])),
            'turno' => (string)$rdoObstruido['turno'],
            'lider' => (string)$rdoObstruido['lider_turno'],
        ];
    }
}
$casosObstrucaoJson = json_encode(
    $casosObstrucao,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);

$stmt = $conn->prepare(
    "SELECT a.id, a.rdo_id, a.mapa_versao, a.nozzle_id, a.acao,
            a.estado_anterior, a.estado_novo, a.observacao, a.criado_em,
            u.nome_completo, r.data_rdo, r.turno
     FROM rdo_bicos_pato_auditoria a
     LEFT JOIN usuarios u ON u.id = a.usuario_id
     LEFT JOIN rdo_mineracao r ON r.id = a.rdo_id
     ORDER BY a.criado_em DESC, a.id DESC"
);
$stmt->execute();
$historicoAuditoria = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$qualidadePorData = [];
foreach ($historicoOperacoes as $registro) {
    $contexto = json_decode($registro['contexto_json'], true);
    $contexto = is_array($contexto) ? $contexto : [];
    $amostras = $contexto['amostras'] ?? [];
    $quantidade = (int)$registro['amostras_dia'];
    $media = $registro['fe_medio_dia'];
    if ($quantidade > 0 && $media !== null) {
        $chaveQualidade = $registro['data_rdo'] ?: 'rdo-' . $registro['rdo_id'];
        $qualidadePorData[$chaveQualidade] = [(float)$media, $quantidade];
        continue;
    }

    $chaveQualidade = $registro['data_rdo'] ?: 'rdo-' . $registro['rdo_id'];
    if (isset($qualidadePorData[$chaveQualidade])) {
        continue;
    }

    $valoresFeSnapshot = array_filter(
        array_column($amostras, 'concentrado_fe'),
        static fn($valor) => $valor !== null
    );
    if ($valoresFeSnapshot) {
        $qualidadePorData[$chaveQualidade] = [
            array_sum(array_map('floatval', $valoresFeSnapshot)) / count($valoresFeSnapshot),
            count($valoresFeSnapshot),
        ];
    }
}
$quantidadeFeHistorico = array_sum(array_column($qualidadePorData, 1));
$totalFeHistorico = 0.0;
foreach ($qualidadePorData as [$mediaData, $quantidadeData]) {
    $totalFeHistorico += $mediaData * $quantidadeData;
}
$mediaFeHistorico = $quantidadeFeHistorico > 0
    ? number_format($totalFeHistorico / $quantidadeFeHistorico, 2, ',', '.') . '%'
    : '—';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard dos bicos de pato | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        :root { --ore:#C8A96E; --ink:#0D1117; --slate:#1A2233; --steel:#263248; --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8; --danger:#D94F4F; --success:#3DAB6A; --border:rgba(200,169,110,.15); }
        * { box-sizing:border-box; }
        body { margin:0; padding:1.25rem; min-height:100vh; background:#111827; color:var(--cloud); font:14px Barlow,sans-serif; }
        .wrap { max-width:1300px; margin:auto; }
        .header,.panel,.flash { border:1px solid var(--border); border-radius:10px; background:var(--slate); margin-bottom:.85rem; }
        .header { padding:1rem 1.2rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
        h1,h2 { margin:0; font-family:'Barlow Condensed',sans-serif; }
        h1 { color:var(--ore); font-size:1.6rem; }
        h2 { color:var(--white); font-size:1.1rem; }
        .sub,.muted { color:var(--mist); }
        .panel { padding:.9rem 1rem; overflow:hidden; }
        .actions,.metrics,.legend { display:flex; gap:.55rem; align-items:center; flex-wrap:wrap; }
        .btn { display:inline-flex; gap:.35rem; align-items:center; padding:.5rem .7rem; color:var(--cloud); border:1px solid var(--border); border-radius:6px; text-decoration:none; background:transparent; cursor:pointer; font:600 .8rem Barlow,sans-serif; }
        .btn.primary { color:var(--ink); background:var(--ore); }
        .metrics { margin:.75rem 0; }
        .metric { flex:1; min-width:125px; background:var(--steel); border-radius:7px; padding:.65rem .8rem; }
        .metric strong { display:block; font:700 1.2rem 'Barlow Condensed',sans-serif; color:var(--white); }
        .metric span { font-size:.68rem; color:var(--mist); text-transform:uppercase; }
        .flash { padding:.7rem .9rem; }
        .flash.error { color:#f0a0a0; border-color:rgba(217,79,79,.35); }
        .flash.success { color:#80d2a0; border-color:rgba(61,171,106,.35); }
        .nozzle-wrap { overflow-x:auto; padding:.7rem 0; }
        .nozzle-grid { min-width:1050px; }
        .nozzle-head,.nozzle-row { display:grid; grid-template-columns:25px repeat(11,minmax(30px,1fr)) 30px repeat(11,minmax(30px,1fr)) 25px; gap:3px; align-items:center; }
        .nozzle-head { margin-bottom:.3rem; color:var(--mist); text-align:center; font-size:.62rem; }
        .nozzle-row { min-height:31px; border-bottom:1px solid rgba(255,255,255,.04); }
        .nozzle-label { color:var(--mist); font-size:.62rem; text-align:center; }
        .center-nozzle { display:grid; place-items:center; width:10px; height:10px; justify-self:center; border-radius:50%; background:#2fb8a6; box-shadow:0 0 0 2px rgba(47,184,166,.18); }
        .legend { color:var(--mist); font-size:.72rem; margin:.4rem 0; }
        .field { display:flex; flex-direction:column; gap:.3rem; margin:.6rem 0; }
        .field label { color:var(--mist); font-size:.68rem; text-transform:uppercase; }
        .field textarea { max-width:100%; min-height:52px; padding:.5rem; background:var(--steel); color:var(--white); border:1px solid var(--border); border-radius:5px; font:inherit; }
        .tables { display:grid; grid-template-columns:1fr 1fr; gap:.85rem; }
        .table-wrap { overflow-x:auto; margin-top:.5rem; }
        table { width:100%; border-collapse:collapse; font-size:.8rem; }
        th,td { text-align:left; padding:.5rem .55rem; border-bottom:1px solid rgba(255,255,255,.06); vertical-align:top; }
        th { color:var(--mist); font-size:.65rem; text-transform:uppercase; letter-spacing:.06em; white-space:nowrap; }
        .state-open { color:#a0e3bb; }
        .state-closed { color:#f3aaaa; }
        @media(max-width:820px) { .tables{grid-template-columns:1fr} }
        @media(max-width:640px) { body{padding:.65rem} }

        /* ===== Vista superior da calha ===== */
        .vs-head { display:flex; justify-content:space-between; align-items:flex-start; gap:.8rem; flex-wrap:wrap; }
        .vs-source { font-size:.74rem; margin-top:.25rem; max-width:62ch; }
        .vs-controls { display:flex; gap:.6rem; flex-wrap:wrap; align-items:center; }
        .vs-seg { display:inline-flex; border:1px solid var(--border); border-radius:7px; overflow:hidden; }
        .vs-seg button { padding:.38rem .65rem; background:transparent; color:var(--mist); border:0; border-right:1px solid var(--border); cursor:pointer; font:600 .74rem Barlow,sans-serif; }
        .vs-seg button:last-child { border-right:0; }
        .vs-seg button:hover { color:var(--white); }
        .vs-seg button.on { background:var(--ore); color:var(--ink); }
        .vs-stage { position:relative; margin-top:.5rem; background:radial-gradient(ellipse at 50% 0%, #1d2a40 0%, #131b29 70%); border:1px solid var(--border); border-radius:9px; }
        .vs-scroll { overflow-x:auto; padding:.4rem .5rem .2rem; }
        .vs-svg { display:block; width:100%; min-width:820px; height:auto; }
        .vs-svg text { font-family:'Barlow',sans-serif; fill:var(--mist); }
        .vs-svg .ttl { font:600 12px 'Barlow Condensed',sans-serif; letter-spacing:.14em; fill:var(--cloud); }
        .vs-svg .num { font:600 10px 'Barlow Condensed',sans-serif; fill:var(--mist); }
        .vs-svg .rn  { font:600 11px 'Barlow Condensed',sans-serif; fill:var(--cloud); }
        .vs-svg .blk-t { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.1em; fill:var(--ore); }
        .vs-svg .chip-t { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.12em; fill:var(--ink); }
        .vs-svg .flow-t { font:600 11px 'Barlow Condensed',sans-serif; letter-spacing:.14em; fill:#8fc6ff; }
        .vs-svg .flow-s { font:500 10px Barlow,sans-serif; fill:var(--mist); }
        .vs-svg .pipe { stroke:#8a7f4a; stroke-width:4; stroke-linecap:round; }
        .vs-svg .pipe-hi { stroke:rgba(244,231,170,.38); stroke-width:1.2; stroke-linecap:round; }
        .vs-svg .blkg { transition:opacity .2s; }
        .vs-svg .blkg.dim { opacity:.13; }
        .vs-svg .nz { cursor:pointer; }
        .vs-svg .nz .col { stroke-width:1.2; transition:fill .15s, stroke .15s; }
        .vs-svg .nz:hover .col { stroke:#fff; }
        .vs-svg .nz-closed .col { fill:#3a1c22; stroke:#c24747; }
        .vs-svg .nz-closed .cap { stroke:#d94f4f; stroke-width:1.4; opacity:.7; }
        .vs-svg .nz-open .col { fill:#3DAB6A; stroke:#a0e3bb; }
        .vs-svg .nz-open .beak { fill:#7fd9a0; stroke:#a0e3bb; stroke-width:.8; transition:fill .15s; }
        .vs-svg .nz-open .spray { fill:rgba(108,182,255,.2); }
        .vs-svg .nz-open.nodir .col { fill:#173a26; stroke:#6fd196; stroke-width:1.6; }
        .vs-svg .nz-open.nodir .dot { fill:#a0e3bb; }
        .vs-svg .nz-no-nozzle .col { fill:#3b2a16; stroke:#e8a838; stroke-width:1.6; }
        .vs-svg .nz-no-nozzle .nozzle-missing { stroke:#fde3a7; stroke-width:1.5; }
        .vs-svg .cb { cursor:pointer; fill:#2fb8a6; stroke:#9ae8dc; stroke-width:1; }
        .vs-svg .cb.cb-closed { fill:#3a1c22; stroke:#c24747; }
        .vs-svg .cb.cb-no-nozzle { fill:#3b2a16; stroke:#e8a838; }
        .vs-svg .cb:hover { stroke:#fff; }
        .vs-svg .nz,.vs-svg .cb { cursor:pointer; }
        .vs-svg .nz.has-obstruction .col,
        .vs-svg .cb.has-obstruction { stroke:#ff6b6b; stroke-width:2.8; filter:drop-shadow(0 0 4px rgba(217,79,79,.9)); }
        .vs-svg[data-layer="direcao"] .nz-closed { opacity:.1; }
        .vs-svg[data-layer="direcao"] .nz-open.nodir { opacity:.35; }
        .vs-svg[data-layer="direcao"] .nz-open.in .col,
        .vs-svg[data-layer="direcao"] .nz-open.in .beak { fill:#38bdf8; stroke:#bae6fd; }
        .vs-svg[data-layer="direcao"] .nz-open.out .col,
        .vs-svg[data-layer="direcao"] .nz-open.out .beak { fill:#E8A838; stroke:#fde3a7; }
        .vs-flow { stroke:#6cb6ff; stroke-width:2; stroke-dasharray:10 8; stroke-linecap:round; opacity:.8; animation:vsflow 1.1s linear infinite; }
        @keyframes vsflow { to { stroke-dashoffset:-18; } }
        @media (prefers-reduced-motion:reduce) { .vs-flow { animation:none; } }
        .vs-tip { position:absolute; z-index:5; pointer-events:none; min-width:170px; max-width:240px; padding:.5rem .65rem; background:rgba(13,17,23,.96); border:1px solid var(--border); border-radius:7px; box-shadow:0 6px 18px rgba(0,0,0,.45); font-size:.74rem; line-height:1.35; }
        .vs-tip[hidden] { display:none; }
        .vs-tip b { display:block; font:700 .95rem 'Barlow Condensed',sans-serif; color:var(--white); margin-bottom:.1rem; }
        .vs-tip .ok { color:#a0e3bb; } .vs-tip .no { color:#f3aaaa; } .vs-tip .in { color:#7dd3fc; } .vs-tip .out { color:#f5c46a; }
        .vs-legend { display:flex; flex-wrap:wrap; gap:.4rem 1.1rem; margin:.65rem 0 .2rem; font-size:.72rem; color:var(--mist); align-items:center; }
        .vs-legend span { display:inline-flex; align-items:center; gap:.38rem; }
        .vs-legend i { display:inline-block; width:11px; height:11px; border-radius:50%; border:1.5px solid; }
        .vs-legend .l-closed { background:#3a1c22; border-color:#c24747; }
        .vs-legend .l-open { background:#3DAB6A; border-color:#a0e3bb; }
        .vs-legend .l-nodir { background:#173a26; border-color:#6fd196; }
        .vs-legend .l-center { background:#2fb8a6; border-color:#9ae8dc; width:8px; height:8px; }
        .vs-legend .l-nodir { background:#173a26; border-color:#6fd196; }
        .vs-legend .l-missing { background:#3b2a16; border-color:#e8a838; }
        .vs-legend .l-in { background:#38bdf8; border-color:#bae6fd; }
        .vs-legend .l-out { background:#E8A838; border-color:#fde3a7; }
        .vs-legend .sep { width:1px; height:12px; background:var(--border); }
        #vs-table td.num, #vs-table th.num { text-align:right; font-variant-numeric:tabular-nums; }
        #vs-table tfoot td { font-weight:600; color:var(--white); border-top:1px solid var(--border); }
        @media(max-width:640px) { .vs-controls { width:100%; } .vs-seg button { padding:.38rem .5rem; } }
        .map-edit-bar,.dialog-head { display:flex; justify-content:space-between; align-items:center; gap:.7rem; flex-wrap:wrap; }
        .map-edit-bar { margin-top:.8rem; padding-top:.7rem; border-top:1px solid var(--border); }
        .field { display:flex; flex-direction:column; gap:.35rem; margin:.6rem 0; color:var(--mist); font-size:.72rem; text-transform:uppercase; }
        .field textarea,.map-dialog select,.map-dialog textarea { padding:.55rem; background:var(--steel); color:var(--white); border:1px solid var(--border); border-radius:5px; font:inherit; }
        .map-dialog { width:min(440px,calc(100% - 2rem)); max-width:none; padding:1.1rem; color:var(--cloud); background:var(--slate); border:1px solid var(--border); border-radius:10px; }
        #edit-nozzle-dialog,#obstruction-cases-dialog { position:fixed; inset:auto; margin:0; max-height:calc(100vh - 1.5rem); overflow:auto; }
        .map-dialog::backdrop { background:rgba(4,8,14,.78); }
        .map-dialog h2 { margin:0; color:var(--ore); }
        .map-dialog .actions { justify-content:flex-end; margin-top:.8rem; }
        .history-dialog { width:min(1200px,calc(100% - 2rem)); max-height:calc(100vh - 2rem); overflow:auto; }
        .history-dialog .vs-svg { min-width:820px; }
        .history-map-details { margin-top:.65rem; }
        .print-map-meta,.print-unsaved { display:none; }
        @media print {
            @page { size:landscape; margin:10mm; }
            body.printing-current > *:not(main), body.printing-current main > *:not(#vista-superior),
            body.printing-history > *:not(main), body.printing-history main > * { visibility:hidden !important; }
            body.printing-current #vista-superior, body.printing-current #vista-superior *,
            body.printing-history #history-map-dialog, body.printing-history #history-map-dialog * { visibility:visible !important; }
            body.printing-current #vista-superior, body.printing-history #history-map-dialog {
                position:absolute; inset:0; width:100%; max-width:none; max-height:none; margin:0; padding:0;
                overflow:visible; color:#111; background:#fff; border:0; box-shadow:none;
            }
            body.printing-current #vista-superior::before { content:"Mapa superior da calha · versão <?= $registroAtualFormatoAtual && $registroAtual ? (int)$registroAtual['versao'] : 'rascunho' ?>"; display:block; margin-bottom:5mm; font-size:18pt; font-weight:bold; }
            body.printing-history #history-map-dialog[open] { display:block; }
            .vs-svg,.history-dialog .vs-svg { width:100%; min-width:0; max-height:155mm; }
            .vs-stage,.vs-scroll,.table-wrap { overflow:visible !important; background:#fff !important; }
            .vs-source,.vs-svg text,.vs-legend,.metric strong,.metric span,th,td { color:#111 !important; fill:#111 !important; }
            .map-edit-bar,.field,#vs-layers,#vs-blocks,#print-current-map,.vs-tip,.dialog-head .actions { display:none !important; }
            .print-map-meta { display:block !important; margin-bottom:4mm; color:#111; }
            body.map-dirty .print-unsaved { display:inline !important; color:#9a5c00; font-weight:bold; }
            .panel,.metric,.vs-stage,.history-dialog { background:#fff !important; border-color:#aaa !important; }
            #vs-kpis { display:flex !important; }
            #vs-table { display:table !important; }
            body.printing-current .map-dialog,body.printing-history #edit-nozzle-dialog { display:none !important; }
        }
    </style>
</head>
<body>
<main class="wrap">
    <header class="header">
        <div>
            <h1>Dashboard · Bicos de pato</h1>
            <div class="sub">Mapa global atual, herança nos novos RDOs e tendências operacionais/de qualidade.</div>
        </div>
        <nav class="actions">
			<a href="../dashboard.php" class="btn btn-ghost"><i class="bi bi-speedometer2"></i> Painel</a>
            <a class="btn" href="configuracao_equipamento.php"><i class="bi bi-sliders"></i> Parâmetros do equipamento</a>
            <a class="btn" href="listar_rdos.php"><i class="bi bi-journal-text"></i> RDOs</a>
        </nav>
    </header>

    <?php if ($flash): ?>
        <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <section class="panel" id="vista-superior">
        <div class="vs-head">
            <div>
                <h2>Vista superior · Calha de bicos de pato</h2>
                <div class="muted vs-source" id="vs-source"></div>
                <div class="print-map-meta">
                    <?php if ($registroAtualFormatoAtual && $registroAtual): ?>
                        Versão <?= (int)$registroAtual['versao'] ?> · <?= h(date('d/m/Y H:i', strtotime($registroAtual['criado_em']))) ?>
                        · <?= h($registroAtual['nome_completo'] ?? 'Usuário não identificado') ?>
                        <?= !empty($registroAtual['observacao']) ? ' · ' . h($registroAtual['observacao']) : '' ?>
                    <?php else: ?>
                        Mapa de referência/rascunho · o histórico salvo não usa o formato atual de 22 fileiras
                    <?php endif; ?>
                    <span class="print-unsaved"> · Há alterações não salvas neste mapa</span>
                </div>
            </div>
            <div class="vs-controls">
                <div class="vs-seg" id="vs-layers" role="group" aria-label="Camada de visualização">
                    <button type="button" data-layer="estado" class="on">Estado</button>
                    <button type="button" data-layer="direcao">Direção</button>
                </div>
                <div class="vs-seg" id="vs-blocks" role="group" aria-label="Filtrar por bloco"></div>
                <button class="btn" type="button" id="print-current-map"><i class="bi bi-printer"></i> Imprimir calha</button>
            </div>
        </div>
        <div class="metrics" id="vs-kpis"></div>
        <div class="vs-stage">
            <div class="vs-scroll"><svg class="vs-svg" id="vs-svg" role="img" aria-label="Vista superior da calha com 22 fileiras de bicos de pato, 11 por lado"></svg></div>
            <div class="vs-tip" id="vs-tip" hidden></div>
        </div>
        <div class="vs-legend">
            <span><i class="l-closed"></i> Fechado</span>
            <span><i class="l-open"></i> Aberto com direção</span>
            <span><i class="l-nodir"></i> Aberto · direção não definida</span>
            <span><i class="l-missing"></i> Aberto sem bico</span>
            <span><i class="l-center"></i> Bico central · aberto 5 mm</span>
            <span class="sep"></span>
            <span>Camada Direção:</span>
            <span><i class="l-in"></i> aponta para o centro</span>
            <span><i class="l-out"></i> aponta para fora</span>
        </div>
        <div class="table-wrap">
            <table id="vs-table">
                <thead><tr><th>Bloco</th><th>Fileiras</th><th class="num">Altura</th><th class="num">Abertos</th><th class="num">Fechados</th><th class="num">Sem bico</th><th class="num">Centro · aberto/fechado/sem bico</th><th class="num">→ centro</th><th class="num">→ fora</th></tr></thead>
                <tbody></tbody>
                <tfoot></tfoot>
            </table>
        </div>
        <script type="application/json" id="vs-data"><?= $vsJson ?></script>
        <form method="POST" id="global-map-form" class="map-editor">
            <input type="hidden" name="csrf_token" value="<?= h(generateCsrfToken()) ?>">
            <?php foreach ($vsMapa as $idBico => [$estado, $direcao]):
                $valor = $estado === 'fechado' ? 'fechado' : ($estado === 'sem_bico' ? 'sem_bico' : ($direcao ? 'aberto:' . $direcao : 'aberto'));
                if (isset($_POST['mapa_bicos'][$idBico]) && is_string($_POST['mapa_bicos'][$idBico])
                    && ($_POST['mapa_bicos'][$idBico] === 'fechado' || $_POST['mapa_bicos'][$idBico] === 'sem_bico'
                        || $_POST['mapa_bicos'][$idBico] === 'aberto'
                        || preg_match('/^aberto:(N|NE|E|SE|S|SW|W|NW)$/', $_POST['mapa_bicos'][$idBico]) === 1)) {
                    $valor = $_POST['mapa_bicos'][$idBico];
                }
            ?>
                <input type="hidden" name="mapa_bicos[<?= h($idBico) ?>]" id="map-value-<?= h($idBico) ?>" value="<?= h($valor) ?>">
            <?php endforeach; ?>
            <?php foreach ($vsMapaCentral as $idCentral => $estadoCentral):
                $valorCentral = in_array($estadoCentral, ['aberto', 'fechado', 'sem_bico'], true) ? $estadoCentral : 'aberto';
            ?>
                <input type="hidden" name="mapa_bicos[<?= h($idCentral) ?>]" id="map-value-<?= h($idCentral) ?>" value="<?= h($valorCentral) ?>">
            <?php endforeach; ?>
            <div class="map-edit-bar">
                <span class="muted">Clique em qualquer bico lateral ou central para editar o estado. As alterações só ficam no histórico após salvar.</span>
                <div class="actions">
                    <button class="btn" type="button" data-set-all="aberto:E"><i class="bi bi-unlock"></i> Abrir laterais para →</button>
                    <button class="btn" type="button" data-set-all="fechado"><i class="bi bi-lock"></i> Fechar todos</button>
                    <button class="btn primary" type="submit"><i class="bi bi-save"></i> Salvar nova versão</button>
                </div>
            </div>
            <div class="field">
                <label for="observacao">Motivo do ajuste (opcional, até 500 caracteres)</label>
                <textarea id="observacao" name="observacao" maxlength="500"><?= h($_POST['observacao'] ?? '') ?></textarea>
            </div>
        </form>
    </section>

    <dialog class="map-dialog" id="edit-nozzle-dialog" aria-labelledby="edit-nozzle-title">
        <form method="dialog">
            <h2 id="edit-nozzle-title">Editar bico</h2>
            <p class="muted" id="edit-nozzle-location"></p>
            <label class="field" for="edit-nozzle-state">Estado</label>
            <select id="edit-nozzle-state"></select>
            <button class="btn" type="button" id="show-obstruction-cases" style="display:none;">
                <i class="bi bi-exclamation-octagon"></i> <span>Ver ocorrências</span>
            </button>
            <div class="actions">
                <button class="btn" value="cancel">Cancelar</button>
                <button class="btn primary" id="apply-nozzle-state" value="apply">Aplicar</button>
            </div>
        </form>
    </dialog>

    <dialog class="map-dialog history-dialog" id="history-map-dialog" aria-labelledby="history-map-title">
        <div class="dialog-head">
            <div>
                <h2 id="history-map-title">Mapa histórico</h2>
                <p class="muted" id="history-map-description"></p>
            </div>
            <div class="actions">
                <button class="btn" type="button" id="print-history-map"><i class="bi bi-printer"></i> Imprimir mapa</button>
                <button class="btn" type="button" data-close-dialog="history-map-dialog">Fechar</button>
            </div>
        </div>
        <div class="vs-stage"><div class="vs-scroll"><svg class="vs-svg" id="history-map-svg" role="img" aria-label="Mapa histórico da calha"></svg></div></div>
        <div class="vs-legend">
            <span><i class="l-closed"></i> Fechado</span><span><i class="l-open"></i> Aberto com direção</span>
            <span><i class="l-nodir"></i> Aberto · direção não definida</span><span><i class="l-missing"></i> Aberto sem bico</span>
            <span><i class="l-center"></i> Bico central · 5 mm quando aberto</span>
        </div>
        <div class="table-wrap">
            <table class="history-map-details">
                <thead><tr><th>Bloco</th><th>Fileiras</th><th>Altura</th><th>Abertos</th><th>Fechados</th><th>Sem bico</th><th>Centro · aberto/fechado/sem bico</th></tr></thead>
                <tbody id="history-map-table"></tbody>
            </table>
        </div>
    </dialog>

    <dialog class="map-dialog" id="obstruction-cases-dialog" aria-labelledby="obstruction-cases-title">
        <div class="dialog-head">
            <div>
                <h2 id="obstruction-cases-title">Casos de obstrução</h2>
                <p class="muted" id="obstruction-cases-location"></p>
            </div>
            <button class="btn" type="button" data-close-dialog="obstruction-cases-dialog">Fechar</button>
        </div>
        <div class="table-wrap" style="margin-top:.8rem">
            <label class="field" for="obstruction-resolution-note">Observação da desobstrução (opcional)</label>
            <textarea id="obstruction-resolution-note" maxlength="500" placeholder="Detalhes úteis para auditoria"></textarea>
            <p class="muted" id="obstruction-resolution-status" role="status" aria-live="polite"></p>
            <table>
                <thead><tr><th>RDO</th><th>Data</th><th>Turno</th><th>Líder</th><th>Ação</th><th></th></tr></thead>
                <tbody id="obstruction-cases-table"></tbody>
            </table>
        </div>
    </dialog>

    <div class="tables">
        <section class="panel">
            <h2>Histórico global</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Versão</th><th>Data</th><th>Abertos</th><th>Fechados</th><th>Sem bico</th><th>Responsável</th><th>Observação</th><th>Mapa</th></tr></thead>
                    <tbody>
                    <?php if (!$historicoGlobal): ?>
                        <tr><td colspan="8" class="muted">Nenhuma versão global registrada.</td></tr>
                    <?php else: foreach ($historicoGlobal as $versaoGlobal):
                        $mapaVersaoBruto = json_decode($versaoGlobal['mapa_json'], true);
                        $mapaVersaoBruto = is_array($mapaVersaoBruto) ? $mapaVersaoBruto : [];
                        $versaoFormatoAtual = mapaBicosPatoFormatoAtual($mapaVersaoBruto);
                        $versaoMapaCompleta = $versaoFormatoAtual
                            && count(array_intersect(idsBicosPato(), array_keys($mapaVersaoBruto))) === count(idsBicosPato());
                        $abertosVersao = 0;
                        $fechadosVersao = 0;
                        $semBicoVersao = 0;
                        foreach ($mapaVersaoBruto as $bicoVersao) {
                            $estadoVersao = is_array($bicoVersao) ? ($bicoVersao['estado'] ?? '') : $bicoVersao;
                            if ($estadoVersao === 'aberto') {
                                $abertosVersao++;
                            } elseif ($estadoVersao === 'fechado') {
                                $fechadosVersao++;
                            } elseif ($estadoVersao === 'sem_bico') {
                                $semBicoVersao++;
                            }
                        }
                    ?>
                        <tr>
                            <td><?= (int)$versaoGlobal['versao'] ?><?= $registroAtual && (int)$versaoGlobal['versao'] === (int)$registroAtual['versao'] ? ' · atual' : '' ?><?= $versaoFormatoAtual ? '' : ' · legado' ?></td>
                            <td><?= h(date('d/m/Y H:i', strtotime($versaoGlobal['criado_em']))) ?></td>
                            <td><?= $abertosVersao ?></td>
                            <td><?= $fechadosVersao ?></td>
                            <td><?= $semBicoVersao ?></td>
                            <td><?= h($versaoGlobal['nome_completo'] ?? 'Usuário não identificado') ?></td>
                            <td><?= h($versaoGlobal['observacao'] ?? '—') ?></td>
                            <td>
                                <?php if ($versaoMapaCompleta): ?>
                                    <button class="btn history-map-button" type="button"
                                        data-map-json="<?= h($versaoGlobal['mapa_json']) ?>"
                                        data-map-version="<?= (int)$versaoGlobal['versao'] ?>"
                                        data-map-date="<?= h(date('d/m/Y H:i', strtotime($versaoGlobal['criado_em']))) ?>"
                                        data-map-author="<?= h($versaoGlobal['nome_completo'] ?? 'Usuário não identificado') ?>"
                                        data-map-note="<?= h($versaoGlobal['observacao'] ?? '') ?>">
                                        <i class="bi bi-map"></i> Ver esquema
                                    </button>
                                <?php else: ?>
                                    <span class="muted"><?= $versaoFormatoAtual ? 'Mapa incompleto' : 'Legado sem posição equivalente' ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h2>Variações por operação e qualidade</h2>
            <p class="muted" style="font-size:.72rem;margin:.3rem 0">A qualidade é associada por data porque as amostras não têm turno. Os parâmetros da configuração continuam preservados no histórico de cada versão.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Operação</th><th>Mapa</th><th>Fechado</th><th>Amostras</th><th>Fe médio</th></tr></thead>
                    <tbody>
                    <?php if (!$historicoOperacoes): ?>
                        <tr><td colspan="5" class="muted">Sem mapas por operação registrados.</td></tr>
                    <?php else: foreach (array_slice($historicoOperacoes, 0, 20) as $registro):
                        $mapaOperacaoBruto = json_decode($registro['mapa_json'], true);
                        $mapaOperacaoBruto = is_array($mapaOperacaoBruto) ? $mapaOperacaoBruto : [];
                        $mapaOperacaoFormatoAtual = mapaBicosPatoFormatoAtual($mapaOperacaoBruto);
                        $mapaOperacao = $mapaOperacaoFormatoAtual
                            ? normalizarMapaBicosPato($mapaOperacaoBruto)
                            : normalizarMapaBicosPatoLegado($mapaOperacaoBruto);
                        $contextoOperacao = json_decode($registro['contexto_json'], true);
                        $contextoOperacao = is_array($contextoOperacao) ? $contextoOperacao : [];
                        $amostrasOperacao = $contextoOperacao['amostras'] ?? [];
                        $amostrasOperacao = is_array($amostrasOperacao) ? $amostrasOperacao : [];
                        $fechadosOperacao = count(array_filter($mapaOperacao, static fn($bico) => $bico['estado'] === 'fechado'));
                        $estadosOperacao = array_unique(array_column($mapaOperacao, 'estado'));
                        $estadoOperacao = $mapaOperacaoFormatoAtual
                            ? (count($estadosOperacao) === 1 ? reset($estadosOperacao) : 'misto')
                            : 'formato antigo';
                        $quantidadeAmostrasDia = (int)$registro['amostras_dia'];
                        $mediaFeDia = $registro['fe_medio_dia'];
                        $valoresOperacaoFe = array_filter(array_column($amostrasOperacao, 'concentrado_fe'), static fn($valor) => $valor !== null);
                        $quantidadeAmostras = $quantidadeAmostrasDia > 0 ? $quantidadeAmostrasDia : count($amostrasOperacao);
                        $mediaOperacaoFe = $mediaFeDia !== null
                            ? number_format((float)$mediaFeDia, 2, ',', '.') . '%'
                            : ($valoresOperacaoFe
                                ? number_format(array_sum(array_map('floatval', $valoresOperacaoFe)) / count($valoresOperacaoFe), 2, ',', '.') . '%'
                                : '—');
                    ?>
                        <tr>
                            <td><?= h($registro['data_rdo'] ? date('d/m/Y', strtotime($registro['data_rdo'])) : '—') ?><br><span class="muted">T<?= h($registro['turno']) ?> · RDO #<?= (int)$registro['rdo_id'] ?> v<?= (int)$registro['versao'] ?></span></td>
                            <td><?= h(ucfirst($estadoOperacao)) ?><?= $mapaOperacaoFormatoAtual ? '' : ' · 242 posições' ?></td>
                            <td><?= $fechadosOperacao ?></td>
                            <td><?= $quantidadeAmostras ?></td>
                            <td><?= h($mediaOperacaoFe) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel" style="grid-column:1/-1;">
            <h2>Auditoria de alterações e desobstruções</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Data e hora</th><th>Usuário</th><th>Ação</th><th>Bico</th><th>RDO / versão</th><th>Estado anterior</th><th>Estado novo</th><th>Observação</th></tr>
                    </thead>
                    <tbody id="audit-log-table">
                    <?php if (!$historicoAuditoria): ?>
                        <tr><td colspan="8" class="muted">Nenhum evento de auditoria registrado.</td></tr>
                    <?php else: foreach ($historicoAuditoria as $evento): ?>
                        <tr>
                            <td><?= h(date('d/m/Y H:i:s', strtotime($evento['criado_em']))) ?></td>
                            <td><?= h($evento['nome_completo'] ?? 'Usuário não identificado') ?></td>
                            <td><?= $evento['acao'] === 'desobstruido' ? 'Desobstrução registrada' : 'Mapa global alterado' ?></td>
                            <td><?= h($evento['nozzle_id']) ?></td>
                            <td>
                                <?php if ($evento['rdo_id'] !== null): ?>
                                    <a href="ver_rdo.php?id=<?= (int)$evento['rdo_id'] ?>">RDO #<?= (int)$evento['rdo_id'] ?></a>
                                <?php elseif ($evento['mapa_versao'] !== null): ?>
                                    Mapa v<?= (int)$evento['mapa_versao'] ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?= h($evento['estado_anterior'] ?? '—') ?></td>
                            <td><?= h($evento['estado_novo'] ?? '—') ?></td>
                            <td><?= h($evento['observacao'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
<script>
(function () {
    'use strict';
    var root = document.getElementById('vista-superior');
    var dataEl = document.getElementById('vs-data');
    if (!root || !dataEl) { return; }

    var D = JSON.parse(dataEl.textContent);
    var casosObstrucao = <?= $casosObstrucaoJson ?>;
    var NS = 'http://www.w3.org/2000/svg';
    var P = D.porLado, N = D.fileiras;
    var C = { cw: 36, rh: 24, gap: 14, side: 104, cen: 84, top: 64, bot: 66, r: 6 };
    var span = P * C.cw;
    var W = C.side * 2 + span * 2 + C.cen;
    var xc0 = C.side + span, xc1 = xc0 + C.cen, xm = xc0 + C.cen / 2;
    var ANG = { E: 0, SE: 45, S: 90, SW: 135, W: 180, NW: 225, N: 270, NE: 315 };
    var ARR = { N: '↑', NE: '↗', E: '→', SE: '↘', S: '↓', SW: '↙', W: '←', NW: '↖' };

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function bicoId(f, s, k) { return 'F' + pad(f) + s + '-B' + pad(k); }
    function blocoIdx(f) {
        for (var i = 0; i < D.blocos.length; i++) {
            if (f >= D.blocos[i].ini && f <= D.blocos[i].fim) { return i; }
        }
        return 0;
    }
    function rowY(f) { return C.top + (f - 1) * C.rh + blocoIdx(f) * C.gap + C.rh / 2; }
    var yEnd = rowY(N) + C.rh / 2;
    var H = yEnd + C.bot;

    function mk(name, attrs, parent, text) {
        var e = document.createElementNS(NS, name);
        for (var k in attrs) { if (Object.prototype.hasOwnProperty.call(attrs, k)) { e.setAttribute(k, attrs[k]); } }
        if (text !== undefined && text !== null) { e.textContent = text; }
        if (parent) { parent.appendChild(e); }
        return e;
    }
    function info(f, s, k) {
        var id = s === 'C' ? 'F' + pad(f) + 'C' : bicoId(f, s, k);
        var v = s === 'C' ? D.centrais[id] : D.bicos[id];
        if (v === 'f') { return { estado: 'fechado', aberto: false, dir: null }; }
        if (v === 's') { return { estado: 'sem_bico', aberto: false, dir: null }; }
        return { estado: 'aberto', aberto: true, dir: v && v.length > 2 ? v.slice(2) : null };
    }
    // 'in' = aponta para o centro; 'out' = aponta para o lado externo; 'other' = demais direções
    function sentido(s, dir) {
        if (dir === 'E' || dir === 'W') {
            return ((s === 'L' && dir === 'E') || (s === 'R' && dir === 'W')) ? 'in' : 'out';
        }
        return dir ? 'other' : null;
    }

    /* ---------- SVG ---------- */
    var svg = document.getElementById('vs-svg');
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    svg.setAttribute('data-layer', 'estado');

    var defs = mk('defs', {}, svg);
    var gr = mk('linearGradient', { id: 'vs-deck', x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
    mk('stop', { offset: '0%', 'stop-color': '#22304a' }, gr);
    mk('stop', { offset: '100%', 'stop-color': '#182236' }, gr);
    var pt = mk('pattern', { id: 'vs-grade', width: 8, height: 8, patternUnits: 'userSpaceOnUse' }, defs);
    mk('path', { d: 'M0 8L8 0', stroke: 'rgba(150,190,120,.11)', 'stroke-width': 1 }, pt);

    // Cabeçalhos
    mk('text', { x: C.side + span / 2, y: 18, 'text-anchor': 'middle', 'class': 'ttl' }, svg, 'LADO ESQUERDO · BICOS DE PATO');
    mk('text', { x: xc1 + span / 2, y: 18, 'text-anchor': 'middle', 'class': 'ttl' }, svg, 'LADO DIREITO · BICOS DE PATO');
    mk('rect', { x: xm - 32, y: 24, width: 64, height: 18, rx: 4, fill: '#C8A96E' }, svg);
    mk('text', { x: xm, y: 37, 'text-anchor': 'middle', 'class': 'chip-t' }, svg, 'CENTRO');
    for (var j = 0; j < P; j++) {
        mk('text', { x: C.side + j * C.cw + C.cw / 2, y: C.top - 10, 'text-anchor': 'middle', 'class': 'num' }, svg, String(P - j));
        mk('text', { x: xc1 + j * C.cw + C.cw / 2, y: C.top - 10, 'text-anchor': 'middle', 'class': 'num' }, svg, String(j + 1));
    }

    // Canal central (fluxo de água)
    var chTop = C.top - 14, chBot = yEnd + 10;
    mk('rect', { x: xc0, y: chTop, width: C.cen, height: chBot - chTop, rx: 6, fill: 'rgba(76,150,230,.10)', stroke: 'rgba(108,182,255,.35)', 'stroke-width': 1 }, svg);
    mk('line', { x1: xm - 26, y1: chTop + 8, x2: xm - 26, y2: chBot - 6, 'class': 'vs-flow' }, svg);
    mk('line', { x1: xm + 26, y1: chTop + 8, x2: xm + 26, y2: chBot - 6, 'class': 'vs-flow' }, svg);
    mk('polygon', { points: (xm - 15) + ',' + (chBot + 4) + ' ' + (xm + 15) + ',' + (chBot + 4) + ' ' + xm + ',' + (chBot + 24), fill: '#6cb6ff' }, svg);
    mk('text', { x: xm, y: chBot + 41, 'text-anchor': 'middle', 'class': 'flow-t' }, svg, 'SENTIDO DO FLUXO DE ÁGUA');
    mk('text', { x: xm, y: chBot + 54, 'text-anchor': 'middle', 'class': 'flow-s' }, svg, 'bicos centrais configuráveis · altura aberta ' + D.alturaCentral + ' mm');

    // Blocos
    var groups = [];
    D.blocos.forEach(function (b, bi) {
        var g = mk('g', { 'class': 'blkg', 'data-b': bi }, svg);
        groups.push(g);
        var y1 = rowY(b.ini) - C.rh / 2 - 4, y2 = rowY(b.fim) + C.rh / 2 + 4;
        var x1 = C.side - 10, wDeck = W - C.side * 2 + 20;
        mk('rect', { x: x1, y: y1, width: wDeck, height: y2 - y1, rx: 6, fill: 'url(#vs-deck)', stroke: 'rgba(200,169,110,.30)', 'stroke-width': 1 }, g);
        mk('rect', { x: x1, y: y1, width: wDeck, height: y2 - y1, rx: 6, fill: 'url(#vs-grade)' }, g);
        mk('rect', { x: xc0, y: y1, width: C.cen, height: y2 - y1, fill: 'rgba(76,150,230,.17)', stroke: 'rgba(108,182,255,.30)', 'stroke-width': 1 }, g);
        mk('line', { x1: xm - 26, y1: y1 + 6, x2: xm - 26, y2: y2 - 6, 'class': 'vs-flow' }, g);
        mk('line', { x1: xm + 26, y1: y1 + 6, x2: xm + 26, y2: y2 - 6, 'class': 'vs-flow' }, g);

        // Moldura do bloco (lados esquerdo e direito)
        var ym = (y1 + y2) / 2;
        var txt = b.nome.toUpperCase() + ' · ' + b.altura + ' MM';
        [[26, -90], [W - 26, 90]].forEach(function (cfg) {
            mk('text', { x: cfg[0], y: ym, 'text-anchor': 'middle', 'class': 'blk-t', transform: 'rotate(' + cfg[1] + ' ' + cfg[0] + ' ' + ym + ')' }, g, txt);
        });
        mk('path', { d: 'M40 ' + (y1 + 3) + ' H35 V' + (y2 - 3) + ' H40', fill: 'none', stroke: 'rgba(200,169,110,.55)', 'stroke-width': 1.2 }, g);
        mk('path', { d: 'M' + (W - 40) + ' ' + (y1 + 3) + ' H' + (W - 35) + ' V' + (y2 - 3) + ' H' + (W - 40), fill: 'none', stroke: 'rgba(200,169,110,.55)', 'stroke-width': 1.2 }, g);

        for (var f = b.ini; f <= b.fim; f++) {
            var cy = rowY(f);
            // tubulação transversal da fileira
            [[C.side - 6, xc0], [xc1, W - C.side + 6]].forEach(function (seg) {
                mk('line', { x1: seg[0], y1: cy, x2: seg[1], y2: cy, 'class': 'pipe' }, g);
                mk('line', { x1: seg[0], y1: cy - 1, x2: seg[1], y2: cy - 1, 'class': 'pipe-hi' }, g);
            });
            mk('text', { x: C.side - 16, y: cy + 3.5, 'text-anchor': 'end', 'class': 'rn' }, g, String(f));
            mk('text', { x: W - C.side + 16, y: cy + 3.5, 'text-anchor': 'start', 'class': 'rn' }, g, String(f));

            // bico central
            var estadoCentral = info(f, 'C', 0).estado;
            var cbClass = 'cb' + (estadoCentral === 'fechado' ? ' cb-closed' : (estadoCentral === 'sem_bico' ? ' cb-no-nozzle' : ''));
            var cb = mk('circle', { cx: xm, cy: cy, r: 4, 'class': cbClass, 'data-f': f, 'data-s': 'C' }, g);
            cb.setAttribute('data-b', bi);

            // bicos de pato
            ['L', 'R'].forEach(function (s) {
                for (var k = 1; k <= P; k++) {
                    var cx = s === 'L' ? C.side + (P - k) * C.cw + C.cw / 2 : xc1 + (k - 1) * C.cw + C.cw / 2;
                    var inf = info(f, s, k);
                    var sen = inf.aberto ? sentido(s, inf.dir) : null;
                    var cls = 'nz ' + (inf.estado === 'sem_bico' ? 'nz-no-nozzle' : (inf.aberto ? 'nz-open' : 'nz-closed')) + (inf.aberto && !inf.dir ? ' nodir' : '') + (sen ? ' ' + sen : '');
                    var n = mk('g', { 'class': cls, 'data-f': f, 'data-s': s, 'data-k': k, 'data-b': bi, transform: 'translate(' + cx + ' ' + cy + ')' }, g);
                    if (inf.aberto && inf.dir) {
                        var rg = mk('g', { transform: 'rotate(' + (ANG[inf.dir] || 0) + ')' }, n);
                        mk('polygon', { points: '14,-4 23,-8 23,8 14,4', 'class': 'spray' }, rg);
                        mk('polygon', { points: '4,-3 15,-5.5 15,5.5 4,3', 'class': 'beak' }, rg);
                    }
                    mk('circle', { r: C.r, 'class': 'col' }, n);
                    if (inf.estado === 'fechado') { mk('path', { d: 'M-3 0H3', 'class': 'cap' }, n); }
                    if (inf.estado === 'sem_bico') { mk('path', { d: 'M-3 -3L3 3M3 -3L-3 3', 'class': 'nozzle-missing' }, n); }
                    if (inf.aberto && !inf.dir) { mk('circle', { r: 2, 'class': 'dot' }, n); }
                    mk('circle', { r: 11, fill: 'transparent' }, n);
                }
            });
        }
    });

    /* ---------- Tooltip ---------- */
    var tip = document.getElementById('vs-tip');
    var stage = tip.parentNode;
    function line(parent, text, cls) {
        var d = document.createElement('div');
        if (cls) { d.className = cls; }
        d.textContent = text;
        parent.appendChild(d);
    }
    function showTip(target, evt) {
        var f = +target.getAttribute('data-f'), s = target.getAttribute('data-s');
        var b = D.blocos[blocoIdx(f)];
        tip.textContent = '';
        var h = document.createElement('b');
        h.textContent = 'Fileira ' + f + ' · ' + b.nome + ' (' + b.altura + ' mm)';
        tip.appendChild(h);
        var caseId = s === 'C'
            ? 'F' + pad(f) + 'C'
            : bicoId(f, s, +target.getAttribute('data-k'));
        if (casosObstrucao[caseId] && casosObstrucao[caseId].length) {
            line(tip, casosObstrucao[caseId].length + ' caso(s) de obstrução · clique para consultar', 'no');
        }
        if (s === 'C') {
            var estadoCentral = info(f, 'C', 0).estado;
            line(tip, 'Bico central · F' + pad(f), null);
            line(tip, estadoCentral === 'aberto' ? 'Aberto · ' + D.alturaCentral + ' mm' : (estadoCentral === 'fechado' ? 'Fechado' : 'Aberto sem bico'), estadoCentral === 'aberto' ? 'ok' : (estadoCentral === 'fechado' ? 'no' : 'out'));
        } else {
            var k = +target.getAttribute('data-k');
            var inf = info(f, s, k);
            line(tip, (s === 'L' ? 'Lado esquerdo' : 'Lado direito') + ' · Bico ' + k, null);
            if (inf.estado === 'fechado') {
                line(tip, 'Fechado', 'no');
            } else if (inf.estado === 'sem_bico') {
                line(tip, 'Aberto sem bico instalado', 'out');
            } else if (!inf.dir) {
                line(tip, 'Aberto · sentido não informado', 'ok');
            } else {
                var sen = sentido(s, inf.dir);
                var txt = 'Aberto · ' + (ARR[inf.dir] || '') + ' ' +
                    (sen === 'in' ? 'aponta para o centro' : sen === 'out' ? 'aponta para fora' : 'direção ' + inf.dir);
                line(tip, txt, sen === 'in' ? 'in' : sen === 'out' ? 'out' : 'ok');
            }
        }
        tip.hidden = false;
        var r = stage.getBoundingClientRect();
        var x = evt.clientX - r.left + 14, y = evt.clientY - r.top + 14;
        if (x + tip.offsetWidth > r.width - 6) { x = evt.clientX - r.left - tip.offsetWidth - 14; }
        if (y + tip.offsetHeight > r.height - 6) { y = evt.clientY - r.top - tip.offsetHeight - 14; }
        tip.style.left = Math.max(4, x) + 'px';
        tip.style.top = Math.max(4, y) + 'px';
    }
    function hit(e) {
        var t = e.target;
        while (t && t !== svg) {
            var c = t.getAttribute && t.getAttribute('class');
            if (c && (/\bnz\b/.test(c) || /\bcb\b/.test(c))) { return t; }
            t = t.parentNode;
        }
        return null;
    }
    svg.addEventListener('mousemove', function (e) { var t = hit(e); if (t) { showTip(t, e); } else { tip.hidden = true; } });
    svg.addEventListener('mouseleave', function () { tip.hidden = true; });

    var editDialog = document.getElementById('edit-nozzle-dialog');
    var editSelect = document.getElementById('edit-nozzle-state');
    var editLocation = document.getElementById('edit-nozzle-location');
    var showCasesButton = document.getElementById('show-obstruction-cases');
    var casesDialog = document.getElementById('obstruction-cases-dialog');
    var casesTable = document.getElementById('obstruction-cases-table');
    var casesStatus = document.getElementById('obstruction-resolution-status');
    var casesNote = document.getElementById('obstruction-resolution-note');
    var casesAnchor = null;
    var selectedNozzle = null;
    var editAnchor = null;
    var src = null;
    var sourceDescription = '';
    var mapDirty = false;
    function codeFromValue(value, central) {
        if (value && typeof value === 'object') {
            if (value.estado === 'fechado') { return 'f'; }
            if (value.estado === 'sem_bico') { return 's'; }
            if (value.estado === 'aberto' && value.direcao) { return 'a:' + value.direcao; }
            if (value.estado === 'aberto') { return 'a'; }
        }
        if (value === 'fechado' || value === 'f') { return 'f'; }
        if (value === 'sem_bico' || value === 's') { return 's'; }
        if (value === 'aberto') { return 'a'; }
        if (typeof value === 'string' && value.indexOf('aberto:') === 0) { return 'a:' + value.slice(7); }
        if (typeof value === 'string' && value.indexOf('a:') === 0) { return value; }
        return central ? 'a' : 'a:N';
    }
    function valueFromCode(code, central) {
        if (code === 'f') { return 'fechado'; }
        if (code === 's') { return 'sem_bico'; }
        if (central) { return 'aberto'; }
        return code && code.indexOf('a:') === 0 ? 'aberto:' + code.slice(2) : 'aberto';
    }
    function updateSvgNozzle(targetSvg, f, side, k, code) {
        if (side === 'C') {
            var centerNode = targetSvg.querySelector('.cb[data-f="' + f + '"]');
            if (!centerNode) { return; }
            centerNode.setAttribute('class', 'cb' + (code === 'f' ? ' cb-closed' : (code === 's' ? ' cb-no-nozzle' : '')));
            return;
        }
        var target = targetSvg.querySelector('.nz[data-f="' + f + '"][data-s="' + side + '"][data-k="' + k + '"]');
        if (!target) { return; }
        var direction = code.indexOf('a:') === 0 ? code.slice(2) : null;
        var open = code !== 'f' && code !== 's';
        var cls = 'nz ' + (code === 's' ? 'nz-no-nozzle' : (open ? 'nz-open' : 'nz-closed'));
        if (open && !direction) { cls += ' nodir'; }
        var sense = open ? sentido(side, direction) : null;
        if (sense) { cls += ' ' + sense; }
        target.setAttribute('class', cls);
        Array.prototype.forEach.call(target.querySelectorAll('.spray,.beak,.cap,.dot,.nozzle-missing'), function (child) { child.remove(); });
        if (open && direction) {
            var arrow = mk('g', { transform: 'rotate(' + (ANG[direction] || 0) + ')' }, target);
            mk('polygon', { points: '14,-4 23,-8 23,8 14,4', 'class': 'spray' }, arrow);
            mk('polygon', { points: '4,-3 15,-5.5 15,5.5 4,3', 'class': 'beak' }, arrow);
        } else if (code === 's') {
            mk('path', { d: 'M-3 -3L3 3M3 -3L-3 3', 'class': 'nozzle-missing' }, target);
        } else if (!open) {
            mk('path', { d: 'M-3 0H3', 'class': 'cap' }, target);
        } else {
            mk('circle', { r: 2, 'class': 'dot' }, target);
        }
    }
    function updateObstructionMarker(nozzleId, enabled, targetSvg) {
        var center = nozzleId.match(/^F(\d{2})C$/);
        var marker = null;
        if (center) {
            marker = targetSvg.querySelector('.cb[data-f="' + Number(center[1]) + '"]');
        } else {
            var lateral = nozzleId.match(/^F(\d{2})([LR])-B(\d{2})$/);
            if (lateral) {
                marker = targetSvg.querySelector(
                    '.nz[data-f="' + Number(lateral[1]) + '"][data-s="' + lateral[2] +
                    '"][data-k="' + Number(lateral[3]) + '"]'
                );
            }
        }
        if (marker) { marker.classList.toggle('has-obstruction', enabled); }
    }
    function renderObstructionCases(nozzleId, anchor) {
        var cases = casosObstrucao[nozzleId] || [];
        document.getElementById('obstruction-cases-location').textContent =
            nozzleId + ' · ' + cases.length + ' ocorrência(s) ativa(s)';
        casesStatus.textContent = '';
        casesNote.value = '';
        casesTable.textContent = '';
        cases.forEach(function (caso) {
            var row = document.createElement('tr');
            [caso.rdo_id ? 'RDO #' + caso.rdo_id : '—', caso.data, 'T' + caso.turno, caso.lider || '—']
                .forEach(function (value) {
                    var cell = document.createElement('td');
                    cell.textContent = value;
                    row.appendChild(cell);
                });
            var actionCell = document.createElement('td');
            var resolveButton = document.createElement('button');
            resolveButton.type = 'button';
            resolveButton.className = 'btn primary resolve-obstruction';
            resolveButton.dataset.rdoId = String(caso.rdo_id);
            resolveButton.dataset.nozzleId = nozzleId;
            resolveButton.textContent = 'Registrar desobstrução';
            actionCell.appendChild(resolveButton);
            row.appendChild(actionCell);

            var linkCell = document.createElement('td');
            var link = document.createElement('a');
            link.className = 'btn';
            link.href = 'ver_rdo.php?id=' + caso.rdo_id;
            link.textContent = 'Abrir RDO';
            linkCell.appendChild(link);
            row.appendChild(linkCell);
            casesTable.appendChild(row);
        });
        casesAnchor = anchor;
        casesDialog.showModal();
        positionDialogAt(casesDialog, casesAnchor);
    }
    function positionDialogAt(dialog, anchor) {
        if (!anchor || !dialog.open) { return; }
        var rect = dialog.getBoundingClientRect();
        var margin = 12;
        var gap = 14;
        var left = anchor.x + gap;
        var top = anchor.y + gap;
        if (left + rect.width > window.innerWidth - margin) { left = anchor.x - rect.width - gap; }
        if (top + rect.height > window.innerHeight - margin) { top = anchor.y - rect.height - gap; }
        dialog.style.left = Math.max(margin, Math.min(left, window.innerWidth - rect.width - margin)) + 'px';
        dialog.style.top = Math.max(margin, Math.min(top, window.innerHeight - rect.height - margin)) + 'px';
    }
    function storeNozzle(f, side, k, value) {
        var central = side === 'C';
        var id = central ? 'F' + pad(f) + 'C' : bicoId(f, side, k);
        var code = codeFromValue(value, central);
        mapDirty = true;
        document.body.classList.add('map-dirty');
        if (central) { D.centrais[id] = code; }
        else { D.bicos[id] = code; }
        var input = document.getElementById('map-value-' + id);
        if (input) { input.value = value; }
        updateSvgNozzle(svg, f, side, k, code);
        if (src) { src.textContent = sourceDescription + (mapDirty ? ' · Há alterações ainda não salvas.' : ''); }
    }
    function positionEditDialog() {
        positionDialogAt(editDialog, editAnchor);
    }
    svg.addEventListener('click', function (e) {
        var target = hit(e);
        if (!target) { tip.hidden = true; return; }
        tip.hidden = true;
        var f = +target.getAttribute('data-f');
        var side = target.getAttribute('data-s');
        var k = side === 'C' ? 0 : +target.getAttribute('data-k');
        var nozzleId = side === 'C'
            ? 'F' + pad(f) + 'C'
            : bicoId(f, side, k);
        var casos = casosObstrucao[nozzleId];
        editAnchor = { x: e.clientX, y: e.clientY };
        var currentCode = side === 'C'
            ? D.centrais['F' + pad(f) + 'C']
            : D.bicos[bicoId(f, side, k)];
        selectedNozzle = { f: f, side: side, k: k };
        editLocation.textContent = side === 'C'
            ? 'Fileira ' + f + ' · Bico central'
            : 'Fileira ' + f + ' · Lado ' + (side === 'L' ? 'esquerdo' : 'direito') + ' · Bico ' + k;
        editSelect.textContent = '';
        if (side !== 'C') {
            var openNoDirection = document.createElement('option');
            openNoDirection.value = 'aberto';
            openNoDirection.textContent = 'Aberto · sentido não definido';
            editSelect.appendChild(openNoDirection);
            Object.keys(ARR).forEach(function (direction) {
                var option = document.createElement('option');
                option.value = 'aberto:' + direction;
                option.textContent = 'Aberto ' + ARR[direction] + ' · ' + direction;
                editSelect.appendChild(option);
            });
        } else {
            var centerOpenOption = document.createElement('option');
            centerOpenOption.value = 'aberto';
            centerOpenOption.textContent = 'Aberto · ' + D.alturaCentral + ' mm';
            editSelect.appendChild(centerOpenOption);
        }
        [['fechado', 'Fechado'], ['sem_bico', 'Aberto sem bico']].forEach(function (state) {
            var option = document.createElement('option');
            option.value = state[0];
            option.textContent = state[1];
            editSelect.appendChild(option);
        });
        editSelect.value = valueFromCode(currentCode, side === 'C');
        showCasesButton.style.display = casos && casos.length ? 'inline-flex' : 'none';
        showCasesButton.querySelector('span').textContent =
            'Ver ocorrências de obstrução' + (casos && casos.length ? ' (' + casos.length + ')' : '');
        editDialog.showModal();
        positionEditDialog();
    });
    window.addEventListener('resize', positionEditDialog);
    window.addEventListener('resize', function () { positionDialogAt(casesDialog, casesAnchor); });
    showCasesButton.addEventListener('click', function () {
        if (!selectedNozzle) { return; }
        var id = selectedNozzle.side === 'C'
            ? 'F' + pad(selectedNozzle.f) + 'C'
            : bicoId(selectedNozzle.f, selectedNozzle.side, selectedNozzle.k);
        renderObstructionCases(id, editAnchor);
    });
    casesTable.addEventListener('click', async function (event) {
        var target = event.target;
        var button = target && target.closest ? target.closest('.resolve-obstruction') : null;
        if (!button) { return; }
        button.disabled = true;
        casesStatus.textContent = 'Registrando no histórico de auditoria...';
        var payload = new URLSearchParams();
        payload.set('action', 'resolve_obstruction');
        payload.set('csrf_token', document.querySelector('#global-map-form [name="csrf_token"]').value);
        payload.set('rdo_id', button.dataset.rdoId);
        payload.set('bico_id', button.dataset.nozzleId);
        payload.set('observacao', casesNote.value.trim());
        try {
            var response = await fetch('dashboard_bicos_pato.php', {
                method:'POST',
                headers:{ 'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8' },
                body:payload.toString(),
                credentials:'same-origin'
            });
            var result = await response.json();
            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Não foi possível registrar a desobstrução.');
            }

            var nozzleId = button.dataset.nozzleId;
            var rdoId = Number(button.dataset.rdoId);
            casosObstrucao[nozzleId] = (casosObstrucao[nozzleId] || []).filter(function (caso) {
                return Number(caso.rdo_id) !== rdoId;
            });
            var row = button.closest('tr');
            if (row) { row.remove(); }
            if (!casosObstrucao[nozzleId].length) {
                delete casosObstrucao[nozzleId];
                updateObstructionMarker(nozzleId, false, svg);
            }
            document.getElementById('obstruction-cases-location').textContent =
                nozzleId + ' · ' + (casosObstrucao[nozzleId] || []).length + ' ocorrência(s) ativa(s)';
            var activeCases = casosObstrucao[nozzleId] || [];
            showCasesButton.style.display = activeCases.length ? 'inline-flex' : 'none';
            showCasesButton.querySelector('span').textContent =
                'Ver ocorrências de obstrução' + (activeCases.length ? ' (' + activeCases.length + ')' : '');
            casesStatus.textContent = result.message;
            prependAuditEntry(result.audit);
            if (!casesTable.querySelector('tr')) {
                var emptyRow = document.createElement('tr');
                var emptyCell = document.createElement('td');
                emptyCell.colSpan = 6;
                emptyCell.className = 'muted';
                emptyCell.textContent = 'Todas as ocorrências deste bico foram registradas como desobstruídas.';
                emptyRow.appendChild(emptyCell);
                casesTable.appendChild(emptyRow);
            }
        } catch (error) {
            button.disabled = false;
            casesStatus.textContent = error.message || 'Falha ao registrar a desobstrução.';
        }
    });
    function prependAuditEntry(entry) {
        if (!entry) { return; }
        var tbody = document.getElementById('audit-log-table');
        if (!tbody) { return; }
        var row = document.createElement('tr');
        var values = [
            entry.criado_em,
            entry.usuario,
            'Desobstrução registrada',
            entry.nozzle_id,
            'RDO #' + entry.rdo_id,
            'obstruido',
            'desobstruido',
            entry.observacao || '—'
        ];
        values.forEach(function (value, index) {
            var cell = document.createElement('td');
            if (index === 4) {
                var link = document.createElement('a');
                link.href = 'ver_rdo.php?id=' + entry.rdo_id;
                link.textContent = value;
                cell.appendChild(link);
            } else {
                cell.textContent = value;
            }
            row.appendChild(cell);
        });
        if (tbody.firstElementChild && tbody.firstElementChild.querySelector('.muted')) { tbody.textContent = ''; }
        tbody.insertBefore(row, tbody.firstChild);
    }
    editDialog.querySelector('form').addEventListener('submit', function (e) {
        if (!selectedNozzle || e.submitter && e.submitter.value !== 'apply') { return; }
        e.preventDefault();
        storeNozzle(selectedNozzle.f, selectedNozzle.side, selectedNozzle.k, editSelect.value);
        editDialog.close();
        updateSummary();
    });
    document.querySelectorAll('[data-set-all]').forEach(function (button) {
        button.addEventListener('click', function () {
            var value = button.getAttribute('data-set-all');
            for (var f = 1; f <= N; f++) {
                ['L', 'R'].forEach(function (side) {
                    for (var k = 1; k <= P; k++) { storeNozzle(f, side, k, value); }
                });
                if (value === 'fechado') { storeNozzle(f, 'C', 0, 'fechado'); }
            }
            updateSummary();
        });
    });

    /* ---------- Indicadores e tabela ---------- */
    function metric(value, label, cls) {
        var m = document.createElement('div'); m.className = 'metric';
        var s = document.createElement('strong'); if (cls) { s.className = cls; } s.textContent = value;
        var l = document.createElement('span'); l.textContent = label;
        m.appendChild(s); m.appendChild(l);
        return m;
    }
    var kp = document.getElementById('vs-kpis');
    function td(text, cls) { var c = document.createElement('td'); if (cls) { c.className = cls; } c.textContent = text; return c; }
    var tb = document.querySelector('#vs-table tbody');
    var tf = document.querySelector('#vs-table tfoot');
    function updateSummary() {
        var total = { ab: 0, fe: 0, sem: 0, inn: 0, out: 0, centralOpen: 0, centralClosed: 0, centralMissing: 0 };
        var rows = D.blocos.map(function (b) {
            var r = { b: b, ab: 0, fe: 0, sem: 0, inn: 0, out: 0, centralOpen: 0, centralClosed: 0, centralMissing: 0 };
            for (var f = b.ini; f <= b.fim; f++) {
                ['L', 'R'].forEach(function (side) {
                    for (var k = 1; k <= P; k++) {
                        var nozzle = info(f, side, k);
                        if (nozzle.estado === 'fechado') { r.fe++; }
                        else if (nozzle.estado === 'sem_bico') { r.sem++; }
                        else {
                            r.ab++;
                            var direction = sentido(side, nozzle.dir);
                            if (direction === 'in') { r.inn++; }
                            if (direction === 'out') { r.out++; }
                        }
                    }
                });
                var centralState = info(f, 'C', 0).estado;
                if (centralState === 'aberto') { r.centralOpen++; }
                else if (centralState === 'fechado') { r.centralClosed++; }
                else { r.centralMissing++; }
            }
            ['ab', 'fe', 'sem', 'inn', 'out', 'centralOpen', 'centralClosed', 'centralMissing'].forEach(function (key) { total[key] += r[key]; });
            return r;
        });
        kp.textContent = '';
        kp.appendChild(metric(String(total.ab + total.fe + total.sem), 'Bicos laterais (' + N + ' × ' + P + ' × 2)'));
        kp.appendChild(metric(String(total.ab), 'Abertos', 'state-open'));
        kp.appendChild(metric(String(total.fe), 'Fechados', 'state-closed'));
        kp.appendChild(metric(String(total.sem), 'Abertos sem bico'));
        kp.appendChild(metric(String(total.centralOpen) + ' / ' + String(total.centralClosed) + ' / ' + String(total.centralMissing), 'Centro: aberto / fechado / sem bico'));
        kp.appendChild(metric(String(total.inn), 'Abertos → centro'));
        kp.appendChild(metric(String(total.out), 'Abertos → fora'));

        tb.textContent = '';
        rows.forEach(function (r) {
            var tr = document.createElement('tr');
            tr.appendChild(td(r.b.nome));
            tr.appendChild(td(r.b.ini + ' – ' + r.b.fim + ' (' + (r.b.fim - r.b.ini + 1) + ')'));
            tr.appendChild(td(r.b.altura + ' mm', 'num'));
            tr.appendChild(td(r.ab, 'num'));
            tr.appendChild(td(r.fe, 'num'));
            tr.appendChild(td(r.sem, 'num'));
            tr.appendChild(td(r.centralOpen + ' / ' + r.centralClosed + ' / ' + r.centralMissing, 'num'));
            tr.appendChild(td(r.inn, 'num'));
            tr.appendChild(td(r.out, 'num'));
            tb.appendChild(tr);
        });
        tf.textContent = '';
        var trf = document.createElement('tr');
        trf.appendChild(td('Total')); trf.appendChild(td('1 – ' + N)); trf.appendChild(td('—', 'num'));
        trf.appendChild(td(total.ab, 'num')); trf.appendChild(td(total.fe, 'num')); trf.appendChild(td(total.sem, 'num'));
        trf.appendChild(td(total.centralOpen + ' / ' + total.centralClosed + ' / ' + total.centralMissing, 'num'));
        trf.appendChild(td(total.inn, 'num')); trf.appendChild(td(total.out, 'num'));
        tf.appendChild(trf);
    }
    updateSummary();
    for (var initialCaseId in casosObstrucao) {
        if (Object.prototype.hasOwnProperty.call(casosObstrucao, initialCaseId)) {
            updateObstructionMarker(initialCaseId, true, svg);
        }
    }

    /* ---------- Fonte ---------- */
    src = document.getElementById('vs-source');
    if (D.fonte === 'banco') {
        sourceDescription = 'Mapa global salvo no sistema' + (D.versao ? ' · versão ' + D.versao : '') + '. Clique em um bico para editar; as alterações entram no histórico ao salvar.';
    } else if (D.fonte === 'misto') {
        sourceDescription = 'Planilha de ' + D.referencia + ' com ajustes do mapa global' + (D.versao ? ' (versão ' + D.versao + ')' : '') + '. Clique em um bico para editar.';
    } else {
        sourceDescription = 'Referência: planilha de fluxo atualizada em ' + D.referencia + '. Clique nos bicos laterais ou centrais para editar; salve para registrar uma nova versão.';
    }
    src.textContent = sourceDescription;

    /* ---------- Controles ---------- */
    var layerBtns = document.querySelectorAll('#vs-layers button');
    layerBtns.forEach(function (b) {
        b.addEventListener('click', function () {
            layerBtns.forEach(function (x) { x.classList.toggle('on', x === b); });
            svg.setAttribute('data-layer', b.getAttribute('data-layer'));
        });
    });
    var bwrap = document.getElementById('vs-blocks');
    var opts = [{ label: 'Todos', idx: -1 }].concat(D.blocos.map(function (b, i) { return { label: b.nome.replace('Bloco ', 'B') + ' · ' + b.altura + ' mm', idx: i }; }));
    opts.forEach(function (o, i) {
        var btn = document.createElement('button');
        btn.type = 'button'; btn.textContent = o.label; if (i === 0) { btn.className = 'on'; }
        btn.addEventListener('click', function () {
            Array.prototype.forEach.call(bwrap.children, function (x) { x.classList.toggle('on', x === btn); });
            groups.forEach(function (g, gi) { g.classList.toggle('dim', o.idx !== -1 && gi !== o.idx); });
        });
        bwrap.appendChild(btn);
    });

    function normalizeHistoricalMap(raw) {
        var historical = { bicos: {}, centrais: {} };
        for (var f = 1; f <= N; f++) {
            for (var sideIndex = 0; sideIndex < 2; sideIndex++) {
                var side = sideIndex === 0 ? 'L' : 'R';
                for (var k = 1; k <= P; k++) {
                    var lateralId = bicoId(f, side, k);
                    historical.bicos[lateralId] = codeFromValue(raw[lateralId], false);
                }
            }
            var centerId = 'F' + pad(f) + 'C';
            historical.centrais[centerId] = codeFromValue(raw[centerId] && raw[centerId].estado, true);
        }
        return historical;
    }
    function summarizeHistoricalMap(historical) {
        var tbody = document.getElementById('history-map-table');
        tbody.textContent = '';
        D.blocos.forEach(function (block) {
            var row = { open: 0, closed: 0, missing: 0, centerOpen: 0, centerClosed: 0, centerMissing: 0 };
            for (var f = block.ini; f <= block.fim; f++) {
                ['L', 'R'].forEach(function (side) {
                    for (var k = 1; k <= P; k++) {
                        var state = historical.bicos[bicoId(f, side, k)];
                        if (state === 'f') { row.closed++; }
                        else if (state === 's') { row.missing++; }
                        else { row.open++; }
                    }
                });
                var centerState = historical.centrais['F' + pad(f) + 'C'];
                if (centerState === 'f') { row.centerClosed++; }
                else if (centerState === 's') { row.centerMissing++; }
                else { row.centerOpen++; }
            }
            var tr = document.createElement('tr');
            [block.nome, block.ini + '–' + block.fim, block.altura + ' mm', row.open, row.closed, row.missing,
                row.centerOpen + ' / ' + row.centerClosed + ' / ' + row.centerMissing]
                .forEach(function (value) { tr.appendChild(td(value)); });
            tbody.appendChild(tr);
        });
    }
    function showHistoricalMap(button) {
        var raw;
        try {
            raw = JSON.parse(button.getAttribute('data-map-json'));
        } catch (error) {
            window.alert('Não foi possível carregar o mapa histórico.');
            return;
        }
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) {
            window.alert('O mapa histórico salvo está inválido.');
            return;
        }
        var historical = normalizeHistoricalMap(raw);
        var historySvg = document.getElementById('history-map-svg');
        historySvg.setAttribute('viewBox', svg.getAttribute('viewBox'));
        historySvg.setAttribute('data-layer', 'estado');
        historySvg.textContent = '';
        Array.prototype.forEach.call(svg.childNodes, function (child) { historySvg.appendChild(child.cloneNode(true)); });
        historySvg.querySelectorAll('.blkg').forEach(function (group) { group.classList.remove('dim'); });
        for (var f = 1; f <= N; f++) {
            ['L', 'R'].forEach(function (side) {
                for (var k = 1; k <= P; k++) {
                    updateSvgNozzle(historySvg, f, side, k, historical.bicos[bicoId(f, side, k)]);
                }
            });
            updateSvgNozzle(historySvg, f, 'C', 0, historical.centrais['F' + pad(f) + 'C']);
        }
        for (var caseId in casosObstrucao) {
            if (!Object.prototype.hasOwnProperty.call(casosObstrucao, caseId)) { continue; }
            var historyCenter = caseId.match(/^F(\d{2})C$/);
            if (historyCenter) {
                var historyCenterNode = historySvg.querySelector('.cb[data-f="' + Number(historyCenter[1]) + '"]');
                if (historyCenterNode) { historyCenterNode.classList.add('has-obstruction'); }
                continue;
            }
            var historyNozzle = caseId.match(/^F(\d{2})([LR])-B(\d{2})$/);
            if (historyNozzle) {
                var historyNode = historySvg.querySelector(
                    '.nz[data-f="' + Number(historyNozzle[1]) + '"][data-s="' + historyNozzle[2] +
                    '"][data-k="' + Number(historyNozzle[3]) + '"]'
                );
                if (historyNode) { historyNode.classList.add('has-obstruction'); }
            }
        }
        var title = 'Mapa global · versão ' + button.getAttribute('data-map-version');
        document.getElementById('history-map-title').textContent = title;
        var metadata = button.getAttribute('data-map-date') + ' · ' + button.getAttribute('data-map-author');
        if (button.getAttribute('data-map-note')) { metadata += ' · ' + button.getAttribute('data-map-note'); }
        document.getElementById('history-map-description').textContent = metadata;
        summarizeHistoricalMap(historical);
        document.getElementById('history-map-dialog').showModal();
    }
    document.querySelectorAll('.history-map-button').forEach(function (button) {
        button.addEventListener('click', function () { showHistoricalMap(button); });
    });
    document.querySelectorAll('[data-close-dialog]').forEach(function (button) {
        button.addEventListener('click', function () {
            var dialog = document.getElementById(button.getAttribute('data-close-dialog'));
            if (dialog) { dialog.close(); }
        });
    });
    document.getElementById('print-current-map').addEventListener('click', function () {
        document.body.classList.add('printing-current');
        window.print();
    });
    document.getElementById('print-history-map').addEventListener('click', function () {
        document.body.classList.add('printing-history');
        window.print();
    });
    window.addEventListener('afterprint', function () {
        document.body.classList.remove('printing-current', 'printing-history');
    });
})();
</script>
</body>
</html>