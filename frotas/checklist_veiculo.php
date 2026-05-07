<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$veiculo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$tipo_checklist = sanitizeInput($_GET['tipo'] ?? 'inspecao');
$allowed_checklists = ['inspecao', 'saida', 'baixa'];
$tipo_checklist = in_array($tipo_checklist, $allowed_checklists, true) ? $tipo_checklist : 'inspecao';
$veiculo = null;
$dados_saida = null;
$respostas_anteriores = [];

if ($veiculo_id > 0) {
    $stmt_veiculo = $conn->prepare("SELECT * FROM frota_alugada WHERE id = ?");
    $stmt_veiculo->bind_param('i', $veiculo_id);
    $stmt_veiculo->execute();
    $veiculo = $stmt_veiculo->get_result()->fetch_assoc();

    if ($tipo_checklist === 'baixa' && $veiculo) {
        $stmt_saida = $conn->prepare("SELECT * FROM vistorias_veiculos WHERE veiculo_id = ? AND tipo_operacao = 'saida' ORDER BY data_hora DESC LIMIT 1");
        $stmt_saida->bind_param('i', $veiculo_id);
        $stmt_saida->execute();
        $res_saida = $stmt_saida->get_result();
        if ($res_saida && $res_saida->num_rows > 0) {
            $dados_saida = $res_saida->fetch_assoc();
            // Decodifica as respostas JSON armazenadas na saída
            $respostas_anteriores = json_decode($dados_saida['respostas'], true) ?? [];
        }
    }
}

if (!$veiculo) {
    header("Location: frota.php?erro=veiculo_nao_encontrado");
    exit;
}

$nome_exibicao = $_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? $_SESSION['nome'] ?? 'Usuário Logado';

