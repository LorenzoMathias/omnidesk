# OmniDesk

Projeto prático para fins de estudos sobre arquitetura distribuída com autenticação SSO (OAuth 2.1 / OIDC), Change Data Capture (Kafka + Debezium) e Assistente de IA com RAG e arquitetura multiagente.

> Para detalhes técnicos, contratos e decisões de arquitetura, consulte o [`ARCHITECTURE.md`](./ARCHITECTURE.md).

## Stack Principal

- **Backend:** Laravel 13 (PHP 8.4), Laravel Passport (OAuth 2.1 + PKCE + OIDC), Scramble (OpenAPI 3.1)
- **Frontend:** Nuxt 3, TypeScript, Tailwind CSS
- **Banco de Dados:** PostgreSQL 16 + PgBouncer (`transaction` mode)
- **Mensageria & Workers (em evolução):** Kafka, Debezium, Node.js, Python (RAG/Multiagente) e PHP
- **Infraestrutura:** Docker, Docker Compose e Nginx

## Roadmap

- [x] **Etapa 1:** Infraestrutura Docker, PostgreSQL 16, PgBouncer em modo `transaction` e setup do Laravel 13
- [x] **Etapa 2:** SSO (OAuth 2.1 + PKCE + OIDC), rotação de refresh token com detecção de reuso, gestão de sessões, CRUDs e OpenAPI 3.1
- [x] **Etapa 3:** Frontend Nuxt 3 integrado ao fluxo PKCE, single-flight lock e auditoria AppSec (25 testes / 372 asserções)
- [x] **Fase 2:** CDC com Debezium + Kafka e workers assíncronos (`node-notifier`, `python-rag`, `php-audit`)
- [x] **Fase 3:** Assistente de IA com Abstração de LLMs (Adapter Pattern), RAG híbrido, telemetria FinOps e integração Nuxt 3
- [ ] **Fase 4:** CI/CD e automação de deploy

## Como rodar localmente

```bash
git clone https://github.com/LorenzoMathias/omnidesk.git
cd omnidesk
cp .env.example .env
docker compose up -d --build
```
