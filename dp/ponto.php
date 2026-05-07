<?php
require_once('auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');

$mes_atual = isset($_GET['mes']) ? $_GET['mes'] : date('Y-m');

// 1. Busca todos os funcionários ativos (sem filtrar cargo no SQL)
$sql = "SELECT id, matricula, nome_completo, turno, funcao 
        FROM usuarios 
        WHERE status_conta = 'Ativo' 
        ORDER BY nome_completo ASC";
$funcionarios = $conn->query($sql);

// Reaproveitamos a sua lógica do auth.php para filtrar quem não deve bater ponto
function deveBaterPonto($funcao, $acesso_gerencial, $acesso_administrativo) {
    // Se a função do cara está na lista de gerentes ou admin, retorna falso
    if (in_array($funcao, $acesso_gerencial) || in_array($funcao, $acesso_administrativo)) {
        return false;
    }
    return true;
}

// Função auxiliar para calcular horas com a regra de 1h de intervalo pré-assinalado
function calcularResumoMensal($user_id, $mes, $conn) {
    $mes = preg_replace('/[^0-9\-]/', '', $mes);
    $mes_pattern = $mes . '%';
    $sql = "SELECT * FROM registro_ponto WHERE usuario_id = ? AND data_registro LIKE ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('is', $user_id, $mes_pattern);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $total_horas = 0;
    $total_extras = 0;
    $total_ajustes = 0;

    while ($row = $result->fetch_assoc()) {
        if (!empty($row['entrada_1']) && !empty($row['saida_2'])) {
            $e1 = new DateTime($row['entrada_1']);
            $s2 = new DateTime($row['saida_2']);
            $intervalo = $e1->diff($s2);
            
            // Total bruto menos 1h de intervalo pré-assinalado
            $horas_dia = ($intervalo->h + ($intervalo->i / 60)) - 1; 
            if ($horas_dia < 0) $horas_dia = 0;

            $total_horas += $horas_dia;
            $total_ajustes += $row['ajuste_manual'];
        }
    }

    return [
        'trabalhadas' => round($total_horas, 2),
        'ajustes' => round($total_ajustes, 2),
        'final' => round($total_horas + $total_ajustes, 2)
    ];
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Controle de Ponto Geral | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        .header-ponto { background: var(--plus-dark); color: white; padding: 20px 0; margin-bottom: 30px; border-bottom: 4px solid var(--plus-gold); }
        .card-funcionario { border: none; border-radius: 12px; transition: 0.3s; margin-bottom: 15px; }
        .card-funcionario:hover { transform: translateY(-3px); shadow: 0 10px 20px rgba(0,0,0,0.1); }
        .badge-ajuste { font-size: 0.75rem; background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
    </style>
</head>
<body>

<div class="header-ponto shadow">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-0"><i class="bi bi-clock-history me-2"></i> Gestão de Ponto Eletrônico</h4>
            <p class="small mb-0 opacity-75">Período de Referência: <?= date('m/Y', strtotime($mes_atual)) ?></p>
        </div>
        <div class="d-flex gap-3">
            <input type="month" class="form-control form-control-sm" value="<?= $mes_atual ?>" onchange="location.href='?mes='+this.value">
            <a href="gestao_dp.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>
    </div>
</div>

<div class="container">
    <div class="row">
        <?php while($f = $funcionarios->fetch_assoc()): 
            
            // AQUI ESTÁ A CORREÇÃO:
            // Verificamos se a função do usuário atual está nos grupos de acesso restritos
            if (!deveBaterPonto($f['funcao'], $acesso_gerencial, $acesso_administrativo)) {
                continue; // Pula este usuário e vai para o próximo do loop
            }

            $resumo = calcularResumoMensal($f['id'], $mes_atual, $conn);
        ?>
        <div class="col-md-12">
            <div class="card card-funcionario shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center" style="flex: 1;">
                        <div class="bg-light p-3 rounded-circle me-3 text-dark fw-bold">
                            <?= substr($f['nome_completo'], 0, 1) ?>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold"><?= $f['nome_completo'] ?></h6>
                            <small class="text-muted"><?= $f['matricula'] ?> | <?= $f['funcao'] ?></small>
                        </div>
                    </div>

                    <div class="d-flex gap-4 text-center me-4">
                        <div>
                            <small class="text-muted d-block">Sistema</small>
                            <span class="fw-bold"><?= $resumo['trabalhadas'] ?>h</span>
                        </div>
                        <div>
                            <small class="text-muted d-block">Ajuste (DP)</small>
                            <span class="badge badge-ajuste"><?= ($resumo['ajustes'] >= 0 ? '+' : '') . $resumo['ajustes'] ?>h</span>
                        </div>
                        <div>
                            <small class="text-muted d-block">Total Final</small>
                            <span class="text-primary fw-bold"><?= $resumo['final'] ?>h</span>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                         <a href="editar_ponto_individual.php?id=<?= $f['id'] ?>&mes=<?= $mes_atual ?>" class="btn btn-outline-dark rounded-pill px-3">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <a href="relatorio_ponto.php?id=<?= $f['id'] ?>&mes=<?= $mes_atual ?>" target="_blank" class="btn btn-primary rounded-pill px-4">
                            <i class="bi bi-printer me-1"></i> Relatório
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
</div>

<div class="container mt-4">
    <div class="alert alert-info border-0 shadow-sm rounded-4">
        <i class="bi bi-info-circle-fill me-2"></i>
        <strong>Nota Técnica:</strong> O sistema aplica automaticamente 1 hora de descanso para jornadas que possuem entrada e saída registradas. 
        Qualquer divergência deve ser lançada na coluna de <strong>Ajuste/Diferença</strong> para fins de auditoria.
    </div>
</div>

</body>
</html>