$titulo_acao = ($tipo_checklist == 'saida') ? 'RETIRADA (SAÍDA)' : (($tipo_checklist == 'baixa') ? 'DEVOLUÇÃO (BAIXA)' : 'INSPEÇÃO');
$cor_header = ($tipo_checklist == 'baixa') ? 'bg-danger' : 'bg-plus';
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="theme-color" content="#073532">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Checklist <?= htmlspecialchars($titulo_acao, ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($veiculo['prefixo'], ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; }
        body { background-color: #f0f2f5; }
        .bg-plus { background: var(--plus-dark); color: white; }
        @media (max-width: 768px) {
            .table-responsive thead { display: none; }
            .table-responsive tr { display: block; margin-bottom: 1rem; border: 1px solid #dee2e6; border-radius: 8px; background: white; }
            .table-responsive td { display: flex; justify-content: space-between; align-items: center; border: none !important; padding: 0.5rem 1rem; }
            .table-responsive td::before { content: attr(data-label); font-weight: bold; color: #666; font-size: 0.85rem; }
        }
        .form-check-input { width: 1.5em; height: 1.5em; cursor: pointer; }
        .is-valid-upload { border: 2px solid #198754 !important; background-color: #f8fff9; }
        .img-referencia { max-height: 80px; cursor: zoom-in; transition: transform 0.2s; }
        .img-referencia:hover { transform: scale(1.05); }
    </style>
</head>
<body class="py-3 py-md-5">

<div class="container">
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
        <div class="card-header <?= $cor_header ?> p-3 text-center text-white">
            <h6 class="mb-1 opacity-75 text-uppercase">Sistema de Gestão de Frota</h6>
            <h5 class="mb-0 fw-bold">CHECKLIST DE <?= $titulo_acao ?> - <?= $veiculo['prefixo'] ?></h5>
        </div>

        <div class="card-body p-3 p-md-4">
            <form action="salvar_checklist.php" id="full-checklist" method="POST" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="veiculo_id" value="<?= htmlspecialchars($veiculo['id'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="tipo_operacao" value="<?= htmlspecialchars($tipo_checklist, ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="row g-3 mb-4 bg-light p-3 rounded-3 border">
                    <div class="col-md-6">
                        <label class="small fw-bold text-muted">INSPETOR ATUAL:</label>
                        <input type="text" class="form-control bg-white" value="<?= $nome_exibicao ?>" readonly>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted">PLACA:</label>
                        <input type="text" class="form-control bg-white" value="<?= $veiculo['placa'] ?>" readonly>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-danger">KM <?= ($tipo_checklist == 'baixa' ? 'DE DEVOLUÇÃO' : 'ATUAL') ?>:</label>
                        <input type="number" name="km_registro" class="form-control border-danger fw-bold" value="<?= $veiculo['km_atual'] ?>" required>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead class="table-dark">
                            <tr class="small text-uppercase">
                                <th>Item de Inspeção</th>
                                <th class="text-center">C (OK)</th>
                                <th class="text-center">NC (RUIM)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $itens = [
                                1 => "Bandeirola e Giroled", 2 => "Freios (Serviço e Estacionamento)", 
                                3 => "Limpador e Palhetas", 4 => "Luzes (Faróis, Setas, Ré)",
                                5 => "Pneus e Estepe", 6 => "Óleo e Arrefecimento",
                                7 => "Retrovisores e Vidros", 8 => "Cintos de Segurança",
                                9 => "Extintor e Kit Socorro", 10 => "Limpeza Geral",
                                11 => "Documentação", 12 => "Nível de Combustível",
                                13 => "Ar Condicionado", 14 => "Macaco e Triângulo",
                                15 => "Avarias na Lataria", 16 => "Alarme de Ré"
                            ];
                            foreach($itens as $num => $texto): 
                                // Define se marca Sim ou Não baseado no checklist de saída
                                $valor_padrao = $respostas_anteriores[$num] ?? 'Sim';
                            ?>
                            <tr>
                                <td data-label="Item"><span class="fw-bold me-1"><?= $num ?>.</span> <?= $texto ?></td>
                                <td class="text-center" data-label="Conforme">
                                    <input type="radio" name="item_<?= $num ?>" value="Sim" class="form-check-input" <?= ($valor_padrao == 'Sim') ? 'checked' : '' ?>>
                                </td>
                                <td class="text-center" data-label="Não Conforme">
                                    <input type="radio" name="item_<?= $num ?>" value="Não" class="form-check-input" <?= ($valor_padrao == 'Não') ? 'checked' : '' ?>>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card bg-white mt-4 border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="fw-bold text-muted mb-3 text-uppercase small">
                            <i class="bi bi-camera me-2"></i>Fotos do Registro
                        </h6>

                        <div class="row g-3">
                            <?php 
                            $fotos_labels = ['frontal' => 'Frente', 'motorista' => 'Lado Motorista', 'traseira' => 'Trás', 'passageiro' => 'Lado Passageiro', 'odometro' => 'Odômetro'];
                            foreach($fotos_labels as $key => $label): 
                                $path_saida = $dados_saida['foto_' . $key] ?? null;
                            ?>
                                <div class="col-12 col-md-4 mb-2">
                                    <label class="small fw-bold d-block mb-1"><?= $label ?></label>
                                    
                                    <?php if ($tipo_checklist == 'baixa' && $path_saida): ?>
                                        <div class="p-2 border rounded bg-light mb-2">
                                            <span class="badge bg-dark mb-1" style="font-size: 0.6rem;">FOTO NA SAÍDA:</span>
                                            <img src="<?= $path_saida ?>" class="img-fluid rounded img-referencia d-block" onclick="window.open(this.src)">
                                        </div>
                                    <?php endif; ?>

                                    <div class="input-group input-group-sm">
                                        <input type="file" name="foto_<?= $key ?>" class="form-control" accept="image/*" capture="environment">
                                    </div>
                                    <img id="preview_<?= $key ?>" class="img-fluid mt-2 rounded border d-none shadow-sm" style="max-height:150px;">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <label class="fw-bold small text-muted">OBSERVAÇÕES GERAIS:</label>
                    <textarea name="observacoes" class="form-control" rows="3" placeholder="Relate aqui qualquer detalhe ou avaria encontrada..."><?= ($tipo_checklist == 'baixa' && isset($dados_saida['observacoes'])) ? "Obs. Saída: " . $dados_saida['observacoes'] : "" ?></textarea>
                </div>

                <div class="mt-4 row g-2">
                    <div class="col-md-8">
                        <button type="submit" name="finalizar_checklist" class="btn btn-success btn-lg w-100 fw-bold shadow">
                            <i class="bi bi-check2-circle me-1"></i> FINALIZAR <?= $titulo_acao ?>
                        </button>
                    </div>
                    <div class="col-md-4">
                        <button type="button" onclick="cancelarChecklist()" class="btn btn-outline-secondary btn-lg w-100">
                            CANCELAR
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function cancelarChecklist() {
    if(confirm("Deseja realmente cancelar? Dados e fotos serão perdidos.")) {
        window.location.href = "frota.php";
    }
}

async function compressImage(file) {
    return new Promise((resolve, reject) => {
        let img = new Image();
        const url = URL.createObjectURL(file);
        
        img.onload = () => {
            const MAX_SIZE = 1200;
            let w = img.width;
            let h = img.height;

            if (w > MAX_SIZE || h > MAX_SIZE) {
                if (w > h) { h *= MAX_SIZE / w; w = MAX_SIZE; }
                else { w *= MAX_SIZE / h; h = MAX_SIZE; }
            }

            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d', { alpha: false });
            ctx.drawImage(img, 0, 0, w, h);

            canvas.toBlob((blob) => {
                URL.revokeObjectURL(url);
                const compressedFile = new File([blob], file.name, { type: 'image/jpeg' });
                resolve(compressedFile);
            }, 'image/jpeg', 0.7); 
        };
        img.onerror = () => { URL.revokeObjectURL(url); reject(); };
        img.src = url;
    });
}

document.querySelectorAll('input[type="file"]').forEach(input => {
    input.addEventListener('change', function() {
        if (!this.files || !this.files[0]) return;
        
        const file = this.files[0];
        const parent = this.parentNode;
        const inputRef = this;
        
        // Feedback visual de processamento
        inputRef.classList.remove("is-valid-upload");
        inputRef.disabled = true;

        setTimeout(async () => {
            try {
                const compressedFile = await compressImage(file);
                
                const previewId = "preview_" + inputRef.name.replace("foto_", "");
                const preview = document.getElementById(previewId);
                const previewUrl = URL.createObjectURL(compressedFile);
                preview.src = previewUrl;
                preview.classList.remove("d-none");

                const formData = new FormData();
                formData.append("foto", compressedFile);
                formData.append("campo", inputRef.name);

                const xhr = new XMLHttpRequest();
                xhr.open("POST", "upload_foto.php");

                xhr.onload = () => {
                    inputRef.disabled = false;
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.success) {
                            const hiddenName = inputRef.name + "_path";
                            let hidden = document.querySelector(`input[name="${hiddenName}"]`);
                            if(!hidden) {
                                hidden = document.createElement("input");
                                hidden.type = "hidden";
                                hidden.name = hiddenName;
                                document.getElementById('full-checklist').appendChild(hidden);
                            }
                            hidden.value = res.path;
                            inputRef.classList.add("is-valid-upload");
                        } else {
                            alert("Erro no upload: " + res.message);
                        }
                    } catch(e) { console.error("Erro no retorno do servidor"); }
                };
                
                xhr.send(formData);

            } catch (err) {
                inputRef.disabled = false;
                alert("Erro ao processar imagem.");
            }
        }, 300);
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>