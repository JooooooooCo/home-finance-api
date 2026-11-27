# Arquitetura Integrada do Ecossistema — Home Finance

Este documento apresenta a visão arquitetural ponta a ponta do ecossistema **Home Finance**, demonstrando como o Frontend SPA, o Backend Laravel, o banco MySQL, o aplicativo Android companheiro e o provedor de IA interagem.

## Sumário

- [1. Diagrama de Contexto e Containers](#1-diagrama-de-contexto-e-containers)
- [2. Comunicação e Contratos Entre Camadas](#2-comunicação-e-contratos-entre-camadas)
- [3. Fluxos Ponta a Ponta Principais](#3-fluxos-ponta-a-ponta-principais)
- [4. Domínios Funcionais Compartilhados](#4-domínios-funcionais-compartilhados)
- [5. Arquitetura de Infraestrutura (Desenvolvimento vs Produção)](#5-arquitetura-de-infraestrutura-desenvolvimento-vs-produção)

---

## 1. Diagrama de Contexto e Containers

```mermaid
flowchart TB
    User["Usuário (Desktop / Mobile Browser)"]
    Android["App Android Companion<br/>(Notify Redirect)"]

    subgraph Frontend["Repositório: home-finance (SPA)"]
        VueApp["Vue.js 3 + Vuetify 3 + Pinia<br/>ECharts & WebDataRocks<br/>(Porta Local: 8085 / Path: /home-finance/)"]
    end

    subgraph Backend["Repositório: home-finance-api (REST API)"]
        MW["Camada de Segurança & Multi-Tenancy<br/>Passport (auth:api) | VerifyTenantHeader (X-Tenant-ID)<br/>AuthorizeNotificationToken"]
        AppLayers["Controllers -> Services -> Repositories -> Models<br/>(PHP 8.2 / Laravel 8.83 — Porta Local: 8080)"]
        MW --> AppLayers
    end

    subgraph DataAndExternal["Persistência & Serviços Externos"]
        MySQL[("MySQL Database<br/>(home_finance — Porta 3306)")]
        OpenRouter["OpenRouter API<br/>(LLM: gpt-4.1-mini)"]
    end

    User -- "HTTPS / Browser" --> VueApp
    VueApp -- "JSON REST + Bearer Token + X-Tenant-ID" --> MW
    Android -- "POST /api/cashflow/notifications<br/>Bearer <notification_token>" --> MW
    AppLayers -- "Eloquent ORM + TenantScope" --> MySQL
    AppLayers -- "POST /api/v1/chat/completions<br/>(Sugestão de Transação)" --> OpenRouter
```

---

## 2. Comunicação e Contratos Entre Camadas

### 2.1. Protocolo Web (`home-finance` -> `home-finance-api`)
- **Transporte**: JSON sobre HTTP/HTTPS (`Content-Type: application/json`), exceto na exportação Excel (`responseType: 'blob'`).
- **Autenticação**: Token OAuth2 emitido pelo Laravel Passport em `POST /api/user/login`, persistido no `localStorage` pela `useAuthStore` e injetado em `Authorization: Bearer <token>`.
- **Contexto Multi-Tenant**: ID numérico do Centro de Custo selecionado em `useCostCenterStore`, injetado em `X-Tenant-ID: <id>`. Validado no backend por `VerifyTenantHeader` e aplicado automaticamente em todas as queries SQL por `TenantScope`.
- **Envelope Padrão**:
  ```json
  {
    "error": false,
    "message": "Success",
    "data": { ... }
  }
  ```

### 2.2. Protocolo Mobile (`Notify Redirect` -> `home-finance-api`)
- **Endpoint único de ingestão**: `POST /api/cashflow/notifications`.
- **Autenticação dedicada**: Cabeçalho `Authorization: Bearer <notification_token>` (token estático de 60 caracteres associado ao usuário em `users.notification_token`), validado por `AuthorizeNotificationToken` sem necessidade de sessão interativa nem cabeçalho `X-Tenant-ID` manual.

---

## 3. Fluxos Ponta a Ponta Principais

### 3.1. Autenticação e Seleção de Tenant
```mermaid
sequenceDiagram
    actor U as Usuário
    participant SPA as Frontend (Vue + Pinia)
    participant API as Backend (Laravel + Passport)
    participant DB as MySQL

    U->>SPA: Informa e-mail e senha (LoginView)
    SPA->>API: POST /api/user/login
    API->>DB: Verifica credenciais + cria Personal Access Token
    API-->>SPA: { user, token }
    SPA->>SPA: Salva token (localStorage) -> navega /cost-center-selection
    SPA->>API: GET /api/cost-center (Bearer Token)
    API->>DB: Lista centros vinculados ao usuário (cost_center_user)
    API-->>SPA: [ { id: 1, name: "Casa" }, ... ]
    U->>SPA: Seleciona "Casa" (id: 1)
    SPA->>SPA: Salva cost_center_id=1 -> navega /dashboard
    Note over SPA,API: Todas as chamadas seguintes enviam<br/>Authorization: Bearer <token> + X-Tenant-ID: 1
```

### 3.2. Ciclo Completo: Notificação Bancária -> IA -> Transação Conciliada
```mermaid
sequenceDiagram
    participant Bank as App do Banco (Android)
    participant NR as Notify Redirect (Android)
    participant API as Backend API
    participant SPA as Frontend Web
    participant LLM as OpenRouter (IA)

    Bank->>NR: Push: "Compra aprovada R$ 120,00 em 3x FARMACIA"
    NR->>API: POST /api/cashflow/notifications (Bearer notification_token)
    API->>API: Auto-mapeia package_name + keywords -> payment_type_id
    API-->>NR: HTTP 200 (status: pending)

    SPA->>API: GET /api/cashflow/notifications?status=pending
    Note over SPA: Usuário clica em "Criar Transação"
    SPA->>API: POST /api/cashflow/transaction/ai-suggest
    API->>LLM: Envia texto + categorias válidas do tenant
    LLM-->>API: { amount: 120, total_installments: 3, category_id, ... }
    API-->>SPA: Sugestão enriquecida
    SPA->>SPA: Calcula vencimento (regra corte dia 9) + 3 parcelas de R$ 40,00
    SPA->>API: POST /api/cashflow/transaction/batch (array com 3 parcelas)
    API-->>SPA: HTTP 200 (3 transações criadas)
```

---

## 4. Domínios Funcionais Compartilhados

| Domínio | Responsabilidade no Frontend (`home-finance`) | Responsabilidade no Backend (`home-finance-api`) |
| :--- | :--- | :--- |
| **Identidade & Tenants** | Telas de Login, Seleção/CRUD de Centros de Custo e guards de rota. | Emissão/revogação OAuth2, vínculo `N:N` `cost_center_user` e escopo global `TenantScope`. |
| **Categorias & Settings** | Seletores em cascata (`Classificação`, `Categoria`, `Subcategoria`), CRUD de `PaymentType` e `NotificationAppMapping`. | Persistência multi-tenant das 3 camadas de categorias, modos de pagamento e regras de apps. |
| **Fluxo de Caixa** | Lista com filtros em `sessionStorage`, baixa/conciliação com 1 clique, cálculo client-side de vencimentos e parcelas. | Filtros combinados, cálculo de saldo histórico + previsto/executado, inserção unitária/lote e exportação `.xlsx`. |
| **Inteligência Artificial** | Wizard de captura de descrição livre, memória de data de compra (TTL 1 min) e revisão assistida. | Construção de prompt contextualizado por tenant e integração com OpenRouter. |
| **Orçamento & Analytics** | Árvore de sliders percentuais (`0–100%`), Dashboard ECharts, cartões semafóricos e Pivot Table OLAP. | Herança temporal automática do orçamento vigente, cálculo cascata sobre receita e séries `-6/+6` meses. |

---

## 5. Arquitetura de Infraestrutura (Desenvolvimento vs Produção)

| Aspecto | Ambiente Local (Docker Compose) | Ambiente de Produção (VM Oracle — GitHub Actions) |
| :--- | :--- | :--- |
| **Rede** | Bridge Docker compartilhada `home-finance-network` | Host Linux na Oracle Cloud (OCI) |
| **Frontend** | Container `home_finance` (`node:19.3.0-alpine`) rodando `npm run serve` na porta `8085` | Build estático (`dist/`) servido pelo **Apache** em `/var/www/html/home-finance/` com `.htaccess` (`RewriteBase /home-finance/`) |
| **Backend** | Container `home_finance_api` (`php:8.2-apache` + `artisan serve`) na porta `8080` | Container Docker `home_finance_api` atualizado via `git reset --hard origin/main` + `artisan migrate --force` |
| **Banco de Dados** | Container `home_finance_db` (`mysql:latest`) na porta `3306` (`./mysql/data`) | Instância MySQL configurada via `.env` na VM |
