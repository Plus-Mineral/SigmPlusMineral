<?php
session_start();
require_once(__DIR__ . '/../cfg/config.php');

if (!isset($_SESSION['usuario_id']) && !isset($_SESSION['id'])) {
    header("Location: ../login.php");
    exit;
}

$id_usuario = $_SESSION['usuario_id'] ?? $_SESSION['id'];
$stmt_usuario = $conn->prepare("SELECT matricula, nome_completo FROM usuarios WHERE id = ?");
$stmt_usuario->bind_param("i", $id_usuario);
$stmt_usuario->execute();
$usuario = $stmt_usuario->get_result()->fetch_assoc();

if (!$usuario) {
    header("Location: ../login.php");
    exit;
}

$stmt_pendentes = $conn->prepare("
    SELECT m.id, p.nome, p.local_setor, m.quantidade, m.data_movimento
    FROM almoxarifado_movimentacao m
    JOIN almoxarifado_produtos p ON m.produto_id = p.id
    WHERE m.usuario_matricula = ?
      AND m.status_assinatura = 'pendente'
      AND m.tipo = 'Saida'
    ORDER BY m.data_movimento DESC
");
$stmt_pendentes->bind_param("s", $usuario['matricula']);
$stmt_pendentes->execute();
$res_pendentes = $stmt_pendentes->get_result();

$mensagens = [
    'sucesso_assinatura' => ['success', 'Assinatura registrada com sucesso.'],
    'pin_incorreto' => ['danger', 'PIN de assinatura incorreto. Tente novamente.'],
];
$mensagem = $mensagens[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assinatura de EPI | Sigma System</title>
    <link rel="icon" type="image/png" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="../css/style.css">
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
        .sig-panel { background: var(--slate); border: 1px solid var(--steel); border-radius: 4px; overflow: hidden; }
        .sig-panel-header { background: rgba(0,0,0,0.2); padding: 1rem 1.5rem; border-bottom: 1px solid var(--steel); }
        .sig-panel-title { font-family: 'Barlow Condensed', sans-serif; color: var(--ore); font-size: 1.2rem; text-transform: uppercase; letter-spacing: 1px; margin: 0; }
        .sig-alert-box { border-left: 4px solid #D94F4F; }
        .list-group-item { background: transparent; border-color: var(--steel); color: var(--white); }
        .text-ore { color: var(--ore) !important; }
        .text-mist { color: var(--mist) !important; }
        .btn-sigma { background: var(--ore); color: var(--ink); font-family: 'Barlow Condensed', sans-serif; font-weight: 700; text-transform: uppercase; border: none; padding: 0.65rem 1.5rem; border-radius: 2px; transition: 0.3s; }
        .btn-sigma:hover { background: var(--ore-dk); color: var(--ink); }
        .modal-sigma .modal-content { background-color: var(--slate); border: 2px solid var(--steel); border-top: 4px solid var(--ore); border-radius: 8px; }
        .pin-display { background: rgba(0,0,0,0.4) !important; border: 1px solid var(--steel) !important; color: var(--ore) !important; font-family: 'Courier New', Courier, monospace; font-size: 2rem !important; letter-spacing: 15px !important; padding: 15px !important; }
        .pin-display:focus { border-color: var(--ore) !important; box-shadow: 0 0 15px rgba(200,169,110,0.2) !important; }
        .icon-box-sigma { width: 80px; height: 80px; background: rgba(200,169,110,0.1); border: 1px solid rgba(200,169,110,0.3); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem; }
        .btn-cancel-sigma { color: var(--mist); text-decoration: none; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; }
        .btn-cancel-sigma:hover { color: #ef5350; }
    </style>
</head>
<body class="py-5">
<main class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-7">
            <header class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
                <div>
                    <h1 class="h3 text-white mb-1">Assinatura de EPI</h1>
                    <p class="text-mist mb-0"><?= htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <a href="../dashboard.php" class="text-mist small text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i> Voltar ao Painel
                </a>
            </header>

            <?php if ($mensagem): ?>
                <div class="alert alert-<?= htmlspecialchars($mensagem[0], ENT_QUOTES, 'UTF-8') ?> animate__animated animate__fadeIn" role="alert">
                    <?= htmlspecialchars($mensagem[1], ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($res_pendentes->num_rows > 0): ?>
                <section class="sig-panel sig-alert-box animate__animated animate__fadeInUp">
                    <div class="sig-panel-header">
                        <h2 class="sig-panel-title"><i class="bi bi-pen-fill me-2"></i>Assinaturas Pendentes</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php while ($item = $res_pendentes->fetch_assoc()): ?>
                            <div class="list-group-item d-flex flex-column flex-md-row justify-content-between align-items-md-center p-3 gap-3">
                                <div>
                                    <span class="d-block fw-bold text-white">
                                        <i class="bi bi-box-seam text-ore me-1"></i>
                                        <?= htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <small class="text-mist">
                                        Qtd: <?= htmlspecialchars((string)$item['quantidade'], ENT_QUOTES, 'UTF-8') ?>
                                        | Recebido em: <?= date('d/m/Y', strtotime($item['data_movimento'])) ?>
                                        <?php if (!empty($item['local_setor'])): ?>
                                            | Setor: <?= htmlspecialchars($item['local_setor'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3 js-assinar-item"
                                        data-id="<?= (int)$item['id'] ?>"
                                        data-nome="<?= htmlspecialchars($item['nome'], ENT_QUOTES, 'UTF-8') ?>">
                                    ASSINAR AGORA
                                </button>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </section>
            <?php else: ?>
                <section class="sig-panel p-4 text-center animate__animated animate__fadeInUp">
                    <i class="bi bi-check-circle text-success fs-1"></i>
                    <h2 class="h5 text-white mt-3">Nenhuma assinatura pendente</h2>
                    <p class="text-mist mb-0">Suas entregas de EPI estão em dia.</p>
                </section>
            <?php endif; ?>
        </div>
    </div>
</main>

<div class="modal fade modal-sigma" id="modalAssinarItem" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="processar_assinatura.php" method="POST" class="modal-content shadow-lg">
            <div class="modal-body p-5 text-center">
                <input type="hidden" name="movimentacao_id" id="mov_id_input">
                <div class="icon-box-sigma animate__animated animate__pulse animate__infinite">
                    <i class="bi bi-shield-lock-fill text-ore fs-1"></i>
                </div>
                <h3 class="h4 text-white fw-bold mb-1" id="nome_item_display">--</h3>
                <p class="text-mist mb-4 small">VALIDAÇÃO DE DOCUMENTO DIGITAL</p>
                <div class="mb-4">
                    <label for="pin_assinatura" class="form-label d-block text-ore mb-3" style="font-size: 0.7rem; opacity: 0.8;">INSIRA SEU PIN DE SEGURANÇA</label>
                    <input type="password" name="pin_assinatura" id="pin_assinatura" class="form-control pin-display text-center"
                           placeholder="****" maxlength="10" required autocomplete="off">
                </div>
                <div class="d-grid gap-3">
                    <button type="submit" class="btn-sigma py-3">
                        <i class="bi bi-check2-circle me-2"></i>AUTENTICAR E RECEBER
                    </button>
                    <button type="button" class="btn btn-link btn-cancel-sigma" data-bs-dismiss="modal">Cancelar Operação</button>
                </div>
                <div class="mt-4 pt-3 border-top border-secondary" style="opacity: 0.6;">
                    <small class="text-mist" style="font-size: 0.6rem;">ESTA OPERAÇÃO SERÁ REGISTRADA COM SEU TOKEN DE ACESSO</small>
                </div>
            </div>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.js-assinar-item').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('mov_id_input').value = button.dataset.id;
        document.getElementById('nome_item_display').textContent = button.dataset.nome;
        document.getElementById('pin_assinatura').value = '';
        new bootstrap.Modal(document.getElementById('modalAssinarItem')).show();
    });
});
</script>
</body>
</html>
