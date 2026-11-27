# 📋 Home Finance — Documentação Completa do Projeto

> **Data de Geração:** 01/09/2026
> **Escopo:** Análise exaustiva do backend (Laravel API), frontend (Vue.js) e banco de dados

---

## Índice

1. [Visão Geral da Arquitetura](#1-visão-geral-da-arquitetura)
2. [Banco de Dados](#2-banco-de-dados)
3. [Backend — Laravel API](#3-backend--laravel-api)
4. [Frontend — Vue.js](#4-frontend--vuejs)

---

## 1. Visão Geral da Arquitetura

```mermaid
graph TB
    subgraph Frontend["Frontend (Vue.js 3)"]
        VR[Vue Router]
        PS[Pinia Stores]
        AX[Axios Helper]
        VF[Vuetify 3]
        EC[ECharts]
    end

    subgraph Backend["Backend (Laravel API)"]
        MW[Middleware Auth + Tenant]
        CT[Controllers]
        SV[Services]
        RP[Repositories]
        MD[Models / Eloquent]
    end

    subgraph Database["MySQL"]
        TB[Tabelas Multi-Tenant]
    end

    subgraph External["Serviços Externos"]
        AI["OpenRouter AI (LLM)"]
        PP[Laravel Passport]
    end

    Frontend -->|HTTP REST + Headers| Backend
    AX -->|Authorization Bearer + X-Tenant-ID| MW
    MW --> CT --> SV --> RP --> MD --> TB
    SV -->|AI Suggest| AI
    MW -->|Token Validation| PP
```

| Camada | Tecnologia | Versão |
|--------|-----------|--------|
| Frontend | Vue.js + Composition API | 3.5 |
| UI Framework | Vuetify | 3.7 (Beta) |
| State Management | Pinia | 2.x |
| Gráficos | ECharts + vue-echarts | — |
| Tabela Pivô | WebDataRocks | — |
| Backend | Laravel | — |
| Autenticação | Laravel Passport (OAuth2) | — |
| Banco de Dados | MySQL | — |
| IA | OpenRouter API (Guzzle) | — |
| Multi-Tenancy | Header-based (`X-Tenant-ID`) | Custom |

---

## 2. Banco de Dados

### 2.1 Diagrama de Relacionamentos (ERD)

```mermaid
erDiagram
    users ||--o{ cost_center_user : "pertence a"
    cost_centers ||--o{ cost_center_user : "tem membros"
    users }o--|| cost_centers : "current_cost_center_id"

    cost_centers ||--o{ classifications : "possui"
    cost_centers ||--o{ categories : "possui"
    cost_centers ||--o{ sub_categories : "possui"
    cost_centers ||--o{ payment_types : "possui"
    cost_centers ||--o{ transactions : "possui"
    cost_centers ||--o{ budgets : "possui"

    categories ||--o{ sub_categories : "contém"

    classifications ||--o{ transactions : "classifica"
    categories ||--o{ transactions : "categoriza"
    sub_categories ||--o{ transactions : "detalha"
    payment_types ||--o{ transactions : "paga com"

    budgets ||--o{ budget_classifications : "define"
    budget_classifications ||--o{ budget_categories : "detalha"
    budget_categories ||--o{ budget_sub_categories : "detalha"

    classifications ||--o{ budget_classifications : "ref"
    categories ||--o{ budget_categories : "ref"
    sub_categories ||--o{ budget_sub_categories : "ref"
```

### 2.2 Dicionário de Dados

#### `users` — Usuários do sistema
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | bigint unsigned | PK, Auto Increment | Identificador único |
| `name` | varchar(255) | NOT NULL | Nome do usuário |
| `email` | varchar(255) | NOT NULL, UNIQUE | E-mail (login) |
| `password` | varchar(255) | NOT NULL | Senha hasheada |
| `current_cost_center_id` | int unsigned | FK → `cost_centers.id`, NULL | Centro de custo ativo |
| `remember_token` | varchar(100) | NULL | Token de sessão persistente |
| `created_at` | timestamp | NULL | Data de criação |
| `updated_at` | timestamp | NULL | Data de atualização |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `cost_centers` — Centros de Custo (Tenants)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador único |
| `name` | varchar(255) | NOT NULL | Nome do centro de custo |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `cost_center_user` — Pivot Usuários ↔ Centros de Custo (N:N)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `cost_center_id` | int unsigned | PK (composta), FK → `cost_centers.id` | Centro de custo |
| `user_id` | bigint unsigned | PK (composta), FK → `users.id` | Usuário membro |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `classifications` — Classificações (Nível 1)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `name` | varchar(255) | NOT NULL | Ex: "Despesas Fixas", "Variáveis" |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |

#### `categories` — Categorias (Nível 2)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `name` | varchar(255) | NOT NULL | Ex: "Alimentação", "Moradia" |
| `type` | enum('income','expense') | NOT NULL | Tipo da categoria |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |

#### `sub_categories` — Subcategorias (Nível 3)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `name` | varchar(255) | NOT NULL | Ex: "Supermercado", "Gás" |
| `category_id` | int unsigned | FK → `categories.id` | Categoria pai |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |

#### `payment_types` — Tipos de Pagamento
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `name` | varchar(255) | NOT NULL | Ex: "NUBANK CRÉDITO", "DINHEIRO" |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |

#### `transactions` — Transações Financeiras (Core)
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `type` | enum('income','expense') | NOT NULL | Receita ou despesa |
| `status` | enum('paid','pending') | NOT NULL | Pago ou pendente |
| `payment_type_id` | int unsigned | FK → `payment_types.id`, NULL | Forma de pagamento |
| `classification_id` | int unsigned | FK → `classifications.id` | Classificação |
| `category_id` | int unsigned | FK → `categories.id` | Categoria |
| `sub_category_id` | int unsigned | FK → `sub_categories.id` | Subcategoria |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |
| `purchase_date` | date | NOT NULL | Data da compra |
| `due_date` | date | NOT NULL | Data de vencimento |
| `payment_date` | date | NULL | Data do pagamento efetivo |
| `amount` | decimal(10,2) unsigned | NOT NULL | Valor da transação |
| `current_installment` | int unsigned | NOT NULL | Parcela atual |
| `total_installments` | int unsigned | NOT NULL | Total de parcelas |
| `description` | text | NULL | Descrição do lançamento |
| `primary_note` | text | NULL | Nota principal |
| `secondary_note` | text | NULL | Nota secundária |
| `spending_average` | text | NULL | Média de gastos |
| `is_real` | tinyint(1) | DEFAULT 1 | Lançamento real vs projeção |
| `is_reconciled` | tinyint(1) | DEFAULT 0 | Conciliado no extrato |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `budgets` — Orçamentos Mensais
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK, Auto Increment | Identificador |
| `cost_center_id` | int unsigned | FK → `cost_centers.id` | Tenant |
| `year` | int | NOT NULL | Ano do orçamento |
| `month` | int | NOT NULL | Mês do orçamento |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `budget_classifications` — Orçamento por Classificação
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK | Identificador |
| `budget_id` | int unsigned | FK → `budgets.id` | Orçamento pai |
| `classification_id` | int unsigned | FK → `classifications.id` | Classificação |
| `percentage` | decimal unsigned | NOT NULL | % do orçamento total |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `budget_categories` — Orçamento por Categoria
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK | Identificador |
| `budget_classification_id` | int unsigned | FK → `budget_classifications.id`, ON DELETE CASCADE | Classificação orçamentária pai |
| `category_id` | int unsigned | FK → `categories.id` | Categoria |
| `percentage` | decimal unsigned | NOT NULL | % da classificação |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

#### `budget_sub_categories` — Orçamento por Subcategoria
| Coluna | Tipo | Constraints | Descrição |
|--------|------|------------|-----------|
| `id` | int unsigned | PK | Identificador |
| `budget_category_id` | int unsigned | FK → `budget_categories.id`, ON DELETE CASCADE | Categoria orçamentária pai |
| `sub_category_id` | int unsigned | FK → `sub_categories.id` | Subcategoria |
| `percentage` | decimal unsigned | NOT NULL | % da categoria |
| `created_at` | timestamp | NULL | — |
| `updated_at` | timestamp | NULL | — |
| `deleted_at` | timestamp | NULL | Soft delete |

### 2.3 Evolução do Schema (Timeline de Migrations)

| Período | Mudanças Principais |
|---------|-------------------|
| **2014–2019** | Tabelas base Laravel: `users`, `password_resets`, `failed_jobs`, tokens OAuth/Passport |
| **Ago–Set 2022** | Multi-tenancy: `cost_centers`, `cost_centers_users` (pivot) e `current_cost_center_id` na tabela `users` |
| **Mai 2024** | Adição de Soft Deletes (`deleted_at`) em `cost_centers`, `cost_center_user`, `users` |
| **Fev–Abr 2025** | Core financeiro: `payment_types`, `transaction_types`, `payment_status_types`, categorias em 3 níveis (`primary/secondary/specific_categories`), `transactions` |
| **Mai–Jun 2025** | Módulo de Orçamentos: `budgets`, `budget_classifications`, `budget_categories`, `budget_sub_categories` com cascatas |
| **Out 2025** | Simplificação: Drop de `transaction_types` e `payment_status_types`, substituídos por colunas `enum` diretas |
| **Nov 2025** | Grande renomeação semântica: `primary_categories` → `classifications`, `secondary_categories` → `categories`, `specific_categories` → `sub_categories` |

### 2.4 Classificação de Dados

| Tipo | Tabelas |
|------|---------|
| **Referência (Cadastrais)** | `users`, `cost_centers`, `cost_center_user`, `classifications`, `categories`, `sub_categories`, `payment_types` |
| **Transacionais** | `transactions`, `budgets`, `budget_classifications`, `budget_categories`, `budget_sub_categories` |

---

## 3. Backend — Laravel API

### 3.1 Mapa Completo de Endpoints

#### Autenticação (Pública)
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `POST` | `/api/user/register` | `UserAuthController` | `register` | — | Registro de novo usuário |
| `POST` | `/api/user/login` | `UserAuthController` | `login` | — | Login (retorna Bearer token) |

#### Autenticação (Protegida)
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `POST` | `/api/user/logout` | `UserAuthController` | `logout` | `auth:api` | Revoga token atual |
| `GET` | `/api/user/details` | `UserAuthController` | `details` | `auth:api` | Dados do usuário + cost center atual |

#### Centros de Custo
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/cost-center` | `CostCenterController` | `list` | `auth:api` | Lista centros de custo do usuário |
| `POST` | `/api/cost-center` | `CostCenterController` | `create` | `auth:api` | Cria novo centro de custo |
| `GET` | `/api/cost-center/{id}` | `CostCenterController` | `get` | `auth:api` | Detalhe de um centro de custo |
| `PUT` | `/api/cost-center/{id}` | `CostCenterController` | `update` | `auth:api` | Atualiza centro de custo |
| `DELETE` | `/api/cost-center/{id}` | `CostCenterController` | `delete` | `auth:api` | Remove centro de custo |

#### Settings — Tipos de Pagamento
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/settings/payment-type` | `PaymentTypeController` | `list` | `auth:api`, `verify.tenant.header` | Lista tipos de pagamento |
| `POST` | `/api/settings/payment-type` | `PaymentTypeController` | `create` | `auth:api`, `verify.tenant.header` | Cria tipo de pagamento |
| `GET` | `/api/settings/payment-type/{id}` | `PaymentTypeController` | `get` | `auth:api`, `verify.tenant.header` | Detalhe |
| `PUT` | `/api/settings/payment-type/{id}` | `PaymentTypeController` | `update` | `auth:api`, `verify.tenant.header` | Atualiza |
| `DELETE` | `/api/settings/payment-type/{id}` | `PaymentTypeController` | `delete` | `auth:api`, `verify.tenant.header` | Remove |

#### Settings — Classificações
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/settings/classification` | `ClassificationController` | `list` | `auth:api`, `verify.tenant.header` | Lista classificações |
| `POST` | `/api/settings/classification` | `ClassificationController` | `create` | `auth:api`, `verify.tenant.header` | Cria |
| `GET` | `/api/settings/classification/{id}` | `ClassificationController` | `get` | `auth:api`, `verify.tenant.header` | Detalhe |
| `PUT` | `/api/settings/classification/{id}` | `ClassificationController` | `update` | `auth:api`, `verify.tenant.header` | Atualiza |
| `DELETE` | `/api/settings/classification/{id}` | `ClassificationController` | `delete` | `auth:api`, `verify.tenant.header` | Remove |

#### Settings — Categorias
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/settings/category` | `CategoryController` | `list` | `auth:api`, `verify.tenant.header` | Lista categorias |
| `POST` | `/api/settings/category` | `CategoryController` | `create` | `auth:api`, `verify.tenant.header` | Cria |
| `GET` | `/api/settings/category/{id}` | `CategoryController` | `get` | `auth:api`, `verify.tenant.header` | Detalhe |
| `PUT` | `/api/settings/category/{id}` | `CategoryController` | `update` | `auth:api`, `verify.tenant.header` | Atualiza |
| `DELETE` | `/api/settings/category/{id}` | `CategoryController` | `delete` | `auth:api`, `verify.tenant.header` | Remove |

#### Settings — Subcategorias
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/settings/sub-category` | `SubCategoryController` | `list` | `auth:api`, `verify.tenant.header` | Lista subcategorias |
| `POST` | `/api/settings/sub-category` | `SubCategoryController` | `create` | `auth:api`, `verify.tenant.header` | Cria |
| `GET` | `/api/settings/sub-category/{id}` | `SubCategoryController` | `get` | `auth:api`, `verify.tenant.header` | Detalhe |
| `PUT` | `/api/settings/sub-category/{id}` | `SubCategoryController` | `update` | `auth:api`, `verify.tenant.header` | Atualiza |
| `DELETE` | `/api/settings/sub-category/{id}` | `SubCategoryController` | `delete` | `auth:api`, `verify.tenant.header` | Remove |

#### Cash Flow — Transações
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/cashflow/transaction` | `TransactionController` | `list` | `auth:api`, `verify.tenant.header` | Lista transações (filtros) |
| `GET` | `/api/cashflow/transaction/general-balance` | `TransactionController` | `getGeneralBalance` | `auth:api`, `verify.tenant.header` | Saldo geral (receitas - despesas) |
| `GET` | `/api/cashflow/transaction/per-payment-type-balance` | `TransactionController` | `getPerPaymentTypeBalance` | `auth:api`, `verify.tenant.header` | Saldo por tipo de pagamento |
| `GET` | `/api/cashflow/transaction/total-summary` | `TransactionController` | `getTotalSummary` | `auth:api`, `verify.tenant.header` | Resumo total (dashboard) |
| `GET` | `/api/cashflow/transaction/export` | `TransactionController` | `export` | `auth:api`, `verify.tenant.header` | Exportação para Excel |
| `POST` | `/api/cashflow/transaction` | `TransactionController` | `create` | `auth:api`, `verify.tenant.header` | Cria transação |
| `POST` | `/api/cashflow/transaction/ai-suggest` | `TransactionController` | `aiSuggest` | `auth:api`, `verify.tenant.header` | Sugestão de categorização via IA |
| `POST` | `/api/cashflow/transaction/batch` | `TransactionController` | `createBatch` | `auth:api`, `verify.tenant.header` | Criação em lote (parcelas) |
| `GET` | `/api/cashflow/transaction/{id}` | `TransactionController` | `get` | `auth:api`, `verify.tenant.header` | Detalhe de transação |
| `PUT` | `/api/cashflow/transaction/{id}` | `TransactionController` | `update` | `auth:api`, `verify.tenant.header` | Atualiza transação |
| `DELETE` | `/api/cashflow/transaction/{id}` | `TransactionController` | `delete` | `auth:api`, `verify.tenant.header` | Remove transação |

#### Orçamentos (Budgets)
| Método | URI | Controller | Método | Middleware | Descrição |
|--------|-----|-----------|--------|-----------|-----------|
| `GET` | `/api/budget` | `BudgetController` | `get` | `auth:api`, `verify.tenant.header` | Busca orçamento por ano/mês |
| `POST` | `/api/budget` | `BudgetController` | `create` | `auth:api`, `verify.tenant.header` | Cria orçamento mensal |
| `PUT` | `/api/budget/{id}/categories` | `BudgetController` | `replaceCategories` | `auth:api`, `verify.tenant.header` | Substitui árvore de categorias |
| `GET` | `/api/budget/results` | `BudgetResultsController` | `getResults` | `auth:api`, `verify.tenant.header` | Resultados orçamentários consolidados |

### 3.2 Camada de Controllers

| Controller | Service Injetado | Responsabilidades |
|-----------|-----------------|-------------------|
| `UserAuthController` | — (direto no Eloquent) | Register, Login (Passport token), Logout, Details |
| `CostCenterController` | `CostCenterService` | CRUD de centros de custo + associação de usuários |
| `PaymentTypeController` | `PaymentTypeService` | CRUD de tipos de pagamento |
| `ClassificationController` | `ClassificationService` | CRUD de classificações |
| `CategoryController` | `CategoryService` | CRUD de categorias |
| `SubCategoryController` | `SubCategoryService` | CRUD de subcategorias |
| `TransactionController` | `TransactionService` | CRUD, listagem filtrada, exportação Excel, batch, AI suggest |
| `BudgetController` | `BudgetService` | CRUD de budgets + replace de árvore de categorias |
| `BudgetResultsController` | `BudgetResultsService` | Consolidação de resultados orçamento vs realizado |

### 3.3 Camada de Services

| Service | Funcionalidades Principais |
|---------|--------------------------|
| `TransactionService` | Listagem com limite de 20.000 registros (`MAX_ALLOWED_LIST_RESPONSE`). Cálculos de saldo geral e por tipo de pagamento. Exportação Excel via `Maatwebsite\Excel`. **Integração com IA** via OpenRouter para auto-categorização de transações. |
| `BudgetService` | Unicidade por ano/mês. Reconstrução completa da árvore de percentuais (`replaceCategories`): deleta e recria `budget_classifications` → `budget_categories` → `budget_sub_categories`. Monta resposta hierárquica com `children`. |
| `BudgetResultsService` | Consolidação de resultados: orçamento planejado vs executado. |
| `CostCenterService` | Criação com DB Transaction: cria o centro e faz `attach` na pivot do usuário. |
| Settings Services | CRUD padrão delegando ao repository. |

### 3.4 Camada de Models

| Model | Traits | Casts | Relacionamentos |
|-------|--------|-------|----------------|
| `User` | `SoftDeletes` | — | `belongsToMany(CostCenter)` |
| `CostCenter` | `SoftDeletes` | — | `belongsToMany(User)` |
| `Classification` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | — | `hasMany(Transaction)`, `belongsTo(CostCenter)` |
| `Category` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | `type → TransactionType::class` | `hasMany(SubCategory)`, `hasMany(Transaction)`, `belongsTo(CostCenter)` |
| `SubCategory` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | — | `belongsTo(Category)`, `hasMany(Transaction)`, `belongsTo(CostCenter)` |
| `PaymentType` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | — | `hasMany(Transaction)`, `belongsTo(CostCenter)` |
| `Transaction` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | `type → TransactionType`, `status → PaymentStatus` | `belongsTo` para todas as entidades de classificação + `CostCenter` |
| `Budget` | `TenantAttributeTrait`, `TenantScoped`, `SoftDeletes` | — | `hasMany(BudgetClassification)`, `belongsTo(CostCenter)` |
| `BudgetClassification` | `SoftDeletes` | — | `belongsTo(Budget)`, `hasMany(BudgetCategory)` |
| `BudgetCategory` | `SoftDeletes` | — | `belongsTo(BudgetClassification)`, `hasMany(BudgetSubCategory)` |
| `BudgetSubCategory` | `SoftDeletes` | — | `belongsTo(BudgetCategory)`, `belongsTo(SubCategory)` |

### 3.5 Multi-Tenancy

```mermaid
sequenceDiagram
    participant FE as Frontend
    participant MW as VerifyTenantHeader
    participant CT as Controller
    participant MD as Model (TenantScoped)
    participant DB as Database

    FE->>MW: Request + Header X-Tenant-ID
    MW->>MW: Valida ID numérico
    MW->>MW: Verifica user.costCenters contains ID
    alt Inválido
        MW-->>FE: 403 InvalidCostCenterException
    else Válido
        MW->>MW: Auth::user()->tenant_id = $tenantId
        MW->>CT: Request prossegue
        CT->>MD: Query via Eloquent
        MD->>MD: TenantScoped: addGlobalScope WHERE cost_center_id = tenant_id
        MD->>DB: Query filtrada por tenant
        DB-->>FE: Dados isolados
    end
```

### 3.6 Middleware Customizado

| Middleware | Alias | Descrição |
|-----------|-------|-----------|
| `VerifyTenantHeader` | `verify.tenant.header` | Valida header `X-Tenant-ID`, confirma associação do user com o cost center, injeta `tenant_id` no objeto `Auth::user()` |

### 3.7 Enums (PHP)

| Enum | Valores | Uso |
|------|---------|-----|
| `TransactionType` | `income`, `expense` | Cast em `Transaction.type` e `Category.type` |
| `PaymentStatus` | `paid`, `pending` | Cast em `Transaction.status` |

### 3.8 Validações

> [!WARNING]
> **Não existem Form Requests** (`app/Http/Requests/`). Toda validação é feita inline nos controllers via `$request->validate()` ou `Validator::make()`.

### 3.9 Observers, Events, Listeners, Jobs, Policies

> [!NOTE]
> **Nenhum** desses recursos está implementado. Todo processamento é **síncrono** dentro dos Services (incluindo exportação Excel e integração com IA).

---

## 4. Frontend — Vue.js

### 4.1 Estrutura de Pastas (`src/`)

```
src/
├── assets/
│   ├── css/appMain.scss
│   ├── docs/
│   └── logo.png
├── components/
│   ├── budget/          → Componentes de orçamento
│   ├── cash_flow/       → Componentes de fluxo de caixa
│   ├── core/            → Menus, dropdowns, seletores
│   ├── cost_center/     → Gestão de centros de custo
│   ├── dashboard/       → Gráficos e resumos
│   ├── generics/        → Modais, loaders, snackbar
│   └── settings/        → Configurações
├── composables/
│   ├── useDateHandler.js
│   └── useMonetaryValueHandler.js
├── enums/
│   ├── payment_status.js
│   └── transaction_type.js
├── helper/
│   └── axios.helper.js
├── router/
│   └── index.js
├── store/
│   ├── auth.store.js
│   ├── cash_flow_filter.store.js
│   ├── cost_center.store.js
│   └── snackbar.store.js
└── views/
    ├── LoginView.vue
    ├── CostCenterSelectionView.vue
    ├── MainLayoutView.vue
    ├── DashboardView.vue
    ├── CashFlowView.vue
    ├── BudgetView.vue
    ├── TransactionFormView.vue
    ├── TransactionFormAiView.vue
    ├── PivotTableView.vue
    ├── CostCenterView.vue
    └── PaymentTypeView.vue
```

### 4.2 Rotas do Frontend

| Path | Componente | Guard | Descrição |
|------|-----------|-------|-----------|
| `/` | `LoginView` | Redireciona se autenticado | Tela de login |
| `/cost-center-selection` | `CostCenterSelectionView` | Requer autenticação | Seleção de tenant |
| `/app/dashboard` | `DashboardView` | Auth + Tenant | Dashboard com gráficos |
| `/app/budget` | `BudgetView` | Auth + Tenant | Orçamento mensal |
| `/app/cash-flow` | `CashFlowView` | Auth + Tenant | Fluxo de caixa / Extrato |
| `/app/transaction-form/:id?` | `TransactionFormView` | Auth + Tenant | Formulário de transação |
| `/app/transaction-form-ai` | `TransactionFormAiView` | Auth + Tenant | Formulário de transação via IA |
| `/app/pivot-table` | `PivotTableView` | Auth + Tenant | Tabela dinâmica |
| `/app/cost-center` | `CostCenterView` | Auth + Tenant | Gestão de centros de custo |
| `/app/settings/payment-type` | `PaymentTypeView` | Auth + Tenant | Tipos de pagamento |

**Navigation Guards:**
- Usuário logado em `/` → redireciona para `/app/dashboard`
- Rotas `/app/*` sem autenticação → redireciona para `/` (salva `returnUrl`)
- Rotas com `requiresCostCenter` sem tenant selecionado → redireciona para `/cost-center-selection`

### 4.3 State Management (Pinia)

| Store | Persistência | State | Actions Principais |
|-------|-------------|-------|-------------------|
| `auth` | `localStorage` | `name`, `email`, `token` | `login()`, `logout()` |
| `cost_center` | `localStorage` | `id`, `name` | `setCostCenter()`, `cleanCostCenter()`, `createCostCenter()` |
| `cash_flow_filter` | `sessionStorage` | Filtros de data, tipo, status, categorias | Sincronização de filtros complexos |
| `snackbar` | — (reativo) | `message`, `color`, `visible` | Exibe alertas globais de sucesso/erro |

### 4.4 Axios Helper (Camada de API)

Centralizado em [axios.helper.js](file:///home/joaocosta/dev/home-finance-full/home-finance/src/helper/axios.helper.js):

- **Interceptor de Request**: Injeta automaticamente `Authorization: Bearer <token>` e `X-Tenant-ID`
- **Interceptor de Response**: Status `401`/`403` → dispara `logout()` automático
- **Endpoints consumidos**:
  - `/user/login`, `/user/logout`
  - `/cost-center`
  - `/cashflow/transaction`, `/cashflow/transaction/export`, `/cashflow/transaction/total-summary`
  - `/budget`, `/budget/results`
  - `/settings/payment-type`, `/settings/classification`, `/settings/category`, `/settings/sub-category`

### 4.5 Composables

| Composable | Funcionalidade |
|-----------|---------------|
| `useDateHandler` | Formatação de datas com `dayjs` + Vuetify `useDate()`. Formatos: exibição (`DD/MM/YYYY`) e API (`YYYY-MM-DD`). Calcula intervalos de mês (`getMonthInitialEndDate`). |
| `useMonetaryValueHandler` | Formatação monetária em Real (R$) via `toLocaleString('pt-BR')`. |

### 4.6 Componentes Principais

| Categoria | Componentes | Funcionalidade |
|-----------|------------|---------------|
| **Genéricos** | `ConfirmationDialog`, `LoaderCircular`, `SnackBar`, `YearMonthPicker` | Reuso em todo o app |
| **Core** | `CategorySelector`, `PaymentTypeSelector`, `ClassificationSelector` | Dropdowns alimentados pela API |
| **Dashboard** | `GeneralBalanceChart`, `IncomeExpensePieChart`, `ChartCategoriesBudgetExecuted`, `DashboardMainMobile` | Gráficos ECharts, layout responsivo (mobile vs desktop) |
| **Cash Flow** | Cards de transação com accordion, chips de status (pendente/pago), FAB de ação | Alta densidade informacional |
| **Budget** | `ClassificationBudget` + árvore de categorias | Validação regressiva de % (não exceder 100%) |

### 4.7 Dependências Principais (`package.json`)

| Pacote | Versão | Uso |
|--------|--------|-----|
| `vue` | 3.5 | Framework |
| `vue-router` | 4.x | Roteamento SPA |
| `pinia` | 2.x | State management |
| `vuetify` | 3.7 (Beta) | UI Framework (Material Design) |
| `axios` | — | HTTP client |
| `dayjs` | — | Manipulação de datas |
| `echarts` + `vue-echarts` | — | Gráficos interativos |
| `@webdatarocks/webdatarocks` | — | Tabela pivô |
| `eslint` + `prettier` | — | Linting e formatação |
| `jest` | — | Testes unitários |
