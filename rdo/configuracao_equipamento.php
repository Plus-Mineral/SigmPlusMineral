<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/rdo_equipamento.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dataValida(string $data): bool
{
    $objeto = DateTime::createFromFormat('!Y-m-d', $data);
    return $objeto && $objeto->format('Y-m-d') === $data;
}

$mensagens = [
    'success' => ['success', 'Configuração atualizada e registrada no histórico.'],
    'unchanged' => ['success', 'Nenhuma alteração nos parâmetros do equipamento.'],
    'invalid' => ['error', 'Não foi possível salvar: confira os valores informados.'],
];
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        http_response_code(400);
        exit('Token CSRF inválido.');
    }

    $rdoId = filter_var($_POST['rdo_id'] ?? null, FILTER_VALIDATE_INT);
    $aguaOk = filter_var($_POST['nivel_agua_ok'] ?? null, FILTER_VALIDATE_INT);
    $calhaObstruida = filter_var($_POST['calha_obstruida'] ?? null, FILTER_VALIDATE_INT);
    $nivelComportas = (string)($_POST['nivel_comportas'] ?? '');
    $mapaPermitido = [];
    for ($coluna = 1; $coluna <= 11; $coluna++) {
        foreach (['L', 'R'] as $lado) {
            for ($bico = 1; $bico <= 11; $bico++) {
                $mapaPermitido[] = "C{$coluna}{$lado}-B{$bico}";
            }
        }
    }
    $bicosSelecionados = $_POST['bicos_obstruidos'] ?? [];
    $validacaoBicos = is_array($bicosSelecionados)
        && count(array_filter(
            $bicosSelecionados,
            static fn($bico) => !is_string($bico) || !in_array($bico, $mapaPermitido, true)
        )) === 0;

    if (
        !$rdoId || !in_array($aguaOk, [0, 1], true)
        || !in_array($calhaObstruida, [0, 1], true)
        || !in_array($nivelComportas, ['Correto', 'Ajuste Necessário'], true)
        || !$validacaoBicos
    ) {
        $flash = $mensagens['invalid'];
    } else {
        $bicosSelecionados = array_values(array_unique($bicosSelecionados));
        sort($bicosSelecionados, SORT_NATURAL);
        $mapaObstrucao = implode('|', $bicosSelecionados);
        $obstrucaoBicos = $bicosSelecionados ? 1 : 0;

        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare(
                "UPDATE rdo_mineracao
                 SET nivel_agua_ok = ?, calha_obstruida = ?, nivel_comportas = ?,
                     obstrucao_bicos = ?, mapa_obstrucao = ?
                 WHERE id = ?"
            );
            $stmt->bind_param(
                'iisisi',
                $aguaOk,
                $calhaObstruida,
                $nivelComportas,
                $obstrucaoBicos,
                $mapaObstrucao,
                $rdoId
            );
            $stmt->execute();
            $afetadas = $stmt->affected_rows;
            $stmt->close();

            if ($afetadas === 0) {
                $stmt = $conn->prepare("SELECT id FROM rdo_mineracao WHERE id = ?");
                $stmt->bind_param('i', $rdoId);
                $stmt->execute();
                $existe = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$existe) {
                    throw new RuntimeException('RDO não encontrado.');
                }
            }

            $alterado = registrarHistoricoEquipamentoRdo(
                $conn,
                $rdoId,
                'modulo',
                isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null
            );
            $conn->commit();
            $mensagem = $alterado ? 'success' : 'unchanged';
            header('Location: configuracao_equipamento.php?id=' . $rdoId . '&msg=' . $mensagem);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Falha ao salvar parâmetros do equipamento no RDO ' . $rdoId . ': ' . $e->getMessage());
            $flash = $mensagens['invalid'];
        }
    }
}

$mensagem = $_GET['msg'] ?? '';
if (isset($mensagens[$mensagem])) {
    $flash = $mensagens[$mensagem];
}

