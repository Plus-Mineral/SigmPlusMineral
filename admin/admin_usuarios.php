<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
checkPageAccess($acesso_master);

$cargos_ativos = [];
$cargos_ativos_result = $conn->query("SELECT nome FROM cargos WHERE ativo = 1 ORDER BY nome");
if (!$cargos_ativos_result) {
    error_log('Falha ao carregar cargos ativos: ' . $conn->error);
    throw new RuntimeException('Não foi possível carregar os cargos cadastrados.');
}
while ($cargo_ativo = $cargos_ativos_result->fetch_assoc()) {
    $cargos_ativos[] = $cargo_ativo['nome'];
}

// Lógica de processamento de formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Requisição inválida. Atualize a página e tente novamente.";
    } elseif (isset($_POST['salvar_cargo'])) {
        $nome_cargo = is_string($_POST['nome_cargo'] ?? null) ? trim(sanitizeInput($_POST['nome_cargo'])) : '';
        $cargo_id_enviado = $_POST['cargo_id'] ?? '';
        $cargo_id = $cargo_id_enviado === '' ? 0 : (is_scalar($cargo_id_enviado) ? filter_var($cargo_id_enviado, FILTER_VALIDATE_INT) : false);
        $tamanho_nome_cargo = function_exists('mb_strlen') ? mb_strlen($nome_cargo, 'UTF-8') : strlen($nome_cargo);
        $permissoes_enviadas = is_array($_POST['permissoes'] ?? null) ? $_POST['permissoes'] : [];
        $permissoes_cargo = [];
        foreach ($grupos_acesso as $grupo => $rotulo) {
            $permissoes_cargo[$grupo] = !empty($permissoes_enviadas[$grupo]) ? 1 : 0;
        }

        if ($nome_cargo === '' || $tamanho_nome_cargo > 100 || $cargo_id === false || $cargo_id < 0) {
            $erro = "Informe um nome válido para o cargo.";
        } else {
            $transacao_iniciada = false;
            try {
                $stmt = $conn->prepare("SELECT id FROM cargos WHERE nome = ? AND id <> ? LIMIT 1");
                if (!$stmt) {
                    throw new RuntimeException('Não foi possível validar o nome do cargo.');
                }
                $stmt->bind_param("si", $nome_cargo, $cargo_id);
                if (!$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Não foi possível validar o nome do cargo.');
                }
                if ($stmt->num_rows > 0) {
                    throw new RuntimeException("Já existe um cargo com esse nome.");
                }

                if (!$conn->begin_transaction()) {
                    throw new RuntimeException('Não foi possível iniciar a atualização do cargo.');
                }
                $transacao_iniciada = true;
                $colunas_acesso = [];
                $valores_acesso = [];
                foreach ($permissoes_cargo as $grupo => $permitido) {
                    $colunas_acesso[] = "`acesso_" . $grupo . "` = " . $permitido;
                    $valores_acesso[] = (string)$permitido;
                }

                if ($cargo_id > 0) {
                    $stmt = $conn->prepare("SELECT nome FROM cargos WHERE id = ?");
                    if (!$stmt) {
                        throw new RuntimeException('Não foi possível localizar o cargo selecionado.');
                    }
                    $stmt->bind_param("i", $cargo_id);
                    if (!$stmt->execute()) {
                        throw new RuntimeException('Não foi possível localizar o cargo selecionado.');
                    }
                    $cargo_atual = $stmt->get_result()->fetch_assoc();
                    if (!$cargo_atual) {
                        throw new RuntimeException("O cargo selecionado não existe mais.");
                    }

                    $sql = "UPDATE cargos SET nome = ?, ativo = ?, " . implode(', ', $colunas_acesso) . " WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        throw new RuntimeException('Não foi possível preparar a atualização do cargo.');
                    }
                    $ativo = isset($_POST['ativo']) ? 1 : 0;
                    $stmt->bind_param("sii", $nome_cargo, $ativo, $cargo_id);
                    if (!$stmt->execute()) {
                        throw new RuntimeException('Não foi possível atualizar o cargo.');
                    }

                    if ($cargo_atual['nome'] !== $nome_cargo) {
                        $stmt = $conn->prepare("UPDATE usuarios SET funcao = ? WHERE funcao = ?");
                        if (!$stmt) {
                            throw new RuntimeException('Não foi possível atualizar os usuários vinculados ao cargo.');
                        }
                        $stmt->bind_param("ss", $nome_cargo, $cargo_atual['nome']);
                        if (!$stmt->execute()) {
                            throw new RuntimeException('Não foi possível atualizar os usuários vinculados ao cargo.');
                        }
                    }
                } else {
                    $sql = "INSERT INTO cargos (nome, ativo, " . implode(', ', array_map(function ($grupo) {
                        return "`acesso_" . $grupo . "`";
                    }, array_keys($permissoes_cargo))) . ") VALUES (?, 1, " . implode(', ', $valores_acesso) . ")";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        throw new RuntimeException('Não foi possível preparar o cadastro do cargo.');
                    }
                    $stmt->bind_param("s", $nome_cargo);
                    if (!$stmt->execute()) {
                        throw new RuntimeException('Não foi possível cadastrar o cargo.');
                    }
                }

                if (!$conn->commit()) {
                    throw new RuntimeException('Não foi possível concluir a atualização do cargo.');
                }
                $transacao_iniciada = false;
                $sucesso = "Cargo e permissões atualizados com sucesso.";
            } catch (mysqli_sql_exception $e) {
                if ($transacao_iniciada) {
                    $conn->rollback();
                }
                error_log('Falha ao salvar cargo: ' . $e->getMessage());
                $erro = "Não foi possível salvar o cargo. Verifique se o nome já está em uso e tente novamente.";
            } catch (RuntimeException $e) {
                if ($transacao_iniciada) {
                    $conn->rollback();
                }
                $erro = $e->getMessage();
            }
        }
    } else {
        // --- NOVO: Lógica de Desbloqueio de Conta ---
        if (isset($_POST['desbloquear'])) {
            $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
            if ($id) {
                $sql = "UPDATE usuarios SET tentativas_erradas=0, bloqueado_ate=NULL, status_bloqueio='ativo', status_conta='Ativo' WHERE id=?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    $sucesso = "Conta desbloqueada e contadores de segurança resetados!";
                }
            }
        }

        // Lógica de Reset de Senha
        if (isset($_POST['resetar_senha'])) {
            $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
            if ($id && $id > 0) {
                $nova_senha = password_hash('123456', PASSWORD_DEFAULT);
                $sql = "UPDATE usuarios SET senha=?, pergunta_secreta=NULL, resposta_secreta=NULL WHERE id=?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("si", $nova_senha, $id);
                if ($stmt->execute()) {
                    $sucesso = "Senha do usuário resetada para: 123456";
                }
            }
        }

        // Lógica de Atualização de Dados (Nome, Cargo, Status)
        if (isset($_POST['atualizar'])) {
            $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
            $nome = sanitizeInput($_POST['nome'] ?? '');
            $funcao = sanitizeInput($_POST['funcao'] ?? '');
            $status = sanitizeInput($_POST['status'] ?? 'Ativo');
            $data_adm = sanitizeInput($_POST['data_adm'] ?? '');
            $data_dem = !empty($_POST['data_dem']) ? sanitizeInput($_POST['data_dem']) : null;

            if ($id && $id > 0 && !empty($nome) && in_array($funcao, $cargos_ativos, true) && !empty($status)) {
                $sql = "UPDATE usuarios SET nome_completo=?, funcao=?, status_conta=?, data_contratacao=?, data_desligamento=? WHERE id=?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssssi", $nome, $funcao, $status, $data_adm, $data_dem, $id);
                if ($stmt->execute()) {
                    $sucesso = "Dados atualizados com sucesso!";
                }
            } else {
                $erro = "Dados inválidos. Verifique os campos obrigatórios.";
            }
        }
    }
}

