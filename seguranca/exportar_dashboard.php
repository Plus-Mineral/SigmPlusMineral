<?php

use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once(__DIR__ . '/../auth.php');
$gruposPermitidos = [];
foreach ([$acesso_seguranca ?? null, $acesso_administrativo ?? null, $acesso_master ?? null] as $grupo) {
    if (is_array($grupo)) {
        $gruposPermitidos = array_merge($gruposPermitidos, $grupo);
    }
}
checkPageAccess($gruposPermitidos);
require_once(__DIR__ . '/../cfg/config.php');

if (!class_exists(ZipArchive::class) || !extension_loaded('gd')) {
    http_response_code(500);
    exit('A exportação XLSX exige as extensões PHP zip e gd habilitadas.');
}
require_once(__DIR__ . '/../vendor/autoload.php');

require_once(__DIR__ . '/../treinamentos/matriz_helpers.php');

$indicadores = obterIndicadoresSst($conn);
$hhtRotulo = $indicadores['hht_origem'] === 'importado' ? 'importado' : 'estimado';
$meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
$estatisticasDiarias = array_fill(1, 12, [
    'relatorios' => 0,
    'acidentes_com_perda' => 0,
    'acidentes_sem_perda' => 0,
]);

$tabelaDiariaResult = $conn->query(
    "SELECT 1
     FROM information_schema.tables
     WHERE table_schema = DATABASE()
       AND table_name = 'relatorios_diarios'
     LIMIT 1"
);
if (!$tabelaDiariaResult) {
    throw new RuntimeException('Não foi possível verificar os Relatórios Diários: ' . $conn->error);
}
$temTabelaDiaria = $tabelaDiariaResult->num_rows > 0;
$tabelaDiariaResult->free();

