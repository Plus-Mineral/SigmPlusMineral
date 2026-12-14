<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function prepararFotoChecklist(string $campoBase): ?string
{
    $caminhoArquivo = $_POST[$campoBase . '_path'] ?? '';
    return is_string($caminhoArquivo) && $caminhoArquivo !== ''
        ? basename($caminhoArquivo)
        : null;
}

function inserirVistoriaChecklist(
    mysqli $conn,
    int $veiculoId,
    int $usuarioId,
    string $tipoOperacao,
    int $kmRegistro,
    string $respostasJson,
    ?string $fotoFrontal,
    ?string $fotoMotorista,
    ?string $fotoTraseira,
    ?string $fotoPassageiro,
    ?string $fotoOdometro,
    string $observacoes
): void {
    $stmt = $conn->prepare(
        'INSERT INTO vistorias_veiculos
            (veiculo_id, usuario_id, tipo_operacao, data_hora, km_inicio, respostas,
             foto_frontal, foto_motorista, foto_traseira, foto_passageiro, foto_odometro, observacoes)
         VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        throw new RuntimeException('Não foi possível preparar o registro do checklist.');
    }

    $stmt->bind_param(
        'iisisssssss',
        $veiculoId,
        $usuarioId,
        $tipoOperacao,
        $kmRegistro,
        $respostasJson,
        $fotoFrontal,
        $fotoMotorista,
        $fotoTraseira,
        $fotoPassageiro,
        $fotoOdometro,
        $observacoes
    );
    if (!$stmt->execute()) {
        throw new RuntimeException('Não foi possível registrar o checklist.');
    }
    $stmt->close();
}

