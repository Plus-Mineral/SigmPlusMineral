<?php
// Configurações e funções compartilhadas para segurança
require_once __DIR__ . '/../treinamentos/cursos_segurança.php';

// Mapa de ícones para treinamentos
$icones_map = [
    "NR 01 - Integração ao Ambiente da Mineração" => "nr01-06-22.png",
    "NR 06 - Equipamentos de Proteção (EPI)" => "nr01-06-22.png",
    "NR 10 - Segurança em Eletricidade" => "nr10.png",
    "NR 11 - Transporte e Movimentação" => "nr11.png",
    "NR 12 - Máquinas e Equip. - TCM / básico" => "12.png",
    "NR 22 - Segurança na Mineração" => "nr01-06-22.png",
    "NR 12 - Ferramentas Eletroportáteis - Parafusadeira" => "parafusadeira.png",
    "NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira" => "esmeril.png",
    "NR 18 - PTA" => "pta.png",
    "NR 34 - Kit Oxicorte" => "oxicorte.png",
    "NR 34 - Máquina de Solda" => "solda.png",
    "NR 35 - Trabalho em Altura" => "nr35.png",
    "PAE" => "pae.png",
    "Bloqueio Energia" => "bloqueio.png",
    "Direção Defensiva" => "direcao.png",
    "Ferramental" => "ferramentas.png",
    "Materiais Perigosos" => "materiais.png",
    "Brigada" => "brigada.png",
    "Trabalho a quente (POP Itaminas)" => "aquentepop.png",
    "Política de Trânsito" => "logo_itaminas.png",
    "Procedimento com Estilete - POP Ferramentas" => "estilete.png",
    "ASO" => "aso.png",
];

// Função para obter cor do status baseado na data
function getCorStatus($data_br) {
    if (empty($data_br) || $data_br == '___/___/___') return '#ddd';
    $partes = explode('/', $data_br);
    if (count($partes) < 3) return '#ddd';

    $data_venc = strtotime($partes[2] . '-' . $partes[1] . '-' . $partes[0]);
    $hoje = strtotime(date('Y-m-d'));
    $trinta_dias = strtotime('+30 days', $hoje);

    if ($data_venc < $hoje) return '#d00'; // Vencido
    if ($data_venc <= $trinta_dias) return '#ffc107'; // Alerta
    return '#004085'; // OK
}

function registrarCursoSeguranca(string $nome, ?string $icone = null, ?string $grupo = null): void {
    global $todos_possiveis, $icones_map;

    $nome = trim($nome);
    if ($nome === '') {
        return;
    }

    if (!in_array($nome, $todos_possiveis, true)) {
        $todos_possiveis[] = $nome;
    }

    if ($icone !== null && $icone !== '') {
        $icones_map[$nome] = $icone;
    }
}

function processarUploadIconeCurso(array $arquivo, string $nomeCurso): ?string {
    if (!isset($arquivo['tmp_name']) || !is_uploaded_file($arquivo['tmp_name'])) {
        return null;
    }

    $ext = strtolower(pathinfo($arquivo['name'] ?? '', PATHINFO_EXTENSION));
    $permitidas = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];
    if (!in_array($ext, $permitidas, true)) {
        return null;
    }

    $nomeBase = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', trim($nomeCurso));
    $nomeBase = $nomeBase !== '' ? $nomeBase : 'curso';
    $novoNome = $nomeBase . '_' . time() . '.' . $ext;
    $destino = __DIR__ . '/../img/' . $novoNome;

    if (move_uploaded_file($arquivo['tmp_name'], $destino)) {
        return $novoNome;
    }

    return null;
}

// Lista consolidada de todos os treinamentos possíveis
$cursosSeguranca = getCursosSeguranca();
$todos_possiveis = $cursosSeguranca['lista'];

function carregarIconesCatalogoSeguranca($conn): array {
    $mapa = [];
    if (!$conn || !method_exists($conn, 'query')) {
        return $mapa;
    }

    $res = $conn->query("SELECT nome_treinamento, icone FROM matriz_treinamentos_catalogo WHERE ativo = 1 AND icone IS NOT NULL AND TRIM(icone) <> ''");
    if (!$res) {
        return $mapa;
    }

    while ($row = $res->fetch_assoc()) {
        $nome = trim((string)($row['nome_treinamento'] ?? ''));
        $icone = trim((string)($row['icone'] ?? ''));
        if ($nome !== '' && $icone !== '') {
            $mapa[$nome] = $icone;
        }
    }

    return $mapa;
}

