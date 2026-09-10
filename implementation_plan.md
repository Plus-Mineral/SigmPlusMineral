# Plano de Implementação: Relatório de SSMA & Apresentação Executiva para PPT (Atualizado)

Criar o relatório analítico detalhado de SSMA ([relatorios/relatorio_ssma.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_ssma.php)) com base no padrão de [relatorio_performance.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_performance.php), e a apresentação executiva interativa com gerador de PowerPoint PPTX nativo ([relatorios/relatorio_ssma_apresentacao.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_ssma_apresentacao.php)) com base em [relatorio_apresentacao.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_apresentacao.php).

---

## 1. Ajustes Solicitados pelo Usuário

1. **Incluir HHT e HHI nos Índices de Segurança**:
   - **HHT (Horas-Homem Trabalhadas)**: Cálculo das horas totais trabalhadas pelo efetivo no período selecionado (Efetivo Ativo $\times$ Dias $\times$ Horas diárias operacionais).
   - **HHI (Horas-Homem de Incapacidade)**: Cálculo de horas perdidas por afastamentos / acidentes (com indicador de meta Zero Acidentes).
   - **Taxa de Frequência (TF) & Gravidade (TG)** conforme NBR 14280.
2. **Remover Inspeção de EPIs**:
   - O controle de EPIs focará nas **Entregas / Movimentações de EPIs** e no **Controle de Validades de CA**, sem menção a inspeções.
3. **Remover APRD Análises**:
   - Módulo de APRD retirado do relatório e dos slides.

---

## 2. Estrutura do `relatorio_ssma.php` (Relatório Detalhado)

- **Topbar**: Padrão SIGM PLUS com navegação rápida (*Performance*, *Apresentação SSMA*, *Detalhado SSMA*), badge de período e botão de exportação para PDF.
- **Barra de Filtros**:
  - Filtro rápido de período (7 dias, 15 dias, Este Mês, Trimestre, Ano, Personalizado).
  - Filtro por Grupo Homogêneo de Exposição (GES) ou Todos.
  - Intervalo de datas personalizado (`data_ini` e `data_fim`).
- **Faixa de KPIs de Segurança & SSMA**:
  1. *HHT — Horas-Homem Trabalhadas*
  2. *HHI — Horas-Homem de Incapacidade*
  3. *Dias sem Acidentes com Afastamento*
  4. *Efetivo Ativo Monitorado*
  5. *Treinamentos Realizados (R)*
  6. *Treinamentos Planejados (P)*
  7. *Conformidade SSO (%)* (com indicador gráfico)
  8. *Horas de Treinamento Ministradas*
  9. *Treinamentos Vencidos*
  10. *Vencimentos Próximos (30 dias)*
  11. *EPIs Entregues / Movimentados*
- **Seções Analíticas**:
  - **Seção 1: Indicadores Estatísticos de Segurança (HHT, HHI, TF, TG)**: quadro de indicadores de segurança do trabalho com metas da Plus Mineral.
  - **Seção 2: Matriz de Capacitação e Treinamentos SSO**: execuções no período (cursos, instrutores, carga horária, colaboradores e status).
  - **Seção 3: Cobertura e Desempenho por Grupo Homogêneo de Exposição (GES)**: comparativo de efetivo e conformidade entre os grupos operacionais.
  - **Seção 4: Alertas de Vencimento de Treinamentos**: cursos vencidos e a vencer nos próximos 30 dias (somente última realização do tipo R).
  - **Seção 5: Gestão de Entregas de EPIs**: controle de saídas/fornecimento de equipamentos de proteção individual.

---

## 3. Estrutura do `relatorio_ssma_apresentacao.php` (Apresentação & PPTX)

- **Slide Deck Fullscreen**:
  - **Slide 0**: Capa Executiva SSMA — Plus Mineral S.A.
  - **Slide 1**: Indicadores de Segurança do Trabalho (HHT, HHI, Dias sem Acidentes, TF e TG).
  - **Slide 2**: Matriz de Treinamentos & Horas de Capacitação SSO (com gráfico mensal).
  - **Slide 3**: Gestão por Grupos de Exposição (GES) e Efetivo Monitorado.
  - **Slide 4**: Gestão de Validades & Alertas Críticos (Vencidos e a Vencer em 30 Dias).
  - **Slide 5**: Fornecimento e Gestão de EPIs no Período.
  - **Slide 6**: Encerramento, Metas de SSMA e Ações (Baixar PPTX, Exportar PDF, Ver Detalhado).
- **Gerador Nativo de PowerPoint (.PPTX)**:
  - Script integrado com `PptxGenJS` via CDN.
  - Botão de ação rápida no topo: **"Baixar PowerPoint (.pptx)"**.
  - Cria slides 16:9 com o design corporativo da Plus Mineral e salva o arquivo `.pptx` diretamente no computador do usuário.

---

## Proposed Changes

### Relatórios

#### [NEW] [relatorios/relatorio_ssma.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_ssma.php)
- Relatório analítico detalhado de SSMA com HHT, HHI, treinamentos, GES, EPIs e alertas.

#### [NEW] [relatorios/relatorio_ssma_apresentacao.php](file:///c:/Users/Almoxarifado/OneDrive%20-%20PLUS%20PARTICIPACOES%20S.A/%C3%81rea%20de%20Trabalho/sigm/relatorios/relatorio_ssma_apresentacao.php)
- Apresentação executiva em tela cheia com gerador nativo de PowerPoint (.pptx).