if ($temTabelaDiaria) {
    $dataInicio = sprintf('%04d-01-01', $indicadores['ano']);
    $stmtDiarios = $conn->prepare(
        'SELECT data_relatorio, dados_json
         FROM relatorios_diarios
         WHERE data_relatorio BETWEEN ? AND ?
         ORDER BY data_relatorio ASC'
    );
    if (!$stmtDiarios) {
        throw new RuntimeException('Não foi possível preparar a consulta dos Relatórios Diários: ' . $conn->error);
    }
    if (!$stmtDiarios->bind_param('ss', $dataInicio, $indicadores['hoje']) || !$stmtDiarios->execute()) {
        $erro = $stmtDiarios->error;
        $stmtDiarios->close();
        throw new RuntimeException('Não foi possível consultar os Relatórios Diários: ' . $erro);
    }

    $diariosResult = $stmtDiarios->get_result();
    while ($diario = $diariosResult->fetch_assoc()) {
        try {
            $dadosDiario = json_decode($diario['dados_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            error_log('JSON inválido no Relatório Diário de ' . $diario['data_relatorio']);
            $stmtDiarios->close();
            throw new RuntimeException('Há dados inválidos em um Relatório Diário; a exportação foi interrompida.', 0, $exception);
        }
        if (!is_array($dadosDiario)) {
            $stmtDiarios->close();
            throw new RuntimeException('A estrutura de um Relatório Diário está inválida; a exportação foi interrompida.');
        }

        $mes = (int)substr($diario['data_relatorio'], 5, 2);
        $seguranca = is_array($dadosDiario['seguranca'] ?? null) ? $dadosDiario['seguranca'] : [];
        $comPerda = filter_var($seguranca['acidentes_com_perda_tempo'] ?? 0, FILTER_VALIDATE_INT);
        $semPerda = filter_var($seguranca['acidentes_sem_perda_tempo'] ?? 0, FILTER_VALIDATE_INT);
        if ($mes < 1 || $mes > 12 || $comPerda === false || $semPerda === false || $comPerda < 0 || $semPerda < 0) {
            $stmtDiarios->close();
            throw new RuntimeException('Há contagens inválidas em um Relatório Diário; a exportação foi interrompida.');
        }

        $estatisticasDiarias[$mes]['relatorios']++;
        $estatisticasDiarias[$mes]['acidentes_com_perda'] += $comPerda;
        $estatisticasDiarias[$mes]['acidentes_sem_perda'] += $semPerda;
    }
    $stmtDiarios->close();
}

$linhas = [];
$totalTreinamento = 0.0;
$totalRelatorios = 0;
$totalAcidentesComPerda = 0;
$totalAcidentesSemPerda = 0;
$hoje = new DateTimeImmutable($indicadores['hoje']);
for ($indice = 0; $indice < 12; $indice++) {
    $mes = $indice + 1;
    $inicioMes = new DateTimeImmutable(sprintf('%04d-%02d-01', $indicadores['ano'], $mes));
    $fimMes = $inicioMes->modify('last day of this month');
    $dataReferencia = $inicioMes > $hoje
        ? null
        : ($fimMes > $hoje ? $hoje : $fimMes);
    $diariosMes = $estatisticasDiarias[$mes];
    $hht = $indicadores['hht_mes'][$indice];
    $hhi = $indicadores['hhi_mes'][$indice];
    $treinamento = $indicadores['horas_treinamento_mes'][$indice];
    $cobertura = $hhi > 0 ? round(($treinamento / $hhi) * 100, 2) : null;

    $linhas[] = [
        'mes' => $meses[$indice],
        'data_referencia' => $dataReferencia ? $dataReferencia->format('d/m/Y') : '',
        'dias_uteis' => $indicadores['dias_uteis_mes'][$indice],
        'jornada_diaria' => $indicadores['jornada_diaria'],
        'trabalhadores' => $indicadores['trabalhadores_mes'][$indice],
        'hht' => $hht,
        'hhi' => $hhi,
        'treinamento' => $treinamento,
        'cobertura' => $cobertura,
        'relatorios' => $diariosMes['relatorios'],
        'acidentes_com_perda' => $diariosMes['relatorios'] > 0 ? $diariosMes['acidentes_com_perda'] : null,
        'acidentes_sem_perda' => $diariosMes['relatorios'] > 0 ? $diariosMes['acidentes_sem_perda'] : null,
    ];

    $totalTreinamento += $treinamento;
    $totalRelatorios += $diariosMes['relatorios'];
    $totalAcidentesComPerda += $diariosMes['relatorios'] > 0 ? $diariosMes['acidentes_com_perda'] : 0;
    $totalAcidentesSemPerda += $diariosMes['relatorios'] > 0 ? $diariosMes['acidentes_sem_perda'] : 0;
}

$mesesDecorridos = max(1, min(12, $indicadores['mes_atual']));
$efetivoMedio = round(
    array_sum(array_column(array_slice($linhas, 0, $mesesDecorridos), 'trabalhadores')) / $mesesDecorridos,
    1
);
$horasTreinamentoAnual = round($totalTreinamento, 2);
$coberturaAnual = $indicadores['hhi_anual'] > 0
    ? $horasTreinamentoAnual / $indicadores['hhi_anual']
    : null;
$totalAcidentes = $totalRelatorios > 0
    ? $totalAcidentesComPerda + $totalAcidentesSemPerda
    : null;

$spreadsheet = new Spreadsheet();
$spreadsheet->getProperties()
    ->setCreator('SIGM')
    ->setTitle('Dashboard SST ' . $indicadores['ano'])
    ->setSubject('Indicadores anuais de saúde e segurança do trabalho');

$dashboard = $spreadsheet->getActiveSheet();
$dashboard->setTitle('Dashboard');
$statistics = $spreadsheet->createSheet();
$statistics->setTitle('Estatísticas de Segurança');
$base = $spreadsheet->createSheet();
$base->setTitle('Base');

$dark = 'FF1A2236';
$darkCard = 'FF202B40';
$gold = 'FFC8A96E';
$muted = 'FFABB5C4';

$dashboard->getStyle('A1:R35')->getFill()
    ->setFillType(Fill::FILL_SOLID)
    ->getStartColor()->setARGB($dark);
$base->mergeCells('A1:L1');
$base->setCellValue('A1', 'BASE MENSAL DE SST — ' . $indicadores['ano']);
$base->mergeCells('A2:L2');
$base->setCellValue(
    'A2',
    ($hhtRotulo === 'importado'
        ? 'HHT mensal importado da aba Estatísticas de Segurança'
        : 'HHT estimado = efetivo × dias úteis de segunda a sexta × 7,33 h/dia')
        . '; HHI = 2% do HHT. O mês atual é parcial e feriados não são descontados.'
);
$base->getStyle('A1:L1')->applyFromArray([
    'font' => ['name' => 'Arial', 'bold' => true, 'size' => 16, 'color' => ['argb' => 'FFFFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $dark]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
]);
$base->getStyle('A2:L2')->applyFromArray([
    'font' => ['name' => 'Arial', 'italic' => true, 'size' => 10, 'color' => ['argb' => 'FF526273']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
]);
$base->getRowDimension(1)->setRowHeight(30);
$base->getRowDimension(2)->setRowHeight(30);
$base->fromArray([
    'Mês', 'Data de referência', 'Dias úteis', 'Jornada diária (h)', 'Efetivo estimado',
    'HHT ' . $hhtRotulo, 'HHI (2% do HHT)', 'Treinamentos realizados (h)', 'Treinamento / HHI (%)',
    'Relatórios diários', 'Acidentes c/ perda de tempo', 'Acidentes s/ perda de tempo',
], null, 'A4');

$baseRows = [];
foreach ($linhas as $linha) {
    $baseRows[] = [
        strtoupper($linha['mes']),
        $linha['data_referencia'],
        $linha['dias_uteis'],
        $linha['jornada_diaria'],
        $linha['trabalhadores'],
        $linha['hht'],
        $linha['hhi'],
        $linha['treinamento'],
        $linha['cobertura'] === null ? null : $linha['cobertura'] / 100,
        $linha['relatorios'],
        $linha['acidentes_com_perda'],
        $linha['acidentes_sem_perda'],
    ];
}
$base->fromArray($baseRows, null, 'A5');
$base->getStyle('A4:L4')->applyFromArray([
    'font' => ['name' => 'Arial', 'bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF29445F']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $gold]]],
]);
$base->getStyle('A5:L16')->applyFromArray([
    'font' => ['name' => 'Arial', 'size' => 10, 'color' => ['argb' => 'FF263445']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['argb' => 'FFD7DEE5']]],
]);
for ($row = 5; $row <= 16; $row++) {
    if ($row % 2 === 1) {
        $base->getStyle("A{$row}:L{$row}")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFF1F5F8');
    }
    $base->getRowDimension($row)->setRowHeight(22);
}
$base->getStyle('D5:H16')->getNumberFormat()->setFormatCode('#,##0.00');
$base->getStyle('I5:I16')->getNumberFormat()->setFormatCode('0.00%');
$base->getStyle('A4:L16')->getAlignment()->setWrapText(true);
$base->setAutoFilter('A4:L16');
$base->freezePane('A5');
foreach (range('A', 'L') as $column) {
    $base->getColumnDimension($column)->setAutoSize(true);
}
$base->getColumnDimension('H')->setWidth(28);
$base->getColumnDimension('K')->setWidth(26);
$base->getColumnDimension('L')->setWidth(27);
$base->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);

