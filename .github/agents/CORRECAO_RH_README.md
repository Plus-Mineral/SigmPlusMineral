# 🔧 Correção dos Arquivos RH - rh_analise_ia.php e rh_ranking.php

## 📋 Problemas Identificados

Os arquivos `dp/rh_analise_ia.php` e `dp/rh_ranking.php` estão tentando acessar tabelas do banco de dados que **não existem**:

1. **`rh_cargos_competencias`** - Matriz de competências dos cargos
2. **`rh_analises_curriculos`** - Análises de currículos realizadas pela IA

## ✅ Soluções Implementadas

### 1. Criado Script de Setup
- **Arquivo**: `setup_rh_tables.php`
- **Função**: Cria as tabelas necessárias e insere dados de exemplo

### 2. Criado Diretório de Upload
- **Diretório**: `uploads/curriculos_ia/`
- **Função**: Armazenamento dos currículos enviados para análise

### 3. Criado Arquivo SQL
- **Arquivo**: `create_rh_tables.sql`
- **Função**: Script SQL para criação manual das tabelas

## 🚀 Como Resolver

### Opção 1: Executar Script PHP (Recomendado)
1. Acesse seu navegador
2. Vá para: `http://seusite.com/setup_rh_tables.php`
3. O script criará automaticamente as tabelas e dados de exemplo

### Opção 2: Executar SQL Manualmente
1. Abra seu painel de administração do MySQL/phpMyAdmin
2. Execute o conteúdo do arquivo `create_rh_tables.sql`

## 📊 Estrutura das Tabelas Criadas

### rh_cargos_competencias
- `id` (INT, PRIMARY KEY, AUTO_INCREMENT)
- `nome_cargo` (VARCHAR 255, UNIQUE)
- `requisitos_json` (LONGTEXT)
- `data_criacao` (TIMESTAMP)
- `data_atualizacao` (TIMESTAMP)

### rh_analises_curriculos
- `id` (INT, PRIMARY KEY, AUTO_INCREMENT)
- `candidato_nome` (VARCHAR 255)
- `vaga_pretendida` (VARCHAR 255)
- `match_score` (INT)
- `relatorio_html` (LONGTEXT)
- `arquivo_path` (VARCHAR 500)
- `data_analise` (TIMESTAMP)

## 🎯 Cargos de Exemplo Inseridos
- Analista de Sistemas
- Auxiliar Administrativo
- Cordenador Administrativo

## ✅ Após a Correção
- `rh_ranking.php` poderá listar análises de currículos
- `rh_analise_ia.php` poderá buscar matriz de cargos
- Sistema de IA Recruitment funcionará completamente

## 🧹 Limpeza
Após executar o setup, você pode excluir os arquivos:
- `setup_rh_tables.php`
- `create_rh_tables.sql`