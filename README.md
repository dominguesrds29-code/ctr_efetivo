# Controle de Efetivo - DTCEA-SJ

Sistema integrado para controle diário de presença, afastamentos, escalas e consolidação de dados do efetivo militar do Destacamento de Controle do Espaço Aéreo de São José dos Campos (DTCEA-SJ), integrado com o SGP (Sistema de Gestão de Pessoas).

---

## 📋 Sumário
1. [Visão Geral](#-visão-geral)
2. [Funcionalidades Principais](#-funcionalidades-principais)
3. [Estrutura do Projeto](#-estrutura-do-projeto)
4. [Banco de Dados (Modelagem)](#-banco-de-dados-modelagem)
5. [Perfis de Acesso e Permissões](#-perfis-de-acesso-e-permissões)
6. [Endpoints da API](#-endpoints-da-api)
7. [Instalação e Configuração](#-instalação-e-configuração)
8. [Legenda de Status (Siglas)](#-legenda-de-status-siglas)

---

## 🔍 Visão Geral

O **Controle de Efetivo** foi desenvolvido para centralizar e facilitar o lançamento diário de presenças e indisponibilidades (férias, dispensas médicas, missões, etc.) dos militares de cada seção do destacamento. 

Ele compartilha a tabela de militares com o sistema de gestão do SGP, permitindo o reaproveitamento de dados pessoais e graduações já cadastradas, ao mesmo tempo em que gerencia as escalas administrativas e operacionais de forma separada.

---

## 🚀 Funcionalidades Principais

*   **Lançamento de Chamada Diária**: Registro ágil da presença do militar por seção com seleção rápida de status.
*   **Afastamento por Período**: Lançamento em lote de afastamentos (ex: período de férias ou licença médica) evitando retrabalho diário.
*   **Painel da Chefia (Dashboard)**: Estatísticas consolidadas da presença diária geral e por seção, com visualização rápida de quem está afastado e o motivo.
*   **Administração Geral**: Painel para gerenciamento de usuários (criação, edição de dados e redefinição de senhas) e militar (seção e tipo de escala).
*   **Importação via CSV**: Script de inicialização que importa e atualiza automaticamente os militares e o histórico a partir do CSV consolidado.

---

## 📂 Estrutura do Projeto

O sistema é estruturado em PHP puro para o back-end, utilizando banco de dados MySQL e uma interface minimalista e responsiva.

```text
ctr_efetivo/
├── public/
│   ├── assets/
│   │   └── css/
│   │       └── style.css            # Estilização visual (Vanilla CSS)
│   ├── .env                         # Configurações do ambiente (Banco de dados)
│   ├── .env.example                 # Exemplo de variáveis de ambiente
│   ├── admin.php                    # Gerenciamento de militares e usuários (Admin)
│   ├── api.php                      # Endpoints para ações assíncronas (chamadas/períodos)
│   ├── auth.php                     # Funções e regras de sessão e controle de acessos
│   ├── config.php                   # Configuração de banco, timezone e tratamento de dados
│   ├── dashboard.php                # Painel visual com relatórios e métricas para a Chefia
│   ├── visaogeral.php               # Visão Geral & Gestão Completa de Pessoal (SGP Integrado)
│   ├── database.sqlite              # Banco SQLite de referência (legado)
│   ├── db_init.php                  # Script CLI para criação do banco e importação do CSV
│   ├── index.php                    # Interface de chamada diária
│   ├── login.php                    # Autenticação de usuários
│   ├── logout.php                   # Encerramento de sessão
│   ├── help.php                     # Manual do usuário e glossário técnico
│   ├── dtcea_sj_logo.png            # Brasão / Identidade visual do DTCEA-SJ
│   └── Controle de Efetivo...csv    # CSV com histórico utilizado na inicialização
├── .gitignore
└── README.md                        # Documentação principal do sistema
```

---

## 💾 Banco de Dados (Modelagem)

O banco de dados (`efetivosj`) utiliza a engine **InnoDB** com codificação **utf8mb4_unicode_ci**. O modelo integra as tabelas compartilhadas com o SGP (`sections` e `users`) às tabelas operacionais do Controle de Efetivo (`presencas`, `fichas_apresentacao` e `tarefas_prazos`), além de tabelas auxiliares/legadas (`demandas_processos`, `prazos_criticos` e `secoes`).

```mermaid
erDiagram
    sections ||--o{ users : "lotação (section_id)"
    sections ||--o{ tarefas_prazos : "vinculada a (secao_id)"

    users ||--o{ presencas : "registra chamada (militar_id)"
    users ||--o{ fichas_apresentacao : "titular (user_id)"
    users ||--o{ fichas_apresentacao : "registrado por (registrado_por)"
    users ||--o{ tarefas_prazos : "responsável (responsavel_id)"
    users ||--o{ tarefas_prazos : "criador (criado_por)"
    users ||--o{ demandas_processos : "responsável (responsavel_militar_id)"
    users ||--o{ prazos_criticos : "responsável (responsavel_militar_id)"

    sections {
        bigint id PK
        varchar name
        varchar extension_line
        varchar code
        varchar email
        varchar build
        timestamp created_at
        timestamp updated_at
    }

    users {
        bigint id PK
        varchar saram
        varchar name
        varchar war_name
        varchar grade
        bigint section_id FK
        date birth_date
        varchar specialty
        varchar email UK
        varchar avatar
        timestamp email_verified_at
        varchar password
        tinyint is_admin
        varchar remember_token
        varchar cpf
        varchar identidade
        date praca
        date ult_promocao
        date apresentacao_dtcea
        date data_insp_saude
        date validade_insp_saude
        text observacoes
        tinyint escala "0=Admin, 1=Operacional"
        date prorrogacao
        enum person_type "MILITAR, CIVIL"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    presencas {
        bigint id PK
        bigint militar_id FK "FK física -> users.id (CASCADE)"
        date data "UK (militar_id, data)"
        varchar status
        timestamp created_at
        timestamp updated_at
    }

    fichas_apresentacao {
        bigint id PK
        bigint user_id FK
        date data_apresentacao
        varchar nome_completo
        varchar nome_guerra
        varchar posto_grad
        varchar especialidade
        varchar endereco
        varchar cidade
        varchar cep
        varchar tel_fixo
        varchar tel_celular
        varchar tel_recado
        varchar responsavel_recado
        varchar identidade
        varchar cpf
        varchar emails
        varchar saram
        varchar banco_nome
        varchar banco_numero
        varchar agencia
        varchar conta_corrente
        text dependentes
        varchar rc_ra
        varchar vacina_covid
        varchar vacina_covid_doses
        varchar pis_pasep
        varchar tipo_sanguineo
        varchar antiga_om
        varchar arranchado
        varchar telefone_antiga_om
        date data_nascimento
        date data_praca
        date ult_promocao
        varchar acidente_avisar_nome
        varchar acidente_parentesco
        varchar acidente_endereco
        varchar acidente_tel_fixo
        varchar acidente_tel_celular
        varchar restricao_medicamento
        varchar restricao_medicamento_qual
        bigint registrado_por FK
        timestamp created_at
        timestamp updated_at
    }

    tarefas_prazos {
        bigint id PK
        varchar titulo
        text descricao
        date data_limite
        time hora_limite
        tinyint is_periodica
        enum periodicidade "nenhuma, semanal, quinzenal, mensal, anual"
        varchar dia_lembrete
        int lembrete_antecedencia_dias
        enum prioridade "baixa, media, alta, critica"
        enum status "pendente, em_andamento, concluida, cancelada"
        varchar categoria
        bigint secao_id FK
        bigint responsavel_id FK
        bigint criado_por FK
        datetime concluido_em
        timestamp created_at
        timestamp updated_at
    }

    demandas_processos {
        int id PK
        varchar titulo
        text descricao
        varchar tipo
        varchar etiqueta
        bigint responsavel_militar_id FK
        varchar responsavel_nome
        varchar status
        int progresso
        varchar horario_previsto
        date data_registro
        int ordem
        timestamp created_at
        timestamp updated_at
    }

    prazos_criticos {
        int id PK
        varchar titulo
        text descricao
        varchar orgao_destino
        bigint responsavel_militar_id FK
        varchar responsavel_nome
        date data_limite
        time hora_limite
        varchar nivel_urgencia
        varchar status
        timestamp created_at
        timestamp updated_at
    }
```

### Detalhamento das Tabelas

1. **`sections`** (e fallback legado **`secoes`**)
   * Armazena as 15 seções do DTCEA-SJ (`id`, `name`, `extension_line`, `code`, `email`, `build`).
2. **`users`** (Tabela compartilhada com o SGP)
   * Centraliza os dados pessoais, militares/funcionais (`saram`, `name`, `war_name`, `grade`, `section_id`, `escala`, `person_type`, inspeção de saúde, datas de carreira) e credenciais de acesso (`email`, `password`, `is_admin`).
3. **`presencas`**
   * Registra a chamada diária (`militar_id`, `data`, `status`).
   * Possui chave estrangeira física (`militar_id` → `users.id` com `ON DELETE CASCADE`) e índice único composto `uk_militar_data` (`militar_id`, `data`).
4. **`fichas_apresentacao`**
   * Armazena os dados completos da ficha de apresentação de militares recém-apresentados/efetivo.
   * Relaciona-se logicamente com `users` via `user_id` (titular) e `registrado_por` (operador que registrou).
5. **`tarefas_prazos`**
   * Gerencia tarefas, prazos e lembretes periódicos por seção e responsável.
   * Relaciona-se logicamente com `sections` (`secao_id`) e `users` (`responsavel_id`, `criado_por`).
6. **`demandas_processos`** e **`prazos_criticos`**
   * Tabelas presentes no banco `efetivosj` com vínculo lógico para `users` (`responsavel_militar_id`), atualmente sem uso ativo nas páginas PHP em `public/`.

---

## 🔐 Perfis de Acesso e Permissões

O acesso às telas e ações é validado através de níveis hierárquicos armazenados na sessão:

*   **Encarregado Geral** (Ex: `encarregado`):
    *   Acesso à página principal (`index.php`) para lançar presenças de **qualquer seção**.
    *   Não possui acesso ao Painel da Chefia nem de Administração.
*   **Encarregado Setorial** (Ex: `encarregado_secao`):
    *   Restringe o lançamento de presenças e a visualização de militares **exclusivamente para a seção** atribuída ao usuário.
*   **Chefia** (Ex: `chefe`):
    *   Acesso ao `dashboard.php` para visualizar indicadores de presença diária, militares afastados e estatísticas gerais.
    *   Não pode fazer edições cadastrais.
*   **Administrador** (Ex: `admin`):
    *   Acesso irrestrito a todas as páginas do sistema.
    *   Gerenciamento total de cadastros de usuários e controle de seções de militares em `admin.php`.

---

## 🔌 Endpoints da API

A API (`api.php`) gerencia as requisições assíncronas feitas via AJAX no front-end. Todas as requisições exigem autenticação ativa.

### 1. Salvar Chamada Diária
*   **Método**: `POST`
*   **Parâmetro de Ação**: `api.php?action=save_call`
*   **JSON no Body**:
    ```json
    {
      "date": "YYYY-MM-DD",
      "presencas": {
        "militar_id_1": "STATUS_CODIGO",
        "militar_id_2": "STATUS_CODIGO"
      }
    }
    ```
*   **Retorno**: `{"success": true, "message": "Chamada salva com sucesso!"}`

### 2. Lançar Período de Afastamento/Indisponibilidade
*   **Método**: `POST`
*   **Parâmetro de Ação**: `api.php?action=save_period`
*   **JSON no Body**:
    ```json
    {
      "militar_id": 12,
      "status": "STATUS_CODIGO",
      "date_start": "YYYY-MM-DD",
      "date_end": "YYYY-MM-DD"
    }
    ```
*   **Retorno**: `{"success": true, "message": "Período de indisponibilidade gravado com sucesso!"}`

---

## 🛠️ Instalação e Configuração

### Pré-requisitos
*   Web Server (Apache/Nginx) com suporte a **PHP 7.4 ou superior**.
*   Servidor **MySQL/MariaDB**.

### Passo a Passo

1.  **Clonar ou copiar os arquivos** para o diretório de publicação do servidor (Ex: `C:\xampp\htdocs\ctr_efetivo`).
2.  **Configurar Variáveis de Ambiente**:
    *   Copie o arquivo `.env.example` criando um novo `.env` na pasta `/public`.
    *   Configure os dados de acesso ao seu servidor MySQL:
        ```ini
        DB_HOST=127.0.0.1
        DB_PORT=3306
        DB_DATABASE=sgp_dtceasj
        DB_USERNAME=root
        DB_PASSWORD=
        ```
3.  **Criar o banco de dados**:
    *   Certifique-se de criar o banco de dados MySQL de acordo com o nome inserido no `.env` (ex: `sgp_dtceasj`).
4.  **Inicializar o banco e importar o CSV**:
    *   Execute o script `db_init.php` para estruturar as tabelas e importar o histórico inicial:
        ```bash
        php public/db_init.php
        ```
5.  **Acessar a Aplicação**:
    *   Acesse `http://localhost/ctr_efetivo/public/` no seu navegador.
    *   Utilize uma das credenciais padrão configuradas na tabela:
        *   **Admin**: Login `admin` / Senha `senha123`
        *   **Chefe**: Login `chefe` / Senha `senha123`
        *   **Encarregado Geral**: Login `encarregado` / Senha `senha123`
        *   **Encarregado Setorial**: Login `encarregado_selm` / Senha `senha123`

---

## 🏷️ Legenda de Status (Siglas)

O sistema opera com uma lista padronizada de situações diárias do efetivo:

| Sigla | Descrição | Categoria |
| :--- | :--- | :--- |
| **P** | Presente | Presença Regular |
| **EA** | Expediente Admin | Presença Regular |
| **HO** | Home Office | Presença Regular |
| **O** | Operacional | Presença Regular |
| **A** | Ausente | Falta / Pendência |
| **PA** | Falert A | Presença Regular |
| **PB** | Falert B | Presença Regular |
| **FA** | Falert A (Ausente no momento) | Falta / Pendência |
| **FB** | Falert B (Ausente no momento) | Falta / Pendência |
| **F** | Férias | Afastamento Planejado |
| **DM** | Dispensa Médica | Dispensa / Saúde |
| **LPM** | Licença | Dispensa / Saúde |
| **DP** | Dispensa Parcial | Dispensa / Saúde |
| **INS** | Instalação | Dispensa / Outros |
| **D** | Dispensado | Dispensa / Outros |
| **SV** | Serviço | Escala / Serviço |
| **SSV** | Saindo de Serviço | Escala / Serviço |
| **FS** | Folga Sobreaviso | Escala / Serviço |
| **C** | Curso | Curso / Missão |
| **M** | Missão | Curso / Missão |
| **FM** | Formatura | Atividade Coletiva |
| **FR** | Feriado | Feriado |
