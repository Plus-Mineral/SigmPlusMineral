<?php
class Usuario {
    protected $db;
    public $id;
    public $nome;
    public $matricula;
    public $funcao;

    public function __construct($conexao) {
        $this->db = $conexao;
    }

    // Método para autenticar
    public function login($matricula, $senha) {
        $stmt = $this->db->prepare("SELECT * FROM usuarios WHERE matricula = ?");
        $stmt->bind_param("s", $matricula);
        $stmt->execute();
        $res = $stmt->get_result();
        
        if ($user = $res->fetch_assoc()) {
            if (password_verify($senha, $user['senha'])) {
                $this->id = $user['id'];
                $this->nome = $user['nome_completo'];
                $this->funcao = $user['funcao'];
                return true;
            }
        }
        return false;
    }

    // Verifica se o usuário tem permissão de Developer
    public function isDeveloper() {
        return $this->funcao === 'Developer';
    }

    public function hasMasterAccess() {
        $stmt = $this->db->prepare("SELECT acesso_master FROM cargos WHERE nome = ? AND ativo = 1");
        if (!$stmt) {
            error_log('Falha ao consultar permissão mestre do cargo: ' . $this->db->error);
            throw new RuntimeException('Não foi possível consultar as permissões do cargo.');
        }

        $stmt->bind_param("s", $this->funcao);
        if (!$stmt->execute()) {
            error_log('Falha ao consultar permissão mestre do cargo: ' . $stmt->error);
            throw new RuntimeException('Não foi possível consultar as permissões do cargo.');
        }

        $cargo = $stmt->get_result()->fetch_assoc();
        return $cargo !== null && (int)$cargo['acesso_master'] === 1;
    }

    public function formatarAmplitude($valor) {
        return number_format($valor, 2, ',', '.') . " mm";
    }

    public function checarAlertaMecanico($valor) {
        if ($valor > 6.00) return "PERIGO: Amplitude Excessiva!";
        if ($valor < 3.50) return "AVISO: Amplitude Baixa (Eficiência Reduzida)";
        return "Operação Normal";
    }

    // Método para buscar todos os logs do sistema (acesso mestre)
    public function getSystemLogs() {
        if (!$this->hasMasterAccess()) return "Acesso negado.";
        // Lógica para buscar logs de erros ou acessos
        return $this->db->query("SELECT * FROM logs_sistema ORDER BY data DESC");
    }
}

// Extensão específica para Developers (opcional, para funções ainda mais avançadas)
class Developer extends Usuario {
    public function limparCache() {
        // Lógica de manutenção do servidor
    }
    
    public function visualizarQuery($sql) {
        // Debug de banco de dados
    }
}
?>