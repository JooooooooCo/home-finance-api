# Visão Geral e Arquitetura — Backend (`home-finance-api`)

Este documento apresenta a arquitetura de software, as dependências, os padrões de projeto e o contrato base de respostas e erros da **Home Finance API**.

## Sumário

- [1. Stack Tecnológica e Dependências](#1-stack-tecnológica-e-dependências)
- [2. Estrutura de Diretórios](#2-estrutura-de-diretórios)
- [3. Arquitetura em Camadas](#3-arquitetura-em-camadas)
- [4. Injeção de Dependência e Service Providers](#4-injeção-de-dependência-e-service-providers)
- [5. Enums, Helpers e Exportadores](#5-enums-helpers-e-exportadores)
- [6. Contrato Padrão de Resposta e Tratamento de Erros](#6-contrato-padrão-de-resposta-e-tratamento-de-erros)

---

## 1. Stack Tecnológica e Dependências

### Runtime PHP
Embora `composer.json` declare `"php": "^7.3|^8.0"`, o código utiliza recursos nativos do **PHP >= 8.1** (*Backed Enums*, *Union Types* e *Nullsafe Operator* `?->`), executando oficialmente em **`php:8.2-apache`** no container Docker.

### Dependências Principais (`composer.lock`)

| Pacote | Versão Instalada | Função no Sistema |
| :--- | :--- | :--- |
| `laravel/framework` | `v8.83.27` | Núcleo MVC/REST, Eloquent ORM, Migrations, Validation e CLI Artisan. |
| `laravel/passport` | `v10.4.2` | Servidor OAuth2 e emissão de *Personal Access Tokens* para o guard `api`. |
| `guzzlehttp/guzzle` | `7.7.1` | Cliente HTTP utilizado para consumir a API do **OpenRouter** (`ai-suggest`). |
| `maatwebsite/excel` | `3.1.64` | Geração e stream de planilhas `.xlsx` (`TransactionExport`). |
| `doctrine/dbal` | `3.8.4` | Suporte a renomeação e alteração de colunas em migrations. |
| `fruitcake/laravel-cors` | `v2.2.0` | Middleware global de CORS (`HandleCors`) habilitado para `api/*`. |
| `phpunit/phpunit` | `9.6.9` | Execução de testes automatizados (`Feature` e `Unit`). |
| `barryvdh/laravel-ide-helper` | `v2.13.0` | Geração de metadados de autocompletar (`_ide_helper.php`). |

---

## 2. Estrutura de Diretórios

```text
home-finance-api/
├── .github/workflows/
│   └── deploy.yml                  # Deploy automatizado via SSH na VM Oracle
├── app/
│   ├── Console/Commands/
│   │   └── GenerateNotificationTokenCommand.php # Comando php artisan user:notification-token
│   ├── Enums/
│   │   ├── PaymentStatus.php       # Enum string: 'paid' | 'pending'
│   │   └── TransactionType.php     # Enum string: 'income' | 'expense'
│   ├── Exceptions/
│   │   ├── Handler.php             # Handler de exceções do Laravel
│   │   └── InvalidCostCenterException.php # Exceção HTTP 400 para falhas de X-Tenant-ID
│   ├── Exports/
│   │   └── TransactionExport.php   # Exportador Maatwebsite Excel (22 colunas)
│   ├── Helpers/
│   │   └── dateHelper.php          # Cálculo de início e fim de mês (YYYY-MM-DD)
│   ├── Http/
│   │   ├── Controllers/            # Controllers organizados por domínio (Budget, CashFlow, Settings)
│   │   ├── Kernel.php              # Registro de middlewares globais e aliases de rota
│   │   └── Middleware/             # VerifyTenantHeader, AuthorizeNotificationToken, Authenticate...
│   ├── Models/                     # 14 Models Eloquent de domínio
│   ├── Providers/                  # Bindings de repositórios, Passport e Rate Limiting
│   ├── Repositories/               # Camada de persistência e queries complexas (+ Interfacies/)
│   ├── Scopes/
│   │   └── TenantScope.php         # Global Scope WHERE cost_center_id = tenant_id
│   ├── Services/                   # Regras de negócio, cálculos financeiros e integração IA
│   └── Traits/
│       ├── TenantAttributeTrait.php # Preenchimento e proteção automática de cost_center_id
│       └── TenantScoped.php         # Registro automático do TenantScope no boot do Model
├── bruno/                          # Coleção de requisições da API para o cliente Bruno (44 rotas)
├── config/                         # Configurações de auth, cors, database, etc.
├── database/
│   ├── factories/
│   ├── migrations/                 # Histórico completo de evolução do schema (2014 a 2026)
│   └── seeders/
├── docs/                           # Documentação técnica do backend
├── public/swagger-ui/              # Interface Swagger estática legada
├── routes/
│   ├── api.php                     # Rotas principais (Auth, CostCenter e includes de módulos)
│   └── api/
│       ├── budget.php              # Rotas de Orçamento e Resultados
│       ├── cashflow.php            # Rotas de Transações e Notificações
│       └── settings.php            # Rotas de Cadastros Auxiliares e Mapeamentos
├── tests/                          # Testes Feature e Unit (PHPUnit)
├── Dockerfile                      # Imagem PHP 8.2 + extensões pdo_mysql, gd, zip + Composer
├── docker-compose.yml              # Containers home_finance_api (8080) e home_finance_db (MySQL 3306)
└── start.sh                        # Script de inicialização do container da API
```

---

## 3. Arquitetura em Camadas

O backend adota uma arquitetura em camadas para desacoplar o transporte HTTP das regras de negócio e consultas SQL, apresentando três níveis de implementação conforme a complexidade do domínio:

```mermaid
flowchart LR
    Req["HTTP Request"] --> MW["Middlewares<br/>(auth:api / VerifyTenantHeader /<br/>AuthorizeNotificationToken)"]
    MW --> Ctrl["Controllers<br/>(Validação + Envelope JSON)"]
    Ctrl --> Svc["Services<br/>(Regras de Negócio, Saldos, IA)"]
    Svc --> Repo["Repositories<br/>(Queries Eloquent / Agregações)"]
    Repo --> Model["Eloquent Models<br/>(TenantScope + Casts)"]
    Ctrl -. "Domínios diretos<br/>(Auth / Notifications)" .-> Model
```

### Divisão por Módulo

1. **Camada Completa com Contratos (`Controller -> Service -> RepositoryInterface -> Repository -> Model`)**:
   - `CostCenter`, `PaymentType`, `Classification`, `Category`, `SubCategory` e `Transaction`.
2. **Camada de Serviço com Repositórios Concretos (`Controller -> Service -> Concrete Repository -> Model`)**:
   - `Budget` e `BudgetResults` (`BudgetService` e `BudgetResultsService` orquestram múltiplos repositórios hierárquicos: `BudgetRepository`, `BudgetClassificationRepository`, `BudgetCategoryRepository`, `BudgetSubCategoryRepository`).
3. **Camada Direta (`Controller -> Model`)**:
   - `UserAuthController`, `CashFlow\NotificationController` e `Settings\NotificationAppMappingController` operam diretamente sobre os Models Eloquent por tratarem fluxos concisos de autenticação e CRUD/ingestão.

---

## 4. Injeção de Dependência e Service Providers

- **`AppServiceProvider` (`app/Providers/AppServiceProvider.php`)**:
  Registra os bindings no container IoC do Laravel (observando a grafia histórica do diretório `Interfacies`):
  - `CostCenterRepositoryInterface` -> `CostCenterRepository`
  - `PaymentTypeRepositoryInterface` -> `PaymentTypeRepository`
  - `ClassificationRepositoryInterface` -> `ClassificationRepository`
  - `CategoryRepositoryInterface` -> `CategoryRepository`
  - `SubCategoryRepositoryInterface` -> `SubCategoryRepository`
  - `TransactionRepositoryInterface` -> `TransactionRepository`
- **`AuthServiceProvider` (`app/Providers/AuthServiceProvider.php`)**:
  Inicializa as rotas e chaves OAuth2 via `Passport::routes()`.
- **`RouteServiceProvider` (`app/Providers/RouteServiceProvider.php`)**:
  Configura o *Rate Limiter* `api` em **60 requisições por minuto** (por `user->id` ou `ip`) e aplica o prefixo `/api` a `routes/api.php`.

---

## 5. Enums, Helpers e Exportadores

### Backed Enums (`app/Enums/`)
- **`PaymentStatus`**:
  - `PaymentStatus::PAID = 'paid'`
  - `PaymentStatus::PENDING = 'pending'`
- **`TransactionType`**:
  - `TransactionType::INCOME = 'income'`
  - `TransactionType::EXPENSE = 'expense'`

### Helper de Datas (`app/Helpers/dateHelper.php`)
- `dateHelper::getMonthInitialEndDate(int $year, int $month)`: Retorna `['startDate' => 'YYYY-MM-01', 'endDate' => 'YYYY-MM-t']`, utilizado na apuração mensal de orçamento (`BudgetResultsService`).

### Exportador Excel (`app/Exports/TransactionExport.php`)
- Implementa `FromArray` e `WithHeadings` do pacote `Maatwebsite\Excel`, gerando dinamicamente os cabeçalhos a partir das chaves mapeadas por `TransactionService::mapTransactionsToExport()` (22 colunas em português).

---

## 6. Contrato Padrão de Resposta e Tratamento de Erros

A classe base `App\Http\Controllers\Controller` padroniza o envelope JSON consumido pelo frontend:

### Resposta de Sucesso (`sendResponse`, HTTP `200`)
```json
{
  "error": false,
  "message": "Success",
  "data": { ... }
}
```

### Respostas de Erro
Dependendo da origem da falha, a API retorna um dos seguintes formatos:

| Cenário | Status HTTP | Formato de Retorno |
| :--- | :---: | :--- |
| **Erro explícito de Controller (`sendError`)** | `404` / `422` | `{ "error": true, "message": "...", "data": { ... } }` |
| **Cabeçalho `X-Tenant-ID` ausente ou inválido (`InvalidCostCenterException`)** | `400` | `{ "error": true, "message": "Valid 'X-Tenant-ID' (CostCenter Id) header is required" }` |
| **Token ausente ou inválido (`auth:api` / `AuthorizeNotificationToken`)** | `401` | `{ "message": "Unauthenticated." }` ou `{ "error": true, "message": "..." }` |
| **Validação `$request->validate()` nativa** | `422` | `{ "message": "The given data was invalid.", "errors": { ... } }` |
| **Registro não encontrado (`findOrFail`)** | `404` | `{ "message": "No query results for model [...] <id>" }` |
| **Regra de negócio lançada via `\Exception` nos Services** | `500`* | `{ "message": "<mensagem da regra>" }` (quando `APP_DEBUG=true`) |

*\*Nota técnica: Como `TransactionService`, `BudgetService` e `SubCategoryService` lançam `\Exception` padrão do PHP (que não implementa `HttpExceptionInterface`), o `Handler` padrão do Laravel converte a resposta para HTTP `500`.*
