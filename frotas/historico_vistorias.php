<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. Filtros
$filtro_carro = $conn->real_escape_string($_GET['carro'] ?? '');
$filtro_usuario = $conn->real_escape_string($_GET['usuario'] ?? '');
$filtro_data = $conn->real_escape_string($_GET['data'] ?? '');

// 2. Dados Selects
$lista_veiculos = $conn->query("SELECT id, prefixo FROM frota_alugada ORDER BY prefixo ASC");
$lista_usuarios = $conn->query("SELECT id, nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");

// 3. Query - Note que v.tipo_operacao agora é buscado
$where = " WHERE 1=1 ";
if (!empty($filtro_carro)) $where .= " AND v.veiculo_id = '$filtro_carro' ";
if (!empty($filtro_usuario)) $where .= " AND v.usuario_id = '$filtro_usuario' ";
if (!empty($filtro_data)) $where .= " AND DATE(v.data_hora) = '$filtro_data' ";

$sql = "SELECT v.*, f.prefixo, f.placa, u.nome_completo 
        FROM vistorias_veiculos v
        JOIN frota_alugada f ON v.veiculo_id = f.id
        JOIN usuarios u ON v.usuario_id = u.id
        $where
        ORDER BY v.data_hora DESC";
$vistorias = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Histórico SIGM | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        .navbar-plus { background: var(--plus-dark); border-bottom: 4px solid var(--plus-gold); color: white; padding: 15px; }
        .btn-plus-dark { background-color: var(--plus-dark); color: white; }
        @media print {
            .no-print { display: none !important; }
            body * { visibility: hidden; }
            #modalDetalhes, #modalDetalhes * { visibility: visible; }
            #modalDetalhes { position: absolute; left: 0; top: 0; width: 100%; }
        }
        .img-relatorio { height: 200px; width: 100%; object-fit: cover; border: 1px solid #ddd; border-radius: 5px; background: #eee; }
        .badge-saida { background-color: #0d6efd; color: white; } /* Azul para Saída */
        .badge-baixa { background-color: #6c757d; color: white; } /* Cinza para Baixa */
    </style>
</head>
<body class="bg-light">

<div class="navbar-plus no-print mb-4">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <h4 class="mb-0 fw-bold">PLUS MINERAL <span class="fw-light">| Auditoria</span></h4>
        <a href="frota.php" class="btn btn-outline-light btn-sm">Voltar</a>
    </div>
</div>

<div class="container-fluid">
    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light small">
                    <tr>
                        <th>Data</th>
                        <th>Tipo</th> <!-- Nova Coluna -->
                        <th>Veículo</th>
                        <th>Colaborador</th>
                        <th>Status</th>
                        <th class="text-center">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($v = $vistorias->fetch_assoc()): 
                        $respostas = json_decode($v['respostas'], true);
                        $falhas = array_filter($respostas ?? [], function($r) { return $r == 'Não'; });
                        $tipo = $v['tipo_operacao'] ?? 'saida';
                    ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($v['data_hora'])) ?></td>
                        <td>
                            <span class="badge <?= $tipo == 'saida' ? 'badge-saida' : 'badge-baixa' ?> text-uppercase">
                                <?= $tipo ?>
                            </span>
                        </td>
                        <td class="fw-bold"><?= $v['prefixo'] ?></td>
                        <td><?= $v['nome_completo'] ?></td>
                        <td><?= count($falhas) > 0 ? '<span class="badge bg-danger">Irregular</span>' : '<span class="badge bg-success">Conforme</span>' ?></td>
                        <td class="text-center">
                            <button class="btn btn-sm btn-plus-dark" onclick='abrirDetalhes(<?= json_encode($v) ?>)'>
                                <i class="bi bi-eye"></i> Detalhes
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalDetalhes" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white no-print">
                <h5 class="modal-title">Detalhes da Vistoria</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <h5 class="fw-bold mb-0">RELATÓRIO DE INSPEÇÃO VEICULAR (<span id="view_tipo_titulo" class="text-uppercase"></span>)</h5>
                    <p class="small text-muted">PLUS MINERAL S.A.</p>
                </div>
                
                <div class="row g-2 mb-3 border-bottom pb-2 small">
                    <div class="col-6"><strong>DATA:</strong> <span id="view_data_hora"></span></div>
                    <div class="col-6"><strong>TIPO:</strong> <span id="view_tipo_info" class="badge text-uppercase"></span></div>
                    <div class="col-6"><strong>VEÍCULO:</strong> <span id="view_veiculo_nome"></span></div>
                    <div class="col-6"><strong>RESPONSÁVEL:</strong> <span id="view_usuario_nome"></span></div>
                    <div class="col-6"><strong>KM:</strong> <span id="view_km_valor"></span></div>
                </div>

                <div id="lista_itens_check" class="row g-2 mb-4 small"></div>

                <div class="row g-2 text-center">
                    <div class="col-4"><p class="small mb-1">FRONTAL</p><img id="img_f1" class="img-relatorio"></div>
                    <div class="col-4"><p class="small mb-1">TRASEIRA</p><img id="img_f2" class="img-relatorio"></div>
                    <div class="col-4"><p class="small mb-1">ODÔMETRO</p><img id="img_f3" class="img-relatorio"></div>
                    <div class="col-6"><p class="small mb-1">LAT. MOTORISTA</p><img id="img_f4" class="img-relatorio"></div>
                    <div class="col-6"><p class="small mb-1">LAT. PASSAGEIRO</p><img id="img_f5" class="img-relatorio"></div>
                </div>

                <div class="mt-3">
                    <p class="small fw-bold mb-1">OBSERVAÇÕES:</p>
                    <div id="view_observacao" class="p-2 bg-light border rounded small"></div>
                </div>
            </div>
            <div class="modal-footer no-print">
                <button type="button" class="btn btn-warning" onclick="window.print()">IMPRIMIR PDF</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function abrirDetalhes(d) {
    try {
        const tipo = d.tipo_operacao || 'saida';
        
        document.getElementById('view_data_hora').innerText = d.data_hora;
        document.getElementById('view_veiculo_nome').innerText = d.prefixo + ' (' + d.placa + ')';
        document.getElementById('view_usuario_nome').innerText = d.nome_completo;
        document.getElementById('view_km_valor').innerText = d.km_inicio + ' KM';
        document.getElementById('view_observacao').innerText = d.observacoes || 'Nenhuma.';
        
        // Atualiza informação do Tipo no Modal
        const elTipoInfo = document.getElementById('view_tipo_info');
        const elTipoTit = document.getElementById('view_tipo_titulo');
        
        elTipoInfo.innerText = tipo;
        elTipoTit.innerText = tipo;
        
        // Estilo do badge no modal
        elTipoInfo.className = 'badge text-uppercase ' + (tipo === 'saida' ? 'badge-saida' : 'badge-baixa');

        const pathBase = "uploads/checklists/";
        const limparPath = (p) => {
            if(!p || p === "" || p === "null") return "assets/no-image.png";
            let arquivo = p.split('/').pop();
            return pathBase + arquivo;
        };

        document.getElementById('img_f1').src = limparPath(d.foto_frontal);
        document.getElementById('img_f2').src = limparPath(d.foto_traseira);
        document.getElementById('img_f3').src = limparPath(d.foto_odometro);
        document.getElementById('img_f4').src = limparPath(d.foto_motorista);
        document.getElementById('img_f5').src = limparPath(d.foto_passageiro);

        const nomes = { 1: "Alarme", 2: "Freios", 3: "Limpadores", 4: "Luzes", 5: "Pneus", 6: "Óleo", 7: "Retrovisores", 8: "Cintos", 9: "Extintor", 10: "Limpeza", 11: "Documentos", 12: "Cartão", 13: "Ar", 14: "Ferramentas", 15: "Avarias", 16: "Alarme Ré" };
        
        let respostas = JSON.parse(d.respostas);
        let html = '';
        for (let i = 1; i <= 16; i++) {
            if (respostas[i]) {
                let cor = respostas[i] === 'Sim' ? 'text-success' : 'text-danger fw-bold';
                html += `<div class="col-6 border-bottom"><span>${nomes[i]}</span>: <span class="${cor}">${respostas[i]}</span></div>`;
            }
        }
        document.getElementById('lista_itens_check').innerHTML = html;

        new bootstrap.Modal(document.getElementById('modalDetalhes')).show();
    } catch (e) {
        console.error(e);
        alert("Erro ao carregar dados.");
    }
}
</script>
</body>
</html>