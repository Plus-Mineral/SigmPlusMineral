<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id_logado = $_SESSION['usuario_id'] ?? null;
if (!$id_logado) { die("Erro: Sessão inválida."); }

$sql_user = "SELECT matricula, nome_completo, setor FROM usuarios WHERE id = ?";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("i", $id_logado);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
if (!$usuario) { die("Erro: Dados não encontrados."); }

$matricula = $usuario['matricula'];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['registrar_ss'])) {
    $setor = $_POST['setor'];
    $equipamento = $_POST['equipamento'];
    $descricao = $_POST['descricao'];
    $prioridade = $_POST['prioridade'];
    
    $ano = date('Y');
    $res = $conn->query("SELECT COUNT(id) as total FROM manutencao_solicitacoes WHERE YEAR(data_solicitacao) = $ano");
    $row = $res->fetch_assoc();
    $sequencial = str_pad($row['total'] + 1, 3, '0', STR_PAD_LEFT);
    $numero_controle = "SS-{$ano}-{$sequencial}";

    $sql_ins = "INSERT INTO manutencao_solicitacoes (numero_controle, matricula_solicitante, setor, equipamento, descricao_defeito, prioridade, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'Pendente')";
    $stmt_ins = $conn->prepare($sql_ins);
    $stmt_ins->bind_param("ssssss", $numero_controle, $matricula, $setor, $equipamento, $descricao, $prioridade);
    
    if ($stmt_ins->execute()) {
        $mensagem = "Solicitação enviada com sucesso! <br> Nº Controle: <strong class='badge bg-light text-dark'>$numero_controle</strong>";
    } else {
        $erro = "Erro ao gravar: " . $conn->error;
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitação de Serviço | SIGM Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --plus-verde: #004d4d;
            --plus-dourado: #c5a059;
            --plus-fundo: #f4f7f6;
        }

        body { background: var(--plus-fundo); font-family: 'Segoe UI', Tahoma, sans-serif; padding-top: 30px; }

        .form-ss { 
            max-width: 600px; 
            background: #fff; 
            margin: 0 auto 50px; 
            border-radius: 12px; 
            box-shadow: 0 15px 35px rgba(0,0,0,0.1); 
            overflow: hidden; 
            border-top: 5px solid var(--plus-dourado); 
        }

        .header-logos { 
            padding: 20px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            background: #fff;
            border-bottom: 1px solid #eee;
        }

        .header-card { 
            background: var(--plus-verde); 
            color: white; 
            padding: 15px; 
            text-align: center; 
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .user-info-banner {
            background: #fafafa;
            border: 1px solid #eee;
            border-left: 4px solid var(--plus-verde);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .label-mini { font-size: 10px; font-weight: bold; color: #888; text-transform: uppercase; margin-bottom: 2px; }
        .label-value { color: var(--plus-verde); font-weight: 600; }

        .form-label { font-weight: 600; color: #444; font-size: 0.85rem; text-transform: uppercase; }
        
        .form-control, .form-select { 
            border-radius: 8px; 
            padding: 10px 15px; 
            border: 1px solid #ddd;
        }

        .form-control:focus { border-color: var(--plus-dourado); box-shadow: 0 0 0 0.25rem rgba(197, 160, 89, 0.25); }

        .btn-plus { 
            background: var(--plus-verde); 
            color: white; 
            border: none; 
            padding: 12px; 
            width: 100%; 
            border-radius: 8px; 
            font-weight: bold; 
            transition: all 0.3s;
        }

        .btn-plus:hover { background: #003636; color: var(--plus-dourado); }

        .nav-top { max-width: 600px; margin: 0 auto 15px; }
    </style>
</head>
<body>

<div class="nav-top">
    <a href="../dashboard.php" class="btn btn-sm btn-outline-dark border-0">
        <i class="bi bi-chevron-left"></i> Voltar ao Início
    </a>
</div>

<div class="form-ss">
    <div class="header-logos">
        <img src="../img/logo_itaminas.png" height="35" alt="Itaminas">
        <img src="../img/logo_plus.png" height="45" alt="Plus Mineral">
    </div>

    <div class="header-card">
        <h5 class="mb-0 fw-bold"><i class="bi bi-tools me-2"></i> Ordem de Serviço (SS)</h5>
    </div>

    <div class="p-4">
        <div class="user-info-banner d-flex justify-content-between">
            <div>
                <div class="label-mini">Solicitante</div>
                <div class="label-value"><?= mb_strtoupper($usuario['nome_completo']) ?></div>
            </div>
            <div class="text-end">
                <div class="label-mini">Matrícula</div>
                <div class="label-value"><?= $usuario['matricula'] ?></div>
            </div>
        </div>

        <?php if(isset($mensagem)): ?>
            <div class="alert alert-success border-0 shadow-sm mb-4">
                <i class="bi bi-check-circle-fill me-2"></i> <?= $mensagem ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="registrar_ss" value="1">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Setor / Área</label>
                    <input type="text" name="setor" class="form-control" placeholder="Ex: Mina, Usina..." required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Prioridade</label>
                    <select name="prioridade" class="form-select">
                        <option value="Baixa">Baixa</option>
                        <option value="Média" selected>Média</option>
                        <option value="Alta">Alta</option>
                        <option value="Urgente">Urgente</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Equipamento / TAG</label>
                <input type="text" name="equipamento" class="form-control" placeholder="Ex: Caminhão-01, Britador-A..." required>
            </div>

            <div class="mb-4">
                <label class="form-label">Descrição do Defeito</label>
                <textarea name="descricao" class="form-control" rows="4" placeholder="Descreva o problema detalhadamente..." required></textarea>
            </div>

            <button type="submit" class="btn-plus">
                <i class="bi bi-send-check me-2"></i> ENVIAR SOLICITAÇÃO
            </button>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>