function carregarTodosTreinamentosPossiveis($conn): array {
    $lista = getCursosSeguranca()['lista'];

    if ($conn && method_exists($conn, 'prepare')) {
        $sql = "SELECT DISTINCT mtc.nome_treinamento
                FROM matriz_treinamentos_catalogo mtc
                WHERE mtc.ativo = 1
                ORDER BY mtc.nome_treinamento";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $nome = trim((string)($row['nome_treinamento'] ?? ''));
                if ($nome !== '') {
                    $lista[] = $nome;
                }
            }
        }
    }

    $lista = array_values(array_unique(array_filter(array_map('trim', $lista), fn($item) => $item !== '')));
    sort($lista, SORT_STRING);
    return $lista;
}

function buscarTreinamentosPrevistosPorMatricula($conn, $matricula) {
    $matricula = trim((string) $matricula);
    if ($matricula === '' || !$conn || !method_exists($conn, 'prepare')) {
        return [];
    }

    $sql = "SELECT DISTINCT mtc.nome_treinamento
            FROM usuarios u
            INNER JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
            INNER JOIN matriz_treinamentos_ges mtg ON mtg.ges_id = cg.grupo_id
            INNER JOIN matriz_treinamentos_catalogo mtc ON mtc.id = mtg.catalogo_id
            WHERE u.matricula = ? AND mtc.ativo = 1
            ORDER BY mtc.nome_treinamento";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('s', $matricula);
    $stmt->execute();
    $res = $stmt->get_result();

    $treinos = [];
    while ($row = $res->fetch_assoc()) {
        $nome = trim((string)($row['nome_treinamento'] ?? ''));
        if ($nome !== '') {
            $treinos[] = $nome;
        }
    }

    $stmt->close();
    return array_values(array_unique($treinos));
}

// Função para buscar treinamentos ativos de um colaborador
function buscarTreinamentosAtivos($conn, $matricula) {
    $sql_treinos = "SELECT nome_treinamento, data_vencimento, cnh_categoria FROM seguranca_treinamentos
                    WHERE matricula = ? AND tipo_registro = 'R'
                    AND data_vencimento >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
    $stmt_t = $conn->prepare($sql_treinos);
    $stmt_t->bind_param("s", $matricula);
    $stmt_t->execute();
    $res_t = $stmt_t->get_result();

    $treinos_ativos = [];
    $dados_extras = ['aso' => '___/___/___', 'cnh_cat' => 'N/A'];

    while ($t = $res_t->fetch_assoc()) {
        $nome_formatado = trim($t['nome_treinamento']);
        $data_formatada = date('d/m/Y', strtotime($t['data_vencimento']));

        // Alimenta a lista de treinos ativos
        $treinos_ativos[$nome_formatado] = $data_formatada;

        // Captura dados de ASO e CNH
        if (strpos(strtoupper($nome_formatado), 'ASO') !== false) {
            $dados_extras['aso'] = $data_formatada;
            $dados_extras['cnh_cat'] = !empty($t['cnh_categoria']) ? $t['cnh_categoria'] : 'N/A';
        }
    }

    $treinos_previstos = buscarTreinamentosPrevistosPorMatricula($conn, $matricula);
    foreach ($treinos_previstos as $nome_previsto) {
        $nome_previsto = trim((string) $nome_previsto);
        if ($nome_previsto === '') {
            continue;
        }

        if (!isset($treinos_ativos[$nome_previsto])) {
            $treinos_ativos[$nome_previsto] = '___/___/___';
        }
    }

    return [$treinos_ativos, $dados_extras];
}

// Função para processar treinamentos habilitados
function processarTreinamentosHabilitados($treinos_ativos, $icones_map, $todos_possiveis) {
    $treinos_habilitados = [];
    foreach ($todos_possiveis as $nome) {
        $nome = trim((string) $nome);
        if ($nome === '') {
            continue;
        }

        $valor = null;
        if (isset($treinos_ativos[$nome])) {
            $valor = $treinos_ativos[$nome];
        } else {
            $normalizado = normalizeCursoSeguranca($nome);
            foreach ($treinos_ativos as $nome_original => $data) {
                if (normalizeCursoSeguranca($nome_original) === $normalizado) {
                    $valor = $data;
                    $nome = $nome_original;
                    break;
                }
            }
        }

        if ($valor !== null) {
            $treinos_habilitados[] = [
                'nome' => $nome,
                'validade' => $valor,
                'icone' => $icones_map[$nome] ?? ($icones_map[normalizeCursoSeguranca($nome)] ?? ""),
                'cor' => getCorStatus($valor)
            ];
        }
    }
    return $treinos_habilitados;
}

