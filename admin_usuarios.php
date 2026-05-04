<?php
require_once('auth.php');
checkPageAccess($acesso_master);
require_once(__DIR__ . '/../config.php');

// SEGURANÇA MÁXIMA: Só Developer entra
//if ($_SESSION['funcao'] !== 'Developer') {
//    header("Location: dashboard.php?erro=acesso_negado");
//    exit();
//}

// Lógica de Reset de Senha
if (isset($_POST['resetar_senha'])) {
    $id = $_POST['id'];
    // Senha padrão: 123456
    $nova_senha = password_hash('123456', PASSWORD_DEFAULT);
    
    // Além de resetar a senha, limpamos a pergunta/resposta secreta 
    // para forçar o usuário a configurar novamente por segurança.
    $sql = "UPDATE usuarios SET senha=?, pergunta_secreta=NULL, resposta_secreta=NULL WHERE id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $nova_senha, $id);
    
    if ($stmt->execute()) {
        $sucesso = "Senha do usuário resetada para: 123456";
    }
}

// Lógica de Atualização de Dados (Nome, Cargo, Status)
if (isset($_POST['atualizar'])) {
    $id = $_POST['id'];
    $nome = $_POST['nome'];
    $funcao = $_POST['funcao'];
    $status = $_POST['status'];
    $data_adm = $_POST['data_adm'];
    $data_dem = !empty($_POST['data_dem']) ? $_POST['data_dem'] : null;

    $sql = "UPDATE usuarios SET nome_completo=?, funcao=?, status_conta=?, data_contratacao=?, data_desligamento=? WHERE id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssssi", $nome, $funcao, $status, $data_adm, $data_dem, $id);
    
    if ($stmt->execute()) {
        $sucesso = "Dados atualizados com sucesso!";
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
</head>
<body class="bg-light">
<div class="container-fluid py-4">
    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-shield-lock"></i> Gestão Mestre de Usuários</h5>
            <a href="dashboard.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>
        <div class="card-body">
            <?php if(isset($sucesso)) echo "<div class='alert alert-success alert-dismissible fade show'>$sucesso <button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>"; ?>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-secondary">
                        <tr>
                            <th>ID/Matr.</th>
                            <th>Nome</th>
                            <th>Cargo/Função</th>
                            <th>Status</th>
                            <th>Datas (Adm/Dem)</th>
                            <th class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($u = $usuarios->fetch_assoc()): ?>
                        <tr>
                            <form method="POST">
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <td class="small fw-bold text-muted">#<?= $u['id'] ?> | <?= $u['matricula'] ?></td>
                                <td><input type="text" name="nome" class="form-control form-control-sm" value="<?= $u['nome_completo'] ?>"></td>
                                <td>
                                    <select name="funcao" class="form-select form-select-sm">
                                        <?php 
                                        $cargos = ['Gestor de Contrato', 'Diretor', 'Engenheiro de Segurança do Trabalho', 'Cordenador Administrativo', 'Engenheiro Mecânico', 'Auxiliar Administrativo', 'Técnico Mecânico', 'Analista de Qualidade', 'Analista de Sistemas', 'Analista de Facilities', 'Supervisor de Produção', 'Controlador de Sala', 'Líder de Produção', 'Operador de Produção', 'Eletricista', 'Almoxarife', 'Mêcanico', 'Consultor de Engenharia', 'Developer'];
                                        foreach($cargos as $c) echo "<option value='$c' ".($u['funcao']==$c?'selected':'').">$c</option>";
                                        ?>
                                    </select>
                                </td>
                                <td>
                                    <select name="status" class="form-select form-select-sm <?= $u['status_conta'] == 'Inativo' ? 'text-danger' : 'text-success' ?>">
                                        <option value="Ativo" <?= $u['status_conta']=='Ativo'?'selected':'' ?>>Ativo</option>
                                        <option value="Inativo" <?= $u['status_conta']=='Inativo'?'selected':'' ?>>Inativo</option>
                                    </select>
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