# Autenticação, Autorização e Multi-Tenancy — Backend

Este documento detalha os dois mecanismos de autenticação suportados pela API e a arquitetura de isolamento Multi-Tenant baseada em Centros de Custo (`CostCenter`).

## Sumário

- [1. Visão Geral de Segurança](#1-visão-geral-de-segurança)
- [2. Autenticação OAuth2 com Laravel Passport (`auth:api`)](#2-autenticação-oauth2-com-laravel-passport-authapi)
- [3. Autenticação de Notificações Mobile (`auth.notification_token`)](#3-autenticação-de-notificações-mobile-authnotification_token)
- [4. Arquitetura Multi-Tenant por Centro de Custo](#4-arquitetura-multi-tenant-por-centro-de-custo)
- [5. Matriz de Escopo Multi-Tenant dos Models](#5-matriz-de-escopo-multi-tenant-dos-models)

---

## 1. Visão Geral de Segurança

A **Home Finance API** separa claramente **identidade do usuário** (`User`) de **espaço de dados financeiros** (`CostCenter` / Tenant):

- Um mesmo usuário pode pertencer a múltiplos Centros de Custo (ex.: *Finanças Pessoais*, *Casa*, *Empresa*), e um Centro de Custo pode ser compartilhado entre múltiplos usuários (relação `N:N` via `cost_center_user`).
- As requisições da SPA Web autenticam-se via **Laravel Passport** (`Authorization: Bearer <accessToken>`) e informam o contexto ativo no header **`X-Tenant-ID`**.
- As requisições em segundo plano vindas do aplicativo Android (*Notify Redirect*) utilizam um **Token Estático de Notificação** de longa duração (`users.notification_token`), dispensando renovação interativa de sessão e resolvendo o tenant automaticamente.

---

## 2. Autenticação OAuth2 com Laravel Passport (`auth:api`)

Configurada em `config/auth.php` (`'api' => ['driver' => 'passport', 'provider' => 'users']`):

1. **Emissão do Token**: Nos endpoints `POST /api/user/register` e `POST /api/user/login`, o backend valida as credenciais e emite um *Personal Access Token*:
   ```php
   $token = $user->createToken('API Token')->accessToken;
   ```
2. **Uso nas Requisições**: Todas as rotas protegidas por `auth:api` exigem o cabeçalho:
   ```http
   Authorization: Bearer <accessToken>
   ```
3. **Revogação**: `POST /api/user/logout` invalida imediatamente o token em uso via `$request->user()->token()->revoke()`.

> [!IMPORTANT]
> Para que a emissão de tokens funcione em um novo ambiente, as chaves RSA (`storage/oauth-private.key` e `storage/oauth-public.key`) e o *Personal Access Client* do Passport devem existir no banco (`php artisan passport:install`). No ambiente Docker, o `start.sh` executa esse passo automaticamente.

---

## 3. Autenticação de Notificações Mobile (`auth.notification_token`)

O endpoint `POST /api/cashflow/notifications` é protegido pelo middleware customizado `App\Http\Middleware\AuthorizeNotificationToken` (registrado em `app/Http/Kernel.php` como `auth.notification_token`).

```mermaid
sequenceDiagram
    participant App as App Android (Notify Redirect)
    participant MW as AuthorizeNotificationToken
    participant DB as MySQL (users / oauth)
    participant Ctrl as NotificationController

    App->>MW: POST /api/cashflow/notifications<br/>Authorization: Bearer <token>
    MW->>MW: Extrai Bearer Token (ou X-User-Token / X-Api-Key)
    alt Token ausente
        MW-->>App: HTTP 401 (Missing Bearer authorization token)
    else Token presente
        MW->>DB: Busca User::where('notification_token', $token)
        alt Não achou em notification_token
            MW->>DB: Fallback: verifica auth('api')->user() (Passport)
        end
        alt Usuário inválido
            MW-->>App: HTTP 401 (Invalid notification authentication token)
        else Usuário autenticado
            MW->>MW: Resolve tenant_id:<br/>X-Tenant-ID ?? current_cost_center_id ?? 1º CostCenter do usuário
            MW->>Ctrl: Auth::setUser($user) com $user->tenant_id preenchido
            Ctrl-->>App: HTTP 200 (Notification recorded)
        end
    end
```

### Gerenciamento do `notification_token`
O token possui 60 caracteres aleatórios (`Str::random(60)`) e pode ser obtido ou rotacionado de três formas:
1. **Via API (Leitura / Geração inicial)**: `GET /api/user/notification-token` (gera caso ainda seja `null`).
2. **Via API (Rotação forçada)**: `POST /api/user/notification-token` (invalida o anterior e gera um novo).
3. **Via CLI Artisan**:
   ```bash
   # Exibe o token atual (ou gera se não existir)
   php artisan user:notification-token usuario@exemplo.com

   # Força a geração de um novo token
   php artisan user:notification-token usuario@exemplo.com --generate
   ```

---

## 4. Arquitetura Multi-Tenant por Centro de Custo

O isolamento multi-tenant utiliza estratégia **Single-Database com Coluna Discriminadora (`cost_center_id`)**, garantida em três camadas complementares:

```mermaid
flowchart TD
    Req["Requisição Autenticada<br/>Header: X-Tenant-ID: 5"] --> Verify["Middleware VerifyTenantHeader"]
    Verify --> CheckInt{"X-Tenant-ID é inteiro > 0?"}
    CheckInt -- Não --> Err400A["HTTP 400 InvalidCostCenterException<br/>'Valid X-Tenant-ID header is required'"]
    CheckInt -- Sim --> CheckBelongs{"CostCenter #5 pertence a<br/>Auth::user()->costCenters()?"}
    CheckBelongs -- Não --> Err400B["HTTP 400 InvalidCostCenterException<br/>'Cost center does not belong to user'"]
    CheckBelongs -- Sim --> Inject["Define Auth::user()->tenant_id = 5"]
    Inject --> Scope["Leituras/Updates/Deletes:<br/>TenantScope adiciona WHERE cost_center_id = 5"]
    Inject --> Attr["Criações (INSERT):<br/>TenantAttributeTrait força model->cost_center_id = 5<br/>e bloqueia alteração de cost_center_id no UPDATE"]
```

### Componentes do Isolamento

1. **`VerifyTenantHeader` (`app/Http/Middleware/VerifyTenantHeader.php` — alias `verify.tenant.header`)**:
   - Valida a presença e o formato numérico positivo do cabeçalho `X-Tenant-ID`.
   - Verifica no banco se o `CostCenter` informado está vinculado ao usuário autenticado na tabela `cost_center_user`.
   - Em caso de violação, lança `InvalidCostCenterException` retornando **HTTP 400**.
   - Em caso de sucesso, anexa dinamicamente `$user->tenant_id = $tenantId` na instância do usuário autenticado durante o ciclo de vida da requisição.

2. **`TenantScoped` + `TenantScope` (`app/Traits/TenantScoped.php` e `app/Scopes/TenantScope.php`)**:
   - Registra um *Global Scope* Eloquent que intercepta automaticamente qualquer consulta do Model e aplica `WHERE cost_center_id = Auth::user()->tenant_id`.
   - Impede vazamento de dados entre Centros de Custo em listagens, buscas por ID (`findOrFail`), edições e exclusões.

3. **`TenantAttributeTrait` (`app/Traits/TenantAttributeTrait.php`)**:
   - **Evento `creating`**: Preenche automaticamente `$model->cost_center_id = Auth::user()->tenant_id` antes de persistir no banco, ignorando qualquer tentativa de injeção de outro `cost_center_id` no payload.
   - **Evento `updating`**: Lança exceção caso haja tentativa de modificar `cost_center_id` (`isDirty('cost_center_id')`).

---

## 5. Matriz de Escopo Multi-Tenant dos Models

| Model | Usa `TenantScoped` + `TenantAttributeTrait`? | Estratégia de Isolamento |
| :--- | :---: | :--- |
| `User` | Não | Entidade global de identidade. |
| `CostCenter` | Não | Filtrado em `CostCenterRepository` via `whereHas('users', ...)` com `Auth::id()`. |
| `CostCenterUser` | Não | Tabela pivô de associação `users <-> cost_centers`. |
| `CashFlowNotification` | Não | Filtrado explicitamente por `user_id` (e `cost_center_id` na listagem) em `NotificationController`. |
| `Classification` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `Category` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `SubCategory` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `PaymentType` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `NotificationAppMapping` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`); usa `withoutGlobalScopes()` apenas na ingestão Android filtrando manualmente por `cost_center_id`. |
| `Transaction` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `Budget` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `BudgetClassification` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `BudgetCategory` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
| `BudgetSubCategory` | **Sim** | Automático por `cost_center_id` (`X-Tenant-ID`). |