$statistics->mergeCells('A1:O1');
$statistics->setCellValue('A1', 'ESTATÍSTICAS DE SEGURANÇA — ' . $indicadores['ano']);
$statistics->mergeCells('A2:O2');
$statistics->setCellValue('A2', 'Acidentes são somados dos registros diários disponíveis. Métricas sem fonte estruturada ou regra de cálculo validada permanecem como N/D.');
$statistics->getStyle('A1:O1')->applyFromArray([
    'font' => ['name' => 'Arial', 'bold' => true, 'size' => 16, 'color' => ['argb' => 'FFFFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $dark]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
]);
$statistics->getStyle('A2:O2')->applyFromArray([
    'font' => ['name' => 'Arial', 'italic' => true, 'size' => 10, 'color' => ['argb' => 'FF526273']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
]);
$statistics->getRowDimension(1)->setRowHeight(30);
$statistics->getRowDimension(2)->setRowHeight(30);
$statistics->fromArray([
    'Mês', 'Efetivo', 'HHT ' . $hhtRotulo, 'HHI (2% do HHT)', 'Treinamentos realizados (h)',
    'Treinamento / HHI (%)', 'Relatórios diários', 'Acidentes c/ perda de tempo',
    'Acidentes s/ perda de tempo', 'Taxa de frequência', 'Dias perdidos', 'Taxa de gravidade',
    'Incidentes / quase acidentes', 'Acidentes de trajeto', 'Acidentes com veículos/patrimônio',
], null, 'A4');
$statisticsRows = [];
foreach ($linhas as $linha) {
    $statisticsRows[] = [
        strtoupper($linha['mes']),
        $linha['trabalhadores'],
        $linha['hht'],
        $linha['hhi'],
        $linha['treinamento'],
        $linha['cobertura'] === null ? 'N/D' : $linha['cobertura'] / 100,
        $linha['relatorios'],
        $linha['acidentes_com_perda'] === null ? 'N/D' : $linha['acidentes_com_perda'],
        $linha['acidentes_sem_perda'] === null ? 'N/D' : $linha['acidentes_sem_perda'],
        'N/D',
        'N/D',
        'N/D',
        'N/D',
        'N/D',
        'N/D',
    ];
}
$statistics->fromArray($statisticsRows, null, 'A5');
$statistics->getStyle('A4:O4')->applyFromArray([
    'font' => ['name' => 'Arial', 'bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF29445F']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $gold]]],
]);
$statistics->getStyle('A5:O16')->applyFromArray([
    'font' => ['name' => 'Arial', 'size' => 10, 'color' => ['argb' => 'FF263445']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['argb' => 'FFD7DEE5']]],
]);
for ($row = 5; $row <= 16; $row++) {
    if ($row % 2 === 1) {
        $statistics->getStyle("A{$row}:O{$row}")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFF1F5F8');
    }
    $statistics->getRowDimension($row)->setRowHeight(22);
}
$statistics->getStyle('C5:E16')->getNumberFormat()->setFormatCode('#,##0.00');
$statistics->getStyle('F5:F16')->getNumberFormat()->setFormatCode('0.00%');
$statistics->mergeCells('A18:O18');
$statistics->setCellValue('A18', 'Os Relatórios Diários podem não cobrir todos os dias do mês. A taxa de frequência não é calculada sem validação da metodologia corporativa; dias perdidos, taxa de gravidade, incidentes, trajeto e acidentes de veículos/patrimônio não são campos estruturados disponíveis para esta exportação.');
$statistics->getStyle('A18:O18')->applyFromArray([
    'font' => ['name' => 'Arial', 'italic' => true, 'size' => 10, 'color' => ['argb' => 'FF526273']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
]);
$statistics->getRowDimension(18)->setRowHeight(42);
$statistics->setAutoFilter('A4:O16');
$statistics->freezePane('A5');
foreach (range('A', 'O') as $column) {
    $statistics->getColumnDimension($column)->setAutoSize(true);
}
$statistics->getColumnDimension('O')->setWidth(32);
$statistics->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);

