<?php
session_start();
require_once(__DIR__ . '/../cfg/config.php');

if (!isset($_SESSION['usuario_id']) && !isset($_SESSION['id'])) {
    header("Location: login.php");
    exit;
}

$id_usuario = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$msg = "";

$query = "SELECT matricula, nome_completo, email, telefone, pergunta_secreta, token_autenticacao, senha, senha_assinatura, assinatura_imagem, foto_perfil FROM usuarios WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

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

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['atualizar_perfil'])) {
    $email             = $_POST['email'] ?? $usuario['email']; 
    $telefone          = $_POST['telefone'] ?? '';
    $pergunta_secreta  = $_POST['pergunta_secreta'] ?? $usuario['pergunta_secreta'];
    $senha_atual       = $_POST['senha_atual'] ?? '';
    $nova_senha        = $_POST['nova_senha'] ?? '';
    $pin_atual         = $_POST['pin_atual'] ?? '';
    $novo_pin          = $_POST['senha_assinatura'] ?? '';
    $assinatura_base64 = $_POST['assinatura_base64'] ?? '';
    $limpar_assinatura = isset($_POST['limpar_assinatura_flag']);

    $erro = false;
    $sql_parts = ["email = ?", "telefone = ?", "pergunta_secreta = ?"];
    $params = [$email, $telefone, $pergunta_secreta];
    $types = "sss";

    if (!empty($nova_senha)) {
        if (password_verify($senha_atual, $usuario['senha'])) {
            $sql_parts[] = "senha = ?";
            $params[] = password_hash($nova_senha, PASSWORD_DEFAULT);
            $types .= "s";
        } else {
            $msg = "<div class='alert alert-danger'>Senha atual incorreta.</div>";
            $erro = true;
        }
    }

    if (!empty($novo_pin)) {
        $hasExistingPin = isset($usuario['senha_assinatura']) && $usuario['senha_assinatura'] !== '';

        if (!$hasExistingPin) {
            $sql_parts[] = "senha_assinatura = ?";
            $params[] = password_hash($novo_pin, PASSWORD_DEFAULT);
            $types .= "s";
        } elseif (!empty($pin_atual) && password_verify($pin_atual, $usuario['senha_assinatura'])) {
            $sql_parts[] = "senha_assinatura = ?";
            $params[] = password_hash($novo_pin, PASSWORD_DEFAULT);
            $types .= "s";
        } else {
            $msg = "<div class='alert alert-danger'>PIN atual incorreto.</div>";
            $erro = true;
        }
    }

    if (isset($_FILES['foto_3x4']) && $_FILES['foto_3x4']['error'] === 0) {
        $ext = pathinfo($_FILES['foto_3x4']['name'], PATHINFO_EXTENSION);
        $nome_foto = "foto_" . $usuario['matricula'] . "_" . time() . "." . $ext;
        if (move_uploaded_file($_FILES['foto_3x4']['tmp_name'], "img/" . $nome_foto)) {
            $sql_parts[] = "foto_perfil = ?";
            $params[] = $nome_foto;
            $types .= "s";
        }
    }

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
            header("Location: perfil.php?atualizado=1");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil | Sigma System</title>
    <link rel="icon" type="image/png" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <style>
        :root {
            --ore: #C8A96E;
            --ore-dk: #A07840;
            --ink: #0D1117;
            --slate: #1A2233;
            --steel: #263248;
            --mist: #8899AA;
            --white: #F0F4F8;
        }

        body { background-color: var(--ink); color: var(--white); font-family: 'Barlow', sans-serif; }

        /* Painéis Sigma */
        .sig-panel { background: var(--slate); border: 1px solid var(--steel); border-radius: 4px; overflow: hidden; margin-bottom: 2rem; }
        .sig-panel-header { background: rgba(0,0,0,0.2); padding: 1rem 1.5rem; border-bottom: 1px solid var(--steel); display: flex; align-items: center; }
        .sig-panel-title { font-family: 'Barlow Condensed', sans-serif; color: var(--ore); font-size: 1.2rem; text-transform: uppercase; letter-spacing: 1px; margin: 0; }

        /* Alerta de Assinaturas */
        .sig-alert-box { background: rgba(217, 79, 79, 0.1); border-left: 4px solid #D94F4F; margin-bottom: 1.5rem; }
        
        /* Formulários */
        .form-label { color: var(--mist); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .form-name { background: rgba(0,0,0,0.2); border: 1px solid var(--steel); color: var(--white); border-radius: 2px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; max-width 30px; width: 100%;}
        .form-control, .form-select { background: rgba(0,0,0,0.2); border: 1px solid var(--steel); color: var(--white); border-radius: 2px; }
        .form-control:focus { background: rgba(0,0,0,0.3); border-color: var(--ore); color: var(--white); box-shadow: none; }
        
        /* Foto de Perfil */
        .profile-pic-container { position: relative; width: 130px; height: 170px; margin: 0 auto; border: 2px solid var(--steel); padding: 5px; background: var(--ink); }
        .profile-pic-container img { width: 100%; height: 100%; object-fit: cover; }
        .btn-camera { position: absolute; bottom: -10px; right: -10px; background: var(--ore); color: var(--ink); border: none; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; transition: 0.3s; cursor: pointer; }
        .btn-camera:hover { background: var(--ore-dk); }

        /* Assinatura */
        .sig-canvas-wrapper { background: #fff; border-radius: 4px; border: 2px solid var(--steel); position: relative; }
        .sig-canvas-wrapper canvas { width: 100%; height: 200px; cursor: crosshair; }

        .btn-sigma { background: var(--ore); color: var(--ink); font-family: 'Barlow Condensed', sans-serif; font-weight: 700; text-transform: uppercase; border: none; padding: 0.8rem 2rem; border-radius: 2px; transition: 0.3s; width: 100%; }
        .btn-sigma:hover { background: var(--ore-dk); transform: translateY(-2px); }
        
        .list-group-item { background: transparent; border-color: var(--steel); color: var(--white); }
        .text-ore { color: var(--ore) !important; }
        /* Customização específica para o Modal de Assinatura */
    .modal-sigma .modal-content {
        background-color: var(--slate);
        border: 2px solid var(--steel);
        border-top: 4px solid var(--ore); /* Detalhe dourado no topo */
        border-radius: 8px;
    }

    .pin-display {
        background: rgba(0, 0, 0, 0.4) !important;
        border: 1px solid var(--steel) !important;
        color: var(--ore) !important;
        font-family: 'Courier New', Courier, monospace;
        font-size: 2rem !important;
        letter-spacing: 15px !important;
        padding: 15px !important;
        transition: all 0.3s ease;
    }

    .pin-display:focus {
        border-color: var(--ore) !important;
        box-shadow: 0 0 15px rgba(200, 169, 110, 0.2) !important;
    }

    .icon-box-sigma {
        width: 80px;
        height: 80px;
        background: rgba(200, 169, 110, 0.1);
        border: 1px solid rgba(200, 169, 110, 0.3);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 1.5rem;
    }

    .btn-cancel-sigma {
        color: var(--mist);
        text-decoration: none;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 600;
    }

    .btn-cancel-sigma:hover {
        color: #ef5350;
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="py-5">

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-7">
            
            <div id="msg-container"><?= $msg ?></div>

            <?php if (!empty($_GET['atualizado']) && $_GET['atualizado'] == '1'): ?>
            <div class="alert alert-success animate__animated animate__fadeIn">Dados atualizados com sucesso!</div>
            <?php endif; ?>
            <?php if ($res_pendentes->num_rows > 0): ?>
            <div class="sig-panel sig-alert-box animate__animated animate__shakeX">
                <div class="sig-panel-header" style="border-bottom-color: rgba(217, 79, 79, 0.2)">
                    <h6 class="sig-panel-title" style="color: #ef5350"><i class="bi bi-pen-fill me-2"></i>Assinaturas Pendentes</h6>
                </div>
                <div class="list-group list-group-flush">
                    <?php while($item = $res_pendentes->fetch_assoc()): ?>
                    <div class="list-group-item d-flex flex-column flex-md-row justify-content-between align-items-md-center p-3 gap-3">
                        <div>
                            <span class="d-block fw-bold text-white">
                                <i class="bi bi-box-seam text-ore me-1"></i> <?= $item['nome'] ?>
                            </span>
                            <small class="text-mist">
                                Qtd: <?= $item['quantidade'] ?> | Recebido em: <?= date('d/m/Y', strtotime($item['data_movimento'])) ?>
                            </small>
                        </div>
                        <button class="btn btn-sm btn-outline-light rounded-pill px-3" 
                                onclick="abrirModalAssinatura(<?= $item['id'] ?>, '<?= addslashes($item['nome']) ?>')">
                            ASSINAR AGORA
                        </button>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="sig-panel animate__animated animate__fadeInUp">
                <div class="sig-panel-header">
                    <h5 class="sig-panel-title"><i class="bi bi-person-badge me-2"></i>Configurações de Perfil</h5>
                </div>
                
                <div class="card-body p-4">
                    <form method="POST" enctype="multipart/form-data" id="formPerfil">
                        <input type="hidden" name="atualizar_perfil" value="1">

                        <div class="text-center mb-5">
                            <div class="profile-pic-container shadow-lg">
                                <img src="<?= !empty($usuario['foto_perfil']) ? 'img/'.$usuario['foto_perfil'] : 'https://via.placeholder.com/150x200?text=3x4' ?>" id="preview_foto">
                                <label for="foto_3x4" class="btn-camera">
                                    <i class="bi bi-camera-fill"></i>
                                </label>
                            </div>
                            <input type="file" name="foto_3x4" id="foto_3x4" class="d-none" accept="image/*">
                            <p class="text-mist small mt-3">FOTO OFICIAL PARA CRACHÁ (3x4)</p>
                        </div>

                        <div class="row g-4">
                            <div class="col-12">
                                <label class="form-label">Nome Completo (Identificação)</label>
                                <input type="text" class="form-name" value="<?= $usuario['nome_completo'] ?>" disabled>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">E-mail de Acesso</label>
                                <input type="email" name="email" class="form-control" value="<?= $usuario['email'] ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Telefone / WhatsApp</label>
                                <input type="text" name="telefone" id="telefone" class="form-control" value="<?= $usuario['telefone'] ?>" required>
                            </div>

                            <div class="col-12 mt-5">
                                <h6 class="text-ore border-bottom border-secondary pb-2 mb-3 small fw-bold">ALTERAÇÃO DE SENHA</h6>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Senha Atual</label>
                                        <input type="password" name="senha_atual" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Nova Senha</label>
                                        <input type="password" name="nova_senha" class="form-control">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 mt-5">
                                <h6 class="text-success border-bottom border-secondary pb-2 mb-3 small fw-bold">AUTENTICAÇÃO DIGITAL & PIN</h6>
                                <div class="row g-3 mb-4">
                                    <?php if(!empty($usuario['senha_assinatura'])): ?>
                                    <div class="col-md-6">
                                        <label class="form-label">PIN Atual</label>
                                        <input type="password" name="pin_atual" class="form-control border-success" placeholder="****">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Novo PIN</label>
                                        <input type="password" name="senha_assinatura" class="form-control border-success" maxlength="10">
                                    </div>
                                    <?php else: ?>
                                    <div class="col-12">
                                        <label class="form-label">Cadastrar Novo PIN</label>
                                        <input type="password" name="senha_assinatura" class="form-control border-success" maxlength="10" placeholder="Digite um PIN para ativar a autenticação">
                                        <div class="form-text text-muted">Nenhum PIN atual está cadastrado. Preencha apenas o novo PIN.</div>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <label class="form-label">Assinatura Manuscrita</label>
                                <?php if (!empty($usuario['assinatura_imagem'])): ?>
                                    <div class="bg-white border rounded p-3 text-center position-relative">
                                        <img src="<?= $usuario['assinatura_imagem'] ?>" style="max-height: 80px; filter: grayscale(1);">
                                        <div class="mt-2">
                                            <button type="submit" name="limpar_assinatura_flag" class="btn btn-sm btn-link text-danger text-decoration-none">
                                                <i class="bi bi-trash me-1"></i>Remover e Assinar Novamente
                                            </button>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="sig-canvas-wrapper">
                                        <canvas id="signature-pad"></canvas>
                                        <button type="button" class="btn btn-sm btn-dark position-absolute top-0 end-0 m-2" onclick="clearSignature()">
                                            LIMPAR
                                        </button>
                                    </div>
                                    <input type="hidden" name="assinatura_base64" id="assinatura_base64">
                                <?php endif; ?>
                            </div>

                            <div class="col-12 mt-5">
                                <button type="submit" class="btn-sigma">SALVAR ALTERAÇÕES</button>
                                <div class="text-center mt-3">
                                    <a href="../dashboard.php" class="text-mist small text-decoration-none hover-ore">
                                        <i class="bi bi-arrow-left me-1"></i> Voltar ao Painel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade modal-sigma" id="modalAssinarItem" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="processar_assinatura.php" method="POST" class="modal-content shadow-lg">
            <div class="modal-body p-5 text-center">
                <input type="hidden" name="movimentacao_id" id="mov_id_input">
                
                <div class="icon-box-sigma animate__animated animate__pulse animate__infinite">
                    <i class="bi bi-shield-lock-fill text-ore fs-1"></i>
                </div>

                <h4 class="text-white fw-bold mb-1" id="nome_item_display" style="font-family: 'Barlow Condensed', sans-serif; letter-spacing: 1px;">--</h4>
                <p class="text-mist mb-4 small">VALIDAÇÃO DE DOCUMENTO DIGITAL</p>
                
                <div class="mb-4">
                    <label class="form-label d-block text-ore mb-3" style="font-size: 0.7rem; opacity: 0.8;">INSIRA SEU PIN DE SEGURANÇA</label>
                    <input type="password" 
                           name="pin_assinatura" 
                           id="pin_assinatura" 
                           class="form-control pin-display text-center" 
                           placeholder="****" 
                           maxlength="6" 
                           required 
                           autocomplete="off">
                </div>

                <div class="d-grid gap-3">
                    <button type="submit" class="btn-sigma py-3">
                        <i class="bi bi-check2-circle me-2"></i>AUTENTICAR E RECEBER
                    </button>
                    
                    <button type="button" class="btn btn-link btn-cancel-sigma" data-bs-dismiss="modal">
                        Cancelar Operação
                    </button>
                </div>

                <div class="mt-4 pt-3 border-top border-secondary" style="opacity: 0.3;">
                    <small class="text-mist" style="font-size: 0.6rem;">ESTA OPERAÇÃO SERÁ REGISTRADA COM SEU TOKEN DE ACESSO</small>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Máscara Telefone
document.getElementById('telefone').addEventListener('input', e => {
    let x = e.target.value.replace(/\D/g, '').match(/(\d{0,2})(\d{0,5})(\d{0,4})/);
    e.target.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : '');
});

// Preview Foto
document.getElementById('foto_3x4').onchange = function(evt) {
    const [file] = this.files;
    if (file) document.getElementById('preview_foto').src = URL.createObjectURL(file);
};

function abrirModalAssinatura(id, nome) {
    document.getElementById('mov_id_input').value = id;
    document.getElementById('nome_item_display').innerText = nome;
    new bootstrap.Modal(document.getElementById('modalAssinarItem')).show();
}

// Lógica Signature Pad
const canvas = document.querySelector("canvas");
if(canvas) {
    const signaturePad = new SignaturePad(canvas);
    function resizeCanvas() {
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext("2d").scale(ratio, ratio);
        signaturePad.clear();
    }
    window.onresize = resizeCanvas;
    resizeCanvas();

    function clearSignature() { signaturePad.clear(); }

    document.getElementById("formPerfil").onsubmit = function() {
        if (!signaturePad.isEmpty()) {
            document.getElementById('assinatura_base64').value = signaturePad.toDataURL();
        }
    };
}
</script>
</body>
</html>