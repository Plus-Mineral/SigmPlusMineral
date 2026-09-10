<?php
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

$ges_id = isset($_GET['ges_id']) ? (int)$_GET['ges_id'] : 0;
if ($ges_id <= 0) { echo '<p style="text-align:center;padding:2rem;color:var(--mist);">GES inválido.</p>'; exit; }

// Verificar se o GES existe
$check = $conn->query("SELECT id, nome FROM setores_grupos WHERE id = $ges_id AND ativo = 1");
if (!$check || $check->num_rows === 0) {
    echo '<p style="text-align:center;padding:2rem;color:var(--mist);">GES não encontrado.</p>'; exit;
}
$ges = $check->fetch_assoc();

// Catálogo completo + status do vínculo
$sql = "SELECT c.id, c.codigo_nr, c.nome_treinamento, c.categoria, c.icone, c.validade_anos,
               v.obrigatorio AS vinculado_obrigatorio,
               CASE WHEN v.id IS NOT NULL THEN 1 ELSE 0 END AS vinculado
        FROM matriz_treinamentos_catalogo c
        LEFT JOIN matriz_treinamentos_ges v ON v.catalogo_id = c.id AND v.ges_id = $ges_id
        WHERE c.ativo = 1
        ORDER BY c.categoria, c.codigo_nr, c.nome_treinamento";
$res = $conn->query($sql);
if (!$res || $res->num_rows === 0) {
    echo '<p style="text-align:center;padding:2rem;color:var(--mist);">Nenhum treinamento no catálogo.</p>'; exit;
}

$cat_atual = '';
$cat_labels = [
    'SSO' => '⛑ Segurança e Saúde Ocupacional',
    'SAUDE' => '❤️ Programas de Saúde',
    'AMBIENTAL' => '🌱 Meio Ambiente',
    'OPERACIONAL' => '⚙️ Operacional',
];
?>
<table class="vinculo-table">
    <thead>
        <tr>
            <th style="width:40px;text-align:center;">
                <input type="checkbox" id="checkAll" onchange="toggleAll(this)" title="Marcar/Desmarcar todos">
            </th>
            <th style="width:80px;">Exigência</th>
            <th>Treinamento</th>
            <th style="width:120px;">Ícone</th>
            <th style="width:60px;">Cat.</th>
            <th style="width:100px;text-align:center;">Obrigatório</th>
            <th style="width:120px;text-align:center;">Validade global</th>
        </tr>
    </thead>
    <tbody>
        <?php while ($row = $res->fetch_assoc()):
            if ($row['categoria'] !== $cat_atual):
                $cat_atual = $row['categoria'];
        ?>
        <tr style="background:var(--steel);">
            <td colspan="7" style="padding:0.5rem 0.8rem; font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; color:var(--mist);">
                <span class="cat-badge cat-<?= $cat_atual ?>" style="margin-right:0.5rem;"><?= $cat_atual ?></span>
                <?= htmlspecialchars($cat_labels[$cat_atual] ?? $cat_atual) ?>
            </td>
        </tr>
        <?php endif; ?>
        <tr>
            <td style="text-align:center;">
                <input type="checkbox" name="catalogo_ids[]" value="<?= $row['id'] ?>" <?= $row['vinculado'] ? 'checked' : '' ?>
                       onchange="this.closest('tr').querySelector('.obrig-chk').disabled = !this.checked">
            </td>
            <td style="color:var(--ore); font-family:'Barlow Condensed',sans-serif; font-weight:700; font-size:0.8rem;">
                <?= htmlspecialchars($row['codigo_nr']) ?>
            </td>
            <td><?= htmlspecialchars($row['nome_treinamento']) ?></td>
            <td style="text-align:center;">
                <div style="display:flex; flex-direction:column; align-items:center; gap:0.45rem; min-width:110px;">
                    <?php if (!empty($row['icone'])): ?>
                        <img src="../img/<?= htmlspecialchars($row['icone']) ?>" alt="Ícone do treinamento" style="width:36px;height:36px;object-fit:contain;border-radius:8px;border:1px solid rgba(200,169,110,0.25);background:rgba(26,34,51,0.9);padding:2px;">
                    <?php else: ?>
                        <span style="width:36px;height:36px;border-radius:8px;border:1px dashed rgba(200,169,110,0.35);display:flex;align-items:center;justify-content:center;color:var(--mist);"><i class="bi bi-image"></i></span>
                    <?php endif; ?>
                    <input type="file" name="icone_upload[<?= $row['id'] ?>]" accept=".png,.jpg,.jpeg,.gif,.webp,.svg" style="max-width:110px; font-size:0.68rem; color:var(--cloud);">
                </div>
            </td>
            <td><span class="cat-badge cat-<?= $row['categoria'] ?>"><?= $row['categoria'] ?></span></td>
            <td style="text-align:center;">
                <input type="checkbox" name="obrigatorio[]" value="<?= $row['id'] ?>" class="obrig-chk"
                       <?= $row['vinculado_obrigatorio'] ? 'checked' : '' ?>
                       <?= !$row['vinculado'] ? 'disabled' : '' ?>>
            </td>
            <td style="text-align:center;">
                <select name="validade_anos[<?= $row['id'] ?>]" style="width:100px;background:var(--steel);color:var(--cloud);border:1px solid var(--border);border-radius:4px;padding:.25rem;">
                    <?php foreach ([1, 2, 3, 5, 99] as $anos): ?>
                        <option value="<?= $anos ?>" <?= (int)$row['validade_anos'] === $anos ? 'selected' : '' ?>><?= $anos === 99 ? 'Sem limite' : $anos . ' ano' . ($anos > 1 ? 's' : '') ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php endwhile; ?>
    </tbody>
</table>
<script>
function toggleAll(src) {
    document.querySelectorAll('.vinculo-table input[name="catalogo_ids[]"]').forEach(cb => {
        cb.checked = src.checked;
        cb.closest('tr').querySelector('.obrig-chk').disabled = !src.checked;
        if (!src.checked) cb.closest('tr').querySelector('.obrig-chk').checked = false;
    });
}
</script>
