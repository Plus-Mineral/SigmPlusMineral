<?php
/**
 * Script para criar tabelas do módulo RH
 * Execute este arquivo uma vez para configurar o banco de dados
 */

require_once('cfg/config.php');

echo "=== CRIANDO TABELAS DO MÓDULO RH ===\n\n";

try {
    // SQL para criar as tabelas
    $sqls = [
        "CREATE TABLE IF NOT EXISTS rh_cargos_competencias (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome_cargo VARCHAR(255) NOT NULL UNIQUE,
            requisitos_json LONGTEXT NOT NULL,
            data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            data_atualizacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",

        "CREATE TABLE IF NOT EXISTS rh_analises_curriculos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            candidato_nome VARCHAR(255) NOT NULL,
            vaga_pretendida VARCHAR(255) NOT NULL,
            match_score INT NOT NULL DEFAULT 0,
            relatorio_html LONGTEXT NOT NULL,
            arquivo_path VARCHAR(500),
            data_analise TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_vaga (vaga_pretendida),
            INDEX idx_score (match_score DESC),
            INDEX idx_data (data_analise DESC)
        )"
    ];

    foreach ($sqls as $sql) {
        if ($conn->query($sql)) {
            echo "✓ Tabela criada com sucesso\n";
        } else {
            echo "✗ Erro ao criar tabela: " . $conn->error . "\n";
        }
    }

    // Inserir dados de exemplo
    echo "\n=== INSERINDO DADOS DE EXEMPLO ===\n";

    $dados_exemplo = [
        [
            'nome' => 'Analista de Sistemas',
            'requisitos' => json_encode([
                'formacao_academica' => ['Ciência da Computação', 'Sistemas de Informação', 'Engenharia da Computação'],
                'experiencia_profissional' => ['Desenvolvimento de sistemas web', 'Banco de dados', 'Linguagens de programação'],
                'competencias_tecnicas' => ['PHP', 'MySQL', 'JavaScript', 'HTML/CSS'],
                'competencias_comportamentais' => ['Trabalho em equipe', 'Resolução de problemas', 'Aprendizado contínuo'],
                'cursos_complementares' => ['Certificações em desenvolvimento web', 'Cursos de banco de dados']
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'nome' => 'Auxiliar Administrativo',
            'requisitos' => json_encode([
                'formacao_academica' => ['Administração', 'Contabilidade', 'Secretariado'],
                'experiencia_profissional' => ['Atendimento ao cliente', 'Organização de documentos', 'Rotinas administrativas'],
                'competencias_tecnicas' => ['Pacote Office', 'Sistemas ERP', 'Digitação'],
                'competencias_comportamentais' => ['Comunicação', 'Organização', 'Pontualidade'],
                'cursos_complementares' => ['Cursos de informática básica', 'Técnicas administrativas']
            ], JSON_UNESCAPED_UNICODE)
        ],
        [
            'nome' => 'Cordenador Administrativo',
            'requisitos' => json_encode([
                'formacao_academica' => ['Administração', 'Gestão Empresarial', 'Recursos Humanos'],
                'experiencia_profissional' => ['Coordenação de equipes', 'Gestão administrativa', 'Planejamento estratégico'],
                'competencias_tecnicas' => ['Gestão de projetos', 'Análise de dados', 'Sistemas de gestão'],
                'competencias_comportamentais' => ['Liderança', 'Tomada de decisão', 'Gestão de conflitos'],
                'cursos_complementares' => ['Pós-graduação em gestão', 'Certificações em liderança']
            ], JSON_UNESCAPED_UNICODE)
        ]
    ];

    $stmt = $conn->prepare("INSERT IGNORE INTO rh_cargos_competencias (nome_cargo, requisitos_json) VALUES (?, ?)");
    foreach ($dados_exemplo as $cargo) {
        $stmt->bind_param("ss", $cargo['nome'], $cargo['requisitos']);
        if ($stmt->execute()) {
            echo "✓ Cargo '{$cargo['nome']}' inserido\n";
        } else {
            echo "✗ Erro ao inserir cargo '{$cargo['nome']}': " . $stmt->error . "\n";
        }
    }

    echo "\n=== CONFIGURAÇÃO CONCLUÍDA ===\n";
    echo "As tabelas rh_cargos_competencias e rh_analises_curriculos foram criadas.\n";
    echo "Você pode excluir este arquivo após a execução.\n";

} catch (Exception $e) {
    echo "ERRO GERAL: " . $e->getMessage() . "\n";
}

$conn->close();
?>