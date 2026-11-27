# Ambiente, Deploy, Coleção Bruno/Swagger e Testes — Backend

Este documento aborda a configuração local via Docker, variáveis de ambiente, comandos CLI, ferramentas de exploração da API (Bruno e Swagger), execução de testes PHPUnit e o fluxo de CI/CD.

## Sumário

- [1. Variáveis de Ambiente (`.env`)](#1-variáveis-de-ambiente-env)
- [2. Execução Local com Docker Compose](#2-execução-local-com-docker-compose)
- [3. Comandos Artisan Úteis](#3-comandos-artisan-úteis)
- [4. Coleção Bruno e Swagger UI](#4-coleção-bruno-e-swagger-ui)
- [5. Testes Automatizados (PHPUnit)](#5-testes-automatizados-phpunit)
- [6. Pipeline de CI/CD (GitHub Actions)](#6-pipeline-de-cicd-github-actions)

---

## 1. Variáveis de Ambiente (`.env`)

Copie `.env.example` para `.env` na raiz de `home-finance-api/`:

```bash
cp .env.example .env
```

### Principais Variáveis

| Grupo | Variável | Valor Exemplo (Docker) | Descrição |
| :--- | :--- | :--- | :--- |
| **App** | `APP_ENV` / `APP_DEBUG` | `local` / `true` | Ambiente de execução e detalhamento de erros. |
| **App** | `APP_KEY` | *(gerada automaticamente)* | Chave AES-256-CBC do Laravel. |
| **MySQL** | `DB_CONNECTION` | `mysql` | Driver de banco de dados. |
| **MySQL** | `DB_HOST` / `DB_PORT` | `home_finance_db` / `3306` | Host do serviço MySQL na rede Docker. |
| **MySQL** | `DB_DATABASE` | `home_finance` | Nome do schema criado automaticamente pelo container MySQL. |
| **MySQL** | `DB_USERNAME` / `DB_PASSWORD` | `user` / `123` | Credenciais do banco (também define `MYSQL_ROOT_PASSWORD` local). |
| **MySQL SSL** | `DB_SSL_CA_PATH` | *(opcional)* | Caminho para certificado CA em bancos gerenciados na nuvem. |
| **IA (OpenRouter)** | `OPENAI_API_KEY` | `sk-or-v1-...` | Chave de autenticação da API OpenRouter usada em `ai-suggest`. |
| **IA (OpenRouter)** | `OPENAI_MODEL` | `openai/gpt-4.1-mini` | Identificador do modelo LLM no OpenRouter. |

---

## 2. Execução Local com Docker Compose

O arquivo `docker-compose.yml` orquestra dois containers conectados à rede externa `home-finance-network`:

- **`home_finance_api`** (`php:8.2-apache`, `mem_limit: 512m`): Expõe a API em `127.0.0.1:8080`.
- **`home_finance_db`** (`mysql:latest`, `mem_limit: 384m`): Expõe o MySQL em `127.0.0.1:3306` com dados persistidos em `./mysql/data`.

### Passo a Passo de Inicialização

```bash
# 1. Criar a rede compartilhada (caso ainda não exista)
docker network create home-finance-network

# 2. Construir e subir API + MySQL em background
docker compose up -d
```

No boot do container `home_finance_api`, o `Dockerfile` executa `composer install` seguido de `start.sh`, que roda automaticamente:
1. `php artisan key:generate`
2. `php artisan migrate`
3. `php artisan passport:install --force`
4. `php artisan serve --host=0.0.0.0:8080`

> [!TIP]
> Caso o container MySQL ainda esteja inicializando os arquivos de dados na primeira execução quando `php artisan migrate` rodar, basta executar `docker exec home_finance_api php artisan migrate` após o banco ficar pronto.

---

## 3. Comandos Artisan Úteis

```bash
# Executar migrations pendentes
docker exec home_finance_api php artisan migrate

# Visualizar ou gerar Token de Notificação Android para um usuário
docker exec -it home_finance_api php artisan user:notification-token usuario@exemplo.com
docker exec -it home_finance_api php artisan user:notification-token usuario@exemplo.com --generate

# Listar todas as rotas registradas na API
docker exec home_finance_api php artisan route:list --path=api

# Abrir console interativo Tinker
docker exec -it home_finance_api php artisan tinker
```

---

## 4. Coleção Bruno e Swagger UI

### 4.1. Coleção Bruno (`bruno/` — Recomendada para Testes Manuais)
O diretório `bruno/` contém uma coleção estruturada para o cliente open-source **[Bruno](https://www.usebruno.com/)** com **44 requisições** organizadas por domínio:
- **Ambientes pré-configurados (`bruno/environments/`)**:
  - `Local.bru`: `baseUrl = http://localhost:8080`, `accessToken`, `tenantId = 1`
  - `Production.bru`: `baseUrl`, `accessToken`, `tenantId`
- **Pastas incluídas**: `Auth/`, `Cost Center/`, `Settings/` (`Classification`, `Category`, `Sub-Category`, `Payment Type`), `CashFlow/` (incluindo `AI Suggest` e `Create Batch`) e `Budget/`.
- *Dica*: Após executar `Auth/Login`, copie o token retornado em `data.token` para a variável de ambiente `accessToken` no Bruno.

### 4.2. Swagger UI Estático (`public/swagger-ui/`)
- Disponível estaticamente em `http://127.0.0.1:8080/swagger-ui/index.html` (lendo `public/swagger-ui/swagger.json`).
- **Nota**: O arquivo `swagger.json` atual cobre apenas os endpoints iniciais de `User` e `Cost Centers`. Para a documentação completa e atualizada dos 56 endpoints, utilize sempre a **[Referência Completa de Endpoints REST](./api-reference.md)**.

---

## 5. Testes Automatizados (PHPUnit)

A suíte utiliza **PHPUnit 9.6** (`phpunit.xml`) com a trait `DatabaseTransactions` sobre o banco MySQL configurado.

```bash
# Executar toda a suíte de testes dentro do container
docker exec home_finance_api ./vendor/bin/phpunit

# Executar apenas um arquivo de teste específico
docker exec home_finance_api ./vendor/bin/phpunit tests/Feature/CashflowNotificationTest.php
```

### Cobertura Atual (`tests/`)
- **`tests/Feature/CashflowNotificationTest.php`** (4 testes): Valida bloqueio sem token (`401`), token inválido (`401`), validação de campos obrigatórios (`422`) e ingestão autenticada com `notification_token` (`200` + gravação em `cashflow_notifications`).
- **`tests/Feature/NotificationAppMappingTest.php`** (2 testes): Valida criação de mapeamento autenticado com `X-Tenant-ID` e o fluxo completo de auto-associação de `payment_type_id` ao receber uma notificação correspondente.
- **`tests/Feature/ExampleTest.php` e `tests/Unit/ExampleTest.php`**: Testes iniciais do template Laravel.

---

## 6. Pipeline de CI/CD (GitHub Actions)

O workflow `.github/workflows/deploy.yml` (**Deploy on VM Oracle**) dispara automaticamente a cada `push` na branch `main`:

```mermaid
flowchart LR
    Push["Push na branch main"] --> SSH["GitHub Actions conecta via SSH na VM Oracle<br/>(Secrets: VM_HOST, VM_USER, SSH_PRIVATE_KEY)"]
    SSH --> Git["git fetch origin && git reset --hard origin/main"]
    Git --> Up["docker compose up -d"]
    Up --> Migrate["docker compose exec -T home_finance_api<br/>php artisan migrate --force"]
```
