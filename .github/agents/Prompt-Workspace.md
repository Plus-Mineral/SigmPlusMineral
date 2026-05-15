# Prompt de Contexto do Workspace - SIGM (Sistema Integrado de Gestão Mineral)

Este documento serve como um guia estrutural para que o modelo de IA compreenda a organização do projeto atual. Use as informações abaixo como base para análise de código, refatoração ou criação de novas funcionalidades.

## 1. Contexto do Projeto
O projeto é um **ERP de Gestão Mineral (SIGM)** desenvolvido primariamente em **PHP 8.x**, utilizando **MySQL**, **JavaScript** e focado em módulos operacionais como almoxarifado, frota, manutenção, qualidade e recursos humanos.

## 2. Estrutura de Diretórios (Mapeamento Baseado nas Imagens)

Para qualquer tarefa, considere a seguinte árvore de ficheiros:

- **`/` (Raiz)**
    - `index.php`: Ponto de entrada.
    - `auth.php`: Autenticação.
    - `dashboard.php` / `dashboard_logic.php`: Painel principal.
    - `admin_licenca.php`: Gestão de licenças.
    - `GUIA_CORRECOES_RAPIDAS.md`: Documentação interna.
    - `REVISAO_COMPLETA_WORKSPACE.md`: Documentação de auditoria.
    - `.env` / `.env.example`: Configurações de ambiente.

- **`/admin`**: Gestão administrativa do sistema.
    - `admin_usuarios.php`,`backup_automatico.php`, `configuracoes_metas.php`, `logs_sistema.php`.

- **`/almoxarifado`**: Controlo de stock e ferramentas.
    - `/assinaturas`: Armazenamento de assinaturas digitais.
    - `almoxarifado_dashboard.php`, `almoxarifado_movimentar.php`.
    - `ficha_epi.php`, `ficha_ferramentas.php`.

- **`/cfg`**: Configurações de sistema e lógica central.
    - `config.php`, `logic.php`, `seguranca_config.php`, `function_ponto.php`.

- **`/compras`**: Gestão de suprimentos.
    - `gestao_facilities.php`, `get_oc_items.php` (Ordem de Compra), `salvar_nfe.php`.

- **`/dp` (Departamento Pessoal / RH)**:
    - `ponto.php`, `escala.php`, `gestao_dp.php`.
    - `rh_analise_ia.php`, `rh_engine.js`, `rh_ranking.php`.
    - `openai_proxy.php`: Integração com serviços de IA.

- **`/frotas`**: Gestão de veículos.
    - `checklist_veiculo.php`, `lancar_abastecimento.php`, `historico_vistorias.php`.

- **`/manutencao`**: Ordens de serviço e manutenção.
    - `gerenciar_os.php`, `executar_os.php`, `solicitar_servico.php`.
    - `/perfil`: `Usuario.php`, `processar_assinatura.php`.

- **`/rdo` (Relatório Diário de Obra)**:
    - `lancar_rdo.php`, `processar_rdo.php`.

- **`/relatorios`**: BI e exportação de dados.
    - `relatorio_executivo.php`, `calendario.php`, `api_eventos.php`.

- **`/seguranca`**: Gestão de treinamentos e EPIs.
    - `seguranca_dashboard.php`, `validar_epi.php`, `gerar_credencial.php`.

- **`/helpers`**: Funções utilitárias.
    - `ErrorHandler.php`, `funcoes_email.php`, `SecurityHelper.php`.

- **`/uploads`**: Diretórios de ficheiros (checklists, currículos_ia, rdo, ssfotos).

- **`perfil`**: Configurações de perfil de usuário.
    - `perfil.php`, `processar_assinatura.php`,`processar_assinatura.php`.

- **`qualidade`**: Gestão de amostras e controle de qualidade.
    - `cadastrar_qualidade.php`, `listar_amostras.php`,`dashboard_qualidade.php`, `editar_amostra.php`,`excluir_amostra.php`.
## 3. Instruções de Leitura para a IA

Ao realizar qualquer alteração ou análise, siga estas diretrizes:

1. **Persistência de Erros:** Verifique sempre os ficheiros `error_log` presentes em quase todas as pastas para identificar falhas recorrentes.
2. **Modularização:** Se uma lógica for repetida entre módulos (ex: upload de fotos em frotas e manutenção), sugira o uso de um `helper`.
3. **Segurança:** Todas as consultas devem passar pelas validações definidas em `/cfg/seguranca_config.php` e usar prepared statements conforme o padrão do projeto.
4. **Contexto de IA:** O ficheiro `dp/rh_analise_ia.php` e `dp/openai_proxy.php` indicam que o sistema já integra recursos de IA; mantenha a compatibilidade ao sugerir novas integrações.
5. **Integração de Dados:** Ao trabalhar no módulo de `frotas` ou `manutencao`, verifique a conexão com o `almoxarifado` para baixa de peças/ferramentas.

---
*Prompt gerado para otimização de fluxo de trabalho no VS Code.*