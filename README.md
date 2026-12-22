# OmniDesk

## Sobre
O OmniDesk é um **projeto prático de estudo e portfólio** focado em arquitetura distribuída, SSO (OAuth 2.1/OIDC), mensageria CDC e IA, simulando um ecossistema de Help Desk Corporativo e Base de Conhecimento. Para detalhes técnicos, guardrails e decisões de arquitetura, consulte [ARCHITECTURE.md](./ARCHITECTURE.md).

## Stack
- **Infra:** Docker e Docker Compose + Nginx
- **Banco:** PostgreSQL 16 + PgBouncer
- **Backend & SSO:** Laravel 13 + Passport (OAuth 2.1 / OIDC) + OpenAPI (Scramble)
- **Frontend:** Nuxt 3 + TypeScript + Tailwind CSS

## Roadmap
- [x] **Fase 1:** Core API (Tickets e Base de Conhecimento), SSO (OAuth 2.1 PKCE + OIDC + sessões), OpenAPI e Frontend Nuxt 3 (validado com 25 testes automatizados)
- [ ] **Fase 2:** Mensageria e CDC com Apache Kafka, Debezium e workers idempotentes (PHP, Node e Python)
- [ ] **Fase 3:** Assistente de IA com abstração multi-LLM (OpenAI, Anthropic, Gemini), RAG e FinOps
- [ ] **Fase 4:** Tuning de PostgreSQL em alto volume, CI/CD com rollback por tag e OpenTelemetry

## Como rodar localmente
```bash
cp .env.example .env && cp backend/.env.example backend/.env
docker compose up -d --build
docker compose exec backend php artisan migrate --seed
```

- **Portal (Nuxt 3):** http://localhost:3000 *(demo: `admin@omnidesk.local` / `OmniDesk@2026`)*
- **Documentação OpenAPI:** http://localhost:8000/docs/api

```bash
docker compose exec backend php artisan test
```
