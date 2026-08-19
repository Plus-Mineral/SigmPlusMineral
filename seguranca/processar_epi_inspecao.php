<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json; charset=utf-8');

$movId = $_POST['movimentacao_id'] ?? null;
$resultado = $_POST['resultado'] ?? 'ruim';
$comentario = $_POST['comentario'] ?? '';

if(!$movId) { echo json_encode(['success'=>false,'message'=>'movimentacao_id ausente']); exit; }

// Ensure columns / table exist
$check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
if(!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
}

$conn->query("CREATE TABLE IF NOT EXISTS epi_inspecoes (
    id INT NOT NULL AUTO_INCREMENT,
    movimentacao_id INT NOT NULL,
    usuario_matricula VARCHAR(40) DEFAULT NULL,
    resultado VARCHAR(20) NOT NULL,
    comentario TEXT,
    inspecionado_por VARCHAR(120) DEFAULT NULL,
    data_inspecao DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_epi_inspec_mov (movimentacao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Insert inspection record
$ins_stmt = $conn->prepare("INSERT INTO epi_inspecoes (movimentacao_id, usuario_matricula, resultado, comentario, inspecionado_por) VALUES (?, NULL, ?, ?, ?)");
$inspector = $_SESSION['user_nome'] ?? ($_SESSION['user'] ?? 'sistema');
$ins_stmt->bind_param('isss', $movId, $resultado, $comentario, $inspector);
$ins_stmt->execute();

$novo_venc = null;
if($resultado === 'boa'){
    // Update validade: soma 6 meses ao maior entre validade atual e hoje
    $upd = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_validade_epi = DATE_ADD(GREATEST(COALESCE(data_validade_epi, CURDATE()), CURDATE()), INTERVAL 6 MONTH) WHERE id = ?");
    $upd->bind_param('i', $movId);
    $upd->execute();

    $sel = $conn->prepare("SELECT data_validade_epi FROM almoxarifado_movimentacao WHERE id = ? LIMIT 1");
    $sel->bind_param('i', $movId);
    $sel->execute();
    $r = $sel->get_result()->fetch_assoc();
    $novo_venc = $r['data_validade_epi'] ?? null;
}

echo json_encode(['success'=>true, 'novo_vencimento'=>$novo_venc, 'novo_vencimento_alt'=>$novo_venc]);
