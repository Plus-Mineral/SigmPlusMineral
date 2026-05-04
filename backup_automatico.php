<?php
// backup_automatico.php
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'sistema_mineracao';
$data = date('Y-m-d_H-i-s');
$arquivo = "backups/backup_{$db_name}_{$data}.sql";


// ... suas configurações de banco acima ...

// No XAMPP, o mysqldump geralmente fica em: C:\xampp\mysql\bin\mysqldump.exe
$caminho_mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe';

$comando = "$caminho_mysqldump -u $db_user -p$db_pass $db_name > $arquivo";

// Executa e verifica se houve erro
system($comando, $retorno);

if ($retorno === 0) {
    echo "Backup concluído com SUCESSO: $arquivo";
} else {
    echo "ERRO ao gerar backup. Verifique os caminhos e permissões.";
}
?>