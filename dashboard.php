<?php
require_once('dashboard_logic.php');
require_once(__DIR__ . '/treinamentos/matriz_helpers.php');
require_once(__DIR__ . '/helpers/rdo_indicadores.php');

$exibir_alerta_unificado = $exibir_alerta_unificado ?? false;
$m3_hora_efetivo = $m3_hora_efetivo ?? 0;
$df_valor = $df_valor ?? 0;

// Alerta Geral de Assinaturas Pendentes (Visão do DP/Master)
$exibir_alerta_assinaturas_geral = false;
$lista_pendencias_geral = [];

if ($is_dp || $is_almoxarife) {
    $sql_geral = "SELECT 
                u.nome_completo, 
                u.matricula,
                COUNT(m.id) as total_pendente
              FROM usuarios u
              INNER JOIN almoxarifado_movimentacao m 
                ON u.matricula COLLATE utf8mb4_unicode_ci = m.usuario_matricula COLLATE utf8mb4_unicode_ci
              WHERE m.status_assinatura = 'pendente'
              AND u.status_conta = 'Ativo'
              GROUP BY u.matricula, u.nome_completo
              ORDER BY total_pendente DESC";
                  
    $res_geral = $conn->query($sql_geral);
    if($res_geral && $res_geral->num_rows > 0) {
        $exibir_alerta_assinaturas_geral = true;
        while($row = $res_geral->fetch_assoc()) {
            $lista_pendencias_geral[] = $row;
        }
    }
}

$data_vencimento_treinamento_sql = expressaoDataVencimentoTreinamento('t', 'mtc_venc');
$filtro_treinamento_ges_alerta = "AND EXISTS (
        SELECT 1
        FROM colaborador_grupo cg_alerta
        INNER JOIN matriz_treinamentos_ges mtg_alerta ON mtg_alerta.ges_id = cg_alerta.grupo_id
        INNER JOIN matriz_treinamentos_catalogo mtc_alerta ON mtc_alerta.id = mtg_alerta.catalogo_id
        WHERE cg_alerta.colaborador_id = u.id
            AND (
                    (t.catalogo_id IS NOT NULL AND t.catalogo_id > 0 AND mtc_alerta.id = t.catalogo_id)
                    OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND mtc_alerta.nome_treinamento = t.nome_treinamento)
            )
)";
$sql_alerta_treinamento = "SELECT u.matricula, u.nome_completo, t.nome_treinamento,
                                                                 ({$data_vencimento_treinamento_sql}) AS data_vencimento,
                                                                 DATEDIFF(({$data_vencimento_treinamento_sql}), CURDATE()) AS dias_restantes
                                                    FROM seguranca_treinamentos t
                                                    INNER JOIN usuarios u ON u.matricula = t.matricula
                                                    LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                                                    WHERE u.status_conta = 'Ativo'
                                                        AND u.visibilidade != 'fantasma'
                                                        AND t.tipo_registro = 'R'
                                                        AND ({$data_vencimento_treinamento_sql}) IS NOT NULL
                                                        AND ({$data_vencimento_treinamento_sql}) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                                                        {$filtro_treinamento_ges_alerta}
                                                        AND t.id = (
                                                                SELECT r2.id
                                                                FROM seguranca_treinamentos r2
                                                                WHERE r2.matricula = t.matricula
                                                                    AND (
                                                                            (t.catalogo_id > 0 AND r2.catalogo_id = t.catalogo_id)
                                                                            OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND r2.nome_treinamento = t.nome_treinamento)
                                                                    )
                                                                    AND r2.tipo_registro = 'R'
                                                                ORDER BY r2.data_treinamento DESC, r2.id DESC
                                                                LIMIT 1
                                                        )
                                                    ORDER BY data_vencimento ASC, u.nome_completo";