$GLOBALS['todos_possiveis'] = carregarTodosTreinamentosPossiveis($conn);
$todos_possiveis = $GLOBALS['todos_possiveis'];

if (isset($conn) && method_exists($conn, 'query')) {
    $db_icones = carregarIconesCatalogoSeguranca($conn);
    foreach ($db_icones as $nome => $icone) {
        $icones_map[$nome] = $icone;
    }
}

// Função para separar treinamentos em frente e verso
if (!function_exists('separarFrenteVerso')) {
    function separarFrenteVerso($treinos_habilitados, $limite_frente = 6) {
        $treinos_frente = array_slice($treinos_habilitados, 0, $limite_frente);
        $treinos_verso = array_slice($treinos_habilitados, $limite_frente);
        return [$treinos_frente, $treinos_verso];
    }
}

if (!function_exists('dividirTreinosEmPaginas')) {
    function dividirTreinosEmPaginas($treinos_habilitados, $itens_por_pagina = 12) {
        $paginas = [];
        $total = count($treinos_habilitados);

        if ($total === 0) {
            return [[ 'frente' => [], 'verso' => [] ]];
        }

        for ($i = 0; $i < $total; $i += $itens_por_pagina) {
            $pagina_itens = array_slice($treinos_habilitados, $i, $itens_por_pagina);
            list($frente, $verso) = separarFrenteVerso($pagina_itens, 6);
            $paginas[] = [
                'frente' => $frente,
                'verso' => $verso,
            ];
        }

        return $paginas;
    }
}

// Função para buscar todos os EPIs do setor Segurança do Trabalho
function buscarEPIsSetorSeguranca($conn) {
    $check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
    if (!$check || $check->num_rows === 0) {
        $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
    }

    $sql = "SELECT m.id, m.usuario_matricula, p.nome AS produto_nome, m.tamanho, m.codigo_ca,
                   m.data_validade_epi, m.data_previsao_devolucao, m.data_movimento,
                   COALESCE(m.data_validade_epi, m.data_previsao_devolucao) AS validade_atual
            FROM almoxarifado_movimentacao m
            JOIN almoxarifado_produtos p ON m.produto_id = p.id
            WHERE p.local_setor = 'Segurança do Trabalho'
              AND m.tipo = 'Saida'
            ORDER BY p.nome ASC, m.tamanho ASC, m.codigo_ca ASC";

    $result = $conn->query($sql);
    $ret = [];
    while ($row = $result->fetch_assoc()) {
        $ret[] = $row;
    }
    return $ret;
}
/**
 * Retorna o número de meses de validade baseado no código CA consultando a tabela
 * `epi_validade_ca`. Se a tabela não existir, é criada (migração mínima).
 * Aceita valores com vírgula/espaco - pega o primeiro CA quando múltiplos.
 */
function getValidadeMonthsFromCA(?string $codigo_ca) {
    global $conn;
    if (empty($codigo_ca) || strtoupper(trim($codigo_ca)) === 'N/A') return 0;

    // Se houver múltiplos CAs separados por vírgula/espaco, pega o primeiro
    $parts = preg_split('/[;,\/\\|\s]+/', $codigo_ca);
    $first = trim($parts[0] ?? '');

    // Remove tudo que não é dígito
    $onlyDigits = preg_replace('/\D+/', '', $first);
    if ($onlyDigits === '') return 0;

    // Garantir que a tabela exista (migração simples se necessário)
    $createSql = "CREATE TABLE IF NOT EXISTS epi_validade_ca (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        codigo_ca VARCHAR(50) NOT NULL,
        meses_validade INT NOT NULL DEFAULT 0,
        descricao VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY (codigo_ca)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $conn->query($createSql);

    $stmt = $conn->prepare("SELECT meses_validade FROM epi_validade_ca WHERE codigo_ca = ? LIMIT 1");
    if (!$stmt) return 0;
    $stmt->bind_param('s', $onlyDigits);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        return (int)$row['meses_validade'];
    }
    return 0;
}
?>