$dashboard->setShowGridlines(false);
$dashboard->getSheetView()->setZoomScale(70);
foreach (range('A', 'R') as $column) {
    $dashboard->getColumnDimension($column)->setWidth(9.5);
}
$dashboard->mergeCells('A1:R1');
$dashboard->setCellValue('A1', 'DASHBOARD DE SST — ' . $indicadores['ano']);
$dashboard->getStyle('A1:R1')->applyFromArray([
    'font' => ['name' => 'Arial', 'bold' => true, 'size' => 17, 'color' => ['argb' => 'FFFFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $dark]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
]);
$dashboard->getRowDimension(1)->setRowHeight(32);
$dashboard->mergeCells('A2:R2');
$dashboard->setCellValue(
    'A2',
    'Atualizado em ' . $hoje->format('d/m/Y') . ' • HHT ' . $hhtRotulo
        . ($hhtRotulo === 'estimado' ? ' e HHI são estimativas sem desconto de feriados' : '; HHI = 2% do HHT')
);
$dashboard->getStyle('A2:R2')->applyFromArray([
    'font' => ['name' => 'Arial', 'italic' => true, 'size' => 10, 'color' => ['argb' => $muted]],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $dark]],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
]);

$dashboardCards = [
    [
        'Efetivo médio',
        $efetivoMedio,
        '0.0',
        'Média de ' . $mesesDecorridos . ' meses',
        'FFFFFFFF',
    ],
    [
        'Efetivo no último mês',
        $indicadores['efetivo_mes_atual'],
        '0',
        'Referência: ' . strtoupper($meses[$indicadores['mes_atual'] - 1]),
        'FFFFFFFF',
    ],
    [
        'HHT acumulado',
        $indicadores['hht_anual'],
        '#,##0.0',
        'Horas-homem ' . $hhtRotulo,
        'FFC8A96E',
    ],
    [
        'HHI acumulado',
        $indicadores['hhi_anual'],
        '#,##0.0',
        '2% do HHT (referência)',
        'FFE0B54E',
    ],
    [
        'Treinamentos realizados',
        $horasTreinamentoAnual,
        '#,##0.0',
        'Horas no ano; todos os registros R',
        'FF5B9BD5',
    ],
    [
        'Cobertura de treinamento',
        $coberturaAnual,
        '0%',
        'Treinamento ÷ HHI acumulado',
        'FF3BAA5C',
    ],
    [
        'Total de acidentes',
        $totalAcidentes,
        '0',
        $totalRelatorios . ' Relatórios Diários registrados',
        'FF3BAA5C',
    ],
    [
        'Acidentes sem perda de tempo',
        $totalRelatorios > 0 ? $totalAcidentesSemPerda : 'N/D',
        '0',
        'Soma dos relatórios registrados',
        'FF3BAA5C',
    ],
    [
        'Acidentes com perda de tempo',
        $totalRelatorios > 0 ? $totalAcidentesComPerda : 'N/D',
        '0',
        'Soma dos relatórios registrados',
        'FF3BAA5C',
    ],
    [
        'Dias perdidos / trajeto',
        'N/D',
        null,
        'Não estruturado na fonte disponível',
        'FF3BAA5C',
    ],
    [
        'Taxa de frequência',
        'N/D',
        null,
        'Metodologia corporativa não validada',
        'FF3BAA5C',
    ],
    [
        'Taxa de gravidade',
        'N/D',
        null,
        'Dias perdidos não disponíveis',
        'FF3BAA5C',
    ],
];
$cardColumns = [
    ['A', 'C'], ['D', 'F'], ['G', 'I'], ['J', 'L'], ['M', 'O'], ['P', 'R'],
];
$addCard = static function (
    string $startColumn,
    string $endColumn,
    int $topRow,
    array $card,
    string $cardFill
) use ($dashboard, $muted): void {
    $labelRange = "{$startColumn}{$topRow}:{$endColumn}{$topRow}";
    $valueRange = "{$startColumn}" . ($topRow + 1) . ":{$endColumn}" . ($topRow + 2);
    $noteRange = "{$startColumn}" . ($topRow + 3) . ":{$endColumn}" . ($topRow + 3);
    $dashboard->mergeCells($labelRange);
    $dashboard->mergeCells($valueRange);
    $dashboard->mergeCells($noteRange);
    $dashboard->setCellValue("{$startColumn}{$topRow}", $card[0]);
    $dashboard->setCellValue("{$startColumn}" . ($topRow + 1), $card[1]);
    $dashboard->setCellValue("{$startColumn}" . ($topRow + 3), $card[3]);
    $dashboard->getStyle("{$startColumn}{$topRow}:{$endColumn}" . ($topRow + 3))->applyFromArray([
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $cardFill]],
        'borders' => [
            'outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF344258']],
        ],
    ]);
    $dashboard->getStyle($labelRange)->applyFromArray([
        'font' => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => $muted]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ]);
    $dashboard->getStyle($valueRange)->applyFromArray([
        'font' => ['name' => 'Arial', 'bold' => true, 'size' => 19, 'color' => ['argb' => $card[4]]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
    ]);
    if ($card[2] !== null && is_numeric($card[1])) {
        $dashboard->getStyle("{$startColumn}" . ($topRow + 1))->getNumberFormat()->setFormatCode($card[2]);
    }
    $dashboard->getStyle($noteRange)->applyFromArray([
        'font' => ['name' => 'Arial', 'size' => 8, 'color' => ['argb' => $muted]],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    ]);
};
for ($index = 0; $index < 6; $index++) {
    $addCard($cardColumns[$index][0], $cardColumns[$index][1], 4, $dashboardCards[$index], $darkCard);
    $addCard($cardColumns[$index][0], $cardColumns[$index][1], 9, $dashboardCards[$index + 6], $darkCard);
}
foreach ([4, 9] as $topRow) {
    $dashboard->getRowDimension($topRow)->setRowHeight(30);
    $dashboard->getRowDimension($topRow + 1)->setRowHeight(25);
    $dashboard->getRowDimension($topRow + 2)->setRowHeight(25);
    $dashboard->getRowDimension($topRow + 3)->setRowHeight(24);
}

