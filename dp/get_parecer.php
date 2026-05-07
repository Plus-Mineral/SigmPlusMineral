<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');
$id = intval($_GET['id']);
$res = $conn->query("SELECT relatorio_html FROM rh_analises_curriculos WHERE id = $id");
$row = $res->fetch_assoc();
?>
<!DOCTYPE html><html><head>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{padding:20px;}</style></head><body>
<?php echo $row['relatorio_html']; ?>
</body></html>
