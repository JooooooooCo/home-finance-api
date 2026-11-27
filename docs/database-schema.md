# Modelo de Dados e Banco de Dados — Backend

Este documento apresenta o esquema relacional completo do banco MySQL (`home_finance`) em seu estado atual após todas as migrations de evolução do sistema.

## Sumário

- [1. Diagrama Entidade-Relacionamento (`erDiagram`)](#1-diagrama-entidade-relacionamento-erdiagram)
- [2. Evolução Histórica do Schema (Migrations)](#2-evolução-histórica-do-schema-migrations)
- [3. Dicionário das 14 Tabelas de Domínio](#3-dicionário-das-14-tabelas-de-domínio)
- [4. Tabelas de Infraestrutura (Laravel / Passport)](#4-tabelas-de-infraestrutura-laravel--passport)

---

## 1. Diagrama Entidade-Relacionamento (`erDiagram`)

```mermaid
erDiagram
    users ||--o{ cost_center_user : "pertence a"
    cost_centers ||--o{ cost_center_user : "possui membros"
    cost_centers ||--o{ users : "current_cost_center_id"

    cost_centers ||--o{ classifications : "isola"
    cost_centers ||--o{ categories : "isola"
    cost_centers ||--o{ sub_categories : "isola"
    cost_centers ||--o{ payment_types : "isola"
    cost_centers ||--o{ transactions : "isola"
    cost_centers ||--o{ budgets : "isola"
    cost_centers ||--o{ notification_app_mappings : "isola"
    cost_centers ||--o{ cashflow_notifications : "associa"

    categories ||--o{ sub_categories : "agrupa"

    payment_types ||--o{ transactions : "forma de pagamento"
    classifications ||--o{ transactions : "classifica"
    categories ||--o{ transactions : "categoriza"
    sub_categories ||--o{ transactions : "detalha"

    budgets ||--o{ budget_classifications : "nivel 1"
    classifications ||--o{ budget_classifications : "referencia"
    budget_classifications ||--o{ budget_categories : "nivel 2 (CASCADE)"
    categories ||--o{ budget_categories : "referencia"
    budget_categories ||--o{ budget_sub_categories : "nivel 3 (CASCADE)"
    sub_categories ||--o{ budget_sub_categories : "referencia"

    users ||--o{ cashflow_notifications : "recebe"
    payment_types ||--o{ cashflow_notifications : "auto-mapeia"
    users ||--o{ notification_app_mappings : "cria"
    payment_types ||--o{ notification_app_mappings : "vincula"
```

---

## 2. Evolução Histórica do Schema (Migrations)

Ao consultar migrations antigas ou backups SQL legados, observe três marcos de refatoração já consolidados no código atual:

1. **Outubro/2025 (`2025_10_31_*` — Substituição de tabelas auxiliares por Enums)**:
   - As antigas tabelas `transaction_types` e `payment_status_types` foram removidas (`DROP TABLE`).
   - `transactions` e `categories` passaram a usar `type ENUM('income', 'expense')`.
   - `transactions` passou a usar `status ENUM('paid', 'pending')`.
2. **Novembro/2025 (`2025_11_01_*` — Padronização semântica de categorias)**:
   - `primary_categories` -> renomeada para **`classifications`** (`classification_id`).
   - `secondary_categories` -> renomeada para **`categories`** (`category_id`).
   - `specific_categories` -> renomeada para **`sub_categories`** (`sub_category_id`).
   - Tabelas de orçamento acompanharam o mesmo padrão: `budget_classifications`, `budget_categories` e `budget_sub_categories`.
3. **Outubro/2026 (`2026_10_06_*` — Ecossistema de Notificações Android)**:
   - Inclusão de `users.notification_token` e criação das tabelas `cashflow_notifications` e `notification_app_mappings`.

---

## 3. Dicionário das 14 Tabelas de Domínio

### 3.1. Identidade e Multi-Tenancy

#### `users` (`App\Models\User`) — *SoftDeletes*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Nome completo do usuário |
| `email` | `VARCHAR(255)` | Não | `UNIQUE` |
| `email_verified_at` | `TIMESTAMP` | Sim | Cast `datetime` |
| `password` | `VARCHAR(255)` | Não | Hash `bcrypt` (`$hidden`) |
| `remember_token` | `VARCHAR(100)` | Sim | `$hidden` |
| `current_cost_center_id` | `INT UNSIGNED` | Sim | `FK -> cost_centers(id)` |
| `notification_token` | `VARCHAR(80)` | Sim | `UNIQUE` (token de 60 chars para Android) |
| `deleted_at` | `TIMESTAMP` | Sim | Soft delete |
| `created_at` / `updated_at` | `TIMESTAMP` | Sim | Auditoria |

#### `cost_centers` (`App\Models\CostCenter`) — *SoftDeletes*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Nome do centro de custo (tenant) |
| `deleted_at` | `TIMESTAMP` | Sim | Soft delete |
| `created_at` / `updated_at` | `TIMESTAMP` | Sim | Auditoria |

#### `cost_center_user` (`App\Models\CostCenterUser`) — *SoftDeletes*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `cost_center_id` | `INT UNSIGNED` | Não | `PK (composta)`, `FK -> cost_centers(id)` |
| `user_id` | `BIGINT UNSIGNED` | Não | `PK (composta)`, `FK -> users(id)` |
| `deleted_at` | `TIMESTAMP` | Sim | Soft delete |
| `created_at` / `updated_at` | `TIMESTAMP` | Sim | Auditoria |

---

### 3.2. Configurações e Categorização (*Tenant-Scoped*)

#### `classifications` (`App\Models\Settings\Classification`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Ex.: `FIXO`, `VARIÁVEL`, `INVESTIMENTO` |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `categories` (`App\Models\Settings\Category`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Ex.: `MORADIA`, `ALIMENTAÇÃO`, `SALÁRIO` |
| `type` | `ENUM('income','expense')` | Não | Cast `TransactionType::class` |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `sub_categories` (`App\Models\Settings\SubCategory`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Ex.: `SUPERMERCADO`, `ENERGIA ELÉTRICA` |
| `category_id` | `INT UNSIGNED` | Não | `FK -> categories(id)` |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `payment_types` (`App\Models\Settings\PaymentType`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `name` | `VARCHAR(255)` | Não | Ex.: `CARTÃO NUBANK`, `PIX`, `DÉBITO` |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

---

### 3.3. Fluxo de Caixa e Notificações

#### `transactions` (`App\Models\CashFlow\Transaction`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `type` | `ENUM('income','expense')` | Não | Cast `TransactionType::class` |
| `payment_type_id` | `INT UNSIGNED` | Sim | `FK -> payment_types(id)` |
| `status` | `ENUM('paid','pending')` | Não | Cast `PaymentStatus::class` |
| `purchase_date` | `DATE` | Não | Data em que a compra/evento ocorreu |
| `due_date` | `DATE` | Não | Data de vencimento (**competência financeira principal**) |
| `payment_date` | `DATE` | Sim | Data efetiva da liquidação |
| `amount` | `DECIMAL(10,2) UNSIGNED` | Não | Valor da parcela/transação |
| `current_installment` | `INT UNSIGNED` | Não | Número da parcela atual (`1..N`) |
| `total_installments` | `INT UNSIGNED` | Não | Total de parcelas (`>= 1`) |
| `classification_id` | `INT UNSIGNED` | Não | `FK -> classifications(id)` |
| `category_id` | `INT UNSIGNED` | Não | `FK -> categories(id)` |
| `sub_category_id` | `INT UNSIGNED` | Não | `FK -> sub_categories(id)` |
| `description` | `TEXT` | Sim | Descrição principal |
| `primary_note` | `TEXT` | Sim | Observação primária |
| `secondary_note` | `TEXT` | Sim | Observação secundária |
| `spending_average` | `TEXT` | Sim | Anotação de média de gastos |
| `is_real` | `TINYINT(1)` | Não | Default `1` (`true`) — transação real vs simulada |
| `is_reconciled` | `TINYINT(1)` | Não | Default `0` (`false`) — conciliação bancária |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `cashflow_notifications` (`App\Models\CashFlow\CashFlowNotification`) — *SoftDeletes*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `user_id` | `BIGINT UNSIGNED` | Não | `FK -> users(id) ON DELETE CASCADE` |
| `cost_center_id` | `INT UNSIGNED` | Sim | `FK -> cost_centers(id) ON DELETE SET NULL` |
| `payment_type_id` | `INT UNSIGNED` | Sim | `FK -> payment_types(id) ON DELETE SET NULL` |
| `package_name` | `VARCHAR(255)` | Não | Pacote Android (ex.: `com.nu.bank`) |
| `app_name` | `VARCHAR(255)` | Não | Nome amigável do aplicativo |
| `title` / `sub_text` | `VARCHAR(255)` | Sim | Título e subtítulo da notificação |
| `text` / `big_text` | `TEXT` | Sim | Corpo curto e expandido da notificação |
| `notification_timestamp` | `BIGINT` | Não | Epoch Unix em milissegundos |
| `post_time_iso` | `VARCHAR(255)` | Sim | Timestamp ISO 8601 enviado pelo app |
| `notification_key` | `VARCHAR(255)` | Sim | `INDEX` — identificador único Android |
| `raw_payload` | `JSON` | Sim | Payload bruto integral recebido (`cast: array`) |
| `status` | `VARCHAR(255)` | Não | `INDEX`, Default `'pending'` (`pending`, `processed`, `ignored`) |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `notification_app_mappings` (`App\Models\Settings\NotificationAppMapping`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id) ON DELETE CASCADE`, `INDEX(cost_center_id, package_name)` |
| `user_id` | `BIGINT UNSIGNED` | Não | `FK -> users(id) ON DELETE CASCADE` |
| `package_name` | `VARCHAR(255)` | Não | Pacote Android monitorado |
| `app_name` | `VARCHAR(255)` | Não | Nome do banco/carteira |
| `payment_type_id` | `INT UNSIGNED` | Não | `FK -> payment_types(id) ON DELETE CASCADE` |
| `keywords` | `VARCHAR(255)` | Sim | Palavras-chave opcionais separadas por vírgula |
| `is_active` | `TINYINT(1)` | Não | Default `1` (`true`) |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

---

### 3.4. Orçamento Mensal (*Tenant-Scoped*)

#### `budgets` (`App\Models\Budget\Budget`) — *SoftDeletes, TenantScoped*
| Coluna | Tipo SQL | Nulo | Constraints / Observações |
| :--- | :--- | :---: | :--- |
| `id` | `INT UNSIGNED` | Não | `PRIMARY KEY`, Auto Increment |
| `cost_center_id` | `INT UNSIGNED` | Não | `FK -> cost_centers(id)` |
| `year` | `SMALLINT UNSIGNED` | Não | Ano de início de vigência |
| `month` | `TINYINT UNSIGNED` | Não | Mês de início de vigência (`1..12`) |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Sim | Auditoria + Soft delete |

#### `budget_classifications`, `budget_categories` e `budget_sub_categories`
As três tabelas filhas compartilham o mesmo padrão estrutural *(nota: os Models não usam `SoftDeletes` para permitir substituição atômica da árvore via `ON DELETE CASCADE`)*:

| Tabela | Chave Estrangeira Pai | Chave de Domínio | Coluna de Valor |
| :--- | :--- | :--- | :--- |
| **`budget_classifications`** | `budget_id -> budgets(id)` | `classification_id -> classifications(id)` | `percentage DECIMAL(5,2)` (retornado como `int` via accessor) |
| **`budget_categories`** | `budget_classification_id -> budget_classifications(id) ON DELETE CASCADE` | `category_id -> categories(id)` | `percentage DECIMAL(5,2)` (retornado como `int` via accessor) |
| **`budget_sub_categories`** | `budget_category_id -> budget_categories(id) ON DELETE CASCADE` | `sub_category_id -> sub_categories(id)` | `percentage DECIMAL(5,2)` (retornado como `int` via accessor) |

Todas as três também possuem `id` (`PK`), `cost_center_id` (`FK -> cost_centers(id)`), `created_at`, `updated_at` e `deleted_at`.

---

## 4. Tabelas de Infraestrutura (Laravel / Passport)

Além das 14 tabelas de negócio, o banco contém:
- `migrations`: Controle de versão das migrations aplicadas.
- `password_resets` e `failed_jobs`: Tabelas padrão do Laravel.
- `oauth_clients`, `oauth_access_tokens`, `oauth_auth_codes`, `oauth_refresh_tokens`, `oauth_personal_access_clients`: Tabelas gerenciadas pelo **Laravel Passport** para autenticação OAuth2.
- `personal_access_tokens`: Tabela residual do Laravel Sanctum (sem uso ativo).
