<?php
// Configurações e funções compartilhadas para segurança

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
    "Procedimento com Estilete - POP Ferramentas" => "estilete.png"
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

// Lista de todos os treinamentos possíveis
$todos_possiveis = [
    "NR 01 - Integração ao Ambiente da Mineração",
    "NR 06 - Equipamentos de Proteção (EPI)",
    "NR 10 - Segurança em Eletricidade",
    "NR 11 - Transporte e Movimentação",
    "NR 12 - Máquinas e Equip. - TCM / básico",
    "NR 12 - Ferramentas Eletroportáteis - Parafusadeira",
    "NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira",
    'NR 18 - PTA',
    "NR 22 - Segurança na Mineração",
    "NR 34 - Kit Oxicorte",
    "NR 34 - Máquina de Solda",
    "NR 35 - Trabalho em Altura",
    "Direção Defensiva",
    "Política de Trânsito",
    "Materiais Perigosos",
    "Brigada",
    "Trabalho a quente (POP Itaminas)",
    "Bloqueio Energia",
    "Ferramental",
    "Procedimento com Estilete - POP Ferramentas"
];

// Função para buscar treinamentos ativos de um colaborador
function buscarTreinamentosAtivos($conn, $matricula) {
    $sql_treinos = "SELECT nome_treinamento, data_vencimento, cnh_categoria FROM seguranca_treinamentos
                    WHERE matricula = ? AND data_vencimento >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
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

    return [$treinos_ativos, $dados_extras];
}

// Função para processar treinamentos habilitados
function processarTreinamentosHabilitados($treinos_ativos, $icones_map, $todos_possiveis) {
    $treinos_habilitados = [];
    foreach ($todos_possiveis as $nome) {
        if (isset($treinos_ativos[$nome])) {
            $val = $treinos_ativos[$nome];
            $treinos_habilitados[] = [
                'nome' => $nome,
                'validade' => $val,
                'icone' => $icones_map[$nome] ?? "",
                'cor' => getCorStatus($val)
            ];
        }
    }
    return $treinos_habilitados;
}

// Função para separar treinamentos em frente e verso
function separarFrenteVerso($treinos_habilitados, $limite_frente = 6) {
    $treinos_frente = array_slice($treinos_habilitados, 0, $limite_frente);
    $treinos_verso = array_slice($treinos_habilitados, $limite_frente);
    return [$treinos_frente, $treinos_verso];
}
?>