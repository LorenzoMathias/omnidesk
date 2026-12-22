# OmniDesk — Arquitetura e Diretrizes do Projeto

Ecossistema de Help Desk Corporativo, Base de Conhecimento e Assistente de IA, projetado para demonstrar padrões reais de produção em arquitetura distribuída, segurança, performance de banco de dados e observabilidade.

---

## Estrutura do Monorepo

```text
omnidesk/
├── backend/              # API REST + SSO (Laravel + Passport)
├── frontend/             # Portal do Usuário e Admin (Nuxt 3)
├── workers/
│   ├── node-notifier/    # Consumidor Kafka (notificações em tempo real)
│   ├── python-rag/       # Consumidor Kafka + Serviço de IA / RAG
│   └── php-audit/        # Consumidor Kafka (logs de auditoria)
├── infra/
│   ├── nginx/            # Proxy reverso
│   ├── pgbouncer/        # Connection pooling
│   ├── debezium/         # Configurações de conectores CDC
│   └── otel/             # OpenTelemetry Collector + Grafana/Jaeger
├── .gitlab-ci.yml        # Pipeline CI/CD com build, push, deploy e rollback por tag
├── docker-compose.yml
└── ARCHITECTURE.md
```

---

## Regras Fixas para Desenvolvimento (Guardrails)

1. **Docker-first:** Todos os serviços devem subir via `docker compose`. Evitar dependências instaladas diretamente no host.
2. **PostgreSQL + PgBouncer:** O Laravel deve se conectar ao PostgreSQL **sempre via PgBouncer** em modo `transaction` (`PDO::ATTR_EMULATE_PREPARES => true` configurado no `config/database.php`).
3. **Banco de Dados:** Nunca rodar `migrate:fresh` sem confirmação explícita. Priorizar migrations incrementais e índices planejados.
4. **Contrato da API:** Toda rota nova ou alterada no Laravel deve refletir automaticamente na documentação OpenAPI.
5. **Idempotência obrigatória:** Todos os consumidores Kafka (PHP, Node e Python) devem rastrear `event_id` processados para evitar efeitos duplicados em reprocessamentos.
6. **Commits por etapa:** Não misturar código de fases diferentes no mesmo bloco de alterações.

---

## Roadmap por Fases

### Fase 1 — Core API, SSO e Frontend (ATUAL)
- **Infra:** Docker Compose com PostgreSQL 16, PgBouncer (`transaction` mode), PHP-FPM/Laravel, Nginx e Nuxt 3.
- **Autenticação (SSO):** Laravel Passport customizado com:
  - OAuth 2.1 (Authorization Code + PKCE).
  - OpenID Connect (`/.well-known/openid-configuration` e `/userinfo`).
  - Tokens JWT com rotação de refresh token (invalidação do token anterior).
  - Logout em outros dispositivos (revogação seletiva de sessões/tokens).
- **Domínio:** CRUD de Chamados (Tickets), Artigos da Base de Conhecimento e Documentação OpenAPI.
- **Frontend:** Nuxt 3 com fluxo completo de login SSO (PKCE), gestão de sessões ativas e interface de chamados.

### Fase 2 — Mensageria e CDC (Event-Driven)
- **Infra:** Apache Kafka + Debezium (PostgreSQL CDC lendo WAL da tabela de chamados e base de conhecimento).
- **Consumidores idempotentes:**
  - `workers/node-notifier`: Escuta criação/atualização de chamados e dispara notificações.
  - `workers/python-rag`: Escuta alterações na base de conhecimento e atualiza embeddings vetoriais.
  - `workers/php-audit`: Grava trilha de auditoria imutável das alterações.

### Fase 3 — Assistente de IA e Abstração de LLMs
- **Abstração de Provedores:** Interface única (padrão Adapter) suportando OpenAI, Anthropic e Gemini, permitindo troca por variável de ambiente ou por rota.
- **RAG:** Chat de suporte consultando a base de conhecimento vetorizada, com acesso somente leitura ao contexto de código/regras para sugerir resoluções e apontar inconsistências entre chamados.
- **FinOps e Performance:** Implementação de prompt caching e registro de tokens/custo por requisição no PostgreSQL.

### Fase 4 — Tuning de Banco, CI/CD e Observabilidade
- **PostgreSQL Tuning:** Script de seed para alto volume (500k+ registros), queries analíticas com CTEs, criação de índices compostos/parciais e documentação de antes/depois via `EXPLAIN ANALYZE`.
- **CI/CD:** Pipeline `.gitlab-ci.yml` com build/push de imagens Docker versionadas por tag semântica e job de rollback por tag.
- **Observabilidade:** OpenTelemetry Collector self-hosted coletando traces distribuídos entre Nuxt, Laravel, Kafka e serviço de IA.