$filtroData = (string)($_GET['data'] ?? '');
if ($filtroData !== '' && !dataValida($filtroData)) {
    $filtroData = '';
}
$filtroTurno = (string)($_GET['turno'] ?? '');
if (!in_array($filtroTurno, ['', 'A', 'B', 'C', 'D'], true)) {
    $filtroTurno = '';
}
$rdoSelecionado = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;

$sqlLista = "SELECT r.id, r.data_rdo, r.turno, r.nivel_agua_ok, r.calha_obstruida,
                    r.nivel_comportas, r.obstrucao_bicos, r.mapa_obstrucao
             FROM rdo_mineracao r WHERE 1=1";
$parametrosLista = [];
$tiposLista = '';
if ($filtroData !== '') {
    $sqlLista .= ' AND r.data_rdo = ?';
    $tiposLista .= 's';
    $parametrosLista[] = $filtroData;
}
if ($filtroTurno !== '') {
    $sqlLista .= ' AND r.turno = ?';
    $tiposLista .= 's';
    $parametrosLista[] = $filtroTurno;
}
$sqlLista .= ' ORDER BY r.data_rdo DESC, r.id DESC LIMIT 100';
$stmt = $conn->prepare($sqlLista);
if ($tiposLista !== '') {
    $stmt->bind_param($tiposLista, ...$parametrosLista);
}
$stmt->execute();
$rdos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$rdo = null;
$historico = [];
$amostras = [];
$densidades = [];
$mapaBicosPato = null;
if ($rdoSelecionado > 0) {
    $stmt = $conn->prepare('SELECT * FROM rdo_mineracao WHERE id = ?');
    $stmt->bind_param('i', $rdoSelecionado);
    $stmt->execute();
    $rdo = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($rdo) {
        $stmt = $conn->prepare(
            "SELECT h.versao, h.origem, h.usuario_id, h.parametros_json, h.criado_em,
                    u.nome_completo
             FROM rdo_equipamento_historico h
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.rdo_id = ?
             ORDER BY h.versao DESC"
        );
        $stmt->bind_param('i', $rdoSelecionado);
        $stmt->execute();
        $historico = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT id, hora_amostra, alimentacao_fe, concentrado_fe, concentrado_si, rejeito_fe
             FROM qualidade WHERE data_amostra = ?
             ORDER BY hora_amostra DESC LIMIT 100"
        );
        $stmt->bind_param('s', $rdo['data_rdo']);
        $stmt->execute();
        $amostras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT horario_amostra, tipo, valor_densidade, vazao_m3h
             FROM rdo_densidades WHERE rdo_id = ?
             ORDER BY horario_amostra, tipo"
        );
        $stmt->bind_param('i', $rdoSelecionado);
        $stmt->execute();
        $densidades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT h.versao, h.mapa_json, h.criado_em, u.nome_completo
             FROM rdo_bicos_pato_historico h
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.rdo_id = ?
             ORDER BY h.versao DESC LIMIT 1"
        );
        $stmt->bind_param('i', $rdoSelecionado);
        $stmt->execute();
        $mapaBicosPato = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($mapaBicosPato) {
            $mapaBruto = json_decode($mapaBicosPato['mapa_json'], true);
            $mapaBruto = is_array($mapaBruto) ? $mapaBruto : [];
            $mapaBicosPato['formato_atual'] = mapaBicosPatoFormatoAtual($mapaBruto);
            $mapaBicosPato['mapa'] = $mapaBicosPato['formato_atual']
                ? normalizarMapaBicosPato($mapaBruto)
                : normalizarMapaBicosPatoLegado($mapaBruto);
        }
    }
}

