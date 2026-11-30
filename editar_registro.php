<?php
require_once('auth.php'); // Certifique-se que este arquivo faz o session_start()
require_once(__DIR__ . '/cfg/config.php');

// 1. VALIDAÇÃO DE ACESSO (Usando 'funcao' que é o que seu login grava)
// Buscamos 'funcao'. Se não existir, tratamos como vazio.
$nivel_usuario = $_SESSION['funcao'] ?? '';

if (!in_array($nivel_usuario, $acesso_gerencial, true)) {
    // Redireciona de volta com uma mensagem de erro na URL
    header("Location: relatorios.php?erro=sem_permissao&funcao_detectada=" . urlencode($nivel_usuario));
    exit();
}

// ... restante do código de busca do ID e UPDATE ...

$id = $_GET['id'] ?? null;
$msg = "";

if (!$id) {
    header("Location: relatorios.php");
    exit();
}

// 2. BUSCAR DADOS ATUAIS
$stmt = $conn->prepare("SELECT * FROM producao_mineracao WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$dados = $stmt->get_result()->fetch_assoc();

if (!$dados) die("Registro não encontrado.");

$horariosPadraoTurno = in_array($dados['turno'], ['C', 'D'], true)
    ? ['inicio' => '20:00', 'fim' => '08:00']
    : ['inicio' => '08:00', 'fim' => '20:00'];
$hora_inicio_form = !empty($dados['hora_inicio_turno'])
    ? substr((string)$dados['hora_inicio_turno'], 0, 5)
    : $horariosPadraoTurno['inicio'];
$hora_fim_form = !empty($dados['hora_fim_turno'])
    ? substr((string)$dados['hora_fim_turno'], 0, 5)
    : $horariosPadraoTurno['fim'];

// 3. PROCESSAR ATUALIZAÇÃO
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    
    $entrada = $_POST['entrada_m3'];
    $conc = $_POST['concentrado_m3'];
    $rej = $_POST['rejeito_global_m3'];
    $hora_inicio_form = is_string($_POST['hora_inicio_turno'] ?? null) ? trim($_POST['hora_inicio_turno']) : '';
    $hora_fim_form = is_string($_POST['hora_fim_turno'] ?? null) ? trim($_POST['hora_fim_turno']) : '';
    $h_parada = $_POST['horas_parada_manutencao'];
    $motivo = $_POST['motivo_parada'];

    if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $hora_inicio_form) !== 1
        || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $hora_fim_form) !== 1) {
        $msg = "<div class='alert alert-danger'>Informe horários válidos para o início e o término do turno.</div>";
    } else {
        $inicioTurno = DateTimeImmutable::createFromFormat('!H:i', $hora_inicio_form);
        $fimTurno = DateTimeImmutable::createFromFormat('!H:i', $hora_fim_form);
        if ($fimTurno < $inicioTurno) {
            $fimTurno = $fimTurno->modify('+1 day');
        }
        $h_turno = ($fimTurno->getTimestamp() - $inicioTurno->getTimestamp()) / 3600;

        if ($h_turno <= 0) {
            $msg = "<div class='alert alert-danger'>O término do turno deve ser posterior ao início.</div>";
        } else {
            $sql_update = "UPDATE producao_mineracao SET
                           entrada_m3 = ?, concentrado_m3 = ?, rejeito_global_m3 = ?,
                           hora_inicio_turno = ?, hora_fim_turno = ?, horas_totais_turno = ?,
                           horas_parada_manutencao = ?, motivo_parada = ?
                           WHERE id = ?";

            $up = $conn->prepare($sql_update);
            if ($up) {
                $up->bind_param("dddssddsi", $entrada, $conc, $rej, $hora_inicio_form, $hora_fim_form, $h_turno, $h_parada, $motivo, $id);
                if ($up->execute()) {
                    header("Location: relatorios.php?msg=sucesso");
                    exit();
                }
                $msg = "<div class='alert alert-danger'>Erro ao atualizar: " . htmlspecialchars($up->error) . "</div>";
            } else {
                $msg = "<div class='alert alert-danger'>Não foi possível preparar a atualização do registro.</div>";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Ajuste Técnico | SIGM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; }
        .card-edit { border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        .form-label { font-weight: bold; color: #495057; }
    </style>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="py-5">

<div class="container" style="max-width: 700px;">
    <div class="card card-edit">
        <div class="card-header bg-primary text-white p-4">
            <h5 class="mb-0"><i class="bi bi-pencil-square me-2"></i>Editar Registro de Produção</h5>
            <small class="opacity-75">ID do Registro: #<?= $id ?> | Data: <?= date('d/m/Y', strtotime($dados['data_registro'])) ?></small>
        </div>
        <div class="card-body p-4">
            <?= $msg ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Entrada (m³/h)</label>
                        <input type="number" step="0.01" name="entrada_m3" class="form-control" value="<?= $dados['entrada_m3'] ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Concentrado (m³/h)</label>
                        <input type="number" step="0.01" name="concentrado_m3" class="form-control" value="<?= $dados['concentrado_m3'] ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Rejeito (m³/h)</label>
                        <input type="number" step="0.01" name="rejeito_global_m3" class="form-control" value="<?= $dados['rejeito_global_m3'] ?>">
                    </div>

                    <div class="col-md-4 border-top mt-4 pt-3">
                        <label class="form-label text-primary">Início do turno</label>
                        <input type="time" name="hora_inicio_turno" class="form-control" value="<?= htmlspecialchars($hora_inicio_form) ?>" required>
                    </div>
                    <div class="col-md-4 border-top mt-4 pt-3">
                        <label class="form-label text-primary">Término do turno</label>
                        <input type="time" name="hora_fim_turno" class="form-control" value="<?= htmlspecialchars($hora_fim_form) ?>" required>
                    </div>
                    <div class="col-md-4 border-top mt-4 pt-3">
                        <label class="form-label text-danger">Horas Paradas (Manutenção)</label>
                        <input type="number" step="0.1" name="horas_parada_manutencao" class="form-control border-danger" value="<?= $dados['horas_parada_manutencao'] ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Motivo da Parada</label>
                        <textarea name="motivo_parada" class="form-control" rows="2"><?= $dados['motivo_parada'] ?></textarea>
                    </div>
                </div>

                <div class="d-flex gap-3 mt-5">
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">SALVAR ALTERAÇÕES</button>
                    <a href="relatorios.php" class="btn btn-outline-secondary w-100 py-2">CANCELAR</a>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>