$chartCategories = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_STRING,
    "'Base'!\$A\$5:\$A\$16",
    null,
    12,
    array_map('strtoupper', array_column($linhas, 'mes'))
);
$hhtLabel = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_STRING,
    "'Base'!\$F\$4",
    null,
    1,
    ['HHT ' . $hhtRotulo . ' (h)']
);
$hhtValues = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_NUMBER,
    "'Base'!\$F\$5:\$F\$16",
    '#,##0.0',
    12,
    array_column($linhas, 'hht'),
    null,
    'C8A96E'
);
$hhtSeries = new DataSeries(
    DataSeries::TYPE_BARCHART,
    DataSeries::GROUPING_CLUSTERED,
    [0],
    [$hhtLabel],
    [$chartCategories],
    [$hhtValues],
    DataSeries::DIRECTION_COL
);
$hhtLayout = new Layout();
$hhtLayout->setShowVal(true);
$hhtTitle = new Title('HHT POR MÊS (HORAS-HOMEM DE EXPOSIÇÃO)');
$hhtTitleFont = new Font();
$hhtTitleFont->setName('Arial');
$hhtTitleFont->setSize(12);
$hhtTitleFont->setBold(true);
$hhtTitleFont->getColor()->setARGB('FFB58732');
$hhtTitle->setFont($hhtTitleFont);
$hhtChart = new Chart(
    'hhtPorMes',
    $hhtTitle,
    new Legend(Legend::POSITION_BOTTOM, null, false),
    new PlotArea($hhtLayout, [$hhtSeries]),
    true,
    DataSeries::EMPTY_AS_ZERO
);
$hhtChart->setTopLeftPosition('A15')->setBottomRightPosition('I32');
$hhtChart->getFillColor()->setColorProperties('F4F6F9');
$hhtChart->setNoFill(false);
$hhtChart->setRoundedCorners(false);
$dashboard->addChart($hhtChart);

