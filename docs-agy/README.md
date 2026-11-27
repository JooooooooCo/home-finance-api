# Documentação Geral do Ecossistema — Home Finance

Bem-vindo ao portal central de documentação do projeto **Home Finance**, uma plataforma completa, multi-tenant e assistida por Inteligência Artificial para gestão financeira pessoal, familiar e de pequenos negócios.

---

## Estrutura de Repositórios no Workspace (`home-finance-full`)

O ecossistema está dividido em dois repositórios Git independentes que operam de forma integrada:

| Repositório | Caminho | Stack Principal | Papel no Sistema |
| :--- | :--- | :--- | :--- |
| **`home-finance`** *(Frontend)* | [`../home-finance`](../home-finance/) | Vue.js 3.5, Vuetify 3.7, Pinia, ECharts, WebDataRocks | Interface SPA responsiva (Desktop e Mobile) para lançamento, orçamento, notificações e analytics. |
| **`home-finance-api`** *(Backend)* | [`../home-finance-api`](../home-finance-api/) | PHP 8.2, Laravel 8.83, Passport OAuth2, MySQL | API RESTful multi-tenant, motor financeiro/orçamentário, integração OpenRouter (IA) e webhook Android. |

---

## Índice Completo da Documentação

### 1. Visão Integrada Full-Stack (`docs/`)
- **[Arquitetura Integrada do Ecossistema](./architecture.md)** — Diagrama macro de componentes, autenticação dupla, isolamento Multi-Tenant (`X-Tenant-ID`) e fluxos ponta a ponta entre Mobile, Web, API, Banco e IA.
- **[Guia Full-Stack de Execução Local e Deploy](./getting-started.md)** — Passo a passo unificado para subir Banco de Dados, Backend e Frontend via Docker, criar o primeiro usuário/centro de custo e entender o deploy em produção.

### 2. Documentação do Frontend (`home-finance/docs/`)
- **[Índice do Frontend](../home-finance/docs/README.md)**
- **[Visão Geral e Arquitetura Frontend](../home-finance/docs/overview.md)** — Stack, diretórios, cliente HTTP (`axios.helper.js`), composables e enums.
- **[Roteamento, Navegação e Estado](../home-finance/docs/routing-and-state.md)** — Rotas, Navigation Guards, `NavBar`, Pinia Stores e persistência `localStorage` / `sessionStorage`.
- **[Telas (Views) e Fluxos Funcionais](../home-finance/docs/views-and-flows.md)** — Detalhamento das 12 páginas, Wizard de IA, Central de Notificações, Orçamento e Pivot Table.
- **[Catálogo de Componentes e Regras Client-Side](../home-finance/docs/components.md)** — Referência de todos os componentes, cálculo de parcelas, regra de corte de cartão e pontos de atenção.
- **[Ambiente, Build, Testes e CI/CD Frontend](../home-finance/docs/deployment-and-dev.md)** — Setup Vue CLI, Docker (`:8085`) e deploy Apache na VM Oracle.

### 3. Documentação do Backend (`home-finance-api/docs/`)
- **[Índice do Backend](../home-finance-api/docs/README.md)**
- **[Visão Geral e Arquitetura Backend](../home-finance-api/docs/overview.md)** — Camadas (`Controller -> Service -> Repository -> Model`), Providers, Enums e contrato de respostas/erros.
- **[Autenticação e Multi-Tenancy](../home-finance-api/docs/auth-and-multitenancy.md)** — OAuth2 (Passport), Token Android (`AuthorizeNotificationToken`) e isolamento `TenantScope` / `VerifyTenantHeader`.
- **[Modelo de Dados e Banco de Dados](../home-finance-api/docs/database-schema.md)** — Diagrama ER (`erDiagram`) e dicionário completo das 14 tabelas de domínio.
- **[Referência Completa de Endpoints REST](../home-finance-api/docs/api-reference.md)** — Catálogo detalhado de todos os **56 endpoints** da API.
- **[Regras de Negócio e Serviços](../home-finance-api/docs/business-rules.md)** — Fórmulas de saldos, projeções `-6/+6` meses, IA via OpenRouter, auto-mapeamento de apps e herança temporal de orçamento.
- **[Ambiente, Deploy, Bruno/Swagger e Testes](../home-finance-api/docs/deployment-and-testing.md)** — Setup Docker (`:8080` + MySQL `:3306`), Artisan CLI, coleção Bruno, PHPUnit e CI/CD.

---

## Principais Capacidades da Plataforma

1. **Multi-Tenancy por Centros de Custo**: Separação estrita de contas (ex.: *Casa*, *Pessoal*, *Empresa*) sob um único login, com troca instantânea de contexto.
2. **Controle Completo de Fluxo de Caixa**: Receitas e despesas, compras parceladas em lote com ajuste automático de centavos, corte automático de cartão de crédito, conciliação e exportação `.xlsx`.
3. **Lançamento Inteligente via IA**: Interpretação de texto livre em português (via LLM no OpenRouter) que sugere automaticamente valor, parcelas, descrição padronizada e árvore de categorias do centro de custo ativo.
4. **Automação Mobile (Android Push Interceptor)**: Recebimento em tempo real de notificações de aplicativos bancários (*Nubank*, *Inter*, *Itaú*, etc.), vinculação automática ao modo de pagamento e fila de conversão assistida.
5. **Orçamento Hierárquico em 3 Níveis**: Planejamento percentual em cascata (*Classificação -> Categoria -> Subcategoria*) com herança automática para meses futuros e acompanhamento semafórico no Dashboard.
6. **Analytics & BI Self-Service**: Dashboard executivo com gráficos ECharts e Tabela Dinâmica OLAP interativa (WebDataRocks).
