<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');
// BUSCA OS CARGOS CADASTRADOS NA MATRIZ DE COMPETÊNCIAS
$sql_cargos = "SELECT id, nome_cargo FROM rh_cargos_competencias ORDER BY nome_cargo ASC";
$res_cargos = $conn->query($sql_cargos);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plus Mineral | IA Recruitment</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --plus-primary: #004d4d;
            --plus-secondary: #006666;
            --plus-bg: #f4f7f6;
            --plus-accent: #fd7e14;
        }

        body { background-color: var(--plus-bg); font-family: 'Inter', sans-serif; }

        .sidebar-rh {
            background: white; border-right: 1px solid #dee2e6;
            height: 100vh; position: sticky; top: 0; padding: 2rem;
        }

        .card-plus { border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }

        .btn-plus { background-color: var(--plus-primary); color: white; border: none; transition: 0.3s; }
        .btn-plus:hover { background-color: var(--plus-secondary); color: white; transform: translateY(-2px); }

        #resultadoIA { width: 100%; height: calc(100vh - 150px); border-radius: 8px; background: white; }

        .loading-overlay {
            display: none; position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(255,255,255,0.85); z-index: 10;
            flex-direction: column; justify-content: center; align-items: center; border-radius: 12px;
        }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container-fluid">
    <div class="row">
        <div class="col-lg-4 col-xl-3 sidebar-rh shadow-sm">
            <div class="text-center mb-4">
                <img src="../img/Plusmineral.png" alt="Logo" style="width: 50px;" class="mb-2">
                <h4 class="fw-bold text-primary mb-1">PLUS <span class="text-dark">MINERAL</span></h4>
                <small class="text-muted text-uppercase fw-bold" style="letter-spacing: 1px;">IA Recruitment Engine</small>
            </div>
            
            <hr>

            <form id="formRH">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Cargo Pretendido (Matriz Oficial)</label>
                    <select class="form-select shadow-sm" id="vaga" required>
                        <option value="">Selecione a vaga...</option>
                        <?php 
                        if ($res_cargos->num_rows > 0) {
                            while($cargo = $res_cargos->fetch_assoc()) {
                                echo '<option value="'.htmlspecialchars($cargo['nome_cargo']).'">'.htmlspecialchars($cargo['nome_cargo']).'</option>';
                            }
                        } else {
                            echo '<option value="">Nenhum cargo cadastrado</option>';
                        }
                        ?>
                    </select>
                    <div class="mt-1">
                        <a href="rh_gestao_cargos.php" class="small text-decoration-none"><i class="bi bi-gear"></i> Gerenciar Matriz</a>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Nome do Candidato</label>
                    <input type="text" id="nome_candidato" class="form-control shadow-sm" placeholder="Nome completo" required>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-secondary">Currículo (PDF)</label>
                    <input type="file" id="curriculo" class="form-control shadow-sm" accept=".pdf" required>
                </div>

                <button type="button" id="btnAnalisar" onclick="executarAnaliseCompleta()" class="btn btn-plus w-100 mb-3 shadow">
                    <i class="bi bi-cpu-fill me-2"></i>Iniciar Análise IA
                </button>
                
                <a href="rh_ranking.php" class="btn btn-link w-100 text-muted text-decoration-none small">
                    <i class="bi bi-list-ol me-1"></i>Ver Ranking de Candidatos
                </a>

                <a href="gestao_dp.php" class="btn btn-link w-100 text-muted text-decoration-none small">
                    <i class="bi bi-arrow-left me-1"></i>Voltar ao Painel
                </a>
            </form>
        </div>

        <div class="col-lg-8 col-xl-9 p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0 text-secondary">Parecer Técnico Especialista</h5>
                <div id="acoesPosAnalise" style="display:none;">
                    <button class="btn btn-sm btn-outline-success me-2" onclick="window.frames['resultadoIA'].print()">
                        <i class="bi bi-printer me-1"></i>Imprimir
                    </button>
                </div>
            </div>

            <div class="card card-plus position-relative">
                <div id="loading" class="loading-overlay">
                    <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                    <span class="fw-bold text-dark">Extraindo dados e consultando IA...</span>
                    <small class="text-muted text-center px-4 mt-2">Cruzando currículo com a matriz de competências da Plus Mineral.</small>
                </div>

                <div class="card-body p-0">
                    <iframe id="resultadoIA" name="resultadoIA" style="display: none;"></iframe>
                    
                    <div id="placeholder" class="py-5 text-center text-muted">
                        <i class="bi bi-file-earmark-pdf display-1 opacity-25 mb-3"></i>
                        <h5>Nenhum documento processado</h5>
                        <p>Selecione um cargo da matriz e anexe o currículo para começar.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="rh_engine.js"></script>
<script>
    // Agora basta chamar a função que está dentro do rh_engine.js
    function executarAnaliseCompleta() {
        analisarCurriculoRH();
    }
</script>
</body>
</html>
