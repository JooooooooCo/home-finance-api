# Regras de Negócio e Serviços — Backend (`home-finance-api`)

Este documento detalha os algoritmos, cálculos financeiros, integrações externas e regras de domínio implementados nos `Services` e `Repositories` do backend.

## Sumário

- [1. Cálculos de Fluxo de Caixa e Saldos (`TransactionService`)](#1-cálculos-de-fluxo-de-caixa-e-saldos-transactionservice)
- [2. Sugestão de Transação via IA (`aiSuggest` / OpenRouter)](#2-sugestão-de-transação-via-ia-aisuggest--openrouter)
- [3. Ingestão e Auto-Mapeamento de Notificações](#3-ingestão-e-auto-mapeamento-de-notificações)
- [4. Motor de Orçamento e Apuração de Resultados](#4-motor-de-orçamento-e-apuração-de-resultados)
- [5. Exportação para Excel (`TransactionExport`)](#5-exportação-para-excel-transactionexport)
- [6. Pontos Técnicos de Atenção no Backend](#6-pontos-técnicos-de-atenção-no-backend)

---

## 1. Cálculos de Fluxo de Caixa e Saldos (`TransactionService`)

### 1.1. Competência Financeira e Ordenação
- A data de referência oficial para saldos, gráficos mensais e apuração orçamentária é sempre **`due_date`** (data de vencimento).
- A listagem principal (`TransactionRepository::getAll`) aplica teto de segurança de **20.000 registros** e ordena por:
  1. `due_date ASC`
  2. `type DESC`
  3. `payment_type_id ASC`
  4. `purchase_date ASC`

### 1.2. Fórmulas de Totais do Período (`getTotals`)
Dado um conjunto filtrado de transações e uma data inicial de corte `$startDate = $filters['dueDateRange'][0] ?? hoje`:

| Indicador | Fórmula Exata |
| :--- | :--- |
| **`executed_history_balance_amount`** | Soma de todas as receitas (`due_date < $startDate`) menos todas as despesas (`due_date < $startDate`), incluindo `paid` e `pending`.* |
| **`forecast_income_amount`** | Soma de `amount` das transações filtradas com `type = 'income'` (`paid` + `pending`). |
| **`executed_income_amount`** | Soma de `amount` das transações filtradas com `type = 'income'` e `status = 'paid'`. |
| **`pending_income_amount`** | `forecast_income_amount - executed_income_amount` |
| **`forecast_expense_amount`** | Soma de `amount` das transações filtradas com `type = 'expense'` (`paid` + `pending`). |
| **`executed_expense_amount`** | Soma de `amount` das transações filtradas com `type = 'expense'` e `status = 'paid'`. |
| **`pending_expense_amount`** | `forecast_expense_amount - executed_expense_amount` |
| **`executed_balance_amount`** (Saldo Atual) | `executed_history_balance_amount + executed_income_amount - executed_expense_amount` |
| **`forecast_balance_amount`** (Saldo Final Previsto) | `executed_history_balance_amount + forecast_income_amount - forecast_expense_amount` |

*\*Nota: Apesar do prefixo histórico `executed_`, `getHistoryExecutedAmount` considera tanto itens pagos quanto pendentes anteriores ao início do período consultado.*

### 1.3. Série Temporal de Evolução de Saldo (`general-balance` e `per-payment-type-balance`)
1. Recebe `dueDateRange = [inicio, fim]`.
2. Expande a janela temporal subtraindo **6 meses** de `inicio` (`expandedStart`) e somando **6 meses** a `fim` (`expandedEnd`) — gerando uma visão panorâmica de 13 meses quando consultado um único mês.
3. Calcula o saldo acumulado anterior a `expandedStart` e soma cumulativamente `(receitas_do_mes - despesas_do_mes)` agrupadas por `YYYY-MM`.

---

## 2. Sugestão de Transação via IA (`aiSuggest` / OpenRouter)

Implementada em `TransactionService::aiSuggest()` e `callOpenAI()`:

```mermaid
sequenceDiagram
    participant Client as Frontend (TransactionFormAIView)
    participant Svc as TransactionService
    participant DB as MySQL (Catálogo do Tenant)
    participant OR as OpenRouter API (LLM)

    Client->>Svc: POST /api/cashflow/transaction/ai-suggest<br/>{ description, transactionType }
    Svc->>DB: Carrega Classifications, Categories(type) e SubCategories do tenant
    Svc->>OR: POST https://openrouter.ai/api/v1/chat/completions<br/>Bearer OPENAI_API_KEY | model: OPENAI_MODEL
    OR-->>Svc: JSON estruturado (amount, installments, IDs sugeridos, descrição limpa)
    Svc->>Svc: Enriquece resposta com classification_name, category_name, sub_category_name
    Svc-->>Client: HTTP 200 (data: suggestedTransaction)
```

- **Configuração**: Utiliza `OPENAI_API_KEY` e `OPENAI_MODEL` (ex.: `openai/gpt-4.1-mini`) apontando para `https://openrouter.ai/api/v1/chat/completions`.
- **Segurança Multi-Tenant no Prompt**: Apenas as classificações, categorias e subcategorias pertencentes ao `cost_center_id` ativo são enviadas no contexto do prompt, garantindo que a IA sugira exclusivamente IDs válidos daquele Centro de Custo.

---

## 3. Ingestão e Auto-Mapeamento de Notificações

Quando o aplicativo Android posta uma notificação em `POST /api/cashflow/notifications`, `NotificationController@store` executa o algoritmo de associação automática de Modo de Pagamento:

1. Identifica o Centro de Custo alvo (`$user->tenant_id ?? $user->current_cost_center_id`).
2. Busca regras ativas (`is_active = true`) em `notification_app_mappings` para o mesmo `cost_center_id` e `package_name` (ex.: `com.nu.bank`).
3. Concatena `title + text + bigText` em letras minúsculas (`mb_strtolower`).
4. **Prioridade 1 — Regra com Palavras-Chave (`keywords`)**:
   - Avalia primeiro os mapeamentos que possuem `keywords` (separadas por vírgula, ex.: `crédito, compra aprovada` vs `pix, transferência`). O primeiro mapeamento cuja keyword estiver contida no texto da notificação vence.
5. **Prioridade 2 — Regra Geral do Pacote (Fallback)**:
   - Caso nenhuma keyword coincida, seleciona o mapeamento daquele `package_name` cadastrado sem `keywords` (ou o primeiro mapeamento ativo disponível).
6. Persiste o registro em `cashflow_notifications` já com `payment_type_id` resolvido e `status = 'pending'`.

---

## 4. Motor de Orçamento e Apuração de Resultados

### 4.1. Herança Temporal Automática (`BudgetService`)
O sistema **não exige recadastrar o orçamento todos os meses**:
- `BudgetRepository::findMostRecentUntilYearMonth($year, $month)` busca o último orçamento cadastrado no tenant cuja vigência seja `<= (year, month)`.
- Exemplo: Se um orçamento foi criado em `2026/01` e nenhum outro foi criado até `2026/05`, consultar `GET /api/budget?year=2026&month=5` ou `GET /api/budget/results?year=2026&month=5` aplicará automaticamente a estrutura vigente desde `2026/01`.
- Ao editar categorias via `PUT /api/budget/{id}/categories`, o backend remove fisicamente (`DELETE`) os nós `budget_classifications` daquele `budget_id` (acionando `ON DELETE CASCADE` para categorias e subcategorias) e recria a árvore atualizada.

### 4.2. Cálculo em Cascata e Categorias Não Orçadas (`BudgetResultsService`)
1. **Base de Receita (`100%`)**: Soma de todas as receitas (`type = 'income'`, pagas e pendentes) com `due_date` no mês consultado (`totalIncome`).
2. **Orçado em Cascata**:
   - $\text{Orçado}_{\text{Classificação}} = \text{round}\left(\frac{\%_{\text{Classificação}}}{100} \times \text{totalIncome},\ 2\right)$
   - $\text{Orçado}_{\text{Categoria}} = \text{round}\left(\frac{\%_{\text{Categoria}}}{100} \times \text{Orçado}_{\text{Classificação}},\ 2\right)$
   - $\text{Orçado}_{\text{Subcategoria}} = \text{round}\left(\frac{\%_{\text{Subcategoria}}}{100} \times \text{Orçado}_{\text{Categoria}},\ 2\right)$
3. **Inclusão Dinâmica de Gastos Não Planejados (`ensureTransactionCategoriesExist`)**:
   - Caso ocorram despesas no mês em categorias que **não constavam no orçamento**, `BudgetResultsService` injeta dinamicamente esses nós na árvore de retorno com `budget_amount = 0` e `budget_percentage = 0`, somando seus valores em `executed_amount` para que nenhum gasto fique oculto no Dashboard.

---

## 5. Exportação para Excel (`TransactionExport`)

`GET /api/cashflow/transaction/export` eleva temporariamente o limite de memória do PHP para `512M` e gera `transactions.xlsx` sem o teto de 20.000 linhas, contendo **22 colunas**:
`Id`, `Tipo de transação`, `Tipo de pagamento`, `Status de pagamento`, `Data de compra`, `Data de vencimento`, `Data de pagamento`, `Total`, `Parcela atual`, `Total de parcelas`, `Classificação`, `Categoria`, `Subcategoria`, `Descrição`, `Observação primária`, `Observação secundária`, `Média de gastos`, `Real`, `Reconciliado`, `Data de criação`, `Data de alteração` e `Id Centro de Custo`.

---

## 6. Pontos Técnicos de Atenção no Backend

1. **Chave de filtro legada em `BudgetResultsService::getExecutedExpenses()`**: O método passa `'paymentStatusIds' => [1]` (chave anterior à migração de enums de out/2025), enquanto `TransactionRepository::applyFilters()` espera `'paymentStatuses' => ['paid']`. Como resultado, a coluna `executed_amount` do orçamento soma atualmente despesas `paid` + `pending` do mês.
2. **Leitura direta de `env()` em `TransactionService`**: `env('OPENAI_API_KEY')` e `env('OPENAI_MODEL')` são lidos fora de `config/*.php`. Caso `php artisan config:cache` seja ativado em produção, mova-os para `config/services.php`.
3. **Nomenclatura `'category-id'` vs `'category_id'` em `SubCategoryController`**: Os endpoints `POST` e `PUT /api/settings/sub-category` validam `'category-id'`, mas o `$fillable` do Model `SubCategory` utiliza `'category_id'`.
4. **Atomicidade em `createBatch`**: `TransactionService::createBatch` insere cada parcela individualmente sem bloco `DB::transaction(...)`; envolvê-lo em transação garante rollback integral caso uma parcela intermediária falhe.