$trainingLabel = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_STRING,
    "'Base'!\$H\$4",
    null,
    1,
    ['Treinamentos realizados (h)']
);
$trainingValues = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_NUMBER,
    "'Base'!\$H\$5:\$H\$16",
    '#,##0.0',
    12,
    array_column($linhas, 'treinamento'),
    null,
    '5B9BD5'
);
$trainingSeries = new DataSeries(
    DataSeries::TYPE_BARCHART,
    DataSeries::GROUPING_CLUSTERED,
    [0],
    [$trainingLabel],
    [$chartCategories],
    [$trainingValues],
    DataSeries::DIRECTION_COL
);
$hhiLabel = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_STRING,
    "'Base'!\$G\$4",
    null,
    1,
    ['HHI (2% do HHT)']
);
$hhiValues = new DataSeriesValues(
    DataSeriesValues::DATASERIES_TYPE_NUMBER,
    "'Base'!\$G\$5:\$G\$16",
    '#,##0.0',
    12,
    array_column($linhas, 'hhi'),
    'circle',
    '00B050',
    5
);
$hhiValues->setLineWidth(2.5);
$hhiSeries = new DataSeries(
    DataSeries::TYPE_LINECHART,
    DataSeries::GROUPING_STANDARD,
    [0],
    [$hhiLabel],
    [$chartCategories],
    [$hhiValues],
    DataSeries::DIRECTION_COL,
    true,
    DataSeries::STYLE_LINEMARKER
);
$combinedLayout = new Layout();
$combinedLayout->setShowVal(true);
$combinedTitle = new Title('HHI x TREINAMENTOS REALIZADOS POR MÊS (HORAS)');
$combinedTitle->setFont(clone $hhtTitleFont);
$combinedChart = new Chart(
    'hhiVsTreinamentos',
    $combinedTitle,
    new Legend(Legend::POSITION_BOTTOM, null, false),
    new PlotArea($combinedLayout, [$trainingSeries, $hhiSeries]),
    true,
    DataSeries::EMPTY_AS_ZERO
);
$combinedChart->setTopLeftPosition('J15')->setBottomRightPosition('R32');
$combinedChart->getFillColor()->setColorProperties('F4F6F9');
$combinedChart->setNoFill(false);
$combinedChart->setRoundedCorners(false);
$dashboard->addChart($combinedChart);

