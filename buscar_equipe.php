<?php
require_once(__DIR__ . '/cfg/config.php');

$turno = sanitizeInput($_GET['turno'] ?? 'A');
$allowedTurnos = ['A', 'B', 'C', 'D'];
$turno = in_array($turno, $allowedTurnos, true) ? $turno : 'A';

$query = "SELECT id, nome_completo, funcao FROM usuarios WHERE turno = ? AND status_conta = 'ativo' ORDER BY nome_completo ASC";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $turno);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
   // No seu buscar_equipe.php
while ($op = $result->fetch_assoc()) {
    echo '
    <div class="col-12 mb-2">
        <div class="presence-card d-flex justify-content-between align-items-center shadow-sm p-3 border rounded bg-white">
            <div class="pe-3">
                <span class="fw-bold d-block text-uppercase" style="font-size: 0.9rem; letter-spacing: 0.5px;">' . htmlspecialchars($op['nome_completo'], ENT_QUOTES, 'UTF-8') . '</span>
                <span class="text-muted small">' . htmlspecialchars($op['funcao'], ENT_QUOTES, 'UTF-8') . '</span>
            </div>
            <div class="btn-group">
                <input type="radio" class="btn-check" name="presenca['. $op['id'] .']" id="p_sim_'. $op['id'] .'" value="presente" checked>
                <label class="btn btn-outline-success px-3" for="p_sim_'. $op['id'] .'">P</label>
                
                <input type="radio" class="btn-check" name="presenca['. $op['id'] .']" id="p_nao_'. $op['id'] .'" value="ausente">
                <label class="btn btn-outline-danger px-3" for="p_nao_'. $op['id'] .'">F</label>
            </div>
        </div>
    </div>';
}
} else {
    echo '<div class="col-12"><p class="text-muted small p-3">Nenhum operador encontrado para o Turno ' . htmlspecialchars($turno, ENT_QUOTES, 'UTF-8') . '.</p></div>';
}
?>