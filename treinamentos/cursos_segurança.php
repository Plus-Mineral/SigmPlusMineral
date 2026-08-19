<?php
/**
 * Lista consolidada de cursos do módulo de segurança.
 * Mescla os nomes usados em seguranca_dashboard.php e cfg/seguranca_config.php,
 * evitando divergência de nomes entre os módulos.
 */
function getCursosSeguranca() {
    $grupos = [
        'Normas Regulamentadoras (NRs)' => [
            'NR 01 - Integração ao Ambiente da Mineração',
            'NR 06 - Equipamentos de Proteção (EPI)',
            'NR 06 – Equipamento de Proteção Individual (EPI)',
            'NR 10 - Segurança em Eletricidade',
            'NR 10 – Segurança em Instalações e Serviços com Eletricidade (Curso Básico)',
            'NR 10 – Segurança em Instalações e Serviços com Eletricidade (Reciclagem)',
            'NR 11 - Transporte e Movimentação',
            'NR 11 – Içamento de Cargas',
            'NR 12 - Máquinas e Equip. - TCM / básico',
            'NR 12 – Aspectos e Impactos Ambientais (Básico)',
            'NR 12 – Ferramentas Eletroportáteis',
            'NR 12 - Ferramentas Eletroportáteis - Parafusadeira',
            'NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira',
            'NR 18 - PTA',
            'NR 22 - Segurança na Mineração',
            'NR 22 – Segurança e Saúde Ocupacional na Mineração',
            'NR 23 – Proteção Contra Incêndios – Brigada de Incêndio (NBR 14.276)',
            'NR 23 – Proteção Contra Incêndios – Uso de Extintores',
            'NR 33 – Segurança e Saúde no Trabalho em Espaços Confinados',
            'NR 34 - Kit Oxicorte',
            'NR 34 - Máquina de Solda',
            'NR 34 – Trabalho a Quente (Básico)',
            'NR 35 - Trabalho em Altura',
        ],
        'Capacitações e POPs' => [
            'ASO',
            'Direção Defensiva',
            'Política de Trânsito',
            'Materiais Perigosos',
            'Brigada',
            'Brigada de Incêndio',
            'Trabalho a quente (POP Itaminas)',
            'Bloqueio Energia',
            'Bloqueio de Energia',
            'Ferramental',
            'PAE',
            'Divulgação do PAE – Plano de Atendimento a Emergências',
            'Treinamento de Primeiros Socorros',
            'Simulado de Emergência Geral',
            'Procedimento com Estilete - POP Ferramentas',
            'Disposições Gerais e Gerenciamento de Riscos Ocupacionais (GRO/PGR)',
            'Análise Preliminar de Riscos Diários – NR 22 / NR 01 / NR 06',
            'Ergonomia no Trabalho – Fadiga Muscular',
            'Proteção Respiratória – PPR',
            'Gestão do Conhecimento – Saúde Auditiva (PCA)',
            'Prevenção às Drogas Lícitas e Ilícitas – Termo de Compromisso e Ciência do PAD',
            'Divulgação do Programa de Gerenciamento de Fadiga – PGF',
            'Divulgação do PCMSO aos Colaboradores',
            'IST/AIDS – Informação e Prevenção',
            'Divulgação do Relatório Analítico da CIPAMIN ao Designado',
            'Semana da Saúde',
            'Plano de Visita',
        ],
    ];

    $lista = [];
    foreach ($grupos as $itens) {
        foreach ($itens as $item) {
            $item = trim((string) $item);
            if ($item !== '') {
                $lista[] = $item;
            }
        }
    }

    return [
        'grupos' => $grupos,
        'lista' => array_values(array_unique($lista)),
    ];
}

function getCursosSegurancaLista() {
    $dados = getCursosSeguranca();
    return $dados['lista'];
}