function redirecionarChecklist(string $mensagem, string $tipo = 'success'): void
{
    $_SESSION['flash_frota'] = ['mensagem' => $mensagem, 'tipo' => $tipo];
    header('Location: frota.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['finalizar_checklist'])) {
    http_response_code(405);
    exit('Método não permitido.');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    redirecionarChecklist('Sessão expirada. Atualize a página e tente novamente.', 'danger');
}

$veiculoIdInput = $_POST['veiculo_id'] ?? null;
$kmInput = $_POST['km_registro'] ?? null;
$usuarioIdInput = $_SESSION['usuario_id'] ?? null;
$veiculoId = is_scalar($veiculoIdInput) ? filter_var($veiculoIdInput, FILTER_VALIDATE_INT) : false;
$kmRegistro = is_scalar($kmInput) ? filter_var($kmInput, FILTER_VALIDATE_INT) : false;
$usuarioId = is_scalar($usuarioIdInput) ? filter_var($usuarioIdInput, FILTER_VALIDATE_INT) : false;
$tipoOperacao = $_POST['tipo_operacao'] ?? '';
if (!is_string($tipoOperacao)
    || !in_array($tipoOperacao, ['saida', 'baixa', 'inspecao'], true)
    || !$veiculoId
    || $veiculoId < 1
    || $kmRegistro === false
    || $kmRegistro < 0
    || !$usuarioId
    || $usuarioId < 1) {
    redirecionarChecklist('Os dados do checklist são inválidos.', 'danger');
}

$respostas = [];
foreach ($_POST as $key => $value) {
    if (strpos((string)$key, 'item_') === 0 && is_string($value)
        && in_array($value, ['Sim', 'Não'], true)) {
        $num = substr((string)$key, 5);
        if (ctype_digit($num)) {
            $respostas[$num] = $value;
        }
    }
}
$respostasJson = json_encode($respostas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
if ($respostasJson === false) {
    redirecionarChecklist('Não foi possível processar as respostas do checklist.', 'danger');
}

$observacoes = $_POST['observacoes'] ?? '';
$observacoes = is_string($observacoes) ? trim($observacoes) : '';
$fotoFrontal = prepararFotoChecklist('foto_frontal');
$fotoMotorista = prepararFotoChecklist('foto_motorista');
$fotoTraseira = prepararFotoChecklist('foto_traseira');
$fotoPassageiro = prepararFotoChecklist('foto_passageiro');
$fotoOdometro = prepararFotoChecklist('foto_odometro');
$usuarioNome = trim((string)($_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? $_SESSION['nome'] ?? 'Funcionário'));
if ($usuarioNome === '') {
    $usuarioNome = 'Funcionário';
}
$usuarioNome = mb_substr($usuarioNome, 0, 100);
$transacaoAberta = false;

try {
    $conn->begin_transaction();
    $transacaoAberta = true;

    $stmtVeiculo = $conn->prepare(
        'SELECT id, prefixo, km_atual, status_veiculo, responsavel_atual
         FROM frota_alugada WHERE id = ? FOR UPDATE'
    );
    if (!$stmtVeiculo) {
        throw new RuntimeException('Não foi possível consultar o veículo.');
    }
    $stmtVeiculo->bind_param('i', $veiculoId);
    $stmtVeiculo->execute();
    $veiculo = $stmtVeiculo->get_result()->fetch_assoc();
    $stmtVeiculo->close();
    if (!$veiculo) {
        throw new DomainException('Veículo não encontrado.');
    }

    $stmtOperacao = $conn->prepare(
        "SELECT id, usuario_id, tipo_operacao
         FROM vistorias_veiculos
         WHERE veiculo_id = ? AND tipo_operacao IN ('saida', 'baixa')
         ORDER BY data_hora DESC, id DESC
         LIMIT 1"
    );
    if (!$stmtOperacao) {
        throw new RuntimeException('Não foi possível verificar a última retirada do veículo.');
    }
    $stmtOperacao->bind_param('i', $veiculoId);
    $stmtOperacao->execute();
    $ultimaOperacao = $stmtOperacao->get_result()->fetch_assoc();
    $stmtOperacao->close();

    $emUso = ($veiculo['status_veiculo'] ?? '') === 'Em Uso';
    $retiradaAtiva = is_array($ultimaOperacao) && ($ultimaOperacao['tipo_operacao'] ?? '') === 'saida';
    $responsavelSaidaId = $retiradaAtiva ? (int)$ultimaOperacao['usuario_id'] : 0;

    if ($tipoOperacao === 'baixa') {
        if (!$emUso || !$retiradaAtiva) {
            throw new DomainException('O veículo não possui uma retirada ativa para dar baixa.');
        }
        if ($responsavelSaidaId !== $usuarioId) {
            throw new DomainException(
                'Somente o funcionário que retirou o veículo pode registrar a baixa. Para assumir o veículo, inicie uma nova saída.'
            );
        }
    } elseif ($tipoOperacao === 'saida') {
        if ($emUso && !$retiradaAtiva) {
            throw new DomainException(
                'Não foi possível identificar com segurança quem está com o veículo. Solicite a verificação administrativa.'
            );
        }
        if (!$emUso && !in_array($veiculo['status_veiculo'], ['Disponível'], true)) {
            throw new DomainException('O veículo não está disponível para retirada.');
        }
        if ($emUso && $responsavelSaidaId === $usuarioId) {
            throw new DomainException('Você já é o responsável pela retirada ativa deste veículo. Registre a baixa antes de uma nova saída.');
        }

        if ($emUso) {
            $stmtResponsavel = $conn->prepare('SELECT nome_completo FROM usuarios WHERE id = ? LIMIT 1');
            if (!$stmtResponsavel) {
                throw new RuntimeException('Não foi possível identificar o responsável pela retirada atual.');
            }
            $stmtResponsavel->bind_param('i', $responsavelSaidaId);
            $stmtResponsavel->execute();
            $responsavelAtual = $stmtResponsavel->get_result()->fetch_assoc();
            $stmtResponsavel->close();
            $nomeResponsavelAtual = is_array($responsavelAtual)
                ? (string)$responsavelAtual['nome_completo']
                : 'responsável anterior';

            $observacaoBaixaAutomatica = sprintf(
                'Devolução automática ao transferir o veículo. Retirada anterior: %s. Transferência registrada por %s; KM informado na transferência: %s.',
                $nomeResponsavelAtual,
                $usuarioNome,
                number_format($kmRegistro, 0, ',', '.')
            );
            inserirVistoriaChecklist(
                $conn,
                $veiculoId,
                $usuarioId,
                'baixa',
                $kmRegistro,
                '{}',
                null,
                null,
                null,
                null,
                null,
                $observacaoBaixaAutomatica
            );
        }
    } elseif ($tipoOperacao === 'inspecao' && ($veiculo['status_veiculo'] ?? '') === 'Devolvido') {
        throw new DomainException('Não é possível inspecionar um veículo devolvido à locadora.');
    }

    inserirVistoriaChecklist(
        $conn,
        $veiculoId,
        $usuarioId,
        $tipoOperacao,
        $kmRegistro,
        $respostasJson,
        $fotoFrontal,
        $fotoMotorista,
        $fotoTraseira,
        $fotoPassageiro,
        $fotoOdometro,
        $observacoes
    );

    if ($tipoOperacao === 'saida') {
        $stmtAtualizaVeiculo = $conn->prepare(
            "UPDATE frota_alugada SET km_atual = ?, responsavel_atual = ?, status_veiculo = 'Em Uso' WHERE id = ?"
        );
        if (!$stmtAtualizaVeiculo) {
            throw new RuntimeException('Não foi possível preparar a atualização da retirada.');
        }
        $stmtAtualizaVeiculo->bind_param('isi', $kmRegistro, $usuarioNome, $veiculoId);
    } elseif ($tipoOperacao === 'baixa') {
        $responsavelPatio = '-- PÁTIO --';
        $stmtAtualizaVeiculo = $conn->prepare(
            "UPDATE frota_alugada SET km_atual = ?, responsavel_atual = ?, status_veiculo = 'Disponível' WHERE id = ?"
        );
        if (!$stmtAtualizaVeiculo) {
            throw new RuntimeException('Não foi possível preparar a atualização da devolução.');
        }
        $stmtAtualizaVeiculo->bind_param('isi', $kmRegistro, $responsavelPatio, $veiculoId);
    } else {
        $stmtAtualizaVeiculo = $conn->prepare('UPDATE frota_alugada SET km_atual = ? WHERE id = ?');
        if (!$stmtAtualizaVeiculo) {
            throw new RuntimeException('Não foi possível preparar a atualização do hodômetro.');
        }
        $stmtAtualizaVeiculo->bind_param('ii', $kmRegistro, $veiculoId);
    }
    if (!$stmtAtualizaVeiculo->execute()) {
        throw new RuntimeException('Não foi possível atualizar o veículo.');
    }
    $stmtAtualizaVeiculo->close();

    if (!$conn->commit()) {
        throw new RuntimeException('Não foi possível concluir a operação do veículo.');
    }
    $transacaoAberta = false;

    $rotuloTipo = $tipoOperacao === 'saida'
        ? 'retirada'
        : ($tipoOperacao === 'baixa' ? 'devolução' : 'inspeção');
    registrarLog(
        $conn,
        'Registrou o checklist de ' . $rotuloTipo . ' do veículo ' . $veiculo['prefixo'],
        'frota_alugada',
        'Veículo #' . $veiculoId . ' (' . $veiculo['prefixo'] . ')'
    );

    $mensagem = $tipoOperacao === 'saida'
        ? ($emUso
            ? 'A devolução automática foi registrada com o KM informado e a nova saída foi registrada em seu nome.'
            : 'Retirada registrada com sucesso.')
        : ($tipoOperacao === 'baixa' ? 'Devolução registrada com sucesso.' : 'Inspeção registrada com sucesso.');
    redirecionarChecklist($mensagem);
} catch (DomainException $e) {
    if ($transacaoAberta) {
        $conn->rollback();
    }
    redirecionarChecklist($e->getMessage(), 'danger');
} catch (Throwable $e) {
    if ($transacaoAberta) {
        $conn->rollback();
    }
    error_log('Falha ao salvar operação de veículo: ' . $e->getMessage());
    redirecionarChecklist('Não foi possível salvar a operação do veículo. Tente novamente ou contate o administrador.', 'danger');
}
