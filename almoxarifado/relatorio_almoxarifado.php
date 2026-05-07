<?php
session_start();
require_once('../cfg/config.php');

$f_id = $_GET['f_id'] ?? '';
$f_mat = $_GET['f_mat'] ?? '';

$sql = "SELECT s.*, i.nome as produto_nome, u.nome_completo as funcionario_nome 
        FROM almoxarifado_saidas s
        LEFT JOIN almoxarifado_itens i ON s.item_id = i.id
        LEFT JOIN usuarios u ON s.matricula_funcionario = u.matricula";

$filtros = [];
if($f_id) $filtros[] = "s.item_id = '$f_id'";
if($f_mat) $filtros[] = "s.matricula_funcionario = '$f_mat'";

if(count($filtros) > 0) $sql .= " WHERE " . implode(" AND ", $filtros);
$sql .= " ORDER BY s.data_saida DESC";

$res = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="pt-pt">
<head>
    <meta charset="UTF-8">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <title>Relatório | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
</head>
<body class="bg-light p-4">
    <div class="container bg-white p-4 shadow-sm rounded">
        <div class="d-flex justify-content-between mb-4">
            <h4>Histórico de Saídas</h4>
            <a href="almoxarifado.php" class="btn btn-outline-secondary">Voltar</a>
        </div>

        <form class="row g-2 mb-4">
            <div class="col-md-3"><input type="text" name="f_id" class="form-control" placeholder="ID do Produto" value="<?=$f_id?>"></div>
            <div class="col-md-3"><input type="text" name="f_mat" class="form-control" placeholder="Matrícula" value="<?=$f_mat?>"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Filtrar</button></div>
        </form>

        <table class="table table-striped border">
            <thead class="table-dark">
                <tr>
                    <th>Data</th>
                    <th>ID</th>
                    <th>Item</th>
                    <th>Qtd</th>
                    <th>Funcionário</th>
                </tr>
            </thead>
            <tbody>
                <?php while($row = $res->fetch_assoc()): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($row['data_saida'])) ?></td>
                    <td><?= $row['item_id'] ?></td>
                    <td><?= $row['produto_nome'] ?? '<span class="text-danger">Item Removido</span>' ?></td>
                    <td><?= $row['quantidade'] ?></td>
                    <td><?= $row['funcionario_nome'] ?? "Mat: ".$row['matricula_funcionario'] ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if($res->num_rows == 0): ?>
                    <tr><td colspan="5" class="text-center py-4">Nenhum registo encontrado.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>