$bicosObstruidos = [];
if ($rdo && (int)$rdo['obstrucao_bicos'] === 1) {
    $bicosObstruidos = array_filter(explode('|', (string)($rdo['mapa_obstrucao'] ?? '')));
}
$origens = ['rdo' => 'RDO', 'modulo' => 'Módulo de parâmetros'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parâmetros do Equipamento | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        :root { --ore:#C8A96E; --ink:#0D1117; --slate:#1A2233; --steel:#263248; --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8; --danger:#D94F4F; --success:#3DAB6A; --border:rgba(200,169,110,.15); }
        * { box-sizing:border-box; }
        body { margin:0; padding:1.5rem; min-height:100vh; background:#111827; color:var(--cloud); font:14px Barlow,sans-serif; }
        .wrap { max-width:1200px; margin:auto; }
        .header,.panel,.flash { border:1px solid var(--border); border-radius:10px; background:var(--slate); margin-bottom:1rem; }
        .header { padding:1.1rem 1.3rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
        h1,h2 { margin:0; font-family:'Barlow Condensed',sans-serif; }
        h1 { color:var(--ore); font-size:1.7rem; }
        h2 { color:var(--white); font-size:1.2rem; }
        .sub,.muted { color:var(--mist); }
        .actions,.filters { display:flex; gap:.6rem; align-items:center; flex-wrap:wrap; }
        .btn { display:inline-flex; gap:.4rem; align-items:center; padding:.55rem .8rem; color:var(--cloud); border:1px solid var(--border); border-radius:6px; text-decoration:none; background:transparent; cursor:pointer; font:600 .82rem Barlow,sans-serif; }
        .btn.primary { color:var(--ink); background:var(--ore); }
        .panel { padding:1rem 1.2rem; overflow:hidden; }
        .filters input,.filters select,.field input,.field select { padding:.55rem .65rem; background:var(--steel); border:1px solid var(--border); border-radius:5px; color:var(--white); }
        .table-wrap { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; }
        th,td { text-align:left; padding:.65rem .7rem; border-bottom:1px solid rgba(255,255,255,.06); vertical-align:top; }
        th { color:var(--mist); font-size:.72rem; text-transform:uppercase; letter-spacing:.08em; }
        a { color:var(--ore); }
        .status { display:inline-block; padding:.2rem .45rem; border-radius:12px; font-size:.73rem; }
        .good { color:#80d2a0; background:rgba(61,171,106,.12); }
        .bad { color:#f0a0a0; background:rgba(217,79,79,.12); }
        .flash { padding:.8rem 1rem; }
        .flash.error { color:#f0a0a0; border-color:rgba(217,79,79,.35); }
        .flash.success { color:#80d2a0; border-color:rgba(61,171,106,.35); }
        .grid-fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:1rem; margin-bottom:1rem; }
        .field { display:flex; flex-direction:column; gap:.35rem; }
        .field label,.legend { color:var(--mist); font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; }
        .nozzle-wrap { overflow-x:auto; padding:.8rem 0; }
        .nozzle-grid { display:flex; justify-content:center; gap:8px; min-width:850px; }
        .nozzle-column { display:flex; flex-direction:column; align-items:center; gap:3px; }
        .nozzle { position:relative; display:block; width:17px; height:17px; }
        .nozzle input { position:absolute; opacity:0; inset:0; }
        .nozzle span { display:block; width:100%; height:100%; border:1px solid rgba(200,169,110,.32); border-radius:3px; background:rgba(61,171,106,.14); cursor:pointer; }
        .nozzle input:checked + span { background:var(--danger); border-color:#900; }
        .nozzle input:focus-visible + span { outline:2px solid var(--ore); }
        .nozzle-label { color:var(--mist); font-size:9px; margin-top:3px; }
        .center-line { min-width:30px; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:.4rem; }
        .center-line::before { content:''; width:4px; align-self:stretch; flex:1; min-height:250px; background:var(--ore); border-radius:4px; }
        .center-line span { writing-mode:vertical-rl; color:var(--ore); font-size:.62rem; font-weight:700; letter-spacing:.08em; }
        .legend { display:flex; gap:1rem; margin:.4rem 0; }
        .legend i { display:inline-block; width:10px; height:10px; margin-right:4px; border-radius:2px; background:rgba(61,171,106,.5); }
        .legend .blocked i { background:var(--danger); }
        details { border-top:1px solid rgba(255,255,255,.08); padding:.75rem 0; }
        summary { cursor:pointer; color:var(--ore); }
        .history-data { display:flex; gap:.6rem 1.5rem; flex-wrap:wrap; margin-top:.7rem; }
        .history-data span { font-size:.8rem; }
        .pato-state { display:inline-block; min-width:28px; padding:2px 4px; border-radius:3px; text-align:center; font-size:.58rem; font-weight:700; }
        .pato-open { color:#a0e3bb; background:rgba(61,171,106,.18); }
        .pato-closed { color:#f3aaaa; background:rgba(217,79,79,.2); }
        .topview-wrap { overflow-x:auto; padding:.8rem 0; }
        .topview-grid { min-width:1050px; }
        .topview-head,.topview-row { display:grid; grid-template-columns:repeat(11,minmax(30px,1fr)) 30px repeat(11,minmax(30px,1fr)); gap:3px; align-items:center; }
        .topview-head { margin-bottom:.3rem; color:var(--mist); text-align:center; font-size:.62rem; }
        .topview-row { min-height:28px; border-bottom:1px solid rgba(255,255,255,.04); }
        .topview-label { color:var(--mist); font-size:.64rem; text-align:center; }
        .topview-nozzle { display:inline-grid; place-items:center; min-height:20px; border-radius:3px; font-size:.64rem; font-weight:700; }
        .topview-center { display:grid; place-items:center; width:9px; height:9px; justify-self:center; border-radius:50%; background:#2fb8a6; }
        @media(max-width:640px) { body{padding:.75rem} .header{align-items:flex-start} }
    </style>
</head>
<body>
<main class="wrap">
    <header class="header">
        <div>
            <h1>Parâmetros do equipamento</h1>
            <div class="sub">Configuração por operação, mapa de bicos e histórico vinculado ao RDO.</div>
        </div>
        <nav class="actions">
            <a class="btn" href="dashboard_bicos_pato.php"><i class="bi bi-speedometer2"></i> Dashboard dos bicos</a>
            <a class="btn" href="listar_rdos.php"><i class="bi bi-journal-text"></i> RDOs</a>
            <a class="btn" href="../dashboard.php"><i class="bi bi-grid"></i> Painel</a>
        </nav>
    </header>

    <?php if ($flash): ?>
        <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Operações registradas</h2>
        <form class="filters" method="GET" style="margin:1rem 0">
            <input type="date" name="data" value="<?= h($filtroData) ?>" aria-label="Filtrar por data">
            <select name="turno" aria-label="Filtrar por turno">
                <option value="">Todos os turnos</option>
                <?php foreach (['A', 'B', 'C', 'D'] as $turno): ?>
                    <option value="<?= $turno ?>" <?= $filtroTurno === $turno ? 'selected' : '' ?>>Turno <?= $turno ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn primary" type="submit"><i class="bi bi-funnel"></i> Filtrar</button>
            <a class="btn" href="configuracao_equipamento.php">Limpar</a>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Data</th><th>Turno</th><th>Nível d'água</th><th>Calha</th><th>Comportas</th><th>Bicos obstruídos</th><th></th></tr></thead>
                <tbody>
                <?php if (!$rdos): ?>
                    <tr><td colspan="7" class="muted">Nenhum RDO encontrado para os filtros informados.</td></tr>
                <?php else: foreach ($rdos as $item): ?>
                    <tr>
                        <td><?= $item['data_rdo'] ? date('d/m/Y', strtotime($item['data_rdo'])) : '—' ?></td>
                        <td><?= h($item['turno']) ?></td>
                        <td><?= (int)$item['nivel_agua_ok'] === 1 ? 'Adequado' : 'Abaixo do nível' ?></td>
                        <td><?= (int)$item['calha_obstruida'] === 1 ? 'Obstruída' : 'Livre' ?></td>
                        <td><?= h($item['nivel_comportas'] ?: '—') ?></td>
                        <td><?= (int)$item['obstrucao_bicos'] === 1 ? count(array_filter(explode('|', (string)$item['mapa_obstrucao']))) : 0 ?></td>
                        <td class="actions">
                            <a href="?id=<?= (int)$item['id'] ?><?= $filtroData !== '' ? '&data=' . rawurlencode($filtroData) : '' ?><?= $filtroTurno !== '' ? '&turno=' . rawurlencode($filtroTurno) : '' ?>">Parâmetros</a>
                            
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($rdo): ?>
    

    <section class="panel" id="operacao">
        <h2>Configuração da operação · RDO #<?= (int)$rdo['id'] ?> · <?= $rdo['data_rdo'] ? date('d/m/Y', strtotime($rdo['data_rdo'])) : '—' ?> · Turno <?= h($rdo['turno']) ?></h2>
        <p class="muted" style="margin:.35rem 0 1rem">O RDO registra obstrução; os bicos sem marcação são exibidos como livres, não como confirmação de posição de válvula.</p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= h(generateCsrfToken()) ?>">
            <input type="hidden" name="rdo_id" value="<?= (int)$rdo['id'] ?>">
            <div class="grid-fields">
                <div class="field">
                    <label for="nivel_agua_ok">Nível da água</label>
                    <select id="nivel_agua_ok" name="nivel_agua_ok">
                        <option value="1" <?= (int)$rdo['nivel_agua_ok'] === 1 ? 'selected' : '' ?>>Adequado</option>
                        <option value="0" <?= (int)$rdo['nivel_agua_ok'] !== 1 ? 'selected' : '' ?>>Abaixo do nível</option>
                    </select>
                </div>
                <div class="field">
                    <label for="calha_obstruida">Calha central</label>
                    <select id="calha_obstruida" name="calha_obstruida">
                        <option value="0" <?= (int)$rdo['calha_obstruida'] !== 1 ? 'selected' : '' ?>>Livre</option>
                        <option value="1" <?= (int)$rdo['calha_obstruida'] === 1 ? 'selected' : '' ?>>Obstruída</option>
                    </select>
                </div>
                <div class="field">
                    <label for="nivel_comportas">Nível das comportas</label>
                    <select id="nivel_comportas" name="nivel_comportas">
                        <option value="Correto" <?= $rdo['nivel_comportas'] === 'Correto' ? 'selected' : '' ?>>Correto</option>
                        <option value="Ajuste Necessário" <?= $rdo['nivel_comportas'] === 'Ajuste Necessário' ? 'selected' : '' ?>>Ajuste necessário</option>
                    </select>
                </div>
            </div>
            <div class="legend"><span><i></i> Sem obstrução</span><span class="blocked"><i></i> Obstruído</span></div>
            <div class="nozzle-wrap"><div class="nozzle-grid">
                <?php
                $renderizarColuna = static function (int $numero, string $lado) use ($bicosObstruidos): void {
                    echo '<div class="nozzle-column">';
                    for ($bico = 1; $bico <= 11; $bico++) {
                        $idBico = "C{$numero}{$lado}-B{$bico}";
                        $checked = in_array($idBico, $bicosObstruidos, true);
                        echo '<label class="nozzle" title="' . h($idBico) . ' — ' . ($checked ? 'obstruído' : 'sem obstrução') . '">';
                        echo '<input type="checkbox" name="bicos_obstruidos[]" value="' . h($idBico) . '"' . ($checked ? ' checked' : '') . ' aria-label="' . h($idBico) . ' obstruído">';
                        echo '<span></span></label>';
                    }
                    echo '<span class="nozzle-label">C' . str_pad((string)$numero, 2, '0', STR_PAD_LEFT) . h($lado) . '</span></div>';
                };
                for ($coluna = 1; $coluna <= 11; $coluna++) {
                    $renderizarColuna($coluna, 'L');
                }
                echo '<div class="center-line" aria-label="Coluna Central"><span>COLUNA CENTRAL</span></div>';
                for ($coluna = 11; $coluna >= 1; $coluna--) {
                    $renderizarColuna($coluna, 'R');
                }
                ?>
            </div></div>
            <button class="btn primary" type="submit"><i class="bi bi-save"></i> Salvar configuração</button>
        </form>
    </section>

    <section class="panel">
        <h2>Parâmetros registrados no histórico</h2>
        <?php if (!$historico): ?>
            <p class="muted" style="margin-top:.7rem">Sem versões registradas. Execute a migração de parâmetros do equipamento para incluir o histórico dos RDOs existentes.</p>
        <?php else: foreach ($historico as $versao):
            $snapshot = json_decode($versao['parametros_json'], true);
            if (!is_array($snapshot)) {
                continue;
            }
            $bicosVersao = array_filter(explode('|', (string)($snapshot['mapa_obstrucao'] ?? '')));
        ?>
            <details>
                <summary>Versão <?= (int)$versao['versao'] ?> · <?= h(date('d/m/Y H:i', strtotime($versao['criado_em']))) ?> · <?= h($origens[$versao['origem']] ?? $versao['origem']) ?> · <?= h($versao['nome_completo'] ?? 'Usuário não identificado') ?></summary>
                <div class="history-data">
                    <span>Água: <?= (int)($snapshot['nivel_agua_ok'] ?? 0) === 1 ? 'adequada' : 'abaixo do nível' ?></span>
                    <span>Calha: <?= (int)($snapshot['calha_obstruida'] ?? 0) === 1 ? 'obstruída' : 'livre' ?></span>
                    <span>Comportas: <?= h($snapshot['nivel_comportas'] ?? '—') ?></span>
                    <span>Bicos obstruídos: <?= count($bicosVersao) ? h(implode(', ', $bicosVersao)) : 'nenhum' ?></span>
                </div>
            </details>
        <?php endforeach; endif; ?>
    </section>

    <section class="panel">
        <div class="actions" style="justify-content:space-between">
            <h2>Amostras de qualidade da mesma data</h2>
            <a href="../qualidade/listar_amostras.php?data=<?= h($rdo['data_rdo']) ?>">Ver listagem de amostras</a>
        </div>
        <p class="muted" style="margin:.35rem 0 .8rem">As amostras não possuem turno cadastrado; por isso, são exibidas todas as amostras da data do RDO, sem atribuição a um turno específico.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Hora</th><th>Alimentação Fe</th><th>Concentrado Fe</th><th>Concentrado Si</th><th>Rejeito Fe</th></tr></thead>
                <tbody>
                <?php if (!$amostras): ?>
                    <tr><td colspan="5" class="muted">Nenhuma amostra registrada nesta data.</td></tr>
                <?php else: foreach ($amostras as $amostra): ?>
                    <tr>
                        <td><?= h(substr((string)$amostra['hora_amostra'], 0, 5)) ?></td>
                        <td><?= $amostra['alimentacao_fe'] !== null ? number_format((float)$amostra['alimentacao_fe'], 2, ',', '.') . '%' : '—' ?></td>
                        <td><?= $amostra['concentrado_fe'] !== null ? number_format((float)$amostra['concentrado_fe'], 2, ',', '.') . '%' : '—' ?></td>
                        <td><?= $amostra['concentrado_si'] !== null ? number_format((float)$amostra['concentrado_si'], 2, ',', '.') . '%' : '—' ?></td>
                        <td><?= $amostra['rejeito_fe'] !== null ? number_format((float)$amostra['rejeito_fe'], 2, ',', '.') . '%' : '—' ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>Densidade e vazão registradas no RDO</h2>
        <div class="table-wrap" style="margin-top:.7rem">
            <table>
                <thead><tr><th>Hora</th><th>Tipo</th><th>Densidade (g/cm³)</th><th>Vazão (m³/h)</th></tr></thead>
                <tbody>
                <?php if (!$densidades): ?>
                    <tr><td colspan="4" class="muted">Nenhuma medição registrada neste RDO.</td></tr>
                <?php else: foreach ($densidades as $medicao): ?>
                    <tr>
                        <td><?= h(substr((string)$medicao['horario_amostra'], 0, 5)) ?></td>
                        <td><?= h(ucfirst($medicao['tipo'])) ?></td>
                        <td><?= number_format((float)$medicao['valor_densidade'], 2, ',', '.') ?></td>
                        <td><?= $medicao['vazao_m3h'] !== null ? number_format((float)$medicao['vazao_m3h'], 2, ',', '.') : '—' ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php elseif ($rdoSelecionado > 0): ?>
        <div class="flash error">RDO não encontrado.</div>
    <?php endif; ?>
</main>
</body>
</html>
