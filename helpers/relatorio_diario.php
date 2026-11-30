<?php

const RELATORIO_DIARIO_INICIO_CONTRATO = '2025-07-02';

function garantirTabelaRelatorioDiario(mysqli $conn): void
{
    $sql = "CREATE TABLE IF NOT EXISTS relatorios_diarios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        data_relatorio DATE NOT NULL,
        dados_json LONGTEXT NOT NULL,
        criado_por INT NOT NULL,
        atualizado_por INT NOT NULL,
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_relatorios_diarios_data (data_relatorio),
        KEY idx_relatorios_diarios_atualizado (atualizado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($sql)) {
        error_log('Não foi possível criar a tabela relatorios_diarios: ' . $conn->error);
        throw new RuntimeException('Não foi possível preparar o armazenamento do Relatório Diário.');
    }
}

function dataRelatorioDiarioValida(string $data): bool
{
    $dataObj = DateTime::createFromFormat('!Y-m-d', $data);
    return $dataObj !== false && $dataObj->format('Y-m-d') === $data;
}

function buscarFuncionariosRelatorioDiario(mysqli $conn, string $data): array
{
    $sql = "SELECT id, matricula, nome_completo, funcao
            FROM usuarios
            WHERE visibilidade <> 'fantasma'
              AND status_conta IN ('Ativo', 'Inativo')
              AND COALESCE(data_contratacao, DATE(data_criacao)) <= ?
              AND (data_desligamento IS NULL OR data_desligamento >= ?)
              AND (status_conta = 'Ativo' OR data_desligamento IS NOT NULL)
            ORDER BY nome_completo ASC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Não foi possível consultar os funcionários do relatório.');
    }

    $stmt->bind_param('ss', $data, $data);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Não foi possível carregar os funcionários do relatório.');
    }

    $result = $stmt->get_result();
    $funcionarios = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $funcionarios;
}

function buscarVeiculosRelatorioDiario(mysqli $conn, string $data): array
{
    $sql = "SELECT id, prefixo, modelo, placa, data_cadastro, data_devolucao_locadora
            FROM frota_alugada
            WHERE DATE(data_cadastro) <= ?
              AND (
                    status_veiculo <> 'Devolvido'
                    OR (data_devolucao_locadora IS NOT NULL AND DATE(data_devolucao_locadora) >= ?)
              )
            ORDER BY prefixo ASC, modelo ASC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Não foi possível consultar os veículos do relatório.');
    }

    $stmt->bind_param('ss', $data, $data);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Não foi possível carregar os veículos do relatório.');
    }

    $result = $stmt->get_result();
    $veiculos = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $veiculos;
}

function buscarRelatorioDiario(mysqli $conn, string $data): ?array
{
    $sql = "SELECT relatorio.dados_json,
                   (
                       SELECT COUNT(*)
                       FROM relatorios_diarios AS anterior
                       WHERE anterior.criado_em < relatorio.criado_em
                          OR (anterior.criado_em = relatorio.criado_em AND anterior.id <= relatorio.id)
                   ) AS numero_controle
            FROM relatorios_diarios AS relatorio
            WHERE relatorio.data_relatorio = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Não foi possível consultar o relatório salvo.');
    }

    $stmt->bind_param('s', $data);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Não foi possível carregar o relatório salvo.');
    }

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $dados = json_decode($row['dados_json'], true);
    if (!is_array($dados)) {
        error_log('JSON inválido no Relatório Diário de ' . $data);
        throw new RuntimeException('Os dados do relatório salvo estão inválidos.');
    }

    return [
        'numero_controle' => (int)$row['numero_controle'],
        'dados' => $dados,
    ];
}

function listarRelatoriosDiarios(mysqli $conn): array
{
    $result = $conn->query('SELECT id, data_relatorio FROM relatorios_diarios ORDER BY criado_em ASC, id ASC');
    if (!$result) {
        throw new RuntimeException('Não foi possível listar os Relatórios Diários.');
    }

    $relatorios = $result->fetch_all(MYSQLI_ASSOC);
    foreach ($relatorios as $indice => &$relatorio) {
        $relatorio['numero_controle'] = $indice + 1;
    }
    unset($relatorio);
    return array_reverse($relatorios);
}

function salvarRelatorioDiario(mysqli $conn, string $data, array $dados, int $usuarioId): void
{
    try {
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('Não foi possível serializar os dados do relatório.', 0, $exception);
    }

    $sql = "INSERT INTO relatorios_diarios (data_relatorio, dados_json, criado_por, atualizado_por)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                dados_json = VALUES(dados_json),
                atualizado_por = VALUES(atualizado_por),
                atualizado_em = CURRENT_TIMESTAMP";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Não foi possível preparar o salvamento do relatório.');
    }

    $stmt->bind_param('ssii', $data, $json, $usuarioId, $usuarioId);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Não foi possível salvar o Relatório Diário.');
    }
    $stmt->close();
}

function escaparRelatorioDiario($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}
