<?php

function ensureDpHealthDocumentsTable(mysqli $conn): void
{
    $sql = "CREATE TABLE IF NOT EXISTS dp_documentos_saude (
        id INT NOT NULL AUTO_INCREMENT,
        colaborador_id INT NOT NULL,
        tipo ENUM('ASO', 'VACINA') NOT NULL,
        vacina VARCHAR(40) DEFAULT NULL,
        data_documento DATE NOT NULL,
        nome_original VARCHAR(255) DEFAULT NULL,
        arquivo VARCHAR(80) DEFAULT NULL,
        mime_type VARCHAR(40) DEFAULT NULL,
        criado_por INT DEFAULT NULL,
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_dp_documentos_saude_colaborador (colaborador_id, tipo, data_documento),
        CONSTRAINT fk_dp_documentos_saude_colaborador
            FOREIGN KEY (colaborador_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log('Falha ao criar tabela dp_documentos_saude: ' . $conn->error);
        throw new RuntimeException('Não foi possível preparar o controle de documentos de saúde.');
    }

    $colunas_arquivo_opcionais = [
        'nome_original' => 'VARCHAR(255) DEFAULT NULL',
        'arquivo' => 'VARCHAR(80) DEFAULT NULL',
        'mime_type' => 'VARCHAR(40) DEFAULT NULL',
    ];

    foreach ($colunas_arquivo_opcionais as $coluna => $definicao) {
        $resultado = $conn->query("SHOW COLUMNS FROM dp_documentos_saude LIKE '{$coluna}'");
        if (!$resultado) {
            error_log('Falha ao verificar coluna ' . $coluna . ' de dp_documentos_saude: ' . $conn->error);
            throw new RuntimeException('Não foi possível verificar a estrutura dos documentos de saúde.');
        }

        $informacao = $resultado->fetch_assoc();
        if (!$informacao) {
            throw new RuntimeException('A estrutura da tabela de documentos de saúde está incompleta.');
        }

        if ($informacao['Null'] === 'NO' && !$conn->query("ALTER TABLE dp_documentos_saude MODIFY {$coluna} {$definicao}")) {
            error_log('Falha ao tornar opcional a coluna ' . $coluna . ' de dp_documentos_saude: ' . $conn->error);
            throw new RuntimeException('Não foi possível atualizar a estrutura dos documentos de saúde.');
        }
    }
}

function dpHealthStorageRoot(): string
{
    $document_root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $private_parent = $document_root !== '' ? dirname($document_root) : dirname(__DIR__, 2);

    return $private_parent . DIRECTORY_SEPARATOR . 'sigm_dp_private'
        . DIRECTORY_SEPARATOR . 'documentos_saude';
}

function dpMandatoryVaccines(): array
{
    return ['Febre Amarela', 'Hepatite B', 'Tétano'];
}
