# Referência Completa de Endpoints REST — Backend (`home-finance-api`)

Este documento cataloga todos os **56 endpoints REST** expostos pela API sob o prefixo `/api` (limite de taxa padrão: **60 req/min**).

## Sumário

- [Convenções de Cabeçalhos](#convenções-de-cabeçalhos)
- [1. Autenticação e Usuário (`/api/user/*`)](#1-autenticação-e-usuário-apiuser)
- [2. Centros de Custo (`/api/cost-center/*`)](#2-centros-de-custo-apicost-center)
- [3. Configurações (`/api/settings/*`)](#3-configurações-apisettings)
- [4. Transações e Indicadores (`/api/cashflow/transaction*`)](#4-transações-e-indicadores-apicashflowtransaction)
- [5. Notificações Bancárias (`/api/cashflow/notifications*`)](#5-notificações-bancárias-apicashflownotifications)
- [6. Orçamento e Resultados (`/api/budget*`)](#6-orçamento-e-resultados-apibudget)

---

## Convenções de Cabeçalhos

| Perfil de Rota | Cabeçalhos Obrigatórios |
| :--- | :--- |
| **Pública** | `Accept: application/json`, `Content-Type: application/json` |
| **Autenticada (`auth:api`)** | Pública + `Authorization: Bearer <accessToken>` |
| **Multi-Tenant (`auth:api` + `verify.tenant.header`)** | Autenticada + `X-Tenant-ID: <cost_center_id>` |
| **Ingestão Mobile (`auth.notification_token`)** | Pública + `Authorization: Bearer <notification_token>` (ou `X-User-Token` / `X-Api-Key`) |

---

## 1. Autenticação e Usuário (`/api/user/*`)

| Método | Endpoint | Perfil | Controller | Descrição |
| :---: | :--- | :--- | :--- | :--- |
| `POST` | `/api/user/register` | Pública | `UserAuthController@register` | Registra novo usuário e retorna token Passport. |
| `POST` | `/api/user/login` | Pública | `UserAuthController@login` | Autentica usuário e retorna token Passport. |
| `POST` | `/api/user/logout` | `auth:api` | `UserAuthController@logout` | Revoga o token Bearer atual. |
| `GET` | `/api/user/details` | `auth:api` | `UserAuthController@details` | Retorna os dados do usuário autenticado. |
| `GET` | `/api/user/notification-token` | `auth:api` | `UserAuthController@getNotificationToken` | Obtém o token de notificação (gera caso não exista). |
| `POST` | `/api/user/notification-token` | `auth:api` | `UserAuthController@generateNotificationToken` | Rotaciona/regenera um novo token de notificação. |

### Detalhes de Payload e Resposta

#### `POST /api/user/register`
- **Validação**: `name` (`required|string|max:255`), `email` (`required|string|email|max:255|unique:users`), `password` (`required|confirmed|string|min:8` — exige `password_confirmation`).
- **Resposta `200`**:
  ```json
  {
    "error": false,
    "message": "Success",
    "data": {
      "user": { "name": "João Silva", "email": "joao@email.com" },
      "token": "eyJ0eXAiOiJKV1QiLCJhbGc..."
    }
  }
  ```

#### `POST /api/user/login`
- **Validação**: `email` (`email|required`), `password` (`required`).
- **Respostas**: `200` (mesmo formato do `register`) ou `422` (`"Invalid login details. Please try again"`).

---

## 2. Centros de Custo (`/api/cost-center/*`)

> Requerem apenas `auth:api` (não exigem `X-Tenant-ID`). Todas as operações restringem-se aos centros vinculados ao usuário autenticado.

| Método | Endpoint | Validação Body | Descrição |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/cost-center` | — | Lista centros de custo do usuário (`ORDER BY name ASC`). |
| `POST` | `/api/cost-center` | `name: required\|max:200` | Cria centro de custo e associa automaticamente ao usuário. |
| `GET` | `/api/cost-center/{id}` | — | Detalha um centro de custo (`404` se não pertencer ao usuário). |
| `PUT` | `/api/cost-center/{id}` | `name: required\|max:200` | Atualiza o nome do centro de custo. |
| `DELETE` | `/api/cost-center/{id}` | — | Executa *soft delete* no centro de custo. |

---

## 3. Configurações (`/api/settings/*`)

> **Todos os 25 endpoints abaixo exigem `auth:api` + cabeçalho `X-Tenant-ID`.**

### 3.1. Tipos de Pagamento (`/api/settings/payment-type`)
- `GET /api/settings/payment-type` — Lista ordenada por `name ASC`.
- `POST /api/settings/payment-type` — Cria (`name: required|max:200`).
- `GET /api/settings/payment-type/{id}` — Detalhes por ID.
- `PUT /api/settings/payment-type/{id}` — Atualiza (`name: required|max:200`).
- `DELETE /api/settings/payment-type/{id}` — *Soft delete*.

### 3.2. Classificações (`/api/settings/classification`)
- `GET /api/settings/classification` — Lista ordenada por `name ASC`.
- `POST /api/settings/classification` — Cria (`name: required|max:200`).
- `GET /api/settings/classification/{id}` — Detalhes por ID.
- `PUT /api/settings/classification/{id}` — Atualiza (`name: required|max:200`).
- `DELETE /api/settings/classification/{id}` — *Soft delete*.

### 3.3. Categorias (`/api/settings/category`)
- `GET /api/settings/category` — Aceita query opcional `?type=expense` ou `?type=income`.
- `POST /api/settings/category` — Cria (`name: required|max:200`, `type: required|max:200` -> `'income'` ou `'expense'`).
- `GET /api/settings/category/{id}` — Detalhes por ID.
- `PUT /api/settings/category/{id}` — Atualiza (`name`, `type`).
- `DELETE /api/settings/category/{id}` — *Soft delete*.

### 3.4. Subcategorias (`/api/settings/sub-category`)
- `GET /api/settings/sub-category?category-id={id}` — **Query `category-id` obrigatória** (com hífen).
- `POST /api/settings/sub-category` — Cria subcategoria.
- `GET /api/settings/sub-category/{id}` — Detalhes por ID.
- `PUT /api/settings/sub-category/{id}` — Atualiza subcategoria.
- `DELETE /api/settings/sub-category/{id}` — *Soft delete*.

> [!WARNING]
> Em `SubCategoryController@create` e `update`, a validação atual exige a chave `'category-id'` (com hífen) e repassa o resultado diretamente para `SubCategory::$fillable`, que espera `'category_id'` (com underscore). Veja [Regras de Negócio — Pontos de Atenção](./business-rules.md#6-pontos-técnicos-de-atenção-no-backend).

### 3.5. Mapeamento de Apps de Notificação (`/api/settings/notification-app-mapping`)
- `GET /api/settings/notification-app-mapping` — Lista mapeamentos do tenant com objeto `payment_type` carregado (`ORDER BY app_name ASC`).
- `POST /api/settings/notification-app-mapping` — Valida:
  - `package_name`: `required|string|max:255`
  - `app_name`: `required|string|max:255`
  - `payment_type_id`: `required|exists:payment_types,id`
  - `keywords`: `nullable|string|max:255`
  - `is_active`: `nullable|boolean` (default `true`)
- `GET /api/settings/notification-app-mapping/{id}` — Detalhes do mapeamento.
- `PUT /api/settings/notification-app-mapping/{id}` — Atualização parcial (`sometimes|required`) ou toggle de `is_active`.
- `DELETE /api/settings/notification-app-mapping/{id}` — *Soft delete*.

---

## 4. Transações e Indicadores (`/api/cashflow/transaction*`)

> **Todos os 11 endpoints abaixo exigem `auth:api` + cabeçalho `X-Tenant-ID`.**

### Parâmetros de Filtro Comuns (`GET` / `total-summary` / `export`)

| Query Param | Tipo | Descrição |
| :--- | :--- | :--- |
| `type[]` | `string[]` | `'expense'`, `'income'` |
| `paymentTypeIds[]` | `int[]` | IDs de modos de pagamento |
| `paymentStatuses[]` | `string[]` | `'paid'`, `'pending'` |
| `classificationId` | `int` | ID da classificação |
| `categoryId` | `int` | ID da categoria |
| `subCategoryId` | `int` | ID da subcategoria |
| `description` | `string` | Filtro parcial case-insensitive (`LIKE %termo%`) |
| `amountMin` / `amountMax` | `number` | Faixa de valor mínimo e máximo |
| `dueDateRange[]` | `[YYYY-MM-DD, YYYY-MM-DD]` | Intervalo de data de vencimento |
| `paymentDateRange[]` | `[YYYY-MM-DD, YYYY-MM-DD]` | Intervalo de data de pagamento |
| `purchaseDateRange[]` | `[YYYY-MM-DD, YYYY-MM-DD]` | Intervalo de data de compra |
| `reconciled` | `0 \| 1` | Incluir transações conciliadas (default `1`) |
| `notReconciled` | `0 \| 1` | Incluir transações não conciliadas (default `1`) |

### Catálogo de Endpoints de Transações

#### 4.1. `GET /api/cashflow/transaction`
Retorna até `20.000` transações ordenadas (`due_date ASC`, `type DESC`, `payment_type_id ASC`, `purchase_date ASC`) acompanhadas do objeto `totals`:
```json
{
  "error": false,
  "message": "entities collection",
  "data": {
    "transactions": [
      {
        "id": 105,
        "type": "expense",
        "payment_type_id": 2,
        "status": "pending",
        "purchase_date": "2026-10-05",
        "due_date": "2026-10-15",
        "payment_date": null,
        "amount": "150.00",
        "current_installment": 1,
        "total_installments": 1,
        "classification_id": 1,
        "category_id": 4,
        "sub_category_id": 12,
        "description": "SUPERMERCADO",
        "is_real": 1,
        "is_reconciled": 0,
        "payment_type": { "id": 2, "name": "CARTÃO NUBANK" },
        "classification": { "id": 1, "name": "VARIÁVEL" },
        "category": { "id": 4, "name": "ALIMENTAÇÃO" },
        "sub_category": { "id": 12, "name": "MERCADO" }
      }
    ],
    "totals": {
      "executed_history_balance_amount": 3200.00,
      "forecast_balance_amount": 4500.00,
      "executed_balance_amount": 3050.00,
      "forecast_expense_amount": 2700.00,
      "executed_expense_amount": 150.00,
      "pending_expense_amount": 2550.00,
      "forecast_income_amount": 4000.00,
      "executed_income_amount": 0.00,
      "pending_income_amount": 4000.00
    }
  }
}
```

#### 4.2. `GET /api/cashflow/transaction/total-summary`
Aceita os mesmos filtros da listagem e retorna apenas `data.totals` (sem o array `transactions`).

#### 4.3. `GET /api/cashflow/transaction/general-balance`
- **Query obrigatória**: `dueDateRange[0]` e `dueDateRange[1]`.
- Retorna a série mensal acumulada (`[ { "year_month": "YYYY-MM", "balance": 1234.56 }, ... ]`) cobrindo **6 meses antes** de `dueDateRange[0]` até **6 meses depois** de `dueDateRange[1]`.

#### 4.4. `GET /api/cashflow/transaction/per-payment-type-balance`
- **Query obrigatória**: `dueDateRange[0]`, `dueDateRange[1]` e `paymentTypeId`.
- Mesma janela de `-6` a `+6` meses filtrada por um modo de pagamento específico.

#### 4.5. `GET /api/cashflow/transaction/export`
- Gera e baixa o arquivo binário `transactions.xlsx` (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`) com 22 colunas traduzidas.

#### 4.6. `POST /api/cashflow/transaction`
Cria uma única transação com os atributos fillable de `Transaction`:
```json
{
  "type": "expense",
  "payment_type_id": 2,
  "status": "pending",
  "purchase_date": "2026-10-05",
  "due_date": "2026-10-15",
  "payment_date": null,
  "amount": 150.00,
  "current_installment": 1,
  "total_installments": 1,
  "classification_id": 1,
  "category_id": 4,
  "sub_category_id": 12,
  "description": "SUPERMERCADO",
  "primary_note": "",
  "secondary_note": "",
  "spending_average": "",
  "is_real": true,
  "is_reconciled": false
}
```

#### 4.7. `POST /api/cashflow/transaction/batch`
Recebe um **array JSON** `[ { ...parcela 1... }, { ...parcela 2... } ]` na raiz do body e cria múltiplas transações sequencialmente.

#### 4.8. `POST /api/cashflow/transaction/ai-suggest`
- **Body**: `{ "description": "Mercado 250,50 em 2x", "transactionType": "expense" }`.
- Consulta o modelo configurado no **OpenRouter** com o catálogo de categorias do tenant atual e retorna uma sugestão estruturada de preenchimento (sem gravar no banco).

#### 4.9. `GET`, `PUT` e `DELETE /api/cashflow/transaction/{id}`
- `GET`: Retorna os dados de uma transação pelo ID.
- `PUT`: Atualiza total ou parcialmente os campos enviados no body (usado tanto na edição completa quanto nas ações rápidas de marcar como pago ou conciliar).
- `DELETE`: Executa *soft delete* na transação.

---

## 5. Notificações Bancárias (`/api/cashflow/notifications*`)

| Método | Endpoint | Perfil | Descrição |
| :---: | :--- | :--- | :--- |
| `POST` | `/api/cashflow/notifications` | `auth.notification_token` | Recebe notificação push do Android e auto-associa `payment_type_id`. |
| `GET` | `/api/cashflow/notifications` | `auth:api` + `X-Tenant-ID` | Lista paginada (`status`, `packageName`, `per_page=20`, `page`) + `counts`. |
| `GET` | `/api/cashflow/notifications/{id}` | `auth:api` + `X-Tenant-ID` | Detalhes de uma notificação específica do usuário. |
| `PATCH` | `/api/cashflow/notifications/{id}/status` | `auth:api` + `X-Tenant-ID` | Atualiza status (`{ "status": "pending" \| "processed" \| "ignored" }`). |
| `DELETE` | `/api/cashflow/notifications/{id}` | `auth:api` + `X-Tenant-ID` | Remove (*soft delete*) uma notificação. |

### Payload de Ingestão (`POST /api/cashflow/notifications`)
```json
{
  "packageName": "com.nu.bank",
  "appName": "Nubank",
  "title": "Compra no crédito aprovada",
  "text": "Compra de R$ 89,90 aprovada em RESTAURANTE CENTRAL",
  "bigText": "Compra de R$ 89,90 aprovada em RESTAURANTE CENTRAL",
  "subText": null,
  "timestamp": 1728148800000,
  "postTimeIso": "2026-10-05T21:30:00.000Z",
  "notificationKey": "0|com.nu.bank|101|null|10001"
}
```

---

## 6. Orçamento e Resultados (`/api/budget*`)

> **Todos os 4 endpoints abaixo exigem `auth:api` + cabeçalho `X-Tenant-ID`.**

| Método | Endpoint | Parâmetros | Descrição |
| :---: | :--- | :--- | :--- |
| `GET` | `/api/budget` | Query: `year`, `month` | Retorna o orçamento vigente (o mais recente cadastrado `<= year/month`) com árvore `categories`. |
| `POST` | `/api/budget` | Body: `{ year, month, categories: [...] }` | Cria novo orçamento para `(year, month)`. Rejeita se já houver registro exato para o mesmo mês/ano. |
| `PUT` | `/api/budget/{id}/categories` | Body: `{ categories: [...] }` | Substitui integralmente a árvore de classificações/categorias/subcategorias do orçamento `{id}`. |
| `GET` | `/api/budget/results` | Query: `year`, `month` | Calcula e retorna a árvore comparativa `budget_amount`, `budget_percentage`, `executed_amount` e `executed_percentage`. |
