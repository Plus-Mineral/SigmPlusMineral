# 🚀 SIGM — Sistema Integrado de Gestão Mineral

### *Plus Mineral S.A. · Plataforma de Inteligência Operacional para Mineração*

O **SIGM** é uma plataforma web corporativa desenvolvida para otimizar a gestão de operações minerais. O sistema unifica o monitoramento de produção em tempo real, controle de frota, manutenção preditiva e preventiva, gestão de almoxarifado, conformidade regulatória (NRs/SESMT), relatórios executivos com inteligência de negócio e recrutamento assistido por IA.

> **Stack:** PHP 8.x · MySQL · JavaScript Vanilla · Chart.js · PHPMailer · API Groq (IA)

---

## 📊 Módulos do Sistema

### 🏭 Painel de Inteligência Operacional
- **KPIs em tempo real** com volume de produção (m³) por período, confrontado com metas
- **Indicadores de performance:** Disponibilidade Física (DF), Utilização (UT), Horas de Manutenção (HM), Perdas Operacionais (P1) e Externas (P2)
- **Gráficos dinâmicos** com Chart.js: distribuição de tempo, evolução diária, volume por turno e análise financeira
- **Metas inteligentes:** cálculo proporcional de atingimento com base em configurações do banco

### ⛏ Produção e RDO Digital
- **RDO Digital** com histórico completo por período e turno (A, B, C, D)
- **Cálculo automático** de DF e UT integrado à listagem de RDOs
- **Gestão de paradas unificadas** com separação inteligente entre perdas internas (P1), externas/Itaminas (P2) e manutenção (HM)
- **Aproveitamento de janelas:** manutenção oportunista em janelas de parada Pe
- **Mapa de obstrução visual** para bicos de pulverização
- **Parâmetros do equipamento:** edição por operação, mapa de bicos obstruídos e histórico de versões integrado aos RDOs e às amostras de qualidade do mesmo dia
- **Bicos de pato:** mapa independente para estados aberto/fechado, histórico imutável por operação e retrato das medições e amostras no momento de cada ajuste
- **Mapa global dos bicos:** padrão versionado herdado por novos RDOs, direções dos bicos abertos e dashboard de variações operacionais e qualidade

### 🚗 Gestão de Frota com Checklist Fotográfico
- **Checklist digital** de entrada/saída com 16 itens de inspeção
- **Upload e compressão de fotos** com redimensionamento automático (1200px), correção de orientação EXIF e conversão para JPEG
- **Responsável dinâmico:** último técnico do checklist assume automaticamente a responsabilidade do veículo
- **Controle de quilometragem** e status (Disponível, Em Uso, Devolvido à Locadora)
- **Histórico completo** de vistorias por veículo

### 🔧 Ordem de Serviço (OS) — Manutenção
- **Preview da solicitação** antes de abrir a OS, com fotos e alerta de OS duplicada para o mesmo equipamento
- **Modal completo de edição** com todos os campos: equipamento, equipe, tarefas, materiais, observações
- **Passagem de turno** com registro de técnico saindo, observações e histórico
- **Checklist de atividades** com controle de início/fim por tarefa e barra de progresso
- **Upload de fotos** como evidência da execução
- **Ações rápidas:** Iniciar, Pausar (Aguardando Peça), Retomar, Finalizar, Cancelar
- **Status sincronizado** entre OS e Solicitação de Serviço (SS)

### 🛡️ SESMT — Segurança e Treinamentos
- **Matriz de treinamentos NRs** (01, 06, 10, 11, 12, 22, 34, 35) com controle de validade
- **Credencial digital** com foto, treinamentos habilitados e QR code de verificação
- **Registro em lote** de cursos e validação de autenticidade de EPIs
- **Controle de bloqueio** por treinamento vencido ou inaptidão

