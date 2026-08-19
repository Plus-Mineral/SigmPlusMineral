<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
checkPageAccess($acesso_master);

// Lógica de processamento de formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Requisição inválida. Atualize a página e tente novamente.";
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

            if ($id && $id > 0 && !empty($nome) && !empty($funcao) && !empty($status)) {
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

$usuarios = $conn->query("SELECT * FROM usuarios ORDER BY nome_completo ASC");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Master Panel - Developer</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .is-blocked { background-color: #fff5f5; }
        .badge-security { font-size: 0.7rem; }
    </style>
</head>
<body class="bg-light">
<div class="container-fluid py-4">
    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-shield-lock"></i> Gestão Mestre de Usuários</h5>
            <a href="../dashboard.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>
        <div class="card-body">
            <?php if(isset($sucesso)) echo "<div class='alert alert-success alert-dismissible fade show'>$sucesso <button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>"; ?>
            <?php if(isset($erro)) echo "<div class='alert alert-danger alert-dismissible fade show'>$erro <button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>"; ?>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-secondary">
                        <tr>
                            <th>ID/Matr.</th>
                            <th>Nome</th>
                            <th>Cargo/Função</th>
                            <th>Status</th>
                            <th>Segurança</th>
                            <th>Datas (Adm/Dem)</th>
                            <th class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($u = $usuarios->fetch_assoc()): 
                            $bloqueado = ($u['status_bloqueio'] !== 'ativo' || $u['status_conta'] === 'Inativo');
                        ?>
                        <tr class="<?= $bloqueado ? 'is-blocked' : '' ?>">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <td class="small fw-bold text-muted">#<?= $u['id'] ?> | <?= $u['matricula'] ?></td>
                                <td><input type="text" name="nome" class="form-control form-control-sm" value="<?= $u['nome_completo'] ?>"></td>
                                <td>
                                    <select name="funcao" class="form-select form-select-sm">
                                        <?php 
                                        $cargos_adm = $conn->query("SELECT nome FROM cargos WHERE ativo = 1 ORDER BY nome");
                                        while ($c_adm = $cargos_adm->fetch_assoc()): 
                                            $c = $c_adm['nome'];
                                            $selected = ($u['funcao'] == $c) ? 'selected' : '';
                                        ?>
                                            <option value="<?= htmlspecialchars($c) ?>" <?= $selected ?>><?= htmlspecialchars($c) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </td>
                                <td>
                                    <select name="status" class="form-select form-select-sm <?= $u['status_conta'] == 'Inativo' ? 'text-danger' : 'text-success' ?>">
                                        <option value="Ativo" <?= $u['status_conta']=='Ativo'?'selected':'' ?>>Ativo</option>
                                        <option value="Inativo" <?= $u['status_conta']=='Inativo'?'selected':'' ?>>Inativo</option>
                                    </select>
                                </td>
                                <td>
                                    <?php if($u['status_bloqueio'] == 'administrativo'): ?>
                                        <span class="badge bg-danger badge-security">BLOQUEIO ADM</span>
                                    <?php elseif($u['tentativas_erradas'] > 0): ?>
                                        <span class="badge bg-warning text-dark badge-security">Tentativas: <?= $u['tentativas_erradas'] ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border badge-security">Limpo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <input type="date" name="data_adm" class="form-control form-control-sm" value="<?= $u['data_contratacao'] ?>">
                                        <input type="date" name="data_dem" class="form-control form-control-sm" value="<?= $u['data_desligamento'] ?>">
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group">
                                        <button type="submit" name="atualizar" class="btn btn-success btn-sm" title="Salvar Alterações"><i class="bi bi-check-lg"></i></button>
                                        
                                        <button type="submit" name="desbloquear" class="btn btn-info btn-sm text-white" title="Desbloquear Conta e Resetar Tentativas">
                                            <i class="bi bi-unlock-fill"></i>
                                        </button>

                                        <button type="submit" name="resetar_senha" class="btn btn-warning btn-sm" onclick="return confirm('Resetar senha para 123456?')" title="Resetar Senha"><i class="bi bi-key"></i></button>
                                    </div>
                                </td>
                            </form>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>