# 🚀 Home Finance — Propostas de Melhoria

> **Data de Geração:** 01/09/2026
> **Objetivo:** Propostas de reestruturação e evolução em arquitetura, banco de dados, segurança, frontend e UX

---

## Índice

1. [Arquitetura Backend](#1-arquitetura-backend)
2. [Banco de Dados](#2-banco-de-dados)
3. [Segurança](#3-segurança)
4. [Arquitetura Frontend](#4-arquitetura-frontend)
5. [UX / UI](#5-ux--ui)
6. [Novas Funcionalidades](#6-novas-funcionalidades)
7. [DevOps e Qualidade](#7-devops-e-qualidade)
8. [Matriz de Priorização](#8-matriz-de-priorização)
9. [Roadmap Sugerido](#9-roadmap-sugerido)

---

## 1. Arquitetura Backend

### 1.1 Implementar Form Requests

> [!IMPORTANT]
> Atualmente **toda validação está inline nos controllers**. Isso mistura responsabilidades e dificulta reuso e testes.

**Problema:** Controllers acumulam lógica de validação + orquestração + formatação de resposta.

**Proposta:** Criar `FormRequest` classes para cada operação:

```
app/Http/Requests/
├── Transaction/
│   ├── StoreTransactionRequest.php
│   ├── UpdateTransactionRequest.php
│   └── ListTransactionRequest.php
├── Budget/
│   ├── StoreBudgetRequest.php
│   └── ReplaceCategoriesRequest.php
├── Settings/
│   ├── StorePaymentTypeRequest.php
│   └── ...
└── Auth/
    ├── LoginRequest.php
    └── RegisterRequest.php
```

**Benefícios:**
- Controllers limpos e focados em orquestração
- Validações reutilizáveis e testáveis isoladamente
- Mensagens de erro customizadas centralizadas
- Possibilidade de autorizar ações diretamente no `authorize()`

---

### 1.2 Implementar API Resources

**Problema:** Os controllers retornam dados diretamente dos models, expondo a estrutura interna do banco e acoplando a resposta da API à estrutura do Eloquent.

**Proposta:** Criar `JsonResource` / `ResourceCollection` para cada entidade:

```php
// app/Http/Resources/TransactionResource.php
class TransactionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'formattedAmount' => 'R$ ' . number_format($this->amount, 2, ',', '.'),
            'dates' => [
                'purchase' => $this->purchase_date,
                'due' => $this->due_date,
                'payment' => $this->payment_date,
            ],
            'installments' => [
                'current' => $this->current_installment,
                'total' => $this->total_installments,
            ],
            'classification' => new ClassificationResource($this->whenLoaded('classification')),
            'category' => new CategoryResource($this->whenLoaded('category')),
            // ...
        ];
    }
}
```

**Benefícios:**
- Desacoplamento API ↔ Database schema
- Versionamento de API facilitado
- Controle granular do que é exposto
- Formatações centralizadas

---

### 1.3 Processamento Assíncrono (Jobs & Queues)

> [!WARNING]
> A exportação Excel e a integração com IA rodam **sincronamente**, bloqueando a requisição HTTP.

**Proposta:**

| Operação | Solução |
|----------|---------|
| Exportação Excel | `ExportTransactionsJob` com notificação de conclusão |
| AI Suggest | `AiSuggestJob` com polling ou WebSocket para resultado |
| Batch Create (parcelas) | `CreateBatchTransactionsJob` para lotes grandes |

```mermaid
sequenceDiagram
    participant FE as Frontend
    participant API as Laravel API
    participant Q as Queue (Redis)
    participant W as Worker

    FE->>API: POST /transaction/export
    API->>Q: Dispatch ExportTransactionsJob
    API-->>FE: 202 Accepted {jobId}
    Q->>W: Process job
    W->>W: Gera arquivo Excel
    FE->>API: GET /jobs/{jobId}/status (polling)
    API-->>FE: {status: 'done', downloadUrl: '...'}
```

---

### 1.4 Cache Inteligente

**Problema:** Queries repetitivas como classificações, categorias e tipos de pagamento são buscadas a cada request.

**Proposta:**
```php
// Dados de referência com cache por tenant
Cache::tags(["tenant:{$tenantId}"])->remember('classifications', 3600, function () {
    return Classification::all();
});

// Invalidação automática via Model Observer
class ClassificationObserver {
    public function saved(Classification $model) {
        Cache::tags(["tenant:{$model->cost_center_id}"])->forget('classifications');
    }
}
```

**Tabelas candidatas a cache:** `classifications`, `categories`, `sub_categories`, `payment_types`

---

### 1.5 Tratamento de Exceções Centralizado

**Proposta:** Criar um `Handler` robusto com respostas padronizadas:

```php
// Resposta de erro padronizada
{
    "success": false,
    "message": "Descrição do erro",
    "errors": { ... },  // apenas em validação
    "code": "VALIDATION_ERROR"
}
```

---

## 2. Banco de Dados

### 2.1 Índices Faltantes

> [!CAUTION]
> A tabela `transactions` é a mais consultada e provavelmente está sem índices compostos otimizados para as queries mais frequentes.

**Proposta de índices:**

```sql
-- Consultas por período + tenant (mais comum)
ALTER TABLE transactions ADD INDEX idx_transactions_lookup
    (cost_center_id, due_date, type, status);

-- Dashboard: saldos gerais
ALTER TABLE transactions ADD INDEX idx_transactions_balance
    (cost_center_id, type, status, amount);

-- Busca por tipo de pagamento
ALTER TABLE transactions ADD INDEX idx_transactions_payment
    (cost_center_id, payment_type_id, due_date);

-- Budgets: busca por ano/mês
ALTER TABLE budgets ADD UNIQUE INDEX idx_budgets_period
    (cost_center_id, year, month);
```

### 2.2 Normalização e Integridade

**Problemas identificados:**

| Problema | Tabela | Proposta |
|----------|--------|---------|
| `classification_id` não vinculado a `category_id` | `transactions` | Validar a hierarquia no FormRequest: sub_category pertence à category que pertence à classification |
| `sub_categories` tem `cost_center_id` redundante | `sub_categories` | O `cost_center_id` pode ser inferido via `category.cost_center_id`. Considerar remover para evitar inconsistências |
| Sem constraint unique em `budgets(year, month, cost_center_id)` | `budgets` | Adicionar constraint UNIQUE no banco (atualmente validado só no service) |
| `spending_average` como `text` | `transactions` | Reavaliar — se é numérico, usar `decimal`. Se é texto descritivo, manter |

### 2.3 Tabela de Auditoria

**Proposta:** Rastrear alterações em transações e budgets:

```sql
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    cost_center_id INT UNSIGNED NOT NULL,
    auditable_type VARCHAR(255) NOT NULL,  -- 'Transaction', 'Budget'
    auditable_id INT UNSIGNED NOT NULL,
    action ENUM('created', 'updated', 'deleted') NOT NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_lookup (auditable_type, auditable_id),
    INDEX idx_audit_user (user_id, created_at)
);
```

### 2.4 Suporte a Transações Recorrentes

**Proposta:** Nova tabela para templates de lançamentos recorrentes:

```sql
CREATE TABLE recurring_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cost_center_id INT UNSIGNED NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    classification_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    sub_category_id INT UNSIGNED NOT NULL,
    payment_type_id INT UNSIGNED NULL,
    description TEXT,
    amount DECIMAL(10,2) UNSIGNED NOT NULL,
    recurrence_type ENUM('monthly', 'weekly', 'biweekly', 'yearly') NOT NULL,
    day_of_month INT UNSIGNED NULL,
    is_active BOOLEAN DEFAULT TRUE,
    last_generated_at DATE NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (cost_center_id) REFERENCES cost_centers(id)
);
```

---

## 3. Segurança

### 3.1 Rate Limiting

> [!WARNING]
> Não há rate limiting configurado nas rotas públicas de login/registro.

```php
// routes/api.php
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/user/login', [UserAuthController::class, 'login']);
    Route::post('/user/register', [UserAuthController::class, 'register']);
});
```

### 3.2 CORS e Headers de Segurança

**Proposta:** Verificar e endurecer a configuração CORS. Adicionar headers:
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Strict-Transport-Security` (se HTTPS)

### 3.3 RBAC (Role-Based Access Control)

**Situação atual:** Qualquer membro de um cost center pode fazer qualquer operação.

**Proposta:** Adicionar papéis na tabela pivot:

```sql
ALTER TABLE cost_center_user ADD COLUMN role ENUM('owner', 'editor', 'viewer') NOT NULL DEFAULT 'editor';
```

Com Policies do Laravel:
```php
class TransactionPolicy {
    public function delete(User $user, Transaction $transaction): bool {
        return $user->getRoleInCostCenter($transaction->cost_center_id) !== 'viewer';
    }
}
```

---

## 4. Arquitetura Frontend

### 4.1 Camada de Services Dedicada

> [!IMPORTANT]
> Atualmente as chamadas de API estão **dispersas nas views**. Isso dificulta reuso, testes e manutenção.

**Proposta:** Criar uma camada de services:

```
src/services/
├── api.js              → Instância base Axios (interceptors)
├── auth.service.js     → login(), logout(), getDetails()
├── transaction.service.js → list(), create(), update(), delete(), export()
├── budget.service.js   → get(), create(), replaceCategories(), getResults()
├── category.service.js → CRUD de toda a hierarquia
└── costCenter.service.js → CRUD de centros de custo
```

```javascript
// src/services/transaction.service.js
import api from './api'

export const transactionService = {
  list: (params) => api.get('/cashflow/transaction', { params }),
  create: (data) => api.post('/cashflow/transaction', data),
  update: (id, data) => api.put(`/cashflow/transaction/${id}`, data),
  delete: (id) => api.delete(`/cashflow/transaction/${id}`),
  export: (params) => api.get('/cashflow/transaction/export', { params, responseType: 'blob' }),
  aiSuggest: (data) => api.post('/cashflow/transaction/ai-suggest', data),
  getGeneralBalance: (params) => api.get('/cashflow/transaction/general-balance', { params }),
  getTotalSummary: (params) => api.get('/cashflow/transaction/total-summary', { params }),
}
```

### 4.2 Tratamento de Erros Global

**Proposta:** Interceptor centralizado com tratamento por código:

```javascript
// Na camada de services
api.interceptors.response.use(
  response => response,
  error => {
    const { status, data } = error.response || {}
    
    switch (status) {
      case 401:
      case 403:
        authStore.logout()
        router.push('/')
        break
      case 422:
        snackbarStore.show(Object.values(data.errors).flat().join(', '), 'warning')
        break
      case 429:
        snackbarStore.show('Muitas requisições. Aguarde um momento.', 'error')
        break
      case 500:
        snackbarStore.show('Erro interno. Tente novamente mais tarde.', 'error')
        break
    }
    
    return Promise.reject(error)
  }
)
```

### 4.3 Skeleton Screens e Loading States

**Problema:** A aplicação usa apenas `LoaderCircular` (spinner) durante carregamentos.

**Proposta:** Substituir por skeleton screens contextuais:
- Dashboard: Cards com placeholder pulsante
- Cash Flow: Linhas de lista com skeleton
- Budget: Árvore com placeholders

### 4.4 PWA (Progressive Web App)

**Proposta:** Transformar em PWA para uso offline parcial:
- Cache de dados de referência (categorias, classificações)
- Formulário de transação offline com sincronização posterior
- Notificações push para vencimentos

---

## 5. UX / UI

### 5.1 Empty States

> [!TIP]
> Adicionar empty states informativos em vez de listas vazias.

**Proposta para cada tela:**

| Tela | Empty State |
|------|-------------|
| Dashboard (sem dados) | Ilustração + "Comece adicionando sua primeira transação" + botão CTA |
| Cash Flow (sem filtros) | "Nenhuma transação encontrada para este período" + sugestão de alterar filtros |
| Budget (sem orçamento) | "Crie seu orçamento mensal para acompanhar seus gastos" + botão |
| Settings (listas vazias) | "Adicione categorias para organizar suas finanças" + botão |

### 5.2 Atalhos e Ações Rápidas

**Proposta:**
- **Quick Add**: Botão flutuante global para adicionar transação de qualquer tela
- **Swipe Actions** (mobile): Deslizar no card de transação para marcar como pago / excluir
- **Keyboard Shortcuts** (desktop): `N` = Nova transação, `F` = Abrir filtros, `D` = Dashboard
- **Duplicar transação**: Ação no card para criar uma cópia

### 5.3 Dark Mode

**Proposta:** Vuetify já suporta temas nativamente. Implementar toggle light/dark:
```javascript
const theme = useTheme()
theme.global.name.value = theme.global.current.value.dark ? 'light' : 'dark'
```
Persistir preferência no `localStorage`.

### 5.4 Melhorias na Tela de Cash Flow

```mermaid
graph LR
    subgraph Atual["Estado Atual"]
        A[Lista simples com accordion]
        B[Filtros no topo]
        C[FAB para adicionar]
    end

    subgraph Proposto["Estado Proposto"]
        D[Agrupamento por data ou categoria]
        E[Filtros em drawer lateral com chips ativos]
        F[Search bar com autocomplete]
        G[Subtotais por grupo]
        H[Infinite scroll ou paginação]
        I[Bulk actions - marcar múltiplos como pago]
    end

    Atual --> Proposto
```

**Detalhamento:**
- **Agrupamento visual**: Agrupar transações por data de vencimento, com subtotais por dia
- **Filtros como chips**: Mostrar filtros ativos como chips removíveis abaixo da barra de busca
- **Busca textual**: Search bar com autocomplete baseado em descrições, categorias
- **Ações em lote**: Selecionar múltiplas transações → Marcar como pagas / Excluir / Alterar categoria
- **Infinite scroll**: Substituir carregamento de até 20.000 registros por paginação ou scroll infinito

### 5.5 Melhorias no Dashboard

**Proposta:**
- **Período comparativo**: "Este mês vs mês anterior" com indicadores de variação (↑ ↓)
- **Widget de vencimentos próximos**: Lista das próximas 5 transações pendentes
- **Indicador de saúde financeira**: Score visual (ex: gauge chart) baseado em receita vs despesa vs orçamento
- **Cards customizáveis**: Permitir reorganizar/ocultar widgets do dashboard (drag & drop)

### 5.6 Melhorias no Orçamento

**Proposta:**
- **Barra de progresso visual**: Em cada categoria, mostrar barra colorida com % executado vs planejado
- **Alertas de estouro**: Highlight automático quando uma categoria ultrapassou o limite
- **Copiar orçamento**: Botão para copiar configuração de um mês anterior
- **Visualização em gráfico sunburst**: Classificação → Categoria → Subcategoria com proporções visuais

### 5.7 Onboarding Guiado

**Proposta:** Fluxo de primeiro uso:
1. Boas-vindas + criar primeiro centro de custo
2. Configurar categorias básicas (templates pré-definidos: "Pessoal", "Família", "Negócio")
3. Adicionar primeira transação
4. Tour interativo destacando as funcionalidades principais

---

## 6. Novas Funcionalidades

### 6.1 Transações Recorrentes

**Valor:** Evitar cadastro manual repetitivo de contas fixas (aluguel, salário, assinaturas).

**Implementação:**
- CRUD de templates recorrentes
- Job agendado (cron) que gera transações automáticas
- Possibilidade de editar antes de confirmar (gerar como "pendente")

### 6.2 Metas Financeiras

**Proposta:** Definir metas de economia ou de limite de gastos:

```sql
CREATE TABLE financial_goals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cost_center_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    target_amount DECIMAL(10,2) NOT NULL,
    current_amount DECIMAL(10,2) DEFAULT 0,
    deadline DATE NULL,
    type ENUM('savings', 'spending_limit') NOT NULL,
    category_id INT UNSIGNED NULL,
    is_completed BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

### 6.3 Notificações e Alertas

**Proposta:**
- **Vencimentos próximos**: Notificação quando uma transação pendente está prestes a vencer
- **Estouro de orçamento**: Alerta quando uma categoria atinge 80% e 100% do orçamento
- **Resumo semanal**: E-mail/push com resumo dos gastos da semana

### 6.4 Importação de Dados

**Proposta:**
- **CSV/OFX import**: Upload de extrato bancário com mapeamento automático via IA
- **Conciliação assistida**: Comparar importação com lançamentos existentes, sugerir matches

### 6.5 Evolução da IA

**Situação atual:** A IA sugere categorização baseada em descrição textual.

**Proposta de evolução:**
- **Aprendizado por histórico**: Usar transações passadas do próprio tenant como contexto
- **Detecção de anomalias**: "Este gasto está 300% acima da média desta categoria"
- **Insights automáticos**: "Seus gastos com alimentação aumentaram 25% este mês"
- **Chatbot financeiro**: Perguntas como "Quanto gastei com saúde nos últimos 3 meses?"

---

## 7. DevOps e Qualidade

### 7.1 Testes Automatizados

> [!CAUTION]
> O projeto possui **zero testes** implementados (apenas o setup do PHPUnit e Jest).

**Proposta de cobertura mínima:**

| Camada | Prioridade | Testes |
|--------|-----------|--------|
| Services (backend) | 🔴 Alta | Testes unitários para `TransactionService`, `BudgetService` |
| Middleware | 🔴 Alta | Testar `VerifyTenantHeader` com cenários de erro |
| Controllers | 🟡 Média | Feature tests para cada endpoint |
| Frontend stores | 🟡 Média | Testes dos stores Pinia |
| Componentes Vue | 🟢 Baixa | Testes de renderização dos componentes críticos |

### 7.2 Documentação da API (Swagger/OpenAPI)

**Proposta:** Implementar `L5-Swagger` ou `Scramble` para documentação automática:
- Já existe redirecionamento para `/api/documentation` na rota `web.php`
- Documentar todos os 40+ endpoints com schemas de request/response
- Facilita integração e onboarding de novos desenvolvedores

### 7.3 CI/CD Pipeline

**Proposta:**
```yaml
# .github/workflows/ci.yml
- lint (PHP CS Fixer + ESLint)
- test (PHPUnit + Jest)
- build (Vue build de produção)
- deploy (staging → produção)
```

### 7.4 Monitoramento

**Proposta:**
- **Laravel Telescope** (dev): Debug de queries, requests, jobs
- **Sentry** (produção): Rastreamento de erros em tempo real
- **Query logging**: Identificar N+1 queries e slow queries

---

## 8. Matriz de Priorização

| Proposta | Impacto | Esforço | Prioridade |
|----------|---------|---------|-----------|
| Form Requests | 🟢 Alto | 🟢 Baixo | ⭐⭐⭐⭐⭐ |
| API Resources | 🟢 Alto | 🟡 Médio | ⭐⭐⭐⭐ |
| Camada de Services (frontend) | 🟢 Alto | 🟢 Baixo | ⭐⭐⭐⭐⭐ |
| Índices no banco | 🟢 Alto | 🟢 Baixo | ⭐⭐⭐⭐⭐ |
| Rate Limiting | 🟢 Alto | 🟢 Baixo | ⭐⭐⭐⭐⭐ |
| Unique constraint em budgets | 🟡 Médio | 🟢 Baixo | ⭐⭐⭐⭐ |
| Empty States (UX) | 🟡 Médio | 🟢 Baixo | ⭐⭐⭐⭐ |
| Testes unitários (services) | 🟢 Alto | 🟡 Médio | ⭐⭐⭐⭐ |
| Tratamento de erros global | 🟢 Alto | 🟢 Baixo | ⭐⭐⭐⭐⭐ |
| Jobs assíncronos | 🟡 Médio | 🟡 Médio | ⭐⭐⭐ |
| Dark Mode | 🟡 Médio | 🟢 Baixo | ⭐⭐⭐ |
| Transações recorrentes | 🟢 Alto | 🔴 Alto | ⭐⭐⭐ |
| RBAC | 🟡 Médio | 🟡 Médio | ⭐⭐⭐ |
| Cache de referência | 🟡 Médio | 🟢 Baixo | ⭐⭐⭐⭐ |
| Swagger/OpenAPI | 🟡 Médio | 🟡 Médio | ⭐⭐⭐ |
| Paginação no Cash Flow | 🟢 Alto | 🟡 Médio | ⭐⭐⭐⭐ |
| PWA | 🟡 Médio | 🔴 Alto | ⭐⭐ |
| Metas financeiras | 🟢 Alto | 🔴 Alto | ⭐⭐ |
| Importação CSV/OFX | 🟢 Alto | 🔴 Alto | ⭐⭐ |

---

## 9. Roadmap Sugerido

```mermaid
gantt
    title Roadmap de Melhorias - Home Finance
    dateFormat YYYY-MM
    axisFormat %b %Y

    section Fase 1 - Fundação
    Form Requests                    :f1, 2026-09, 2w
    API Resources                    :f2, after f1, 2w
    Services Layer (frontend)        :f3, 2026-09, 1w
    Tratamento de erros global       :f4, after f3, 1w
    Índices no banco                 :f5, 2026-09, 3d
    Rate Limiting                    :f6, 2026-09, 2d
    Unique constraints               :f7, 2026-09, 1d

    section Fase 2 - Qualidade
    Testes unitários (services)      :q1, 2026-10, 3w
    Testes de feature (endpoints)    :q2, after q1, 2w
    Swagger / OpenAPI                :q3, 2026-10, 2w
    CI/CD Pipeline                   :q4, after q3, 1w
    Cache de referência              :q5, 2026-10, 1w

    section Fase 3 - UX
    Empty States                     :u1, 2026-11, 1w
    Dark Mode                        :u2, 2026-11, 1w
    Paginação Cash Flow              :u3, 2026-11, 2w
    Skeleton Screens                 :u4, after u3, 1w
    Melhorias Dashboard              :u5, 2026-11, 2w
    Onboarding                       :u6, after u5, 2w

    section Fase 4 - Features
    Transações recorrentes           :n1, 2026-12, 3w
    Jobs assíncronos                 :n2, 2026-12, 2w
    RBAC                             :n3, after n2, 2w
    Evolução IA                      :n4, 2027-01, 3w

    section Fase 5 - Expansão
    Metas financeiras                :e1, 2027-02, 3w
    Importação CSV/OFX               :e2, after e1, 3w
    PWA                              :e3, 2027-03, 4w
    Notificações                     :e4, after e3, 2w
```

### Resumo por Fase

| Fase | Foco | Prazo Estimado | Impacto |
|------|------|---------------|---------|
| **Fase 1** | Fundação técnica (validações, resources, segurança) | ~1 mês | Código mais limpo, seguro e manutenível |
| **Fase 2** | Qualidade e confiabilidade (testes, docs, CI/CD) | ~1.5 meses | Confiança para evoluir sem quebrar |
| **Fase 3** | Experiência do usuário (UX polish) | ~1.5 meses | App mais profissional e agradável |
| **Fase 4** | Funcionalidades de valor (recorrências, IA, RBAC) | ~2 meses | Produtividade do usuário |
| **Fase 5** | Expansão (metas, importação, PWA) | ~3 meses | Diferenciação e completude |
