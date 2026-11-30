<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Retorna os detalhes de um KPI específico via AJAX
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

$kpi = sanitizeInput($_GET['kpi'] ?? '');
$data_ini = sanitizeInput($_GET['data_ini'] ?? '');
$data_fim = sanitizeInput($_GET['data_fim'] ?? '');
$data_vencimento_sql = expressaoDataVencimentoTreinamento('t', 'mtc_venc');

if (empty($kpi)) {
    echo '<p style="color:var(--danger); padding:1rem;">KPI não informado.</p>';
    exit;
}

// Validar datas para os KPIs que dependem de vigência
if (in_array($kpi, ['realizados', 'planejados', 'conformidade'])) {
    if (empty($data_ini) || empty($data_fim)) {
        echo '<p style="color:var(--danger); padding:1rem;">Período de vigência inválido.</p>';
        exit;
    }
}

switch ($kpi) {
    case 'catalogo':
        $sql = "SELECT codigo_nr, nome_treinamento, categoria, carga_horaria, periodicidade, publico_alvo 
                FROM matriz_treinamentos_catalogo 
                WHERE ativo = 1 
                ORDER BY categoria, codigo_nr, nome_treinamento";
        $res = $conn->query($sql);
        
        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Código/NR</th>
                        <th>Treinamento</th>
                        <th>Categoria</th>
                        <th>Carga</th>
                        <th>Periodicidade</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                echo '<tr>
                        <td style="color:var(--ore); font-weight:700;">' . htmlspecialchars($row['codigo_nr']) . '</td>
                        <td>' . htmlspecialchars($row['nome_treinamento']) . '<br><small style="color:var(--mist);">' . htmlspecialchars($row['publico_alvo'] ?? '') . '</small></td>
                        <td><span class="badge cat-badge cat-' . $row['categoria'] . '">' . $row['categoria'] . '</span></td>
                        <td>' . htmlspecialchars($row['carga_horaria']) . '</td>
                        <td>' . htmlspecialchars($row['periodicidade']) . '</td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="5" style="text-align:center; color:var(--mist); padding:1.5rem;">Nenhum item no catálogo.</td></tr>';
        }
        echo '</tbody></table>';
        break;

    case 'realizados':
        $sql = "SELECT t.nome_treinamento, t.data_treinamento, t.carga_horaria, u.nome_completo, u.setor 
                FROM seguranca_treinamentos t 
                LEFT JOIN usuarios u ON u.matricula = t.matricula 
                WHERE t.tipo_registro = 'R' 
                AND t.data_treinamento BETWEEN ? AND ? 
                ORDER BY t.data_treinamento DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $data_ini, $data_fim);
        $stmt->execute();
        $res = $stmt->get_result();

        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Treinamento</th>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Data Realização</th>
                        <th>Carga</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                echo '<tr>
                        <td style="font-weight:500;">' . htmlspecialchars($row['nome_treinamento']) . '</td>
                        <td>' . htmlspecialchars($row['nome_completo'] ?? '—') . '</td>
                        <td style="color:var(--mist);">' . htmlspecialchars($row['setor'] ?? '—') . '</td>
                        <td>' . date('d/m/Y', strtotime($row['data_treinamento'])) . '</td>
                        <td>' . htmlspecialchars($row['carga_horaria'] ?? '—') . '</td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="5" style="text-align:center; color:var(--mist); padding:1.5rem;">Nenhum treinamento realizado no período.</td></tr>';
        }
        echo '</tbody></table>';
        $stmt->close();
        break;

    case 'planejados':
        $sql = "SELECT t.nome_treinamento, t.data_treinamento, t.carga_horaria, u.nome_completo, u.setor 
                FROM seguranca_treinamentos t 
                LEFT JOIN usuarios u ON u.matricula = t.matricula 
                WHERE t.tipo_registro = 'P' 
                  AND t.data_treinamento BETWEEN ? AND ?
                  AND EXISTS (
                      SELECT 1
                      FROM seguranca_treinamentos r
                      WHERE r.tipo_registro = 'R'
                        AND r.matricula = t.matricula
                        AND r.nome_treinamento = t.nome_treinamento
                        AND DATE_SUB(r.data_vencimento, INTERVAL 7 DAY) = t.data_treinamento
                  )
                ORDER BY t.data_treinamento DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $data_ini, $data_fim);
        $stmt->execute();
        $res = $stmt->get_result();

        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Treinamento</th>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Data Planejada</th>
                        <th>Carga</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                echo '<tr>
                        <td style="font-weight:500;">' . htmlspecialchars($row['nome_treinamento']) . '</td>
                        <td>' . htmlspecialchars($row['nome_completo'] ?? '—') . '</td>
                        <td style="color:var(--mist);">' . htmlspecialchars($row['setor'] ?? '—') . '</td>
                        <td>' . date('d/m/Y', strtotime($row['data_treinamento'])) . '</td>
                        <td>' . htmlspecialchars($row['carga_horaria'] ?? '—') . '</td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="5" style="text-align:center; color:var(--mist); padding:1.5rem;">Nenhum treinamento planejado no período.</td></tr>';
        }
        echo '</tbody></table>';
        $stmt->close();
        break;

    case 'conformidade':
        $sql = "SELECT t.nome_treinamento, t.data_treinamento, t.tipo_registro, t.carga_horaria, u.nome_completo, u.setor 
                FROM seguranca_treinamentos t 
                LEFT JOIN usuarios u ON u.matricula = t.matricula 
                WHERE t.data_treinamento BETWEEN ? AND ? 
                ORDER BY t.data_treinamento DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $data_ini, $data_fim);
        $stmt->execute();
        $res = $stmt->get_result();

        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Treinamento</th>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Data</th>
                        <th>Tipo</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $tipo = ($row['tipo_registro'] ?? 'R') === 'P' ? 'planejado' : 'realizado';
                $badge_class = 'badge-' . $tipo;
                $label_tipo = ($row['tipo_registro'] ?? 'R') === 'P' ? 'PLANEJADO' : 'REALIZADO';
                echo '<tr>
                        <td style="font-weight:500;">' . htmlspecialchars($row['nome_treinamento']) . '</td>
                        <td>' . htmlspecialchars($row['nome_completo'] ?? '—') . '</td>
                        <td style="color:var(--mist);">' . htmlspecialchars($row['setor'] ?? '—') . '</td>
                        <td>' . date('d/m/Y', strtotime($row['data_treinamento'])) . '</td>
                        <td><span class="badge ' . $badge_class . '">' . $label_tipo . '</span></td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="5" style="text-align:center; color:var(--mist); padding:1.5rem;">Nenhum registro encontrado no período.</td></tr>';
        }
        echo '</tbody></table>';
        $stmt->close();
        break;

    case 'vencidos':
                $sql = "SELECT u.nome_completo, u.setor, t.nome_treinamento,
                                             ({$data_vencimento_sql}) AS data_vencimento
                FROM seguranca_treinamentos t 
                INNER JOIN usuarios u ON u.matricula = t.matricula 
                                LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                WHERE u.status_conta = 'Ativo' 
                  AND u.visibilidade != 'fantasma' 
                  AND t.tipo_registro = 'R'
                                    AND ({$data_vencimento_sql}) IS NOT NULL
                                    AND ({$data_vencimento_sql}) < CURDATE()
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
                ORDER BY data_vencimento ASC";
        $res = $conn->query($sql);

        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Treinamento Vencido</th>
                        <th>Vencimento</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                echo '<tr>
                        <td style="font-weight:500;">' . htmlspecialchars($row['nome_completo']) . '</td>
                        <td>' . htmlspecialchars($row['setor'] ?? '—') . '</td>
                        <td style="color:var(--danger);">' . htmlspecialchars($row['nome_treinamento']) . '</td>
                        <td><span class="badge badge-vencido">' . date('d/m/Y', strtotime($row['data_vencimento'])) . '</span></td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="4" style="text-align:center; color:var(--success); padding:1.5rem;"><i class="bi bi-check-circle-fill"></i> Nenhum treinamento vencido!</td></tr>';
        }
        echo '</tbody></table>';
        break;

    case 'vencendo':
                $sql = "SELECT u.nome_completo, u.setor, t.nome_treinamento,
                                             ({$data_vencimento_sql}) AS data_vencimento,
                                             DATEDIFF(({$data_vencimento_sql}), CURDATE()) AS dias_restantes
                FROM seguranca_treinamentos t 
                INNER JOIN usuarios u ON u.matricula = t.matricula 
                                LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                WHERE u.status_conta = 'Ativo' 
                  AND u.visibilidade != 'fantasma' 
                  AND t.tipo_registro = 'R'
                                    AND ({$data_vencimento_sql}) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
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
                ORDER BY data_vencimento ASC";
        $res = $conn->query($sql);

        echo '<table class="data-table">
                <thead>
                    <tr>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Treinamento</th>
                        <th>Vence em</th>
                    </tr>
                </thead>
                <tbody>';
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $dias = (int)$row['dias_restantes'];
                $cls = $dias <= 7 ? 'badge-vencido' : 'badge-vencendo';
                echo '<tr>
                        <td style="font-weight:500;">' . htmlspecialchars($row['nome_completo']) . '</td>
                        <td>' . htmlspecialchars($row['setor'] ?? '—') . '</td>
                        <td>' . htmlspecialchars($row['nome_treinamento']) . '</td>
                        <td><span class="badge ' . $cls . '">' . date('d/m/Y', strtotime($row['data_vencimento'])) . ' (' . $dias . ' dias)</span></td>
                      </tr>';
            }
        } else {
            echo '<tr><td colspan="4" style="text-align:center; color:var(--mist); padding:1.5rem;">Nenhum treinamento vencendo nos próximos 30 dias.</td></tr>';
        }
        echo '</tbody></table>';
        break;

    default:
        echo '<p style="color:var(--danger); padding:1rem;">KPI desconhecido.</p>';
        break;
}
