<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Exportar registros como CSV
 * Filtros: período (data_inicio / data_fim), tipo (P/R), catalogo_id
 * Segurança: ACL + prepared statements
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');

// ── Filtros ───────────────────────────────────────────────────────────────────
$data_inicio = sanitizeInput($_GET['data_inicio'] ?? '2025-07-01');
$data_fim    = sanitizeInput($_GET['data_fim']    ?? '2026-06-30');
$tipo        = in_array($_GET['tipo'] ?? '', ['P', 'R', '']) ? ($_GET['tipo'] ?? '') : '';
$catalogo_id = isset($_GET['catalogo_id']) ? (int)$_GET['catalogo_id'] : 0;

// ── Monta query ───────────────────────────────────────────────────────────────
$where  = ["st.data_treinamento BETWEEN ? AND ?"];
$params = [$data_inicio, $data_fim];
$types  = 'ss';

if ($tipo !== '') {
    $where[]  = "st.tipo_registro = ?";
    $params[] = $tipo;
    $types   .= 's';
}
if ($catalogo_id > 0) {
    $where[]  = "st.catalogo_id = ?";
    $params[] = $catalogo_id;
    $types   .= 'i';
}

$sql = "SELECT
            st.id,
            st.matricula,
            u.nome_completo,
            u.setor,
            u.funcao,
            mtc.codigo_nr,
            mtc.nome_treinamento,
            mtc.carga_horaria   AS carga_catalogo,
            st.carga_horaria    AS carga_realizada,
            mtc.periodicidade,
            mtc.publico_alvo,
            st.tipo_registro,
            st.data_treinamento,
            st.data_vencimento,
            st.instrutor,
            st.local_treinamento,
            st.observacoes,
            st.bloqueia_credencial
        FROM seguranca_treinamentos st
        LEFT JOIN usuarios u
            ON u.matricula = st.matricula
        LEFT JOIN matriz_treinamentos_catalogo mtc
            ON mtc.id = st.catalogo_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY st.data_treinamento DESC, mtc.codigo_nr, u.nome_completo";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

// ── Cabeçalhos HTTP para download ─────────────────────────────────────────────
$filename = 'matriz_treinamentos_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// BOM para UTF-8 (compatibilidade Excel)
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

// Cabeçalho
fputcsv($out, [
    'ID',
    'Matrícula',
    'Nome Completo',
    'Setor',
    'Função',
    'Código NR',
    'Treinamento',
    'Carga (Catálogo)',
    'Carga (Realizada h)',
    'Periodicidade',
    'Público Alvo',
    'Tipo (P/R)',
    'Data Treinamento',
    'Data Vencimento',
    'Instrutor',
    'Local',
    'Observações',
    'Bloqueia Credencial',
], ';');

// Linhas
while ($row = $result->fetch_assoc()) {
    fputcsv($out, [
        $row['id'],
        $row['matricula'],
        $row['nome_completo']    ?? '',
        $row['setor']            ?? '',
        $row['funcao']           ?? '',
        $row['codigo_nr']        ?? '',
        $row['nome_treinamento'] ?? '',
        formatarCargaHoraria($row['carga_catalogo'] ?? null),
        formatarCargaHoraria($row['carga_realizada'] ?? null),
        $row['periodicidade']    ?? '',
        $row['publico_alvo']     ?? '',
        $row['tipo_registro']    === 'R' ? 'Realizado' : 'Planejado',
        $row['data_treinamento'] ?? '',
        $row['data_vencimento']  ?? '',
        $row['instrutor']        ?? '',
        $row['local_treinamento'] ?? '',
        $row['observacoes']      ?? '',
        $row['bloqueia_credencial'] ? 'Sim' : 'Não',
    ], ';');
}

fclose($out);
exit;
