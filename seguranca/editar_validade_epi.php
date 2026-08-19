<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$movimentacaoId = isset($_REQUEST['movimentacao_id']) ? (int) $_REQUEST['movimentacao_id'] : 0;
$matricula = $_REQUEST['matricula'] ?? '';
$errors = [];
$success = null;
$registro = null;

if ($movimentacaoId <= 0) {
    $errors[] = 'ID de movimentação inválido.';
}

$check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
if (!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $novaData = trim($_POST['data_validade_epi'] ?? '');
    if ($novaData !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $novaData)) {
        $errors[] = 'Informe a data no formato YYYY-MM-DD.';
    } else {
        $dataValue = $novaData !== '' ? $novaData : null;
        $stmt = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_validade_epi = ? WHERE id = ? LIMIT 1");
        $stmt->bind_param('si', $dataValue, $movimentacaoId);
        if ($stmt->execute()) {
            $success = 'Validade do EPI atualizada com sucesso.';
        } else {
            $errors[] = 'Falha ao atualizar o registro: ' . $conn->error;
        }
    }
}

if (empty($errors)) {
    $sql = "SELECT m.id, m.usuario_matricula, m.data_movimentacao, m.data_previsao_devolucao, m.data_validade_epi,
                   p.nome AS produto_nome, p.codigo_ca, p.local_setor
            FROM almoxarifado_movimentacao m
            LEFT JOIN almoxarifado_produtos p ON m.produto_id = p.id
            WHERE m.id = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $movimentacaoId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $registro = $resultado->fetch_assoc();
    if (!$registro) {
        $errors[] = 'Movimentação de EPI não encontrada.';
    }
}

function formatDate($date) {
    return $date ? date('d/m/Y', strtotime($date)) : 'Não informado';
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Validade de EPI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
</head>
<body style="background:#f4f7f6;">
<div class="container py-4">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="bi bi-pencil-square"></i> Editar Validade de EPI</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <?php if ($registro): ?>
                <dl class="row mb-4">
                    <dt class="col-sm-4">Colaborador</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($registro['usuario_matricula']) ?></dd>

                    <dt class="col-sm-4">Produto / EPI</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($registro['produto_nome'] ?? 'N/A') ?></dd>

                    <dt class="col-sm-4">CA</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($registro['codigo_ca'] ?? 'N/A') ?></dd>

                    <dt class="col-sm-4">Setor</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($registro['local_setor'] ?? 'N/A') ?></dd>

                    <dt class="col-sm-4">Data de movimentação</dt>
                    <dd class="col-sm-8"><?= formatDate($registro['data_movimentacao']) ?></dd>

                    <dt class="col-sm-4">Validade atual do EPI</dt>
                    <dd class="col-sm-8"><?= formatDate($registro['data_validade_epi'] ?? $registro['data_previsao_devolucao']) ?></dd>
                </dl>

                <form method="post" class="row g-3">
                    <input type="hidden" name="movimentacao_id" value="<?= htmlspecialchars($movimentacaoId) ?>">
                    <input type="hidden" name="matricula" value="<?= htmlspecialchars($matricula) ?>">

                    <div class="col-md-6">
                        <label class="form-label">Nova validade do EPI</label>
                        <input type="date" name="data_validade_epi" class="form-control" value="<?= htmlspecialchars($registro['data_validade_epi'] ?? '') ?>">
                        <div class="form-text">Deixe em branco para remover a data de validade manual.</div>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Observação</label>
                        <textarea name="comentario" class="form-control" rows="3" placeholder="Opcional"></textarea>
                    </div>

                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-success">Salvar validade</button>
                        <a href="javascript:history.back()" class="btn btn-secondary">Voltar</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
