<?php
require_once(__DIR__ . '/../cfg/config.php');


header('Content-Type: application/json');

// --- SE FOR POST: SALVAR PLANEJAMENTO ---
$input = json_decode(file_get_contents('php://input'), true);
if (isset($input['acao']) && $input['acao'] == 'salvar') {
    $titulo = $input['titulo'];
    $area = $input['area'];
    $ini = $input['inicio'];
    $fim = $input['fim'];
    
    $cores = [
        'Mecânica' => '#fd7e14',
        'Elétrica' => '#ffc107',
        'Itaminas' => '#007bff',
        'Processo' => '#006666'
    ];
    $cor = $cores[$area];

    if (!empty($input['id'])) {
        $stmt = $conn->prepare("UPDATE paradas_planejadas SET titulo=?, area=?, data_inicio=?, data_fim=?, cor=? WHERE id=?");
        $stmt->bind_param("sssssi", $titulo, $area, $ini, $fim, $cor, $input['id']);
    } else {
        $stmt = $conn->prepare("INSERT INTO paradas_planejadas (titulo, area, data_inicio, data_fim, cor) VALUES (?,?,?,?,?)");
        $stmt->bind_param("sssss", $titulo, $area, $ini, $fim, $cor);
    }
    $stmt->execute();
    echo json_encode(['status' => 'sucesso']);
    exit;
}

// --- SE FOR GET: RETORNAR EVENTOS PARA O CALENDÁRIO ---
$tipo = $_GET['tipo'] ?? '';
$eventos = [];

if ($tipo == 'planejado') {
    $res = $conn->query("SELECT * FROM paradas_planejadas");
    while ($row = $res->fetch_assoc()) {
        $eventos[] = [
            'id' => $row['id'],
            'title' => "[PLANO] " . $row['titulo'],
            'start' => $row['data_inicio'],
            'end' => $row['data_fim'],
            'color' => $row['cor'],
            'extendedProps' => ['origem' => 'PLANO', 'area' => $row['area']]
        ];
    }
} 

elseif ($tipo == 'rdo_realizado') {
    // BUSCA NO RDO: Unindo a parada específica com o cabeçalho do RDO para pegar o Equipamento
    $sql = "SELECT 
                p.id,
                p.rdo_id,
                p.area, 
                p.motivo, 
                p.hora_inicio, 
                p.hora_termino, 
                p.horario_retomada,
                r.data_rdo
            FROM rdo_paradas p 
            INNER JOIN rdo_mineracao r ON p.rdo_id = r.id 
            ORDER BY r.data_rdo DESC";
            
    $res = $conn->query($sql);
    

    while ($row = $res->fetch_assoc()) {
        $area_original = $row['area'] ?: "Operacional";
        $area_busca = mb_strtolower($area_original, 'UTF-8');
        
        // Lógica de Cores Solicitada
        $cor = '#6c757d'; // Cinza padrão
        if (strpos($area_busca, 'mecanica') !== false) $cor = '#fd7e14'; // Laranja
        if (strpos($area_busca, 'eletrica') !== false) $cor = '#ffc107'; // Amarela
        if (strpos($area_busca, 'itaminas') !== false) $cor = '#007bff'; // Azul
        if (strpos($area_busca, 'processo') !== false) $cor = '#006666'; // Verde-Petróleo

        // Define se o texto será preto ou branco para melhor leitura
        $texto_cor = ($cor == '#ffc107') ? '#000' : '#fff';
        

        // Converte horários (usa Retomada se houver, senão Termino)
        $hora_fim = !empty($row['hora_termino']) ? $row['hora_termino'] : $row['hora_termino'];
        $start = $row['data_rdo'] . 'T' . $row['hora_inicio'];
        $end = $row['data_rdo'] . 'T' . $hora_fim;

        $eventos[] = [

            'id' => 'rdo_' . $row['id'],

            'title' => "RDO: " . $row['motivo'],

            'start' => $start,

            'end' => $end,

            'color' => $cor,

            'textColor' => $texto_cor,

            'extendedProps' => [

                'origem' => 'RDO',

                'id_original' => $row['rdo_id'],

                'area' => $area_original,

                'equipamento' => $row['equipamento'] ?: 'N/A'

            ]

        ];
    }
}

echo json_encode($eventos);