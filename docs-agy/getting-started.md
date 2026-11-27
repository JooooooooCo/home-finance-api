# Guia Full-Stack de Execução Local e Deploy — Home Finance

Este guia reúne todos os passos necessários para configurar e levantar o ambiente completo (**Banco de Dados + Backend API + Frontend Web**) a partir da pasta raiz `home-finance-full`.

## Sumário

- [1. Pré-requisitos](#1-pré-requisitos)
- [2. Passo a Passo: Subindo o Ecossistema Completo com Docker](#2-passo-a-passo-subindo-o-ecossistema-completo-com-docker)
- [3. Primeiro Acesso (Onboarding de Usuário e Categorias)](#3-primeiro-acesso-onboarding-de-usuário-e-categorias)
- [4. Mapa de Portas e URLs Locais](#4-mapa-de-portas-e-urls-locais)
- [5. Comandos Rápidos do Dia a Dia](#5-comandos-rápidos-do-dia-a-dia)
- [6. Visão Unificada de Deploy (CI/CD)](#6-visão-unificada-de-deploy-cicd)

---

## 1. Pré-requisitos

- **Docker Engine** (`20.10+`) e **Docker Compose v2** (`docker compose`)
- Portas livres na máquina local:
  - `3306` (MySQL — `home_finance_db`)
  - `8080` (Backend API — `home_finance_api`)
  - `8085` (Frontend SPA — `home_finance`)
- *(Opcional)* Chave de API do **[OpenRouter](https://openrouter.ai/)** para habilitar o cadastro de transações assistido por IA.

---

## 2. Passo a Passo: Subindo o Ecossistema Completo com Docker

### Passo 1 — Criar a rede Docker compartilhada
Os arquivos `docker-compose.yml` de ambos os projetos utilizam a rede externa `home-finance-network`:

```bash
docker network create home-finance-network
```

### Passo 2 — Configurar e iniciar o Backend (`home-finance-api`)

```bash
cd home-finance-full/home-finance-api
cp .env.example .env
```

Verifique/ajuste as variáveis principais no `.env` do backend:
```dotenv
DB_CONNECTION=mysql
DB_HOST=home_finance_db
DB_PORT=3306
DB_DATABASE=home_finance
DB_USERNAME=user
DB_PASSWORD=123

# Opcional — necessário para sugestão de transações com IA
OPENAI_API_KEY=sua_chave_openrouter
OPENAI_MODEL=openai/gpt-4.1-mini
```

Suba os containers da API e do MySQL:
```bash
docker compose up -d
```

> [!NOTE]
> Na primeira execução, aguarde o MySQL concluir sua inicialização e confira com `docker logs -f home_finance_api` se as migrations e as chaves do Laravel Passport foram instaladas. Caso o MySQL ainda estivesse iniciando durante o boot da API, execute:
> ```bash
> docker exec home_finance_api php artisan migrate
> docker exec home_finance_api php artisan passport:install --force
> ```

### Passo 3 — Configurar e iniciar o Frontend (`home-finance`)

Em outro terminal (ou voltando à raiz):
```bash
cd home-finance-full/home-finance
cp .env.example .env
```

Aponte a variável `VUE_APP_ROOT_API` no `.env` do frontend para a porta `8080` da API:
```dotenv
VUE_APP_ROOT_API=http://127.0.0.1:8080/api
```

Suba o container do frontend:
```bash
docker compose up -d
```

---

## 3. Primeiro Acesso (Onboarding de Usuário e Categorias)

Como a interface web não possui tela pública de registro (*sign-up*) nem telas de CRUD para Classificações/Categorias/Subcategorias, siga este roteiro para popular um ambiente recém-criado:

### 3.1. Criar o primeiro usuário via API
```bash
curl -X POST http://127.0.0.1:8080/api/user/register \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "name": "Administrador",
    "email": "admin@homefinance.local",
    "password": "password123",
    "password_confirmation": "password123"
  }'
```

### 3.2. Acessar o Frontend e criar o Centro de Custo
1. Abra `http://127.0.0.1:8085/home-finance/` e faça login com `admin@homefinance.local` / `password123`.
2. Na tela de seleção de Centro de Custo, crie seu primeiro centro (ex.: ` Pessoal` ou `Família`, ID `1`).
3. Em **Settings -> Payment Types**, cadastre seus modos de pagamento (ex.: `PIX`, `CARTÃO CRÉDITO`).

### 3.3. Cadastrar Classificações, Categorias e Subcategorias iniciais
Utilizando o `token` retornado no login e `X-Tenant-ID: 1` (via `curl` ou pela coleção Bruno em `home-finance-api/bruno/`):

```bash
# 1. Criar uma Classificação (ex: FIXO)
curl -X POST http://127.0.0.1:8080/api/settings/classification \
  -H "Authorization: Bearer <SEU_TOKEN>" \
  -H "X-Tenant-ID: 1" \
  -H "Content-Type: application/json" \
  -d '{"name": "FIXO"}'

# 2. Criar uma Categoria de despesa (ex: MORADIA)
curl -X POST http://127.0.0.1:8080/api/settings/category \
  -H "Authorization: Bearer <SEU_TOKEN>" \
  -H "X-Tenant-ID: 1" \
  -H "Content-Type: application/json" \
  -d '{"name": "MORADIA", "type": "expense"}'

# 3. Verificar via SQL/API ou importar o dump de referência (home_finance.sql), se desejado
```

---

## 4. Mapa de Portas e URLs Locais

| Serviço | Container Docker | URL / Conexão Local |
| :--- | :--- | :--- |
| **Aplicação Web (SPA)** | `home_finance` | `http://127.0.0.1:8085/home-finance/` |
| **API RESTful (Base)** | `home_finance_api` | `http://127.0.0.1:8080/api` |
| **Swagger UI (Estático)** | `home_finance_api` | `http://127.0.0.1:8080/swagger-ui/index.html` |
| **Banco de Dados MySQL** | `home_finance_db` | Host `127.0.0.1`, Porta `3306`, DB `home_finance` |

---

## 5. Comandos Rápidos do Dia a Dia

```bash
# Ver status de todos os containers do projeto
docker ps --filter "name=home_finance"

# Executar testes automatizados do Backend (PHPUnit)
docker exec home_finance_api ./vendor/bin/phpunit

# Gerar token de integração Android para um usuário
docker exec -it home_finance_api php artisan user:notification-token admin@homefinance.local

# Parar os ambientes sem apagar os dados do banco
docker compose -f home-finance/docker-compose.yml down
docker compose -f home-finance-api/docker-compose.yml down
```

---

## 6. Visão Unificada de Deploy (CI/CD)

Ambos os repositórios possuem workflows independentes do **GitHub Actions** (`.github/workflows/deploy.yml`) disparados ao realizar `push` na branch `main`, publicando automaticamente em uma **VM Oracle**:

- **Deploy Frontend (`home-finance`)**: Compila os estáticos (`npm run build`) no GitHub Actions com `VUE_APP_ROOT_API` de produção, envia `dist/*` via SCP para `/var/www/html/home-finance/` e configura `.htaccess` para suporte ao `createWebHistory` no Apache.
- **Deploy Backend (`home-finance-api`)**: Conecta via SSH na pasta `home-finance-api` da VM, sincroniza o código (`git reset --hard origin/main`), atualiza os containers (`docker compose up -d`) e aplica novas migrations (`php artisan migrate --force`).
