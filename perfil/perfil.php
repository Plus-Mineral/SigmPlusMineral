<?php
session_start();
require_once(__DIR__ . '/../cfg/config.php');

if (!isset($_SESSION['usuario_id']) && !isset($_SESSION['id'])) {
    header("Location: login.php");
    exit;
}

$id_usuario = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$msg = "";

// 1. BUSCAR DADOS ATUALIZADOS DO USUÁRIO
// Adicionado 'senha' e 'foto_perfil' na query
$query = "SELECT matricula, nome_completo, email, telefone, pergunta_secreta, token_autenticacao, senha, senha_assinatura, assinatura_imagem, foto_perfil FROM usuarios WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

// 2. BUSCAR ENTREGAS PENDENTES (EPIs e Ferramentas)
$stmt_pendentes = $conn->prepare("
    SELECT m.id, p.nome, p.local_setor, m.quantidade, m.data_movimento 
    FROM almoxarifado_movimentacao m 
    JOIN almoxarifado_produtos p ON m.produto_id = p.id 
    WHERE m.usuario_matricula = ? 
    AND m.status_assinatura = 'pendente' 
    AND m.tipo = 'Saida'
");
$stmt_pendentes->bind_param("s", $usuario['matricula']);
$stmt_pendentes->execute();
$res_pendentes = $stmt_pendentes->get_result();

// 3. PROCESSAR ATUALIZAÇÃO
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['atualizar_perfil'])) {
    
    $email             = $_POST['email'] ?? $usuario['email']; 
    $telefone       = $_POST['telefone'] ?? '';
    $pergunta_secreta  = $_POST['pergunta_secreta'] ?? $usuario['pergunta_secreta'];
    $senha_atual       = $_POST['senha_atual'] ?? '';
    $nova_senha        = $_POST['nova_senha'] ?? '';
    $pin_atual         = $_POST['pin_atual'] ?? '';
    $novo_pin          = $_POST['senha_assinatura'] ?? '';
    $assinatura_base64 = $_POST['assinatura_base64'] ?? '';
    $limpar_assinatura = isset($_POST['limpar_assinatura_flag']);

    $erro = false;

    
    $sql_parts = ["email = ?", "pergunta_secreta = ?"];
    $params = [$email, $pergunta_secreta];
    $types = "ss";
    

    // Validação de Troca de Senha de Login
    if (!empty($nova_senha)) {
        if (password_verify($senha_atual, $usuario['senha'])) {
            $sql_parts[] = "senha = ?";
            $params[] = password_hash($nova_senha, PASSWORD_DEFAULT);
            $types .= "s";
        } else {
            $msg = "<div class='alert alert-danger'>Senha atual incorreta. A nova senha não foi salva.</div>";
            $erro = true;
        }
    }

    // Validação de Troca de PIN
    if (!empty($novo_pin)) {
        // Se já tem PIN, exige o atual. Se não tem, permite cadastrar.
        if (empty($usuario['senha_assinatura']) || password_verify($pin_atual, $usuario['senha_assinatura'])) {
            $sql_parts[] = "senha_assinatura = ?";
            $params[] = password_hash($novo_pin, PASSWORD_DEFAULT);
            $types .= "s";
        } else {
            $msg = "<div class='alert alert-danger'>PIN atual incorreta. O novo PIN não foi salvo.</div>";
            $erro = true;
        }
    }

    // Upload da Foto 3x4
    if (isset($_FILES['foto_3x4']) && $_FILES['foto_3x4']['error'] === 0) {
        $ext = pathinfo($_FILES['foto_3x4']['name'], PATHINFO_EXTENSION);
        $nome_foto = "foto_" . $usuario['matricula'] . "_" . time() . "." . $ext;
        $caminho_destino = "img/" . $nome_foto;

        if (move_uploaded_file($_FILES['foto_3x4']['tmp_name'], $caminho_destino)) {
            $sql_parts[] = "foto_perfil = ?";
            $params[] = $nome_foto;
            $types .= "s";
        }
    }

    // Assinatura (Cadastrar ou Limpar)
    if ($limpar_assinatura) {
        $sql_parts[] = "assinatura_imagem = NULL";
    } elseif (!empty($assinatura_base64)) {
        $sql_parts[] = "assinatura_imagem = ?";
        $params[] = $assinatura_base64;
        $types .= "s";
    }

    if (!$erro) {
        $sql = "UPDATE usuarios SET " . implode(", ", $sql_parts) . " WHERE id = ?";
        $params[] = $id_usuario;
        $types .= "i";

        $stmt_up = $conn->prepare($sql);
        $stmt_up->bind_param($types, ...$params);
        if ($stmt_up->execute()) {
            $msg = "<div class='alert alert-success fw-bold animate__animated animate__fadeIn'>Dados atualizados com sucesso!</div>";
            header("Refresh:1"); // Recarrega para atualizar imagens
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil - Sistema de Almoxarifado</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        .card { border-radius: 12px; }
        .btn-primary { border-radius: 8px; }
        .form-control:focus { box-shadow: none; border-color: #0d6efd; }
    </style>
</head>
<body class="bg-light py-4">

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            
            <?= $msg ?>

            <?php if ($res_pendentes->num_rows > 0): ?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-danger text-white py-3">
        <h6 class="mb-0 fw-bold"><i class="bi bi-pen-fill me-2"></i> VOCÊ TEM ASSINATURAS PENDENTES</h6>
    </div>
    <div class="list-group list-group-flush">
        <?php 
        
        while($item = $res_pendentes->fetch_assoc()): 
        ?>
        <div class="list-group-item d-flex justify-content-between align-items-center p-3">
            <div>
                <span class="d-block fw-bold text-dark">
                    <?php if(isset($item['local_setor']) && $item['local_setor'] == 'Ferramentas'): ?>
                        <i class="bi bi-tools text-primary me-1"></i>
                    <?php else: ?>
                        <i class="bi bi-shield-shaded text-success me-1"></i>
                    <?php endif; ?>
                    <?= $item['nome'] ?>
                </span>
                <small class="text-muted">
                    Setor: <?= $item['local_setor'] ?? 'Geral' ?> | 
                    Recebido em: <?= date('d/m/Y', strtotime($item['data_movimento'])) ?> | 
                    Qtd: <?= $item['quantidade'] ?>
                </small>
            </div>
            <button class="btn btn-dark btn-sm rounded-pill px-3 shadow-sm" 
                    onclick="abrirModalAssinatura(<?= $item['id'] ?>, '<?= addslashes($item['nome']) ?>')">
                Confirmar Recebimento
            </button>
        </div>
        <?php endwhile; ?>
    </div>
</div>
<?php endif; ?>

            <div class="card shadow-lg border-0">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="mb-0"><i class="bi bi-person-gear me-2"></i> Minha Conta & Segurança</h5>
                </div>
                <div class="card-body p-4">
                    <p class="text-muted small">Olá, <strong><?= $usuario['nome_completo'] ?></strong> (Matrícula: <?= $usuario['matricula'] ?>).</p>
                    <hr>

                    <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="atualizar_perfil" value="1">

    <div class="text-center mb-4">
        <div class="position-relative d-inline-block">
            <img src="<?= !empty($usuario['foto_perfil']) ? 'img/'.$usuario['foto_perfil'] : 'https://via.placeholder.com/150x200?text=3x4' ?>" 
                 class="img-thumbnail shadow-sm" style="width: 120px; height: 160px; object-fit: cover;">
            <label for="foto_3x4" class="btn btn-sm btn-primary position-absolute bottom-0 end-0 rounded-circle">
                <i class="bi bi-camera"></i>
            </label>
        </div>
        <input type="file" name="foto_3x4" id="foto_3x4" class="d-none" accept="image/*">
        <p class="small text-muted mt-2">Upload de Foto 3x4 (Crachá)</p>
    </div>
	
	<div class="mb-3">
                            <label class="form-label fw-bold small text-uppercase">E-mail de Acesso</label>
                            <input type="email" name="email" class="form-control" value="<?= $usuario['email'] ?>" required>
                        </div>
                        
                        <div class="col-md-6">
    <label class="form-label">Telefone / WhatsApp</label>
    <input type="text" name="telefone" class="form-control" placeholder="(00) 00000-0000" 
           value="<?= $usuario['telefone'] ?? '' ?>" required>
</div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase">Pergunta Secreta</label>
                                <select name="pergunta_secreta" class="form-select">
                                    <option <?= $usuario['pergunta_secreta'] == 'Qual a sua cidade natal?' ? 'selected' : '' ?>>Qual a sua cidade natal?</option>
                                    <option <?= $usuario['pergunta_secreta'] == 'Qual o nome do seu primeiro pet?' ? 'selected' : '' ?>>Qual o nome do seu primeiro pet?</option>
                                    <option <?= $usuario['pergunta_secreta'] == 'Seu carro favorito?' ? 'selected' : '' ?>>Seu carro favorito?</option>
                                </select>
                            </div>
                            <div class="col-md-6">
    <label class="form-label fw-bold small text-uppercase">Nova Resposta</label>
    <input type="password" name="resposta_secreta" class="form-control" 
           placeholder="<?= !empty($usuario['resposta_secreta']) ? '****** (Já cadastrada)' : 'Definir resposta' ?>">
</div>

    <div class="p-3 border rounded bg-white mb-4">
        <h6 class="fw-bold"><i class="bi bi-key"></i> Alterar Senha de Acesso</h6>
        <div class="row g-2">
            <div class="col-md-6">
    <label class="small fw-bold">Senha Atual</label>
    <input type="password" name="senha_atual" class="form-control form-control-sm" 
           placeholder="<?= !empty($usuario['senha']) ? '******' : '' ?>">
</div>
            <div class="col-md-6">
                <label class="small fw-bold">Nova Senha</label>
                <input type="password" name="nova_senha" class="form-control form-control-sm">
            </div>
        </div>
    </div>

    <div class="p-3 border rounded bg-light mb-4" style="border-left: 5px solid #198754 !important;">
        <h6 class="fw-bold text-success"><i class="bi bi-shield-lock-fill"></i> Autenticação & Assinatura Digital</h6>

        <div class="row g-2 mb-3">
            <?php if(!empty($usuario['senha_assinatura'])): ?>
            <div class="col-md-6">
                <label class="form-label fw-bold small">PIN ATUAL</label>
                <input type="password" name="pin_atual" class="form-control border-success">
            </div>
            <?php endif; ?>
            <div class="col-md-6">
                <label class="form-label fw-bold small"><?= empty($usuario['senha_assinatura']) ? 'CADASTRAR NOVO PIN' : 'NOVO PIN' ?></label>
                <input type="password" name="senha_assinatura" class="form-control border-success" maxlength="10">
            </div>
        </div>


        <label class="form-label fw-bold small text-uppercase">Assinatura Manuscrita</label>
        
        <?php if (!empty($usuario['assinatura_imagem'])): ?>
            <div class="bg-white border rounded p-3 text-center mb-2">
                <img src="<?= $usuario['assinatura_imagem'] ?>" style="max-height: 100px; max-width: 100%;">
                <div class="mt-2">
                    <button type="submit" name="limpar_assinatura_flag" value="1" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-trash"></i> Remover e Assinar Novamente
                    </button>
                </div>
            </div>
        <?php else: ?>
            <div class="border rounded bg-white" style="width: 100%; height: 200px; position: relative;">
                <canvas id="signature-pad" style="width: 100%; height: 100%; cursor: crosshair;"></canvas>
            </div>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 mt-1" onclick="clearSignature()">
                <i class="bi bi-eraser"></i> Limpar Painel
            </button>
            <input type="hidden" name="assinatura_base64" id="assinatura_base64">
        <?php endif; ?>
    </div>

    <div class="d-grid gap-2">
        <button type="submit" class="btn btn-primary py-2 fw-bold shadow-sm">SALVAR CONFIGURAÇÕES</button>
		<a href="dashboard.php" class="btn btn-link text-muted text-decoration-none small">Voltar ao Início</a>
    </div>
</form>

                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalAssinarItem" data-bs-backdrop="static" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="processar_assinatura.php" method="POST" class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white border-0">
                <h6 class="modal-title fw-bold small text-uppercase">Autenticação de Documento Interno</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="movimentacao_id" id="mov_id_input">
                <div class="text-center mb-4">
                    <div class="bg-success-subtle text-success rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 70px; height: 70px;">
                        <i class="bi bi-shield-lock-fill fs-1"></i>
                    </div>
                    <h5 class="fw-bold mb-1" id="nome_item_display">--</h5>
                    <p class="text-muted small">Ao confirmar, você declara ter recebido o item acima em conformidade com as normas de segurança.</p>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-center d-block text-uppercase">Digite seu PIN de Assinatura</label>
                    <input type="password" name="pin_assinatura" id="pin_assinatura" class="form-control form-control-lg text-center fw-bold border-success" 
                           placeholder="****" maxlength="10" required style="letter-spacing: 8px; font-size: 1.5rem;">
                </div>
            </div>
            <div class="modal-footer border-0 p-3 bg-light">
                <button type="button" class="btn btn-secondary px-4 rounded-pill" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success px-5 fw-bold rounded-pill">ASSINAR AGORA</button>
            </div>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.querySelectorAll('input[name="telefone"], #edit_telefone').forEach(input => {
    input.addEventListener('input', e => {
        let x = e.target.value.replace(/\D/g, '').match(/(\d{0,2})(\d{0,5})(\d{0,4})/);
        e.target.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : '');
    });
});
</script>
<script>
function abrirModalAssinatura(id, nome) {
    document.getElementById('mov_id_input').value = id;
    document.getElementById('nome_item_display').innerText = nome;
    document.getElementById('pin_assinatura').value = '';
    new bootstrap.Modal(document.getElementById('modalAssinarItem')).show();
}
const canvas = document.querySelector("canvas");
    const signaturePad = new SignaturePad(canvas);

    // Ajusta o tamanho do canvas para não ficar serrilhado
    function resizeCanvas() {
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext("2d").scale(ratio, ratio);
        signaturePad.clear();
    }
    window.onresize = resizeCanvas;
    resizeCanvas();

    function clearSignature() {
        signaturePad.clear();
        document.getElementById('assinatura_base64').value = '';
    }

    // Antes de enviar o formulário, salva o desenho no input oculto
    document.querySelector("form").onsubmit = function() {
        if (!signaturePad.isEmpty()) {
            document.getElementById('assinatura_base64').value = signaturePad.toDataURL();
        }
    };
</script>

</body>
</html>