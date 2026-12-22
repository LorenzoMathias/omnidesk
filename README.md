# OmniDesk

O **OmniDesk** é um sistema de Help Desk corporativo desenvolvido como projeto prático para fins de estudos em arquitetura distribuída. Ele cobre o fluxo completo de suporte técnico, gestão de chamados, comentários públicos e notas internas, base de conhecimento (KB), notificações e métricas de SLA/MTTR, servindo como laboratório para aplicar autenticação SSO (OAuth 2.1 / OIDC), mensageria orientada a eventos (Kafka + Debezium CDC) e assistente de IA com RAG.

> Para detalhes e decisões de arquitetura: [`ARCHITECTURE.md`](./ARCHITECTURE.md).  
> Para os resultados reais de benchmark e tuning de índices no PostgreSQL (200k+ registros): [`docs/PERFORMANCE.md`](./docs/PERFORMANCE.md).

## Stack Principal

* **Backend:** Laravel 13 (PHP 8.4), Laravel Passport (OAuth 2.1 + PKCE + OIDC), Scramble (OpenAPI 3.1)
* **Frontend:** Nuxt 3, TypeScript, Tailwind CSS
* **Banco de Dados:** PostgreSQL 16 + PgBouncer (`transaction` mode)
* **Mensageria & Workers:** Apache Kafka (KRaft), Debezium CDC, Node.js, Python (FastAPI / RAG) e PHP
* **Observabilidade & CI/CD:** OpenTelemetry Collector, Jaeger All-in-One (`traceparent` W3C), GitHub Actions e GitLab CI
* **Infraestrutura:** Docker, Docker Compose e Nginx

## Roadmap

* [x] **Fase 1 — Core, SSO & Segurança:** Infraestrutura Docker com PgBouncer, API Laravel 13 com OAuth 2.1 + PKCE + OIDC (rotação de refresh token com detecção de reuso e gestão de sessões), OpenAPI 3.1, frontend Nuxt 3 e auditoria AppSec.
* [x] **Fase 2 — Mensageria & CDC:** Replicação lógica no PostgreSQL, Debezium + Kafka (KRaft) e workers consumidores idempotentes (`node-notifier`, `php-audit` com trilha imutável e `python-rag`).
* [x] **Fase 3 — Assistente de IA & RAG:** Abstração de LLMs (Adapter Pattern), busca híbrida (Full-Text Search + vetorial) sobre a Base de Conhecimento, telemetria FinOps e integração no Nuxt 3.
* [x] **Fase 4 — Tuning, CI/CD & Observabilidade:** Seeder de alto volume, consultas analíticas (CTEs) de SLA/MTTR com índices compostos/parciais, pipelines CI/CD e tracing distribuído ponta a ponta com OpenTelemetry + Jaeger.

## Como rodar localmente

```bash
git clone [https://github.com/LorenzoMathias/omnidesk.git](https://github.com/LorenzoMathias/omnidesk.git)
cd omnidesk
cp .env.example .env
docker compose up -d --build
