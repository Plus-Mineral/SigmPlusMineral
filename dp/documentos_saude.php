<?php
require_once(__DIR__ . '/../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/saude_helpers.php');

ensureDpHealthDocumentsTable($conn);

$colaborador_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$colaborador_id || $colaborador_id < 1) {
    http_response_code(400);
    exit('Colaborador inválido.');
}

$stmt = $conn->prepare(
    "SELECT u.id, u.nome_completo, u.matricula
     FROM usuarios u
     WHERE u.id = ?" . sqlFiltroVisibilidade('u')
);
$stmt->bind_param('i', $colaborador_id);
$stmt->execute();
$colaborador = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$colaborador) {
    http_response_code(404);
    exit('Colaborador não encontrado.');
}

if (isset($_GET['arquivo'])) {
    $documento_id = filter_input(INPUT_GET, 'arquivo', FILTER_VALIDATE_INT);
    if (!$documento_id || $documento_id < 1) {
        http_response_code(400);
        exit('Documento inválido.');
    }

    $stmt = $conn->prepare(
        'SELECT arquivo, mime_type FROM dp_documentos_saude
         WHERE id = ? AND colaborador_id = ?'
    );
    $stmt->bind_param('ii', $documento_id, $colaborador_id);
    $stmt->execute();
    $documento = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$documento || empty($documento['arquivo']) || !preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png|webp)\z/', $documento['arquivo'])) {
        http_response_code(404);
        exit('Documento não encontrado.');
    }

    $caminho = dpHealthStorageRoot() . DIRECTORY_SEPARATOR . $colaborador_id
        . DIRECTORY_SEPARATOR . $documento['arquivo'];
    if (!is_file($caminho) || !in_array($documento['mime_type'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(404);
        exit('Documento não encontrado.');
    }

    header('Content-Type: ' . $documento['mime_type']);
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: attachment; filename="documento-' . $documento_id . '.' . pathinfo($documento['arquivo'], PATHINFO_EXTENSION) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($caminho);
    exit;
}

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_documento'])) {
    $tipo = is_string($_POST['tipo'] ?? null) ? $_POST['tipo'] : '';
    $vacina = is_string($_POST['vacina'] ?? null) ? $_POST['vacina'] : '';
    $data_documento = is_string($_POST['data_documento'] ?? null) ? $_POST['data_documento'] : '';
    $data_validada = DateTime::createFromFormat('!Y-m-d', $data_documento);
    $erros_data = DateTime::getLastErrors();
    $data_valida = $data_validada
        && $data_validada->format('Y-m-d') === $data_documento
        && ($erros_data === false || ($erros_data['warning_count'] === 0 && $erros_data['error_count'] === 0))
        && $data_validada <= new DateTime('today');
    $vacinas = dpMandatoryVaccines();

    if (!SecurityHelper::validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    if (!in_array($tipo, ['ASO', 'VACINA'], true)) {
        $erro = 'Selecione ASO ou vacina.';
    } elseif (!$data_valida) {
        $erro = 'Informe uma data válida para o documento.';
    } elseif ($tipo === 'VACINA' && !in_array($vacina, $vacinas, true)) {
        $erro = 'Selecione uma das vacinas obrigatórias.';
    } elseif ($tipo === 'ASO') {
        $vacina = null;
    }

    $arquivo = $_FILES['documento'] ?? null;
    $codigo_erro_upload = is_array($arquivo) ? (int)($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    $arquivo_enviado = $codigo_erro_upload === UPLOAD_ERR_OK;

    if ($erro === '' && !$arquivo_enviado && $codigo_erro_upload !== UPLOAD_ERR_NO_FILE) {
        $erro = in_array($codigo_erro_upload, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'O arquivo deve ter no máximo 10 MB.'
            : 'O arquivo enviado não pôde ser processado.';
    } elseif ($erro === '' && !$arquivo_enviado && $tipo === 'ASO') {
        $erro = 'O documento do ASO é obrigatório.';
    }
    if ($erro === '' && $arquivo_enviado && (int)($arquivo['size'] ?? 0) > 10 * 1024 * 1024) {
        $erro = 'O arquivo deve ter no máximo 10 MB.';
    }

    $tipos_permitidos = [
        'application/pdf' => ['extensao' => 'pdf', 'mime' => 'application/pdf'],
        'image/jpeg' => ['extensao' => 'jpg', 'mime' => 'image/jpeg'],
        'image/png' => ['extensao' => 'png', 'mime' => 'image/png'],
        'image/webp' => ['extensao' => 'webp', 'mime' => 'image/webp'],
    ];
    $tipo_arquivo = null;
    if ($erro === '' && $arquivo_enviado) {
        if (!isset($arquivo['tmp_name']) || !is_uploaded_file($arquivo['tmp_name'])) {
            $erro = 'O arquivo enviado não pôde ser validado.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($arquivo['tmp_name']);
            if (!isset($tipos_permitidos[$mime])) {
                $erro = 'Formato não permitido. Envie PDF, JPG, PNG ou WEBP.';
            } else {
                $tipo_arquivo = $tipos_permitidos[$mime];
            }
        }
    }

    $nome_original = null;
    $nome_arquivo = null;
    $mime_arquivo = null;
    $caminho_destino = null;

    if ($erro === '' && $arquivo_enviado) {
        $diretorio_colaborador = dpHealthStorageRoot() . DIRECTORY_SEPARATOR . $colaborador_id;
        if (!is_dir($diretorio_colaborador) && !mkdir($diretorio_colaborador, 0750, true) && !is_dir($diretorio_colaborador)) {
            error_log('Não foi possível criar a pasta privada de documentos do colaborador ' . $colaborador_id);
            $erro = 'Não foi possível preparar a pasta privada de documentos.';
        } else {
            $nome_arquivo = bin2hex(random_bytes(16)) . '.' . $tipo_arquivo['extensao'];
            $caminho_destino = $diretorio_colaborador . DIRECTORY_SEPARATOR . $nome_arquivo;
            if (!move_uploaded_file($arquivo['tmp_name'], $caminho_destino)) {
                $erro = 'Não foi possível armazenar o documento enviado.';
            } else {
                $nome_original = preg_replace('/[\x00-\x1F\x7F]/', '', basename($arquivo['name']));
                $nome_original = mb_strcut($nome_original, 0, 255, 'UTF-8');
                $mime_arquivo = $tipo_arquivo['mime'];
            }
        }
    }

    if ($erro === '') {
        $criado_por = (int)($_SESSION['usuario_id'] ?? 0);
        $stmt = $conn->prepare(
            'INSERT INTO dp_documentos_saude
             (colaborador_id, tipo, vacina, data_documento, nome_original, arquivo, mime_type, criado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'issssssi',
            $colaborador_id,
            $tipo,
            $vacina,
            $data_documento,
            $nome_original,
            $nome_arquivo,
            $mime_arquivo,
            $criado_por
        );
        if ($stmt->execute()) {
            $stmt->close();
            header('Location: documentos_saude.php?id=' . $colaborador_id . '&sucesso=1');
            exit;
        }

        $stmt->close();
        if ($caminho_destino !== null && is_file($caminho_destino) && !unlink($caminho_destino)) {
            error_log('Não foi possível remover arquivo sem registro: ' . $caminho_destino);
        }
        error_log('Falha ao registrar documento de saúde: ' . $conn->error);
        $erro = 'Não foi possível registrar o documento. Tente novamente.';
    }
}

$stmt = $conn->prepare(
    "SELECT d.*,
            CASE WHEN d.tipo = 'ASO' THEN DATE_ADD(d.data_documento, INTERVAL 1 YEAR) ELSE NULL END AS validade
     FROM dp_documentos_saude d
     WHERE d.colaborador_id = ?
     ORDER BY d.data_documento DESC, d.id DESC"
);
$stmt->bind_param('i', $colaborador_id);
$stmt->execute();
$resultado_documentos = $stmt->get_result();
$aso_atual = null;
$vacinas_atuais = [];
$historico = [];

while ($documento = $resultado_documentos->fetch_assoc()) {
    $historico[] = $documento;
    if ($documento['tipo'] === 'ASO' && $aso_atual === null) {
        $aso_atual = $documento;
    } elseif ($documento['tipo'] === 'VACINA' && !isset($vacinas_atuais[$documento['vacina']])) {
        $vacinas_atuais[$documento['vacina']] = $documento;
    }
}
$stmt->close();

function statusDocumentoSaude(?array $documento, bool $aso = false): array
{
    if (!$documento) {
        return ['Pendente', 'warning'];
    }
    if ($aso && $documento['validade'] < date('Y-m-d')) {
        return ['Vencido', 'danger'];
    }
    return ['Em dia', 'success'];
}

$csrf_token = SecurityHelper::generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ASO e Vacinas | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600;700&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        body { padding: 1.5rem; }
        .health-page { position: relative; z-index: 1; max-width: 1200px; margin: 0 auto; }
        .health-card { height: 100%; background: var(--slate); border: 1px solid rgba(200,169,110,.16); color: var(--cloud); }
        .health-card .card-title { color: var(--white); font-size: .95rem; letter-spacing: .03em; text-transform: none; }
        .health-muted { color: var(--mist); }
        .health-form { background: var(--slate); border: 1px solid rgba(200,169,110,.16); color: var(--cloud); }
        .health-form .form-control, .health-form .form-select { background-color: #111827; border-color: var(--steel); color: var(--white); }
        .health-form .form-control:focus, .health-form .form-select:focus { border-color: var(--ore); box-shadow: 0 0 0 .2rem rgba(200,169,110,.15); }
        .health-form .form-label { color: var(--cloud); }
        .health-table { color: var(--cloud); --bs-table-bg: transparent; --bs-table-color: var(--cloud); --bs-table-border-color: var(--steel); }
        .health-table thead th { color: var(--mist); font-size: .72rem; text-transform: uppercase; }
        @media (max-width: 576px) { body { padding: .75rem; } }
    </style>
</head>
<body>
<main class="health-page">
    <header class="page-header mb-4">
        <div>
            <h1 class="page-title mb-1">Saúde ocupacional <span>— <?= htmlspecialchars($colaborador['nome_completo'], ENT_QUOTES, 'UTF-8') ?></span></h1>
            <p class="page-sub mb-0">Matrícula: <?= htmlspecialchars($colaborador['matricula'] ?: '---', ENT_QUOTES, 'UTF-8') ?> · Documentos armazenados em pasta privada por colaborador</p>
        </div>
        <a href="gestao_dp.php" class="btn btn-outline-light"><i class="bi bi-arrow-left me-1"></i> Voltar à Gestão DP</a>
    </header>

    <?php if (isset($_GET['sucesso'])): ?>
        <div class="alert alert-success">Documento registrado com sucesso.</div>
    <?php endif; ?>
    <?php if ($erro !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <?php
        $status_aso = statusDocumentoSaude($aso_atual, true);
        ?>
        <div class="col-md-6 col-lg-3">
            <section class="card health-card">
                <div class="card-body">
                    <div class="card-title"><i class="bi bi-file-earmark-medical me-2 text-warning"></i>ASO</div>
                    <span class="badge text-bg-<?= $status_aso[1] ?> mb-2"><?= $status_aso[0] ?></span>
                    <?php if ($aso_atual): ?>
                        <div class="small health-muted">Realizado: <?= date('d/m/Y', strtotime($aso_atual['data_documento'])) ?></div>
                        <div class="small health-muted">Válido até: <?= date('d/m/Y', strtotime($aso_atual['validade'])) ?></div>
                    <?php else: ?>
                        <div class="small health-muted">Nenhum exame registrado</div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <?php foreach (dpMandatoryVaccines() as $vacina):
            $registro = $vacinas_atuais[$vacina] ?? null;
            $status_vacina = statusDocumentoSaude($registro);
        ?>
            <div class="col-md-6 col-lg-3">
                <section class="card health-card">
                    <div class="card-body">
                        <div class="card-title"><i class="bi bi-shield-plus me-2 text-warning"></i><?= htmlspecialchars($vacina, ENT_QUOTES, 'UTF-8') ?></div>
                        <span class="badge text-bg-<?= $status_vacina[1] ?> mb-2"><?= $status_vacina[0] ?></span>
                        <?php if ($registro): ?>
                            <div class="small health-muted">Data registrada: <?= date('d/m/Y', strtotime($registro['data_documento'])) ?></div>
                        <?php else: ?>
                            <div class="small health-muted">Sem registro</div>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <section class="card health-form mb-4">
        <div class="card-header">
            <h2 class="card-title mb-0">Adicionar documento</h2>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <div class="col-md-3">
                    <label class="form-label" for="tipo">Tipo</label>
                    <select class="form-select" name="tipo" id="tipo" required>
                        <option value="ASO">ASO (validade de 1 ano)</option>
                        <option value="VACINA">Vacina</option>
                    </select>
                </div>
                <div class="col-md-3" id="campoVacina" hidden>
                    <label class="form-label" for="vacina">Vacina</label>
                    <select class="form-select" name="vacina" id="vacina">
                        <option value="">Selecione...</option>
                        <?php foreach (dpMandatoryVaccines() as $vacina): ?>
                            <option value="<?= htmlspecialchars($vacina, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($vacina, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="data_documento">Data do exame/aplicação</label>
                    <input type="date" class="form-control" name="data_documento" id="data_documento" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="documento">Anexo (obrigatório para ASO; opcional para vacina; até 10 MB)</label>
                    <input type="file" class="form-control" name="documento" id="documento" accept=".pdf,.jpg,.jpeg,.png,.webp">
                </div>
                <div class="col-12">
                    <button class="btn btn-warning fw-semibold" type="submit" name="salvar_documento"><i class="bi bi-upload me-1"></i> Registrar documento</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card health-form">
        <div class="card-header"><h2 class="card-title mb-0">Histórico de documentos</h2></div>
        <div class="table-responsive">
            <table class="table health-table align-middle mb-0">
                <thead><tr><th>Tipo</th><th>Data</th><th>Validade</th><th>Arquivo</th></tr></thead>
                <tbody>
                <?php if (!$historico): ?>
                    <tr><td colspan="4" class="text-center health-muted py-4">Nenhum documento enviado.</td></tr>
                <?php else: foreach ($historico as $documento):
                    $titulo = $documento['tipo'] === 'ASO' ? 'ASO' : $documento['vacina'];
                ?>
                    <tr>
                        <td><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= date('d/m/Y', strtotime($documento['data_documento'])) ?></td>
                        <td>
                            <?php if ($documento['tipo'] === 'ASO'): ?>
                                <?= date('d/m/Y', strtotime($documento['validade'])) ?>
                                <?php if ($documento['validade'] < date('Y-m-d')): ?><span class="badge text-bg-danger ms-1">Vencido</span><?php endif; ?>
                            <?php else: ?><span class="health-muted">Não calculada</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($documento['arquivo'])): ?>
                            <div class="small text-truncate mb-1" style="max-width: 240px;" title="<?= htmlspecialchars($documento['nome_original'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($documento['nome_original'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <a class="btn btn-sm btn-outline-light" href="documentos_saude.php?id=<?= $colaborador_id ?>&arquivo=<?= (int)$documento['id'] ?>"><i class="bi bi-download me-1"></i>Baixar</a>
                            <?php else: ?>
                                <span class="health-muted">Sem documento anexado</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script>
const tipoDocumento = document.getElementById('tipo');
const campoVacina = document.getElementById('campoVacina');
const vacina = document.getElementById('vacina');
const arquivoDocumento = document.getElementById('documento');

function atualizarCampoVacina() {
    const isVacina = tipoDocumento.value === 'VACINA';
    campoVacina.hidden = !isVacina;
    vacina.required = isVacina;
    arquivoDocumento.required = !isVacina;
}

tipoDocumento.addEventListener('change', atualizarCampoVacina);
atualizarCampoVacina();
</script>
</body>
</html>
