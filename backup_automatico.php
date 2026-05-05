<?php
// backup_automatico.php
$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'sistema_mineracao';
$data = date('Y-m-d_H-i-s');
$arquivo = "backups/backup_{$db_name}_{$data}.sql";

// No XAMPP, o mysqldump geralmente fica em: C:\xampp\mysql\bin\mysqldump.exe
$caminho_mysqldump = getenv('MYSQLDUMP_PATH') ?: 'C:\xampp\mysql\bin\mysqldump.exe';

$comando = escapeshellcmd($caminho_mysqldump) . " --host=" . escapeshellarg($db_host) . " --user=" . escapeshellarg($db_user);
if ($db_pass !== '') {
    $comando .= " --password=" . escapeshellarg($db_pass);
}
$comando .= " " . escapeshellarg($db_name) . " > " . escapeshellarg($arquivo);

// Executa e verifica se houve erro
system($comando, $retorno);

if ($retorno === 0) {
    echo "Backup concluído com SUCESSO: $arquivo";
} else {
    echo "ERRO ao gerar backup. Verifique os caminhos e permissões.";
}
?>