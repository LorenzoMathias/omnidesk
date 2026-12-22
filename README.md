# OmniDesk

Ecossistema de **Help Desk Corporativo, Base de Conhecimento e Assistente de IA**, construído em arquitetura monorepo Docker-first para demonstrar padrões reais de produção em segurança de identidade (SSO OAuth 2.1 + OpenID Connect), pooling transacional de banco de dados, mensageria CDC e observabilidade distribuída.

Consulte [ARCHITECTURE.md](./ARCHITECTURE.md) para as diretrizes e guardrails completos do projeto.

---

## Stack Principal (Fase 1)

- **Infraestrutura:** Docker e Docker Compose (`postgres`, `pgbouncer`, `backend`, `nginx`, `frontend`)
- **Banco de Dados & Pooling:** PostgreSQL 16 + PgBouncer em modo `transaction` (Laravel configurado com `PDO::ATTR_EMULATE_PREPARES => true` e `PDO::ATTR_PERSISTENT => false`)
- **Backend & SSO:** Laravel 13 (PHP 8.4-FPM) + Nginx + Laravel Passport customizado:
  - OAuth 2.1 estrito (Authorization Code + PKCE `S256` obrigatório, `state` obrigatório, grants legados desabilitados)
  - OpenID Connect (`/.well-known/openid-configuration`, `/.well-known/jwks.json`, `/userinfo`, `id_token` assinado com RS256 e RP-Initiated Logout)
  - Rotação de Refresh Token com detecção de reuso por família (`family_id`, RFC 9700)
  - Controle de sessões por dispositivo e **logout em outros dispositivos** com revogação imediata
  - Enforcement de scopes OAuth 2.1 (`tickets:read`, `tickets:write`, `kb:read`, `kb:write`, `sessions:manage`) e Policies por perfil (`user`, `agent`, `admin`)
- **Documentação da API:** OpenAPI 3.1 automática via Dedoc Scramble (`/docs/api` e `/docs/api.json`)
- **Frontend:** Nuxt 3 + TypeScript + Tailwind CSS (cliente público PKCE via Web Crypto API, renovação automática de token com *single-flight lock*, telas de Chamados, Base de Conhecimento e Sessões Ativas)

---

## Roadmap

### Fase 1 — Core API, SSO e Frontend (Concluída)
- [x] **Etapa 1 — Infraestrutura Docker, PostgreSQL 16, PgBouncer (`transaction` mode) e setup Laravel 13** (geração automática das chaves RSA-2048 do Passport fora do Git)
- [x] **Etapa 2 — SSO (OAuth 2.1 PKCE + OIDC + Rotação de Refresh Token + Sessões), CRUD de Chamados/KB e OpenAPI 3.1**
- [x] **Etapa 3 — Frontend Nuxt 3** (login SSO PKCE, renovação automática com *single-flight lock*, Chamados, Base de Conhecimento e Gerenciamento de Sessões Ativas)
- [x] **Auditoria AppSec & Hardening** — suíte de testes adversariais (`SecurityAuditTest`) validada com **25 testes / 372 asserções passando** (CWE-601 Open Redirect, CWE-863 Scope Enforcement, CWE-200 vazamento de contagem de notas internas, conformidade OIDC `/userinfo` e rate limiting em `/login`)

### Fase 2 — Mensageria e CDC (Event-Driven)
- [ ] Apache Kafka + Debezium (PostgreSQL CDC via WAL)
- [ ] Consumidores idempotentes (`workers/node-notifier`, `workers/python-rag`, `workers/php-audit`)

### Fase 3 — Assistente de IA e Abstração de LLMs
- [ ] Camada Adapter multi-provedor (OpenAI, Anthropic e Gemini)
- [ ] RAG sobre a Base de Conhecimento vetorizada + FinOps (prompt caching e controle de custo/tokens)

### Fase 4 — Tuning de Banco, CI/CD e Observabilidade
- [ ] Seed de alto volume (500k+ registros), queries analíticas com CTEs e tuning documentado via `EXPLAIN ANALYZE`
- [ ] Pipeline `.gitlab-ci.yml` com versionamento por tag e rollback
- [ ] OpenTelemetry Collector + traces distribuídos entre Nuxt, Laravel, Kafka e serviço de IA

---

## Como Rodar Localmente

### 1. Subir os serviços via Docker Compose

```bash
cp .env.example .env
cp backend/.env.example backend/.env
docker compose up -d --build
```

> As chaves RSA-2048 do Passport (`backend/storage/oauth-private.key` e `oauth-public.key`) e a `APP_KEY` são geradas automaticamente na inicialização do container `backend` e permanecem fora do Git.

### 2. Executar migrations e seeders (via PgBouncer)

```bash
docker compose exec backend php artisan migrate
docker compose exec backend php artisan db:seed
```

### 3. Acessar os serviços

| Serviço | URL |
| :--- | :--- |
| **Portal Nuxt 3 (Frontend)** | http://localhost:3000 |
| **API REST / Identity Provider (Nginx)** | http://localhost:8000 |
| **Documentação OpenAPI 3.1 (Scramble)** | http://localhost:8000/docs/api |
| **OpenID Connect Discovery** | http://localhost:8000/.well-known/openid-configuration |
| **JWKS Público (RS256)** | http://localhost:8000/.well-known/jwks.json |
| **Healthcheck (API + PgBouncer)** | http://localhost:8000/api/health |

**Contas de demonstração** (ambiente `local`, senha `OmniDesk@2026`):
- Admin: `admin@omnidesk.local`
- Agente: `agent@omnidesk.local`
- Usuário: `user@omnidesk.local`

### 4. Rodar os testes e validações

```bash
# Suíte completa do Backend (25 testes / 372 asserções, incluindo auditoria AppSec)
docker compose exec backend php artisan test

# Typecheck do Frontend Nuxt 3
docker compose exec frontend npm run typecheck

# Conferir pool_mode = transaction no PgBouncer
docker compose exec pgbouncer sh -c 'PGPASSWORD="$DB_PASSWORD" psql -h 127.0.0.1 -p 6432 -U "$DB_USER" -d pgbouncer -c "SHOW POOLS;"'
```