### 📦 Almoxarifado e Logística
- **Estoque inteligente** por produto com variações (tamanho, CA, patrimônio)
- **Movimentações** com histórico completo, filtros por período/material/setor
- **Edição e exclusão** de movimentações com ajuste automático de estoque
- **Devolução seletiva:** itens devolvidos ao estoque, manutenção ou descarte
- **Exportação para Excel** do histórico de movimentações

### 🤖 RH com Inteligência Artificial
- **Análise de currículos** assistida por IA 
- **Matriz de competências** por cargo com escolaridade, NRs, CNH e cursos
- **Score automatizado** de 0 a 100 com veredito (REPROVADO, QUALIFICADO, ALTAMENTE QUALIFICADO)
- **Ranking de candidatos** e parecer técnico em HTML Bootstrap

### 📈 Relatórios Executivos
- **Performance Master (v3.2):** Relatório completo com KPIs, indicadores operacionais, tabela de produção, parâmetros de engenharia (velocidade periférica de bombas), evolução diária, financeiro e último RDO
- **Apresentação Executiva:** Slide deck fullscreen com 6 slides, navegação por teclado, filtro de período e turno
- **Relatório Detalhado:** Tabela completa com todas as variáveis, top paradas, resumo por turno e financeiro
- **Charts interativos** com Chart.js e exportação para PDF
- **Filtro inteligente** com período predefinido (7/15/30/90 dias), turno ou data livre

---

### Migração do histórico de parâmetros do equipamento

Execute `sql/migracao_parametros_equipamento.sql` no banco SIGM antes de usar os módulos. Se as tabelas de histórico já foram criadas, execute novamente a migração atualizada para criar o histórico global e importar o último mapa de operação como padrão inicial, quando houver. As criações e cargas iniciais são idempotentes. Novos RDOs herdam o mapa global mais recente; cada alteração por operação permanece em histórico separado. Cada versão dos bicos de pato mantém um retrato dos parâmetros da operação, medições e amostras disponíveis ao salvar. As amostras de qualidade são associadas pela data, pois atualmente não possuem campo de turno.

---

## 🏗 Arquitetura Técnica

### Backend
- **PHP 8.x** procedural com prepared statements (`bind_param`) em 100% das queries
- **Autenticação** com session fingerprinting (hash IP + User-Agent + session_id), timeout de 1h e detecção de hijacking
- **CSRF tokens** em todos os formulários POST (30+ endpoints)
- **Senhas** com sistema de segurança avançada
- **Redirect seguro** com fallback JavaScript + meta refresh quando headers já enviados

### Frontend
- **Design system escuro** (Industrial Dark) com variáveis CSS personalizadas
- **Layout responsivo** com breakpoints consistentes (992px, 768px, 560px)
- **Componentes:** modais, toast notifications, sidebar collapsible, cards KPI, data tables
- **Bibliotecas:** Chart.js, PDF.js, Select2, SheetJS (XLSX), Bootstrap Icons

### Segurança
- ✅ CRF tokens em todos formulários POST
- ✅ Prepared statements (zero SQL Injection)
- ✅ Session fingerprinting + timeout + hijacking detection
- ✅ Credenciais via `getenv()` + `.env` (nada hardcoded)
- ✅ Senhas com cryptografadas
- ✅ Validação de entrada (`sanitizeInput`, `filter_var`)
- ✅ Bloqueio progressivo de login (força bruta)
- ✅ Security headers (X-Frame-Options, X-Content-Type-Options, X-XSS-Protection)
- ✅ Logs de auditoria em operações críticas

---

## 📂 Estrutura do Projeto