$cargos_ativos = [];
$cargos_admin = [];
$cargos_result = $conn->query("SELECT * FROM cargos ORDER BY nome");
if (!$cargos_result) {
    error_log('Falha ao carregar cargos para administração: ' . $conn->error);
    throw new RuntimeException('Não foi possível carregar os cargos cadastrados.');
}
while ($cargo = $cargos_result->fetch_assoc()) {
    $cargos_admin[] = $cargo;
    if ((int)$cargo['ativo'] === 1) {
        $cargos_ativos[] = $cargo['nome'];
    }
}

$usuarios = $conn->query("SELECT * FROM usuarios ORDER BY nome_completo ASC");
if (!$usuarios) {
    error_log('Falha ao carregar usuários para administração: ' . $conn->error);
    throw new RuntimeException('Não foi possível carregar os usuários.');
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestão de Usuários | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --plus-dark: #073532;
            --plus-gold: #b08d57;
            --plus-light: #f4f7f6;
        }
        body { background: var(--plus-light); color: #333; font-family: 'Inter', sans-serif; }
        .page-header { background: #fff; border-bottom: 2px solid var(--plus-gold); padding: 1.4rem 0; margin-bottom: 1.75rem; }
        .page-title-accent { color: var(--plus-gold); }
        .card-custom { border: 0; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,.055); }
        .btn-plus { background: var(--plus-dark); border: 1px solid var(--plus-dark); color: #fff; }
        .btn-plus:hover, .btn-plus:focus { background: #0a4d49; border-color: #0a4d49; color: #fff; }
        .stat-card { min-height: 104px; }
        .stat-icon { width: 46px; height: 46px; display: grid; place-items: center; border-radius: 13px; background: rgba(176,141,87,.13); color: var(--plus-gold); font-size: 1.25rem; }
        .section-heading { color: var(--plus-dark); }
        .accordion-item { border: 1px solid #e8eeeb; border-radius: 12px !important; overflow: hidden; }
        .accordion-item + .accordion-item { margin-top: .75rem; }
        .accordion-button { gap: .75rem; padding: 1rem 1.1rem; }
        .accordion-button:not(.collapsed) { background: #f8faf9; color: var(--plus-dark); box-shadow: none; }
        .accordion-button:focus { box-shadow: 0 0 0 .2rem rgba(176,141,87,.16); }
        .permission-tile { height: 100%; padding: .8rem .9rem; border: 1px solid #e5ebe8; border-radius: 11px; background: #fff; transition: border-color .15s, background .15s; }
        .permission-tile:hover { border-color: var(--plus-gold); background: #fdfcf9; }
        .permission-tile .form-check-input:checked { background-color: var(--plus-dark); border-color: var(--plus-dark); }
        .permission-tile .form-check-input:focus { box-shadow: 0 0 0 .2rem rgba(7,53,50,.15); }
        .permission-tile label { color: #394742; font-size: .88rem; font-weight: 600; cursor: pointer; }
        .table thead { background: #f8f9fa; border-bottom: 2px solid #e9eeeb; }
        .table thead th { padding: .9rem .75rem; color: var(--plus-dark); font-size: .72rem; letter-spacing: .045em; text-transform: uppercase; white-space: nowrap; }
        .table tbody td { padding: .75rem; }
        .table tbody tr:last-child td { border-bottom: 0; }
        .is-blocked { background-color: #fff8f7; }
        .badge-security { font-size: .7rem; }
        .user-search { max-width: 360px; }
        .empty-results { display: none; }
        @media (max-width: 767.98px) {
            .page-header .header-actions { width: 100%; }
            .page-header .header-actions .btn { flex: 1; }
            .accordion-button { align-items: flex-start; }
            .role-summary { flex-wrap: wrap; }
        }
    </style>
</head>
<body>
<header class="page-header shadow-sm">
    <div class="container d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <h2 class="fw-bold mb-1 text-dark">Gestão de <span class="page-title-accent">Usuários e Acessos</span></h2>
            <p class="text-muted small mb-0"><i class="bi bi-shield-check me-1"></i>Administre usuários, cargos e permissões do sistema</p>
        </div>
        <div class="header-actions d-flex gap-2">
            <a href="../dashboard.php" class="btn btn-outline-secondary rounded-pill px-4"><i class="bi bi-arrow-left me-1"></i>Voltar</a>
        </div>
    </div>
</header>

<main class="container pb-5">
    <?php if (isset($sucesso)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm border-0" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>
    <?php if (isset($erro)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm border-0" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <div class="card card-custom stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
                    <div>
                        <div class="text-muted small">Usuários cadastrados</div>
                        <div class="fs-4 fw-bold text-dark"><?= (int)$usuarios->num_rows ?></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="card card-custom stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="bi bi-person-vcard-fill"></i></div>
                    <div>
                        <div class="text-muted small">Cargos ativos</div>
                        <div class="fs-4 fw-bold text-dark"><?= count($cargos_ativos) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <section class="card card-custom overflow-hidden mb-4">
        <div class="card-header bg-white border-0 px-4 pt-4 pb-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h4 class="section-heading fw-bold mb-1"><i class="bi bi-shield-lock me-2"></i>Cargos e permissões</h4>
                <p class="text-muted small mb-0">Configure quais áreas cada cargo pode acessar.</p>
            </div>
            <button class="btn btn-plus rounded-pill px-4" type="button" data-bs-toggle="collapse" data-bs-target="#novoCargo" aria-expanded="false" aria-controls="novoCargo">
                <i class="bi bi-plus-lg me-2"></i>Adicionar cargo
            </button>
        </div>
        <div class="collapse" id="novoCargo">
            <div class="border-top bg-light px-4 py-4">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="cargo_id" value="0">
                    <input type="hidden" name="salvar_cargo" value="1">
                    <div class="row g-3 align-items-end mb-4">
                        <div class="col-12 col-md-8">
                            <label for="novo-nome-cargo" class="form-label">Nome do cargo</label>
                            <input id="novo-nome-cargo" type="text" name="nome_cargo" class="form-control" maxlength="100" required placeholder="Ex.: Coordenador de Operações">
                        </div>
                        <div class="col-12 col-md-4">
                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2"><i class="bi bi-check-circle me-1"></i>Será criado ativo</span>
                        </div>
                    </div>
                    <h6 class="section-heading fw-bold mb-3">Permissões</h6>
                    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-2 mb-4">
                        <?php foreach ($grupos_acesso as $grupo => $rotulo): ?>
                            <div class="col">
                                <div class="permission-tile">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" name="permissoes[<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>]" value="1" id="novo-acesso-<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>">
                                        <label class="form-check-label" for="novo-acesso-<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') ?></label>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-plus rounded-pill px-4"><i class="bi bi-plus-circle me-2"></i>Criar cargo</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card-body px-4 pt-3">
            <?php if (empty($cargos_admin)): ?>
                <div class="alert alert-warning rounded-3 mb-0"><i class="bi bi-info-circle me-2"></i>Nenhum cargo cadastrado.</div>
            <?php else: ?>
                <div class="accordion" id="listaCargos">
                    <?php foreach ($cargos_admin as $cargo): ?>
                        <?php
                            $cargo_id_html = (int)$cargo['id'];
                            $total_permissoes = 0;
                            foreach ($grupos_acesso as $grupo => $rotulo) {
                                if ((int)$cargo['acesso_' . $grupo] === 1) {
                                    $total_permissoes++;
                                }
                            }
                            $painel_id = 'cargo-detalhe-' . $cargo_id_html;
                        ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="cargo-titulo-<?= $cargo_id_html ?>">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $painel_id ?>" aria-expanded="false" aria-controls="<?= $painel_id ?>">
                                    <span class="role-summary d-flex align-items-center gap-2 flex-grow-1">
                                        <span class="fw-bold text-dark"><?= htmlspecialchars($cargo['nome'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php if ((int)$cargo['ativo'] === 1): ?>
                                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Ativo</span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill bg-secondary-subtle text-secondary border">Inativo</span>
                                        <?php endif; ?>
                                        <span class="small text-muted"><?= $total_permissoes ?> <?= $total_permissoes === 1 ? 'permissão' : 'permissões' ?></span>
                                    </span>
                                </button>
                            </h2>
                            <div id="<?= $painel_id ?>" class="accordion-collapse collapse" aria-labelledby="cargo-titulo-<?= $cargo_id_html ?>" data-bs-parent="#listaCargos">
                                <div class="accordion-body border-top">
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="cargo_id" value="<?= $cargo_id_html ?>">
                                        <input type="hidden" name="salvar_cargo" value="1">
                                        <div class="row g-3 align-items-end mb-4">
                                            <div class="col-12 col-md-8">
                                                <label for="nome-cargo-<?= $cargo_id_html ?>" class="form-label">Nome do cargo</label>
                                                <input id="nome-cargo-<?= $cargo_id_html ?>" type="text" name="nome_cargo" class="form-control" maxlength="100" required value="<?= htmlspecialchars($cargo['nome'], ENT_QUOTES, 'UTF-8') ?>">
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <div class="form-check form-switch mb-2">
                                                    <input class="form-check-input" type="checkbox" role="switch" name="ativo" value="1" id="cargo-ativo-<?= $cargo_id_html ?>" <?= (int)$cargo['ativo'] === 1 ? 'checked' : '' ?>>
                                                    <label class="form-check-label fw-semibold" for="cargo-ativo-<?= $cargo_id_html ?>">Cargo ativo</label>
                                                </div>
                                            </div>
                                        </div>
                                        <h6 class="section-heading fw-bold mb-3">Permissões do cargo</h6>
                                        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-2 mb-4">
                                            <?php foreach ($grupos_acesso as $grupo => $rotulo): ?>
                                                <?php $permissao_id = 'cargo-' . $cargo_id_html . '-acesso-' . $grupo; ?>
                                                <div class="col">
                                                    <div class="permission-tile">
                                                        <div class="form-check mb-0">
                                                            <input class="form-check-input" type="checkbox" name="permissoes[<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>]" value="1" id="<?= htmlspecialchars($permissao_id, ENT_QUOTES, 'UTF-8') ?>" <?= (int)$cargo['acesso_' . $grupo] === 1 ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="<?= htmlspecialchars($permissao_id, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') ?></label>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="d-flex justify-content-end">
                                            <button type="submit" class="btn btn-plus rounded-pill px-4"><i class="bi bi-check2 me-2"></i>Salvar alterações</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card card-custom overflow-hidden">
        <div class="card-header bg-white border-0 px-4 pt-4 pb-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h4 class="section-heading fw-bold mb-1"><i class="bi bi-people me-2"></i>Usuários</h4>
                <p class="text-muted small mb-0">Atualize dados, cargos, status e ações de segurança.</p>
            </div>
            <div class="input-group user-search">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input id="buscaUsuarios" type="search" class="form-control" placeholder="Buscar por nome, matrícula ou cargo" aria-label="Buscar usuários">
            </div>
        </div>
        <div class="card-body p-0">
            <div class="d-none">
                <?php
                $usuarios->data_seek(0);
                while ($usuario_form = $usuarios->fetch_assoc()):
                ?>
                    <form id="usuario-<?= (int)$usuario_form['id'] ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id" value="<?= (int)$usuario_form['id'] ?>">
                    </form>
                <?php endwhile; ?>
            </div>
            <?php $usuarios->data_seek(0); ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">Usuário / matrícula</th>
                            <th>Nome</th>
                            <th>Cargo / função</th>
                            <th>Status</th>
                            <th>Segurança</th>
                            <th>Admissão / desligamento</th>
                            <th class="text-center pe-4">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="listaUsuarios">
                        <?php while ($u = $usuarios->fetch_assoc()):
                            $bloqueado = ($u['status_bloqueio'] !== 'ativo' || $u['status_conta'] === 'Inativo');
                            $form_usuario = 'usuario-' . (int)$u['id'];
                        ?>
                            <tr class="<?= $bloqueado ? 'is-blocked' : '' ?>" data-search="<?= htmlspecialchars((string)$u['nome_completo'] . ' ' . (string)$u['matricula'] . ' ' . (string)$u['funcao'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="ps-4 fw-semibold text-muted">#<?= (int)$u['id'] ?><br><span class="small"><?= htmlspecialchars((string)$u['matricula'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><input form="<?= $form_usuario ?>" type="text" name="nome" class="form-control form-control-sm" required value="<?= htmlspecialchars($u['nome_completo'], ENT_QUOTES, 'UTF-8') ?>"></td>
                                <td>
                                    <select form="<?= $form_usuario ?>" name="funcao" class="form-select form-select-sm">
                                        <?php foreach ($cargos_ativos as $c): ?>
                                            <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= $u['funcao'] === $c ? 'selected' : '' ?>><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select form="<?= $form_usuario ?>" name="status" class="form-select form-select-sm <?= $u['status_conta'] === 'Inativo' ? 'text-danger' : 'text-success' ?>">
                                        <option value="Ativo" <?= $u['status_conta'] === 'Ativo' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="Inativo" <?= $u['status_conta'] === 'Inativo' ? 'selected' : '' ?>>Inativo</option>
                                    </select>
                                </td>
                                <td>
                                    <?php if ($u['status_bloqueio'] === 'administrativo'): ?>
                                        <span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle badge-security">Bloqueio adm.</span>
                                    <?php elseif ((int)$u['tentativas_erradas'] > 0): ?>
                                        <span class="badge rounded-pill bg-warning-subtle text-dark border border-warning-subtle badge-security">Tentativas: <?= (int)$u['tentativas_erradas'] ?></span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-light text-muted border badge-security">Sem alertas</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-grid gap-2">
                                        <input form="<?= $form_usuario ?>" type="date" name="data_adm" class="form-control form-control-sm" aria-label="Data de admissão" value="<?= htmlspecialchars((string)$u['data_contratacao'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input form="<?= $form_usuario ?>" type="date" name="data_dem" class="form-control form-control-sm" aria-label="Data de desligamento" value="<?= htmlspecialchars((string)$u['data_desligamento'], ENT_QUOTES, 'UTF-8') ?>">
                                    </div>
                                </td>
                                <td class="text-center pe-4">
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Ações do usuário">
                                        <button form="<?= $form_usuario ?>" type="submit" name="atualizar" class="btn btn-success" title="Salvar alterações" aria-label="Salvar alterações"><i class="bi bi-check-lg"></i></button>
                                        <button form="<?= $form_usuario ?>" type="submit" name="desbloquear" class="btn btn-info text-white" title="Desbloquear conta" aria-label="Desbloquear conta"><i class="bi bi-unlock-fill"></i></button>
                                        <button form="<?= $form_usuario ?>" type="submit" name="resetar_senha" class="btn btn-warning" onclick="return confirm('Resetar senha para 123456?')" title="Resetar senha" aria-label="Resetar senha"><i class="bi bi-key"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <tr id="usuariosSemResultado" class="empty-results">
                            <td colspan="7" class="text-center text-muted py-5"><i class="bi bi-search me-2"></i>Nenhum usuário corresponde à busca.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const buscaUsuarios = document.getElementById('buscaUsuarios');
    const linhasUsuarios = Array.from(document.querySelectorAll('#listaUsuarios tr:not(#usuariosSemResultado)'));
    const avisoSemResultado = document.getElementById('usuariosSemResultado');

    buscaUsuarios.addEventListener('input', () => {
        const termo = buscaUsuarios.value.trim().toLocaleLowerCase('pt-BR');
        let encontrados = 0;

        linhasUsuarios.forEach((linha) => {
            const textoPesquisa = (linha.dataset.search || '') + ' ' + linha.textContent;
            const corresponde = textoPesquisa.toLocaleLowerCase('pt-BR').includes(termo);
            linha.hidden = !corresponde;
            encontrados += corresponde ? 1 : 0;
        });

        avisoSemResultado.style.display = encontrados === 0 ? 'table-row' : 'none';
    });
</script>
</body>
</html>