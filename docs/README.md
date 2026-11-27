# Documentação do Backend — Home Finance API (`home-finance-api`)

Bem-vindo à documentação técnica oficial do **Home Finance API**, o backend RESTful multi-tenant desenvolvido em **PHP 8.2 / Laravel 8** responsável pelas regras financeiras, persistência relacional, integração com Inteligência Artificial (OpenRouter) e recepção de notificações push Android.

---

## Mapa da Documentação

| Documento | Descrição |
| :--- | :--- |
| **[Visão Geral e Arquitetura](./overview.md)** | Stack tecnológica, dependências exatas, organização de diretórios, camadas (`Controller -> Service -> Repository -> Model`), envelope de respostas e tratamento de exceções. |
| **[Autenticação e Multi-Tenancy](./auth-and-multitenancy.md)** | OAuth2 com Laravel Passport, Token de Integração Android (`AuthorizeNotificationToken`) e isolamento lógico por Centro de Custo (`X-Tenant-ID`, `TenantScope`). |
| **[Modelo de Dados e Banco de Dados](./database-schema.md)** | Diagrama Entidade-Relacionamento (`erDiagram`), histórico evolutivo das migrations e dicionário completo das 14 tabelas de domínio. |
| **[Referência Completa de Endpoints REST](./api-reference.md)** | Catálogo completo dos **56 endpoints** (`Auth`, `Cost Center`, `Settings`, `CashFlow`, `Notifications` e `Budget`), parâmetros, validações e exemplos JSON. |
| **[Regras de Negócio e Serviços](./business-rules.md)** | Fórmulas de saldos e projeções, motor de orçamento com herança temporal, sugestão via IA (OpenRouter), auto-mapeamento de notificações e exportação Excel. |
| **[Ambiente, Deploy, Bruno/Swagger e Testes](./deployment-and-testing.md)** | Configuração Docker Compose (API + MySQL), variáveis `.env`, comando Artisan, coleção Bruno, Swagger e suíte PHPUnit + CI/CD. |

> [!TIP]
> Caso esteja trabalhando no workspace completo (`home-finance-full`), consulte também a **[Documentação Integrada do Ecossistema](../../docs/README.md)** e a **[Documentação do Frontend (`home-finance`)](../../home-finance/docs/README.md)**.

---

## Resumo Rápido da API

- **Runtime & Framework**: PHP `8.2` + Laravel `8.83.27`
- **Banco de Dados**: MySQL (`home_finance`)
- **Autenticação**: Laravel Passport `10.4.2` (`Bearer Token`) + Token dedicado para app móvel (`notification_token`)
- **Isolamento Multi-Tenant**: Single-database com escopo global por `cost_center_id` via cabeçalho `X-Tenant-ID`
- **Integrações**: OpenRouter Chat Completions API (`guzzlehttp/guzzle`) e exportação `.xlsx` (`maatwebsite/excel`)
- **Porta Local Padrão (Docker)**: `http://127.0.0.1:8080/api`
- **Rate Limit**: `60 requisições/minuto` por usuário autenticado ou IP.