function normalizeCursoSeguranca($nome) {
    $nome = trim((string) $nome);
    if ($nome === '') {
        return '';
    }

    $normalizado = str_replace(['–', '—'], '-', $nome);
    $normalizado = preg_replace('/\s+/', ' ', $normalizado);
    $normalizado = trim($normalizado);

    $aliases = [
        'NR 06 - Equipamento de Proteção Individual (EPI)' => 'NR 06 - Equipamentos de Proteção (EPI)',
        'NR 06 - Equipamento de Proteção Individual (EPI) -' => 'NR 06 - Equipamentos de Proteção (EPI)',
        'NR 06 - Equipamentos de Proteção (EPI)' => 'NR 06 - Equipamentos de Proteção (EPI)',
        'NR 22 - Segurança e Saúde Ocupacional na Mineração' => 'NR 22 - Segurança na Mineração',
        'NR 10 - Segurança em Instalações e Serviços com Eletricidade (Curso Básico)' => 'NR 10 - Segurança em Eletricidade',
        'NR 10 - Segurança em Instalações e Serviços com Eletricidade (Reciclagem)' => 'NR 10 - Segurança em Eletricidade',
        'Brigada de Incêndio' => 'Brigada',
        'Brigada' => 'Brigada',
        'ASO (Saúde Ocupacional)' => 'ASO',
        'PAE - Plano de Atendimento de Emergência' => 'PAE',
        'PAE' => 'PAE',
        'Divulgação do PAE – Plano de Atendimento a Emergências' => 'PAE',
        'Bloqueio de Energia' => 'Bloqueio Energia',
        'NR 23 - Proteção Contra Incêndios - Brigada de Incêndio (NBR 14.276)' => 'Brigada',
        'NR 23 - Proteção Contra Incêndios - Uso de Extintores' => 'Brigada',
    ];

    foreach ($aliases as $origem => $alvo) {
        if ($normalizado === str_replace(['–', '—'], '-', $origem)) {
            return $alvo;
        }
    }

    return $normalizado;
}

function renderCursosSeguranca($name, $selected = '') {
    $dados = getCursosSeguranca();
    $html = '<select name="' . htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '" class="form-select form-select-sm" required>'
        . '<option value="">Selecione...</option>';

    foreach ($dados['grupos'] as $grupo => $itens) {
        $html .= '<optgroup label="' . htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') . '">';
        foreach ($itens as $item) {
            $sel = normalizeCursoSeguranca($item) === normalizeCursoSeguranca((string) $selected) ? ' selected' : '';
            $html .= '<option value="' . htmlspecialchars($item, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>'
                . htmlspecialchars($item, ENT_QUOTES, 'UTF-8')
                . '</option>';
        }
        $html .= '</optgroup>';
    }

    $html .= '</select>';
    return $html;
}

function renderSelectTreinamento($name, $selected = '') {
    return renderCursosSeguranca($name, $selected);
}

function inferCodigoCursoSeguranca(string $nome): string {
    $nome = trim($nome);
    if ($nome === '') return 'SEG';

    if (preg_match('/NR\s+\d+/i', $nome, $m)) {
        return strtoupper($m[0]);
    }

    $mapa = [
        'ASO' => 'ASO',
        'PAE' => 'PAE',
        'Brigada' => 'NR 23',
        'Bloqueio Energia' => 'NR 10',
        'Bloqueio de Energia' => 'NR 10',
        'Materiais Perigosos' => 'Materiais Perigosos',
        'Direção Defensiva' => 'Direção Defensiva',
        'Política de Trânsito' => 'Política de Trânsito',
        'Ferramental' => 'Ferramental',
        'Trabalho a quente' => 'NR 34',
        'Procedimento com Estilete' => 'POP Ferramentas',
        'Plano de Visita' => 'Plano de Visita',
        'Semana da Saúde' => 'PCMSO',
    ];

    foreach ($mapa as $chave => $codigo) {
        if (stripos($nome, $chave) !== false) {
            return $codigo;
        }
    }

    return 'SEG';
}

function syncCatalogoSeguranca($conn): void {
    if (!$conn || !method_exists($conn, 'prepare')) {
        return;
    }

    $catalogo = getCursosSeguranca();
    $sql = "INSERT INTO matriz_treinamentos_catalogo
            (codigo_nr, nome_treinamento, programacao, meio_captacao, objetivo, carga_horaria, periodicidade, publico_alvo, categoria, ativo)
            VALUES (?, ?, 'Conforme cronograma', 'Plus Mineral', 'Curso sincronizado via integração de segurança', '2 horas', 'Anual', 'Colaboradores', 'SSO', 1)
            ON DUPLICATE KEY UPDATE nome_treinamento = VALUES(nome_treinamento)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }

    foreach ($catalogo['lista'] as $nome) {
        $nome = trim((string) $nome);
        if ($nome === '') {
            continue;
        }

        $codigo = inferCodigoCursoSeguranca($nome);
        $stmt->bind_param('ss', $codigo, $nome);
        $stmt->execute();
    }

    $stmt->close();
}