```
sigm/
├── admin/                  # Administração (usuários, backup, metas, logs)
├── almoxarifado/           # Estoque, movimentações, histórico, EPIs
│   ├── ...
├── cfg/                    # Núcleo do sistema
│   ├── ...
├── Compras/                # Facilities, notas fiscais, OC
├── css/                    # Estilos globais
├── dp/                     # RH: ponto, escala, recrutamento IA, ranking
├── frotas/                 # Controle de veículos, checklists, upload de fotos
├── helpers/                # Classes auxiliares
│   ├── ...
├── manutencao/             # Ordem de Serviço, solicitações, passagem de turno
│   ├── ...
├── perfil/                 # Perfil do usuário e assinatura digital
├── producao/               # Controle de produção
├── qualidade/              # Amostras e controle de qualidade
├── rdo/                    # Relatório Diário de Operação
├── relatorios/             # Performance Master, apresentação, detalhado
├── seguranca/              # Treinamentos, credenciais, EPIs
├── sql/                    # Migrações e scripts
├── uploads/                # Arquivos enviados
├── .env.example
├── auth.php                # Autenticação e ACL
├── dashboard.php           # Painel principal (1.129 linhas)
├── dashboard_logic.php     # Lógica extraída do dashboard
├── index.php               # Tela de login com bloqueio anti-força-bruta
└── README.md
```

---

## 📈 Indicadores de Performance

O sistema calcula automaticamente os principais indicadores da indústria mineral:

| Indicador | Fórmula | Descrição |
|-----------|---------|-----------|
| **DF** (Disponibilidade Física) | `(HC - HM) / HC × 100` | Percentual do tempo que o equipamento esteve disponível |
| **UT** (Utilização) | `(HC - P1 - P2 - HM) / HC × 100` | Eficiência do uso do tempo calendário |
| **HM** (Horas de Manutenção) | `Σ(Mecânica + Elétrica + Processo)` | Tempo total em manutenção |
| **Pi** (Perda Interna) | `P1 / HC × 100` | Perdas operacionais |
| **Pe** (Perda Externa) | `P2 / HC × 100` | Perdas por fatores externos/Itaminas |
| **Velocidade Periférica** | `π × D × RPM / 60` | m/s de bombas e correias (engenharia) |

> `HC` = Horas Calendário · `HM` = Horas de Manutenção · `P1` = Perdas Operacionais · `P2` = Perdas Externas

---

## 🚀 Instalação Rápida

```bash
# 1. Clone
git clone https://github.com/plusmineral/sigm.git

# 2. Configure
cp .env.example .env
# Edite DB_HOST, DB_USER, DB_PASS, DB_NAME

# 3. Dependências
composer install

# 4. Banco de dados
mysql -u root -p sigm < sql/sigm.sql
mysql -u root -p sigm < sql/migracao_manutencao.sql

# 5. Acesse
# http://localhost/sigm
```

### .env Essencial

```env
DB_HOST=localhost     DB_USER=usuario
DB_PASS=senha         DB_NAME=sigm
DOMAIN=http://localhost
APP_DEBUG=true        # false em produção
```

---

## 👥 Controle de Acesso (ACL)

| Nível | Cargos | Acesso |
|-------|--------|--------|
| **Master** | Developer, Analista de Sistemas | Total |
| **Gerencial** | Diretor, Gestor de Contrato | BI, custos, metas |
| **Segurança** | Eng. Segurança do Trabalho | Treinamentos, credenciais |
| **Técnico** | Técnico Mecânico, Eletricista | OS, manutenção |
| **Operacional** | Operador, Líder de Produção | RDO, checklists |
| **Logístico** | Almoxarife, Facilities | Estoque, compras |

---

## 🧪 Testes e Qualidade

- **Verificação de sintaxe PHP** em todos os arquivos (`php -l`)
- **Logs de erro** centralizados em `/logs/error_log.txt`
- **Error handler** global com `set_error_handler`, `set_exception_handler` e `register_shutdown_function`
- **Tratamento de exceções** com `try/catch` e rollback em transações

---

> **Status:** Em produção ativa — Marcos Victor Soares Izabel.  
> **Versão:** 3.2 · **Última atualização:** Maio de 2026  
> **Desenvolvido por:** Marcos Victor Soares Izabel
> **LinkedIn:** [www.linkedin.com/in/marcos-victor-soares-izabel-19b458b8](https://linkedin.com)
