<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once('auth.php');
require_once(__DIR__ . '/cfg/config.php');

$veiculo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$veiculo = null;

if ($veiculo_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM frota_alugada WHERE id = ?");
    $stmt->bind_param('i', $veiculo_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $veiculo = $res->fetch_assoc();
    $stmt->close();
}

if (!$veiculo) {
    header("Location: frota.php?erro=veiculo_nao_encontrado");
    exit;
}

// 3. Lógica para evitar o erro da sessão
$nome_exibicao = $_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? $_SESSION['nome'] ?? 'Usuário Logado';
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="theme-color" content="#073532">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Checklist - <?= htmlspecialchars($veiculo['prefixo'], ENT_QUOTES, 'UTF-8') ?></title>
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
            .table-responsive td { display: flex; justify-content: space-between; align-items: center; border: none !important; }
            .table-responsive td::before { content: attr(data-label); font-weight: bold; color: #666; font-size: 0.85rem; }
        }
        .form-check-input { width: 1.5em; height: 1.5em; }
    </style>
</head>
<body class="py-3 py-md-5">

<div class="container">
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
        <div class="card-header bg-plus p-3 text-center">
            <h6 class="mb-1 opacity-75">SISTEMA PLUS MINERAL</h6>
            <h5 class="mb-0 fw-bold">INSPEÇÃO VEICULAR OBRIGATÓRIA - <?= htmlspecialchars($veiculo['prefixo'], ENT_QUOTES, 'UTF-8') ?></h5>
        </div>

        <div class="card-body p-3 p-md-4">
            <form action="salvar_checklist.php" id="full-checklist" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="veiculo_id" value="<?= $veiculo['id'] ?>">
                
                <div class="row g-3 mb-4 bg-light p-3 rounded-3 border">
                    <div class="col-md-6">
                    <label class="small fw-bold text-muted">CONDUTOR/INSPETOR:</label>
                    <input type="text" class="form-control bg-white" value="<?= htmlspecialchars($nome_exibicao, ENT_QUOTES, 'UTF-8') ?>" readonly>
                </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted">PLACA:</label>
                        <input type="text" class="form-control bg-white" value="<?= htmlspecialchars($veiculo['placa'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-danger">KM ATUAL:</label>
                        <input type="number" name="km_inicio" class="form-control border-danger fw-bold" value="<?= htmlspecialchars($veiculo['km_atual'], ENT_QUOTES, 'UTF-8') ?>" required>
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
                            foreach($itens as $num => $texto): ?>
                            <tr>
                                <td data-label="Item"><span class="fw-bold me-1"><?= $num ?>.</span> <?= $texto ?></td>
                                <td class="text-center" data-label="Conforme">
                                    <input type="radio" name="item_<?= $num ?>" value="Sim" class="form-check-input" checked>
                                </td>
                                <td class="text-center" data-label="Não Conforme">
                                    <input type="radio" name="item_<?= $num ?>" value="Não" class="form-check-input">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card bg-white mt-4 border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="fw-bold text-muted mb-3 text-uppercase small">
    <i class="bi bi-camera me-2"></i>Fotos Obrigatórias
</h6>

<div class="row g-2">
<?php 
$fotos = ['frontal' => 'Frente', 'motorista' => 'Lado Motorista', 'traseira' => 'Trás', 'passageiro' => 'Lado Passageiro', 'odometro' => 'Odômetro'];

foreach($fotos as $key => $label): ?>
    <div class="col-12 col-md-4 mb-2">
        <label class="small fw-semibold"><?= $label ?></label>

        <!-- 🔥 SEM capture -->
        <input 
    type="file" 
    name="foto_<?= $key ?>" 
    class="form-control form-control-sm"
    accept="image/*" capture="environment"
>
<img id="preview_<?= $key ?>" 
     class="img-fluid mt-1 rounded border d-none" 
     style="max-height:120px;">
    </div>
<?php endforeach; ?>
</div>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <label class="fw-bold small text-muted">OBSERVAÇÕES GERAIS:</label>
                    <textarea name="observacoes" class="form-control" rows="3" placeholder="Relate aqui qualquer divergência encontrada..."></textarea>
                </div>

                <div class="mt-4 row g-2">
                    <div class="col-md-8">
                        <button type="submit" name="finalizar_checklist" class="btn btn-success btn-lg w-100 fw-bold shadow">
                            <i class="bi bi-check2-circle me-1"></i> FINALIZAR INSPEÇÃO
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
            const MAX_SIZE = 1000;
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
                img.src = ""; 
                img = null; 
                const compressedFile = new File([blob], file.name, { type: 'image/jpeg' });
                canvas.width = 0; canvas.height = 0;
                resolve(compressedFile);
            }, 'image/jpeg', 0.5); 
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
        
        // Passo 1: Bloqueia a UI e dá um tempo para o sistema respirar
        parent.style.opacity = "0.5";
        inputRef.disabled = true;

        // Passo 2: O delay de 600ms é o segredo para aparelhos com pouca RAM
        setTimeout(async () => {
            try {
                const compressedFile = await compressImage(file);
                
                // Limpa o input original IMEDIATAMENTE
                const dt = new DataTransfer();
                inputRef.files = dt.files;

                const previewId = "preview_" + inputRef.name.replace("foto_", "");
                const preview = document.getElementById(previewId);
                const previewUrl = URL.createObjectURL(compressedFile);
                preview.src = previewUrl;
                preview.classList.remove("d-none");

                const formData = new FormData();
                formData.append("foto", compressedFile);
                formData.append("campo", inputRef.name);

                const xhr = new XMLHttpRequest();
                
                // Adicionando barra de progresso se não existir
                let progressDiv = parent.querySelector(".progress");
                if (!progressDiv) {
                    progressDiv = document.createElement("div");
                    progressDiv.className = "progress mt-1";
                    progressDiv.style.height = "5px";
                    progressDiv.innerHTML = `<div class="progress-bar bg-success" style="width:0%"></div>`;
                    parent.appendChild(progressDiv);
                }

                xhr.upload.onprogress = (e) => {
                    if (e.lengthComputable) {
                        const percent = (e.loaded / e.total) * 100;
                        progressDiv.firstChild.style.width = percent + "%";
                    }
                };

                xhr.onload = () => {
                    inputRef.disabled = false;
                    parent.style.opacity = "1";
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.success) {
                            const oldHidden = document.querySelector(`input[name="${inputRef.name}_path"]`);
                            if(oldHidden) oldHidden.remove();
                            const hidden = document.createElement("input");
                            hidden.type = "hidden";
                            hidden.name = inputRef.name + "_path";
                            hidden.value = res.path;
                            document.getElementById('full-checklist').appendChild(hidden);
                            inputRef.classList.add("is-valid");
                        }
                    } catch(e) { console.error("Erro no JSON"); }
                    setTimeout(() => URL.revokeObjectURL(previewUrl), 1000);
                };
                
                xhr.onerror = () => {
                    inputRef.disabled = false;
                    parent.style.opacity = "1";
                    alert("Erro na conexão com o servidor.");
                };

                xhr.open("POST", "upload_foto.php");
                xhr.send(formData);

            } catch (err) {
                inputRef.disabled = false;
                parent.style.opacity = "1";
                alert("O celular reiniciou o processo por falta de memória. Tente novamente ou use uma foto da galeria.");
            }
        }, 600); // Esse tempo é vital para estabilidade
    });
});
</script>
</body>
</html>