$dashboard->mergeCells('A34:R35');
$dashboard->setCellValue(
    'A34',
    'Premissas: HHT ' . $hhtRotulo
        . ($hhtRotulo === 'estimado' ? ' = efetivo × dias úteis × 7,33 h/dia; o mês atual é parcial e feriados não são descontados' : ' conforme importação mensal')
        . '; HHI = 2% do HHT. Treinamentos incluem todos os registros realizados (R), mesmo fora dos GES obrigatórios. As métricas de acidentes são somas dos Relatórios Diários registrados; consulte as notas na aba Estatísticas de Segurança.'
);
$dashboard->getStyle('A34:R35')->applyFromArray([
    'font' => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => $muted]],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $dark]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
]);
$dashboard->getRowDimension(34)->setRowHeight(27);
$dashboard->getRowDimension(35)->setRowHeight(27);
$dashboard->getPageSetup()
    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
    ->setFitToWidth(1)
    ->setFitToHeight(1)
    ->setPrintArea('A1:R35');
$dashboard->getSheetView()->setZoomScale(70);

$filename = 'dashboard_sst_' . $indicadores['ano'] . '_' . $indicadores['hoje'] . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');
header('Pragma: public');

$writer = new Xlsx($spreadsheet);
$writer->setIncludeCharts(true);
$writer->save('php://output');
exit;
