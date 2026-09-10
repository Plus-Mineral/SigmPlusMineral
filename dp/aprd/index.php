<?php
require_once('../../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../../cfg/config.php');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plus Mineral | Análise de APRD</title>
    <meta name="description" content="Auditoria assistida por IA da Análise Preliminar de Risco Diário — Plus Mineral.">
    <link rel="icon" type="image/png" href="../../img/Plusmineral.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        :root {
            --aprd-teal:   #087f8c;
            --aprd-ink:    #17324d;
            --aprd-bg:     #eef3f4;
            --aprd-panel:  #ffffff;
        }

        body {
            background: var(--aprd-bg);
            color: var(--aprd-ink);
        }

        /* Painel lateral de upload */
        .aprd-panel {
            border: 0;
            border-top: 4px solid var(--aprd-teal);
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(23, 50, 77, .12);
        }

        .aprd-brand {
            color: var(--aprd-teal);
            letter-spacing: .04em;
        }

        /* Área de resultado (iframe) */
        #resultadoIA {
            width: 100%;
            min-height: 700px;
            border: 0;
            background: #fff;
            border-radius: 0 0 12px 12px;
        }

        /* Overlay de carregamento */
        .loading-overlay {
            display: none;
            position: absolute;
            inset: 0;
            z-index: 10;
            background: rgba(255, 255, 255, .92);
            align-items: center;
            justify-content: center;
            flex-direction: column;
            border-radius: 0 0 12px 12px;
            gap: 10px;
        }

        /* Drop-zone visual */
        #arquivos_aprd {
            cursor: pointer;
        }

        .file-help {
            font-size: .82rem;
            color: #5c6b73;
        }

        #diagnosticoIA {
            display: none;
            white-space: pre-wrap;
            max-height: 260px;
            overflow: auto;
            font-size: .78rem;
        }

        /* Critérios informativos */
        .criterios-list .ci {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: .85rem;
            padding: 6px 0;
            border-bottom: 1px solid #e9ecef;
        }
        .criterios-list .ci:last-child { border-bottom: 0; }
        .criterios-list .ci .num {
            flex-shrink: 0;
            width: 22px; height: 22px;
            background: var(--aprd-teal);
            color: #fff;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .75rem; font-weight: 700;
        }
    </style>
</head>
<body>
<main class="container py-4 py-lg-5">

    <!-- Cabeçalho da página -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small text-uppercase fw-bold aprd-brand">Segurança do Trabalho</div>
            <h1 class="h2 fw-bold mb-1">Análise de APRD</h1>
            <p class="text-muted mb-0">Auditoria assistida por IA da Análise Preliminar de Risco Diário.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="relatorio_aprd.php" class="btn btn-outline-dark">
                <i class="bi bi-clipboard-data me-1"></i> Não conformidades
            </a>
            <a href="../gestao_dp.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Voltar
            </a>
        </div>
    </div>

    <div class="row g-4">

        <!-- ── Painel de upload ──────────────────────────────────────────── -->
        <section class="col-lg-4">
            <div class="card aprd-panel h-100">
                <div class="card-body p-4">

                    <h2 class="h5 fw-bold mb-3">
                        <i class="bi bi-file-earmark-medical me-2 aprd-brand"></i>Enviar APRD
                    </h2>

                    <form id="formAPRD">
                        <label for="arquivos_aprd" class="form-label fw-semibold">
                            Documento — frente e verso
                        </label>
                        <input
                            type="file"
                            id="arquivos_aprd"
                            class="form-control"
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            multiple
                            required
                        >
                        <div class="file-help mt-2">
                            Envie o PDF completo <em>ou</em> selecione as imagens da frente e do verso separadamente.
                        </div>

                        <label for="observacoes" class="form-label fw-semibold mt-4">
                            Contexto adicional <span class="fw-normal text-muted">(opcional)</span>
                        </label>
                        <textarea
                            id="observacoes"
                            class="form-control"
                            rows="3"
                            placeholder="Unidade, contrato, turno ou observação relevante..."
                        ></textarea>

                        <button type="submit" id="btnAnalisar" class="btn btn-primary w-100 mt-4">
                            <i class="bi bi-cpu me-2"></i> Analisar documento
                        </button>
                    </form>

                    <!-- Critérios auditados -->
                    <div class="mt-4">
                        <div class="small fw-bold text-uppercase text-muted mb-2">Critérios auditados pela IA</div>
                        <div class="criterios-list">
                            <div class="ci"><div class="num">1</div><span>Equipamento utilizado <strong>×</strong> descrição do serviço</span></div>
                            <div class="ci"><div class="num">2</div><span>EPIs obrigatórios marcados para a atividade</span></div>
                            <div class="ci"><div class="num">3</div><span>Nº de funcionários declarados vs. assinaturas; responsável assinou</span></div>
                            <div class="ci"><div class="num">4</div><span>Cada seção assinalada ou marcada como <strong>N/A</strong></span></div>
                            <div class="ci"><div class="num">5</div><span>Risco marcado → prevenção correspondente assinalada</span></div>
                        </div>
                    </div>

                </div>
            </div>
        </section>

        <!-- ── Área de resultado ─────────────────────────────────────────── -->
        <section class="col-lg-8">
            <div class="card aprd-panel position-relative overflow-hidden">

                <!-- Overlay de loading -->
                <div id="loading" class="loading-overlay">
                    <div class="spinner-border text-info" role="status" style="width:2.5rem;height:2.5rem;"></div>
                    <strong>Auditando a APRD...</strong>
                    <span class="text-muted small text-center px-3">
                        Lendo equipamento, EPIs, participantes, seções e riscos.
                    </span>
                </div>

                <div class="card-body p-0">
                    <!-- Resultado da IA -->
                    <iframe id="resultadoIA" title="Relatório da análise APRD" style="display:none;"></iframe>

                    <!-- Estado inicial -->
                    <div id="placeholder" class="text-center text-muted py-5 px-3">
                        <i class="bi bi-file-earmark-check display-1 opacity-25"></i>
                        <h2 class="h5 mt-3">Nenhuma APRD analisada</h2>
                        <p class="mb-0">Selecione o documento e clique em <strong>Analisar</strong>.<br>O relatório técnico aparecerá aqui.</p>
                    </div>
                    <div id="diagnosticoIA" class="alert alert-warning m-3" role="alert"></div>
                </div>
            </div>
        </section>

    </div><!-- /row -->
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script type="module" src="aprd_engine.js"></script>
</body>
</html>