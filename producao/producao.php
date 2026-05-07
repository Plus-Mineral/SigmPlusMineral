<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$msg = "";
$operador_id = $_SESSION['usuario_id'] ?? 0; 

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Captura dos dados técnicos
    $data_registro      = $_POST['data_registro'];
    $horario_amostragem = date('H:i');
    $turno              = $_POST['turno'] ?? 'A';
    $entrada_m3         = $_POST['entrada_m3'] ?? 0;
    $densidade          = $_POST['densidade'] ?? 0;
    $ba_01_rpm          = $_POST['ba_01_rpm'] ?? 0;
    $bp_01_rpm          = $_POST['bp_01_rpm'] ?? 0;
    $bp_02_rpm          = $_POST['bp_02_rpm'] ?? 0;
    $bp_03_rpm          = $_POST['bp_03_rpm'] ?? 0;
    $correia_rpm        = $_POST['correia_rpm'] ?? 0;
    $vibratorio_rpm     = $_POST['vibratorio_rpm'] ?? 0;
    $amplitude_vibratorio = $_POST['amplitude_vibratorio'] ?? 0;
    $rejeito_global_m3  = $_POST['rejeito_global_m3'] ?? 0;
    $concentrado_m3     = $_POST['concentrado_m3'] ?? 0;
    
    // Cálculo de horas do turno para registro estatístico
    $inicio = new DateTime($_POST['hora_inicio_turno']);
    $fim    = new DateTime($_POST['hora_fim_turno']);
    if ($fim < $inicio) $fim->modify('+1 day');
    $intervalo = $inicio->diff($fim);
    $horas_turno = $intervalo->h + ($intervalo->i / 60); 

    $query = "INSERT INTO producao_mineracao 
              (data_registro, horario_amostragem, turno, operador_id, entrada_m3, densidade, 
               ba_01_rpm, bp_01_rpm, bp_02_rpm, bp_03_rpm, correia_rpm, vibratorio_rpm, 
               amplitude_vibratorio, rejeito_global_m3, concentrado_m3, horas_totais_turno) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    if ($stmt = $conn->prepare($query)) {
        $stmt->bind_param("sssidddddddddddd", 
            $data_registro, $horario_amostragem, $turno, $operador_id, 
            $entrada_m3, $densidade, $ba_01_rpm, $bp_01_rpm, $bp_02_rpm, 
            $bp_03_rpm, $correia_rpm, $vibratorio_rpm, $amplitude_vibratorio, 
            $rejeito_global_m3, $concentrado_m3, $horas_turno
        );

        if ($stmt->execute()) {
            $msg = "<div class='alert alert-success border-0 shadow-sm'><i class='bi bi-check-circle-fill me-2'></i>Produção registrada com sucesso!</div>";
        } else {
            $msg = "<div class='alert alert-danger border-0 shadow-sm'>Erro ao salvar: " . $stmt->error . "</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Produção | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { 
            --plus-dark: #073532; 
            --plus-gold: #b08d57; 
            --plus-accent: #0a4d49;
        }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        
        .card { border: none; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); }
        .card-header { background: var(--plus-dark) !important; color: white; border-radius: 15px 15px 0 0 !important; }
        
        .form-label { font-weight: 700; font-size: 0.75rem; color: var(--plus-dark); text-transform: uppercase; letter-spacing: 0.5px; }
        .section-divider { position: relative; margin: 2.5rem 0 1.5rem; text-align: center; }
        .section-divider::before { content: ""; position: absolute; top: 50%; left: 0; width: 100%; height: 1px; background: #dee2e6; z-index: 1; }
        .section-divider span { position: relative; z-index: 2; background: #fff; padding: 0 15px; font-weight: 800; color: var(--plus-gold); text-transform: uppercase; font-size: 0.75rem; }
        
        .bg-tech { background-color: #f8f9fa; border: 1px solid #edf2f7; transition: 0.3s; }
        .bg-tech:focus-within { border-color: var(--plus-gold); background-color: #fff; }
        
        .btn-save { 
            background: var(--plus-dark); border: none; padding: 1rem; 
            font-weight: 700; text-transform: uppercase; letter-spacing: 1px; 
            border-radius: 10px; transition: 0.3s;
        }
        .btn-save:hover { background: var(--plus-accent); transform: translateY(-2px); }
        .input-group-text { background: var(--plus-gold); color: white; border: none; }
        
        .text-gold { color: var(--plus-gold) !important; }
    </style>
</head>
<body class="py-5">

<div class="container" style="max-width: 850px;">
    <div class="card">
        <div class="card-header py-4 px-4 d-flex justify-content-between align-items-center">
            <div>
                <h4 class="fw-bold mb-0">BOLETIM DE PRODUÇÃO</h4>
                <p class="small mb-0 opacity-75">Plus Mineral S.A. | Controle de Processos</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline-light btn-sm rounded-pill px-3 border-opacity-50">
                <i class="bi bi-grid-1x2 me-1"></i> Painel
            </a>
        </div>
        
        <div class="card-body p-4 p-md-5">
            <?= $msg ?>
            
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Data do Registro</label>
                        <input type="date" name="data_registro" class="form-control rounded-3" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label">Início</label>
                        <input type="time" name="hora_inicio_turno" class="form-control rounded-3" value="08:00" required>
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label">Término</label>
                        <input type="time" name="hora_fim_turno" class="form-control rounded-3" value="20:00" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Turno</label>
                        <select name="turno" class="form-select rounded-3">
                            <option value="A">A</option><option value="B">B</option>
                            <option value="C">C</option><option value="D">D</option>
                        </select>
                    </div>
                </div>

                <div class="section-divider"><span>1. Alimentação e Polpa</span></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Entrada de Polpa (m³/h)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-funnel-fill"></i></span>
                            <input type="number" step="0.01" name="entrada_m3" class="form-control bg-tech" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Densidade da Polpa</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-speedometer"></i></span>
                            <input type="number" step="0.001" name="densidade" class="form-control bg-tech" placeholder="Ex: 1.250">
                        </div>
                    </div>
                </div>

                <div class="section-divider"><span>2. Parâmetros Técnicos (RPM / mm)</span></div>
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <label class="form-label">BA 01</label>
                        <input type="number" name="ba_01_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">BP 01</label>
                        <input type="number" name="bp_01_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">BP 02</label>
                        <input type="number" name="bp_02_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">BP 03</label>
                        <input type="number" name="bp_03_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label">Correia</label>
                        <input type="number" name="correia_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label">Vibratório</label>
                        <input type="number" name="vibratorio_rpm" class="form-control bg-tech shadow-sm border-0">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Amplitude (mm)</label>
                        <input type="number" step="0.01" name="amplitude_vibratorio" class="form-control bg-tech shadow-sm border-0">
                    </div>
                </div>

                <div class="section-divider"><span>3. Resultado Final da Amostragem</span></div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label text-gold">Produção Concentrado (m³/h)</label>
                        <div class="input-group shadow-sm">
                            <span class="input-group-text bg-tech text-gold border"><i class="bi bi-trophy-fill"></i></span>
                            <input type="number" step="0.01" name="concentrado_m3" class="form-control border-gold fw-bold text-dark" style="border-color: var(--plus-gold) !important;" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label opacity-75">Rejeito Global (m³/h)</label>
                        <input type="number" step="0.01" name="rejeito_global_m3" class="form-control bg-light border-0">
                    </div>
                </div>

                <div class="mt-5 text-center">
                    <button type="submit" class="btn btn-primary btn-save btn-lg w-100 shadow-lg text-white">
                        <i class="bi bi-cloud-check me-2"></i> Finalizar Registro de Produção
                    </button>
                    <p class="text-muted mt-3 small">
                        <i class="bi bi-info-circle me-1"></i> As paradas e indisponibilidade devem ser registradas no <strong>RDO Digital</strong>.
                    </p>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>