$result_alerta = $conn->query($sql_alerta_treinamento);
$alertas_treinamento_vencidos = [];
$alertas_treinamento_vencendo = [];
while ($row = $result_alerta->fetch_assoc()) {
    if ((int)$row['dias_restantes'] < 0) {
                $alertas_treinamento_vencidos[] = $row;
    } else {
                $alertas_treinamento_vencendo[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM | Painel Operacional</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* ---- ALERT ASSINATURAS ---- */
        .sig-alert {
            background: var(--slate);
            border: 1px solid rgba(99, 140, 230, 0.25);
            border-left: 3px solid #638ce6;
            border-radius: 6px;
            padding: 1.25rem 1.5rem;
            margin-bottom: 2rem;
            animation: fadeUp 0.5s 0.1s ease both;
        }

        .sig-alert-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .sig-alert-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: rgba(99, 140, 230, 0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #638ce6;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .sig-alert-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--white);
        }

        .sig-alert-sub {
            font-size: 0.78rem;
            color: var(--mist);
        }

        /* Container de Alerta Sigma */
.sig-alert {
    background: var(--slate);
    border-left: 4px solid var(--ore);
    border-radius: 4px;
    padding: 1.25rem;
    margin-bottom: 1.5rem;
    border-top: 1px solid var(--steel);
    border-right: 1px solid var(--steel);
    border-bottom: 1px solid var(--steel);
}

.sig-alert-header {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.25rem;
}

.sig-alert-icon {
    width: 40px;
    height: 40px;
    background: rgba(200, 169, 110, 0.1);
    color: var(--ore);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    border: 1px solid rgba(200, 169, 110, 0.2);
}

.sig-alert-title {
    font-family: 'Barlow Condensed', sans-serif;
    color: var(--ore);
    font-size: 1.1rem;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.sig-alert-sub {
    color: var(--mist);
    font-size: 0.85rem;
}

/* Grid de Itens */
.sig-pending-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 0.75rem;
}

.sig-pending-item {
    background: rgba(0, 0, 0, 0.2);
    border: 1px solid var(--steel);
    padding: 0.75rem;
    border-radius: 4px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: 0.2s;
}

.sig-pending-item:hover {
    border-color: var(--ore-dk);
    background: rgba(200, 169, 110, 0.05);
}

.sig-pending-mat {
    display: block;
    font-size: 0.65rem;
    color: var(--ore);
    font-weight: 700;
}

.sig-pending-name {
    font-size: 0.9rem;
    color: var(--white);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 150px;
}

/* Badge de Pendência */
.sig-badge-pending {
    background: rgba(217, 79, 79, 0.1);
    color: var(--danger);
    border: 1px solid var(--danger);
    font-size: 0.7rem;
    padding: 2px 8px;
    border-radius: 2px;
    font-weight: 700;
}

/* Botão Customizado */
.btn-sigma-outline {
    border: 1px solid var(--ore);
    color: var(--ore);
    background: transparent;
    font-family: 'Barlow Condensed', sans-serif;
    text-transform: uppercase;
    letter-spacing: 1px;
    transition: 0.3s;
}

.btn-sigma-outline:hover {
    background: var(--ore);
    color: var(--ink);
}

        .sig-badge {
            background: var(--danger-bg);
            border: 1px solid rgba(217,79,79,0.25);
            color: #f09090;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 0.15rem 0.5rem;
            border-radius: 20px;
            white-space: nowrap;
        }
        
        /* ── ALERT BANNER ── */
        .alert-banner {
            background: var(--slate);
            border: 1px solid rgba(224,168,79,0.3);
            border-left: 3px solid var(--warn);
            border-radius: 6px;
            padding: 1.1rem 1.4rem;
            margin-bottom: 1.5rem;
            animation: fadeUp 0.4s 0.15s ease both;
        }
        .alert-banner.training-expired {
            background: var(--danger-bg);
            border-color: rgba(217,79,79,0.3);
            border-left-color: var(--danger);
        }
        .training-expired .alert-head i,
        .training-expired .alert-head strong,
        .training-expired ul li strong { color: var(--danger); }
        .training-expired ul li {
            background: var(--danger-bg);
            border-color: rgba(217,79,79,0.25);
        }
        .alert-banner .alert-head {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 0.75rem;
        }
        .alert-banner .alert-head i {
            color: var(--warn);
            font-size: 1.1rem;
        }
        .alert-banner .alert-head strong {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.9rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--warn);
        }
        .alert-banner p {
            font-size: 0.8rem;
            color: var(--mist);
            margin-bottom: 0.5rem;
        }
        .alert-banner ul {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }
        .alert-banner ul li {
            background: var(--warn-bg);
            border: 1px solid rgba(224,168,79,0.2);
            border-radius: 4px;
            padding: 0.35rem 0.75rem;
            font-size: 0.78rem;
            color: var(--cloud);
        }
        .alert-banner ul li strong { color: var(--warn); }

        /* ── MSG ALERTS ── */
        .msg-alert {
            padding: 0.75rem 1rem;
            border-radius: 4px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .msg-success { background: var(--success-bg); border: 1px solid rgba(76,175,80,0.25); color: #8FD493; }
        .msg-danger  { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.25);  color: #F4A0A0; }

        #container-espinha { overflow-x:auto; background:radial-gradient(ellipse at 50% 0%,#1d2a40 0%,#131b29 70%); border:1px solid rgba(200,169,110,.12); border-radius:9px; padding:.25rem; }
        .rdo-bicos-svg { display:block; width:100%; min-width:820px; height:auto; }
        .rdo-bicos-svg text { font-family:'Barlow',sans-serif; fill:#8899AA; }
        .rdo-map-title { font:600 12px 'Barlow Condensed',sans-serif; letter-spacing:.14em; fill:#CDD5E0; }
        .rdo-map-center-chip { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.12em; fill:#0D1117; }
        .rdo-map-num,.rdo-map-row { font:600 10px 'Barlow Condensed',sans-serif; fill:#CDD5E0; }
        .rdo-map-block { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.1em; fill:#C8A96E; }
        .rdo-map-pipe { stroke:#8a7f4a; stroke-width:4; stroke-linecap:round; }
        .rdo-map-flow { stroke:#6cb6ff; stroke-width:2; stroke-dasharray:10 8; }
        .rdo-map-center-open { fill:#2fb8a6; stroke:#9ae8dc; }
        .rdo-map-center-obstructed { fill:#d94f4f; stroke:#ff9a9a; stroke-width:2; }
        .rdo-map-nozzle-circle { stroke-width:1.2; }
        .rdo-map-open .rdo-map-nozzle-circle { fill:#3DAB6A; stroke:#a0e3bb; }
        .rdo-map-closed .rdo-map-nozzle-circle { fill:#3a1c22; stroke:#c24747; }
        .rdo-map-obstructed .rdo-map-nozzle-circle { fill:#d94f4f; stroke:#ff9a9a; }
        .rdo-map-missing .rdo-map-nozzle-circle { fill:#3b2a16; stroke:#e8a838; }
        .rdo-map-cap { stroke:#d94f4f; stroke-width:1.4; }
        .rdo-map-missing-mark { stroke:#fde3a7; stroke-width:1.5; }
        .rdo-map-beak { fill:#7fd9a0; stroke:#a0e3bb; stroke-width:.8; }
    </style>
</head>
<body>

<!-- ── OVERLAYS ── -->
<div id="overlay-left" class="overlay" onclick="toggleLeft()"></div>
<div id="overlay-right" class="overlay" onclick="toggleRight()"></div>

<!-- ── MOBILE TOPBAR ── -->
<div class="topbar-mobile">
    <button class="topbar-btn" onclick="toggleLeft()"><i class="bi bi-list"></i></button>
    <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.2rem;font-weight:700;color:var(--ore);">SIGM</span>
    <button class="topbar-btn" onclick="toggleRight()"><i class="bi bi-person-circle"></i></button>
</div>

<!-- ── LEFT SIDEBAR ── -->
<nav id="sidebar-left" class="sidebar">
    <div class="sidebar-brand">
        <div class="sigm">SIGM</div>
        <div class="company">Plus Mineral S.A.</div>
    </div>

    <div class="sidebar-scroll">
        <div class="nav-section">Principal</div>
        <a href="dashboard.php" class="nav-item active"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>

        <?php if (in_array($cargo_usuario, array_merge($acesso_operacional, $acesso_logistico, $acesso_gerencial, $acesso_supervisao))): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Operacional</div>
        <a href="producao/producao.php" class="nav-item"><i class="bi bi-hammer"></i> Produção</a>
        <a href="rdo/listar_rdos.php" class="nav-item"><i class="bi bi-journal-text"></i> RDO Digital</a>
        <a href="RelatorioDiario/index.php" class="nav-item"><i class="bi bi-clipboard-data"></i> Relatório Diário</a>
        <a href="rdo/dashboard_bicos_pato.php" class="nav-item"><i class="bi bi-speedometer2"></i> Dashboard dos bicos de pato</a>
        <a href="manutencao/solicitar_servico.php" class="nav-item"><i class="bi bi-tools"></i> Solicitar Manutenção</a>
        <?php if (in_array($cargo_usuario, $acesso_qualidade)): ?>
        <a href="qualidade/dashboard_qualidade.php" class="nav-item"><i class="bi bi-shield-check"></i> Qualidade</a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_supervisao)): ?>
        <a href="relatorios.php" class="nav-item"><i class="bi bi-bar-chart-line"></i> Relatórios BI</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, array_merge($acesso_tecnico, $acesso_mecanica, $acesso_eletrica))): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Ordem de Serviço</div>
        <a href="manutencao/executar_os.php" class="nav-item"><i class="bi bi-gear-wide-connected"></i> Ordens</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_tecnico)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Manutenção</div>
        <a href="manutencao/gerenciar_os.php" class="nav-item"><i class="bi bi-gear-wide-connected"></i> Gestão de Manutenção</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_logistico)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Logística</div>
        <a href="frotas/frota.php" class="nav-item"><i class="bi bi-truck"></i> Controle de Frotas</a>
        <?php endif; ?>

        <?php if ($is_almoxarife || in_array($cargo_usuario, $acesso_almoxarife)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Suprimentos</div>
        <a href="almoxarifado/almoxarifado_dashboard.php" class="nav-item"><i class="bi bi-box-seam-fill"></i> Almoxarifado</a>
        <?php endif; ?>
        <?php if (in_array($cargo_usuario, $acesso_administrativo)): ?>
        <a href="Compras/facilities.php" class="nav-item"><i class="bi bi-building"></i> Facilities</a>
        <?php endif; ?>

        <?php if ($is_seguranca || in_array($cargo_usuario, $acesso_seguranca)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Segurança</div>
        <a href="seguranca/seguranca_dashboard.php" class="nav-item"><i class="bi bi-shield-shaded"></i> SSMA</a>
        <?php endif; ?>

        <?php if ($is_logistico || in_array($cargo_usuario, $acesso_logistico)): ?>
        <a href="seguranca/visualizar_credencial.php?matricula=<?= rawurlencode($mat) ?>" target="_blank" class="nav-item">
            <i class="bi bi-person-badge"></i> Credencial Digital
            <span class="badge-nav">VIEW</span>
        </a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_dp)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Recursos Humanos</div>
        <a href="dp/gestao_dp.php" class="nav-item"><i class="bi bi-people-fill"></i> Gestão de Pessoal (DP)</a>
        <a href="dp/ponto.php" class="nav-item"><i class="bi bi-calendar3"></i> Ponto Eletrônico</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_gerencial)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Gerência</div>
        <a href="admin/configuracoes_metas.php" class="nav-item"><i class="bi bi-sliders"></i> Metas do Sistema</a>
        <a href="../relatorios/relatorio_executivo.php" class="nav-item"><i class="bi bi-bar-chart-line"></i> Relatório Executivo</a>
        <a href="../relatorios/calendario.php" class="nav-item"><i class="bi bi-calendar3"></i> Calendário</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_master)): ?>
        <div class="nav-section" style="margin-top:0.5rem;color:var(--danger);">Master</div>
        <a href="admin/admin_usuarios.php" class="nav-item" style="color:rgba(244,160,160,0.7)"><i class="bi bi-shield-lock-fill" style="color:var(--danger)"></i> Gerenciar Usuários</a>
        <a href="admin/logs_sistema.php" class="nav-item" style="color:rgba(244,160,160,0.7)"><i class="bi bi-terminal" style="color:var(--danger)"></i> Logs</a>
        <?php endif; ?>

        <div class="nav-section" style="margin-top:0.5rem;">Canais</div>
        <a href="https://plusmineral.com.br/canaldedenuncias/" target="_blank" class="nav-item">
            <i class="bi bi-megaphone"></i> Canal de Denúncias
            <span class="badge-nav" style="background:rgba(200,169,110,0.15);color:var(--ore);font-size:0.55rem;">EXTERNO</span>
        </a>
    </div>

    <div class="sidebar-footer">
        <a href="../perfil/perfil.php" class="user-pill">
            <div class="avatar"><?= strtoupper(substr($nome_usuario ?? 'U', 0, 2)) ?></div>
            <div>
                <div class="user-name"><?= explode(' ', $nome_usuario ?? 'Usuário')[0] ?></div>
                <div class="user-role"><?= $cargo_usuario ?></div>
            </div>
        </a>
        <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-left"></i> &nbsp;Sair do sistema</a>
    </div>
</nav>

<!-- ── RIGHT SIDEBAR (perfil mobile) ── -->
<div id="sidebar-right" class="sidebar-right">
    <div class="card-header" style="border-bottom:1px solid rgba(200,169,110,0.1);">
        <span class="card-title">Perfil & Acessos</span>
        <button class="btn-close-modal" onclick="toggleRight()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div style="padding:1rem;">
        <a href="../perfil/perfil.php" class="user-pill" style="margin-bottom:1rem;">
            <div class="avatar"><?= strtoupper(substr($nome_usuario ?? 'U', 0, 2)) ?></div>
            <div>
                <div class="user-name"><?= explode(' ', $nome_usuario ?? 'Usuário')[0] ?></div>
                <div class="user-role"><?= $cargo_usuario ?></div>
            </div>
        </a>
        <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-left"></i> &nbsp;Sair</a>
    </div>
</div>

<!-- ── MODAL ESPINHA DE PEIXE ── -->
<div id="modalEspinha" class="modal-overlay" onclick="if(event.target===this)closeEspinha()">
    <div class="modal-box">
        <div class="modal-head">
            <h5><i class="bi bi-geo-alt me-2"></i>Mapa de Obstrução — Espinha de Peixe</h5>
            <button class="btn-close-modal" onclick="closeEspinha()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div id="container-espinha" style="background:var(--steel);"></div>
            <div style="text-align:center;margin-top:1rem;font-size:0.72rem;color:var(--mist);">
                <span class="badge danger" style="margin-right:6px;">●</span> Bico com obstrução detectada
            </div>
        </div>
    </div>
</div>

<!-- ── MAIN ── -->
<main id="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title">Painel <span>Operacional</span></div>
            <div class="page-sub"><?= $nome_usuario ?> &nbsp;·&nbsp; <?= $cargo_usuario ?></div>
        </div>

        <div class="status-bar">
            <div class="status-item">
                <i class="bi bi-clock-fill text-ore" style="color:var(--ore)"></i>
                <span class="val" id="relogio_vivo">00:00:00</span>
            </div>
            <div class="status-item">
                <i class="bi bi-thermometer-half" style="color:var(--danger)"></i>
                <span class="val"><?= $temp_atual ?>°C</span>
            </div>
            <div class="status-item">
                <i class="bi bi-cloud-sun-fill" style="color:var(--warning)"></i>
                <span><?= $clima_desc ?></span>
            </div>
        </div>
    </div>

    <!-- ── ALERTS ── -->

    <?php if ($exibir_alerta_senha_inicial): ?>
    <div class="alert-box warning mb-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
        <div>
            <div class="alert-title">Alteração obrigatória da senha inicial</div>
            <div class="alert-desc">Sua senha inicial ainda está ativa. Altere-a agora no perfil antes de continuar usando a senha padrão.</div>
        </div>
        <a href="perfil/perfil.php" class="btn-alert warning">Alterar senha</a>
    </div>
    <?php endif; ?>
    
    <?php if (($is_dp || $is_master) && $exibir_alerta_assinaturas_geral): ?>
    <section class="sig-alert">
        <div class="sig-alert-header">
            <div class="sig-alert-icon">
                <i class="bi bi-pen-fill"></i>
            </div>
            <div>
                <div class="sig-alert-title">Assinaturas Pendentes</div>
                <div class="sig-alert-sub">Colaboradores aguardando regularização de cautelas</div>
            </div>
        </div>

        <div class="sig-pending-grid">
            <?php foreach($lista_pendencias_geral as $p): ?>
                <div class="sig-pending-item">
                    <div>
                        <span class="sig-pending-mat">MAT: <?= htmlspecialchars($p['matricula']) ?></span>
                        <div class="sig-pending-name"><?= htmlspecialchars($p['nome_completo']) ?></div>
                    </div>
                    <span class="sig-badge-pending">
                        <?= $p['total_pendente'] ?> <small>ITENS</small>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-4 pt-3 border-top border-secondary d-flex justify-content-center justify-content-md-end">
            <a href="almoxarifado/relatorio_pendencias.php" class="btn btn-sm btn-sigma-outline px-4 fw-bold">
                <i class="bi bi-file-earmark-text me-2"></i>Ver Relatório Detalhado
            </a> 
        </div>
    </section>
<?php endif; ?>


<!-- ── TRAINING EXPIRATION ALERTS ── -->
    <?php if (($is_dp || $is_master) && !empty($alertas_treinamento_vencidos)): ?>
    <div class="alert-banner training-expired">
        <div class="alert-head">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <strong>Treinamentos vencidos</strong>
        </div>
        <p>Última realização vencida para estes treinamentos:</p>
        <ul>
            <?php foreach ($alertas_treinamento_vencidos as $alerta): ?>
            <li>
                <strong><?= htmlspecialchars($alerta['nome_completo']) ?></strong>
                &nbsp;·&nbsp; Mat: <?= htmlspecialchars($alerta['matricula']) ?>
                &nbsp;·&nbsp; <?= htmlspecialchars($alerta['nome_treinamento']) ?>
                &nbsp;·&nbsp; Venceu em <strong><?= date('d/m/Y', strtotime($alerta['data_vencimento'])) ?></strong>
                (há <?= abs((int)$alerta['dias_restantes']) ?> dias)
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php if (($is_dp || $is_master) && !empty($alertas_treinamento_vencendo)): ?>
    <div class="alert-banner">
        <div class="alert-head">
            <i class="bi bi-clock-history"></i>
            <strong>Treinamentos vencendo</strong>
        </div>
        <p>Última realização com vencimento nos próximos 30 dias:</p>
        <ul>
            <?php foreach ($alertas_treinamento_vencendo as $alerta): ?>
            <li>
                <strong><?= htmlspecialchars($alerta['nome_completo']) ?></strong>
                &nbsp;·&nbsp; Mat: <?= htmlspecialchars($alerta['matricula']) ?>
                &nbsp;·&nbsp; <?= htmlspecialchars($alerta['nome_treinamento']) ?>
                &nbsp;·&nbsp; Vence em <strong><?= date('d/m/Y', strtotime($alerta['data_vencimento'])) ?></strong>
                (<?= (int)$alerta['dias_restantes'] ?> dias)
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    
    
    <?php if ($tem_obstrucao): ?>
    <div class="alert-box danger mb-2">
        <i class="bi bi-exclamation-octagon-fill alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title">Alerta: Obstrução na Espinha de Peixe</div>
            <div class="alert-desc">
                Falha na distribuição de água nos bicos de pato.
                <?php foreach ($mapa_bicos as $bico): ?>
                    <span class="badge danger" style="margin:2px;"><?= htmlspecialchars($bico) ?></span>
                <?php endforeach; ?>
                <span style="display:block;font-size:0.65rem;margin-top:4px;color:var(--mist)">
                    Última atualização: <?= $data_ultima_rdo ?>
                </span>
            </div>
        </div>
        <button class="btn-alert danger" onclick="openEspinha()">Ver Mapa</button>
    </div>
    <?php endif; ?>

    <?php if ($pendentes_count > 0): ?>
    <div class="alert-box warning mb-2">
        <i class="bi bi-pen-fill alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title">Assinaturas Pendentes</div>
            <div class="alert-desc">
                Você possui <strong><?= $pendentes_count ?></strong> entrega(s) de EPI aguardando conferência e assinatura digital.
            </div>
        </div>
        <a href="perfil/assinatura_epi.php" class="btn-alert warning">Assinar</a>
    </div>
    <?php endif; ?>

    <?php if (($is_admin || $is_master) && $exibir_alerta_unificado):
        $tem_vencido = false;
        foreach($alertas_gerais as $c) { if($c['dias'] < 0) { $tem_vencido = true; break; } }
        $box_type = $tem_vencido ? 'danger' : 'warning';
        $titulo_al = $tem_vencido ? 'Pendências Vencidas na Frota' : 'Vencimentos Próximos na Frota';
    ?>
    <div class="alert-box <?= $box_type ?> mb-2">
        <i class="bi bi-truck alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title"><?= $titulo_al ?></div>
            <div class="alert-desc">
                <?php foreach ($alertas_gerais as $item):
                    $iv = ($item['dias'] < 0);
                ?>
                <div style="margin-bottom:3px;">
                    <span class="badge <?= $iv ? 'danger' : 'warning' ?>"><?= $iv ? 'VENCIDO' : 'Em '.$item['dias'].'d' ?></span>
                    &nbsp;[<?= strtoupper($item['tipo']) ?>] <?= $item['modelo'] ?> — <?= $item['prefixo'] ?>
                    <span style="color:var(--mist);font-size:0.7rem;">(<?= date('d/m/Y', strtotime($item['data_venc'])) ?>)</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="frota.php" class="btn-alert <?= $box_type ?>">Ver Frota</a>
    </div>
    <?php endif; ?>
    
    <?php if (($is_dp || $is_master) && $exibir_alerta): ?>
<div class="container mt-4 px-2 px-md-3"> <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="d-flex flex-column flex-sm-row"> <div style="width: 10px; min-height: 10px; background: #b08d57;" class="d-none d-sm-block"></div>
            <div style="height: 10px; background: #b08d57;" class="d-block d-sm-none w-100"></div> 
            
            <div class="card-body bg-white p-3 p-md-4"> <div class="d-flex align-items-center mb-3">
                    <div class="rounded-circle bg-warning bg-opacity-10 p-2 me-3">
                        <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark" style="font-size: 1.1rem;">Atenção DP: Contratos de Experiência</h5>
                        <p class="text-muted small mb-0">Pendências de efetivação para os próximos 7 dias:</p>
                    </div>
                </div>

                <div class="row g-2 g-md-3"> <?php foreach($lista_alertas as $f): 
                        $cor_vencido = ($f['dias_para_vencer'] < 0) ? 'text-danger' : 'text-dark';
                        $bg_badge = ($f['dias_para_vencer'] < 0) ? 'bg-danger' : 'bg-warning text-dark';
                    ?>
                    <div class="col-12 col-sm-6 col-md-4"> <div class="p-3 border rounded-3 bg-light bg-opacity-50 h-100">
                            <div class="fw-bold <?= $cor_vencido ?> text-truncate"><?= $f['nome_completo'] ?></div>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <small class="text-muted"><i class="bi bi-calendar-check me-1"></i> <?= date('d/m/Y', strtotime($f['data_vencimento'])) ?></small>
                                <span class="badge <?= $bg_badge ?> rounded-pill" style="font-size: 0.65rem;">
                                    <?= ($f['dias_para_vencer'] < 0) ? 'Vencido' : 'Em ' . $f['dias_para_vencer'] . ' dias' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-3 pt-3 border-top text-center text-md-end"> <a href="dp/gestao_dp.php" class="btn btn-sm btn-outline-dark rounded-pill px-4 fw-bold w-100 w-md-auto">
                        Tratar no Painel de RH <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<br>

    <!-- ── PERIOD SELECTOR ── -->
    <div style="display:flex;justify-content:flex-end;margin-bottom:1rem;">
        <div class="period-selector">
            <a href="?periodo=7"  class="<?= $per_dias_sel == 7  ? 'active' : '' ?>">7 dias</a>
            <a href="?periodo=15" class="<?= $per_dias_sel == 15 ? 'active' : '' ?>">15 dias</a>
            <a href="?periodo=30" class="<?= $per_dias_sel == 30 ? 'active' : '' ?>">30 dias</a>
        </div>
    </div>

    <!-- ── KPI ROW (PERÍODO) ── -->
    <div class="kpi-row mb-3">
        <div class="kpi-cell">
            <div class="kpi-label">Horas Calendário</div>
            <div class="kpi-value"><?= number_format($per_min_cal / 60, 1, ',', '.') ?><small style="font-size:1rem;font-weight:400;color:var(--mist);">h</small></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Disp. Física (DF)</div>
            <div class="kpi-value success"><?= number_format($per_df_pct, 1) ?>%</div>
            <div class="kpi-sub">Disponível: <?= number_format(($per_min_cal - $per_res['manut_para_df']) / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_df_pct) ?>%;background:var(--success);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">HM — Manutenção</div>
            <div class="kpi-value danger"><?= number_format($per_hm_pct, 1) ?>%</div>
            <div class="kpi-sub">M: <?= number_format($per_res['mecanica']/60, 1) ?>h &nbsp;·&nbsp; E: <?= number_format($per_res['eletrica']/60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_hm_pct) ?>%;background:var(--danger);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Pi — Operação</div>
            <div class="kpi-value info"><?= number_format($per_p1_pct, 1) ?>%</div>
            <div class="kpi-sub"><?= number_format($per_res['p1'] / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_p1_pct) ?>%;background:var(--info);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Pe — Itaminas</div>
            <div class="kpi-value warning"><?= number_format($per_p2_pct, 1) ?>%</div>
            <div class="kpi-sub"><?= number_format($per_res['p2'] / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_p2_pct) ?>%;background:var(--warning);"></div></div>
        </div>
        <div class="kpi-cell" style="background:rgba(200,169,110,0.05);">
            <div class="kpi-label">Utilização Efetiva</div>
            <div class="kpi-value ore"><?= number_format($per_ut_pct, 1, ',', '.') ?>%</div>
            <div class="kpi-sub">Meta: 80%</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_ut_pct) ?>%;background:var(--ore);"></div></div>
        </div>
    </div>

    <!-- ── HM APROVEITADO ── -->
    <div class="card mb-3" style="animation-delay:0.05s;">
        <div class="card-header">
            <span class="card-title">HM Aproveitado em Janela Pe (Manutenção Preventiva Oportunista)</span>
        </div>
        <div class="card-body" style="display:flex;gap:2rem;justify-content:center;flex-wrap:wrap;">
            <?php foreach(['Mecânica'=>'mecanica_aprov','Elétrica'=>'eletrica_aprov','Processo'=>'processo_aprov'] as $lbl => $key): ?>
            <div style="text-align:center;">
                <div class="kpi-label"><?= $lbl ?></div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--ore);">
                    <?= round($per_res[$key] / 60, 1) ?>h
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── LAST RDO HEADER ── -->
    <div class="card mb-3" style="animation-delay:0.1s;">
        <div class="card-header">
            <span class="card-title">Indicadores — Último RDO &nbsp;
                <span style="color:var(--mist);font-weight:400;"><?php if ($ult_id !== null && $ult_data !== null): ?>#<?= (int)$ult_id ?> · <?= date('d/m/Y', strtotime($ult_data)) ?><?php else: ?>Sem RDO disponível<?php endif; ?></span>
            </span>
            <?php $ult_cor_meta = ($ult_ut_pct >= 80) ? 'success' : 'warning'; ?>
            <span class="badge <?= $ult_cor_meta ?>"><?= ($ult_ut_pct >= 80) ? 'Dentro da meta' : 'Abaixo da meta' ?></span>
        </div>
        <div class="card-body">
            <div class="kpi-row" style="border:none;border-radius:var(--radius);margin-bottom:1rem;">
                <div class="kpi-cell" style="border-radius:var(--radius) 0 0 var(--radius);">
                    <div class="kpi-label">Disp. Física (DF)</div>
                    <div class="kpi-value success"><?= number_format($ult_df_pct, 1) ?>%</div>
                    <div class="kpi-sub">Impacto só de HM</div>
                    <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= $ult_df_pct ?>%;background:var(--success);"></div></div>
                </div>
                <div class="kpi-cell">
                    <div class="kpi-label">Utilização (UT)</div>
                    <div class="kpi-value <?= $ult_cor_meta ?>"><?= number_format($ult_ut_pct, 1) ?>%</div>
                    <div class="kpi-sub">Meta: 80%</div>
                    <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= $ult_ut_pct ?>%;background:var(--<?= $ult_cor_meta ?>);"></div></div>
                </div>
                <div class="kpi-cell" style="border-radius:0 var(--radius) var(--radius) 0;">
                    <div class="kpi-label">Tempo Calendário</div>
                    <div class="kpi-value"><?= round($ult_min_cal / 60, 1) ?><small style="font-size:1rem;font-weight:400;color:var(--mist);">h</small></div>
                    <div class="kpi-sub"><?= $ult_data === null ? 'Sem dados do turno' : (($ult_data === date('Y-m-d')) ? 'Turno em andamento' : 'Turno encerrado') ?></div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <div class="kpi-label" style="margin-bottom:6px;">Paradas Pi — Operação</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--info);"><?= round($ult_res['p1'] / 60, 1) ?>h</span>
                        <span class="badge info"><?= number_format($ult_p1_pct, 1) ?>%</span>
                    </div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= $ult_p1_pct ?>%;background:var(--info);"></div></div>
                </div>
                <div>
                    <div class="kpi-label" style="margin-bottom:6px;">Paradas Pe — Itaminas</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--warning);"><?= round($ult_res['p2'] / 60, 1) ?>h</span>
                        <span class="badge warning"><?= number_format($ult_p2_pct, 1) ?>%</span>
                    </div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= $ult_p2_pct ?>%;background:var(--warning);"></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── MANUTENÇÃO + APROVEITAMENTO ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.15s;">
            <div class="card-header"><span class="card-title">Manutenção Realizada — Total RDO</span></div>
            <div class="card-body" style="display:flex;gap:0;justify-content:stretch;">
                <?php foreach(['Mecânica'=>'mecanica','Elétrica'=>'eletrica','Processo'=>'processo'] as $lbl=>$k): ?>
                <div style="flex:1;text-align:center;padding:0 0.5rem;border-right:1px solid rgba(200,169,110,0.08);">
                    <div class="kpi-label"><?= $lbl ?></div>
                    <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.5rem;font-weight:700;color:var(--white);"><?= round($ult_res[$k] / 60, 1) ?>h</div>
                </div>
                <?php endforeach; ?>
                <div style="flex:0;width:1px;"></div>
            </div>
        </div>

        <div class="card" style="border-left:3px solid var(--warning);animation-delay:0.2s;">
            <div class="card-header"><span class="card-title" style="color:var(--warning);">Aproveitado em Janela Itaminas (Pe)</span></div>
            <div class="card-body" style="display:flex;gap:0;justify-content:stretch;">
                <?php
                $manuts = [
                    'MEC (P2)' => ['total'=>$ult_res['mecanica'],'aprov'=>$ult_res['mecanica_aprov']],
                    'ELE (P2)' => ['total'=>$ult_res['eletrica'],'aprov'=>$ult_res['eletrica_aprov']],
                    'PROC (P2)' => ['total'=>$ult_res['processo'],'aprov'=>$ult_res['processo_aprov']]
                ];
                foreach($manuts as $label => $dados):
                    $total_horas = $dados['total'] / 60;
                    $pct_aprov = ($total_horas > 0) ? ($dados['aprov'] / $total_horas) * 100 : 0;
                ?>
                <div style="flex:1;text-align:center;padding:0 0.5rem;border-right:1px solid rgba(200,169,110,0.08);">
                    <div class="kpi-label"><?= $label ?></div>
                    <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.5rem;font-weight:700;color:var(--warning);"><?= round($dados['aprov'], 1) ?><small style="font-size:0.8rem;font-weight:400;"> min</small></div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= min(100,$pct_aprov) ?>%;background:var(--warning);"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ── PARADAS TABLE ── -->
    <div class="card mb-3" style="animation-delay:0.25s;">
        <div class="card-header"><span class="card-title">Registro de Paradas — Último RDO</span></div>
        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Área / Tipo</th>
                        <th>Início</th>
                        <th>Término</th>
                        <th>Duração</th>
                        <th>Motivo</th>
                        <th style="text-align:right;">Aprov. Pe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($query_paradas && $query_paradas->num_rows > 0):
                        $query_paradas->data_seek(0);
                        while($p = $query_paradas->fetch_assoc()):
                            $area_lower = mb_strtolower($p['area']);
                            if(strpos($area_lower,'itaminas') !== false)        $tipo_badge = 'warning';
                            elseif(strpos($area_lower,'mecanica') !== false || strpos($area_lower,'eletrica') !== false) $tipo_badge = 'danger';
                            else $tipo_badge = 'info';
                    ?>
                    <tr>
                        <td><span class="badge <?= $tipo_badge ?>"><?= htmlspecialchars($p['area']) ?></span></td>
                        <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                        <td><?= (!empty($p['horario_retomada']) && $p['horario_retomada'] != '00:00:00') ? date('H:i', strtotime($p['horario_retomada'])) : date('H:i', strtotime($p['hora_termino'])) ?></td>
                        <td class="fw-bold"><?= round($p['real_min'] / 60, 1) ?>h</td>
                        <td class="text-muted"><?= htmlspecialchars($p['motivo']) ?></td>
                        <td style="text-align:right;">
                            <?php if(isset($p['aproveitado_p2']) && $p['aproveitado_p2'] == 'Sim'): ?>
                            <span class="badge success"><i class="bi bi-check-circle"></i> Sim</span>
                            <?php else: ?>
                            <span style="color:rgba(136,153,170,0.3);">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--mist);padding:2rem;">Nenhum registro encontrado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── METAS DE PRODUÇÃO ── -->
    <div class="grid-3 mb-3">
        <?php foreach($metas_cards as $meta): ?>
        <div class="card" style="animation-delay:0.3s;">
            <div class="card-body">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.5rem;">
                    <div class="kpi-label">Produção <?= $meta[0] ?></div>
                    <span class="badge <?= $meta[3] ?>"><?= round($meta[2]) ?>%</span>
                </div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.8rem;font-weight:700;color:var(--white);">
                    <?= number_format($meta[1], 1, ',', '.') ?> <small style="font-size:1rem;font-weight:400;color:var(--mist);">m³</small>
                </div>
                <div class="kpi-sub">Meta: <?= number_format($meta[2], 0, ',', '.') ?> m³</div>
                <div class="kpi-progress" style="margin-top:8px;">
                    <div class="kpi-progress-bar" style="width:<?= min($meta[3], 100) ?>%;background:var(--ore);"></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ── MIX QUALIDADE + PRODUTIVIDADE ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.35s;">
            <div class="card-header"><span class="card-title">Mix de Qualidade (Mês)</span></div>
            <div class="card-body">
                <div style="display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap;">
                    <div style="display:flex;flex-direction:column;gap:10px;flex-shrink:0;">
                        <div>
                            <span class="badge success">+ 62%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_high, 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <span class="badge warning">60–62%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_std, 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <span class="badge danger">- 60%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_low, 0, ',', '.') ?></div>
                        </div>
                    </div>
                    <div style="flex:1;min-width:160px;height:200px;position:relative;">
                        <canvas id="chartMix"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="hero-productivity" style="animation-delay:0.4s;">
            <div class="hero-label">Produtividade Efetiva Hoje</div>
            <div class="hero-value"><?= number_format($m3_hora_efetivo, 1, ',', '.') ?></div>
            <div class="hero-unit">m³/h Líquido</div>
            <div class="hero-divider"></div>
            <div class="hero-stats">
                <div><span>Disponibilidade: </span>
                    <strong class="<?= $df_valor < 85 ? 'bad' : 'good' ?>"><?= number_format($df_valor, 1) ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- ── ÁREAS AFETADAS + RDO RECENTES ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.45s;">
            <div class="card-header"><span class="card-title"><i class="bi bi-pie-chart-fill me-2" style="color:var(--ore);"></i>Áreas Afetadas (7 dias)</span></div>
            <div class="card-body">
                <div style="height:220px;position:relative;"><canvas id="chartAreas"></canvas></div>
                <div class="insight-strip">
                    <i class="bi bi-lightbulb-fill"></i>
                    <span id="insight-texto">Analisando tendências de falhas...</span>
                </div>
            </div>
        </div>

        <div class="card" style="animation-delay:0.5s;">
            <div class="card-header"><span class="card-title">RDOs Recentes</span></div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Turno</th>
                            <th>Líder</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $sql_rdo = "SELECT r.*, (SELECT GROUP_CONCAT(DISTINCT area) FROM rdo_paradas WHERE rdo_id = r.id) as areas_paradas FROM rdo_mineracao r ORDER BY r.id DESC LIMIT 5";
                    $rec = $conn->query($sql_rdo);
                    while($r = $rec->fetch_assoc()):
                        $indicadores_rdo = calcularIndicadoresRDO($conn, (int)$r['id']);
                        $alertas_rdo = [];
                        if (isset($r['nivel_agua_ok']) && $r['nivel_agua_ok'] == 0) $alertas_rdo[] = "Nível de Água";
                        if (isset($r['obstrucao_bicos']) && $r['obstrucao_bicos'] == 1) $alertas_rdo[] = "Bico Obstruído";
                        if (isset($r['queda_energia']) && $r['queda_energia'] == 1) $alertas_rdo[] = "Queda de Energia";
                        if (!empty($r['areas_paradas'])) {
                            foreach(explode(',', $r['areas_paradas']) as $area) {
                                if(!empty(trim($area))) $alertas_rdo[] = "Parada ".ucfirst(strtolower(trim($area)));
                            }
                        }
                        $alertas_rdo = array_unique($alertas_rdo);
                    ?>
                    <tr
                        data-rdo-processo-min="<?= (int)$indicadores_rdo['proc'] ?>"
                        data-rdo-ut-percent="<?= number_format($indicadores_rdo['ut'], 1, '.', '') ?>"
                    >
                        <td><strong><?= date('d/m/Y', strtotime($r['data_rdo'])) ?></strong></td>
                        <td><span class="badge neutral">T-<?= $r['turno'] ?></span></td>
                        <td><?= explode(' ', $r['lider_turno'])[0] ?></td>
                        <td>
                            <?php if (empty($alertas_rdo)): ?>
                            <span class="badge success"><i class="bi bi-check-circle"></i> Normal</span>
                            <?php else: ?>
                            <div style="display:flex;flex-wrap:wrap;gap:3px;">
                                <?php foreach(array_slice($alertas_rdo,0,2) as $al): ?>
                                <span class="badge danger"><?= $al ?></span>
                                <?php endforeach; ?>
                                <?php if(count($alertas_rdo)>2): ?>
                                <span class="badge neutral">+<?= count($alertas_rdo)-2 ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.35);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 &nbsp;·&nbsp; Plus Mineral S.A.
    </div>
</main>

<script src="js/mapa_bicos_pato.js"></script>
<script>
// ── RELÓGIO ──
function atualizarRelogio() {
    const d = new Date();
    const pad = n => String(n).padStart(2,'0');
    const el = document.getElementById('relogio_vivo');
    if(el) el.textContent = `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}
setInterval(atualizarRelogio, 1000);
atualizarRelogio();

// ── SIDEBARS ──
function toggleLeft() {
    document.getElementById('sidebar-left').classList.toggle('active');
    document.getElementById('overlay-left').classList.toggle('active');
}
function toggleRight() {
    document.getElementById('sidebar-right').classList.toggle('active');
    document.getElementById('overlay-right').classList.toggle('active');
}
window.addEventListener('resize', () => {
    if(window.innerWidth > 992) {
        document.querySelectorAll('.overlay').forEach(e=>e.classList.remove('active'));
        document.getElementById('sidebar-right').classList.remove('active');
    }
});

// ── MODAL ESPINHA ──
function openEspinha() {
    gerarGradeVisualDashboard();
    document.getElementById('modalEspinha').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeEspinha() {
    document.getElementById('modalEspinha').classList.remove('active');
    document.body.style.overflow = '';
}

function gerarGradeVisualDashboard() {
    if(!window.RdoMapaBicos) return;
    window.RdoMapaBicos.render({
        containerId:'container-espinha',
        map:<?= json_encode($mapa_configurado_bicos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>,
        obstructed:<?= json_encode(implode('|', $mapa_bicos), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>,
        interactive:false
    });
}

// ── CHARTS ──
document.addEventListener('DOMContentLoaded', () => {
    const chartDefaults = {
        color: 'rgba(205,213,224,0.65)',
        plugins: { legend: { labels: { color:'rgba(205,213,224,0.65)', boxWidth:12, padding:16, font:{size:11} } } }
    };

    const ctxMix = document.getElementById('chartMix');
    if(ctxMix) {
        new Chart(ctxMix, {
            type: 'doughnut',
            data: {
                labels: ['High (+62%)', 'Std (60–62%)', 'Low (-60%)'],
                datasets: [{
                    data: [<?= (float)$vol_high ?>, <?= (float)$vol_std ?>, <?= (float)$vol_low ?>],
                    backgroundColor: ['#3DAB6A','#E8A838','#D94F4F'],
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { position:'bottom', labels: chartDefaults.plugins.legend.labels } }
            }
        });
    }

    const ctxAreas = document.getElementById('chartAreas');
    if(ctxAreas) {
        const dadosValores = <?= json_encode($valores) ?>;
        const dadosLabels  = <?= json_encode($labels) ?>;
        new Chart(ctxAreas, {
            type: 'doughnut',
            data: {
                labels: dadosLabels,
                datasets: [{
                    data: dadosValores,
                    backgroundColor: ['#C8A96E','#3DAB6A','#D94F4F','#4A90D9','#E8A838'],
                    hoverOffset: 12,
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { position:'bottom', labels: chartDefaults.plugins.legend.labels } }
            }
        });

        const maxVal = Math.max(...dadosValores);
        const insightEl = document.getElementById('insight-texto');
        if(insightEl && maxVal > 0) {
            const idx = dadosValores.indexOf(maxVal);
            insightEl.innerText = `Área crítica: ${dadosLabels[idx]} concentra o maior volume de paradas recentemente.`;
        } else if(insightEl) {
            insightEl.innerText = 'Operação estável — nenhuma área crítica identificada nos últimos 7 dias.';
        }
    }
});
</script>
</body>
</html>