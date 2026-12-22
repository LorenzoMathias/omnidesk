# OmniDesk — Performance & Tuning de PostgreSQL (Fase 4)

Este documento registra a estratégia de carga sintética de alto volume, os índices compostos/parciais adicionados de forma incremental e os resultados reais de `EXPLAIN (ANALYZE, BUFFERS)` **antes e depois** no PostgreSQL 16.

---

## 1. Gerador de Alto Volume (sem poluir dev nem inundar CDC)

Foi criado o comando dedicado `php artisan omnidesk:seed-volume`, separado do `DatabaseSeeder` / `DemoDataSeeder`:

- Utiliza inserções set-based no PostgreSQL (`INSERT ... SELECT FROM generate_series(...)`) em lotes configuráveis (`--batch=25000`), suportando `100000`, `500000+` registros com baixo uso de memória PHP.
- Prefixa os registros sintéticos (`BENCH-*`) e oferece `--cleanup` para remover apenas dados de benchmark.
- Inclui trava de segurança contra a publicação CDC do Debezium (`omnidesk_cdc_pub`), evitando gerar centenas de milhares de eventos WAL no Kafka em ambiente de desenvolvimento; aceita `--database=omnidesk_bench` para rodar benchmarks isolados.

Exemplos de uso:

```bash
# Benchmark rápido (100k chamados) em banco isolado
docker compose exec backend php artisan omnidesk:seed-volume --count=100000 --database=omnidesk_bench --host=postgres --port=5432

# Carga de 500k+ chamados
docker compose exec backend php artisan omnidesk:seed-volume --count=500000 --batch=50000 --database=omnidesk_bench --host=postgres --port=5432

# Remoção segura apenas dos registros sintéticos
docker compose exec backend php artisan omnidesk:seed-volume --cleanup --database=omnidesk_bench --host=postgres --port=5432
```

---

## 2. Ambiente e Massa de Dados do Benchmark

- **Engine:** PostgreSQL 16 (`postgres:16-alpine` no Docker Compose local)
- **Massa inserida via `omnidesk:seed-volume --count=200000 --comments-ratio=0.5`:**
  - `tickets`: **200.000 linhas** (heap: `66 MB`, tempo de carga: `31,80s`)
  - `ticket_comments`: **100.000 linhas** (heap: `16 MB`)
- **Distribuição realista:** ~85% chamados resolvidos/fechados, ~15% backlog ativo (`open`, `in_progress`, `waiting_customer`), ~3% soft-deleted (`deleted_at IS NOT NULL`), criados ao longo dos últimos 365 dias.
- `VACUUM ANALYZE` executado antes de cada medição (para estatísticas e *visibility map* atualizados).

---

## 3. Índices Incrementais Criados (`2026_12_22_040000_add_analytical_performance_indexes.php`)

| Índice | Definição | Tamanho (200k rows) | Objetivo |
| :--- | :--- | :---: | :--- |
| `tickets_active_backlog_sla_idx` | `(status, priority, created_at DESC) INCLUDE (category, assignee_id, requester_id) WHERE deleted_at IS NULL AND status IN ('open', 'in_progress', 'waiting_customer')` | `2.104 kB` | *Index Only Scan* sobre o backlog ativo (~15% da tabela) para aging de SLA. |
| `tickets_resolved_sla_idx` | `(created_at DESC, priority, category) INCLUDE (resolved_at, assignee_id, requester_id) WHERE deleted_at IS NULL AND resolved_at IS NOT NULL` | `11 MB` | *Index Only Scan* em janelas temporais (30/90 dias) para SLA compliance e MTTR/P95. |
| `tickets_category_status_created_active_idx` | `(category, status, created_at DESC) WHERE deleted_at IS NULL` | `8.616 kB` | Filtro composto por categoria/status/período sem *Seq Scan* na tabela inteira. |
| `ticket_comments_first_public_reply_idx` | `(ticket_id, created_at ASC) INCLUDE (author_id) WHERE is_internal = false` | `3.976 kB` | *Index Only Scan* no primeiro comentário público por chamado para cálculo de FRT. |

---

## 4. Resumo Comparativo — Antes vs. Depois (`EXPLAIN (ANALYZE, BUFFERS)`)

| Consulta Analítica (CTE) | Plano Antes | Plano Depois | Buffers (Antes → Depois) | Tempo Total (Antes → Depois) | Ganho |
| :--- | :--- | :--- | :---: | :---: | :---: |
| **Q1 — SLA Compliance & MTTR (30 dias)** | `Parallel Seq Scan on tickets` | `Index Only Scan` (`tickets_resolved_sla_idx`, `Heap Fetches: 0`) | `8.495 → 134` (**-98,4%**) | `73,94 ms → 41,42 ms` (scan: `36,48 ms → 9,41 ms`) | **1,78× mais rápido / -98,4% I/O** |
| **Q2 — Active Backlog Aging** | `Parallel Bitmap Heap Scan` (`1.270 heap blocks`) | `Parallel Index Only Scan` (`tickets_active_backlog_sla_idx`, `Heap Fetches: 0`) | `3.626 → 264` (**-92,7%**) | `26,05 ms → 20,34 ms` (scan: `7,25 ms → 1,95 ms`) | **1,28× mais rápido / -92,7% I/O** |
| **Q3 — First Response Time (30 dias, categoria `access`)** | `Parallel Seq Scan` (`tickets`) + `Seq Scan` (`ticket_comments`) + `Hash Join` (`5.712 kB`) | `Bitmap Index Scan` (`tickets_category_status_created_active_idx`) + `Nested Loop` + `Index Only Scan` (`ticket_comments_first_public_reply_idx`, `Heap Fetches: 0`) | `10.440 → 5.865` (**-43,8%**) | `55,28 ms → 7,31 ms` | **7,56× mais rápido** |

> As 3 consultas estão expostas no endpoint `GET /api/v1/analytics/sla` (documentado automaticamente no OpenAPI 3.1 via Scramble).

---

## 5. Planos de Execução Coletados (`EXPLAIN (ANALYZE, BUFFERS)`)

### Q1 — SLA Compliance & MTTR (30 dias, CTE `windowed_resolved` + `evaluated`)

**Antes (sem índices da Fase 4):**
```text
GroupAggregate  (cost=11809.45..12598.11 rows=20 width=98) (actual time=43.218..73.676 rows=20 loops=1)
  Buffers: shared hit=8495
  ->  Gather Merge  (actual time=42.363..47.200 rows=13765 loops=1)
        ->  Sort  (actual time=39.640..40.208 rows=4588 loops=3)
              ->  Parallel Seq Scan on tickets  (actual time=0.226..36.479 rows=4588 loops=3)
                    Filter: ((deleted_at IS NULL) AND (resolved_at IS NOT NULL) AND (created_at >= (now() - '30 days'::interval)) ...)
                    Rows Removed by Filter: 62078
                    Buffers: shared hit=8399
Execution Time: 73.937 ms
```

**Depois (com `tickets_resolved_sla_idx`):**
```text
GroupAggregate  (cost=1187.58..1457.51 rows=20 width=98) (actual time=16.549..41.152 rows=20 loops=1)
  Buffers: shared hit=15 read=119
  ->  Sort  (actual time=15.836..17.465 rows=13765 loops=1)
        ->  Index Only Scan using tickets_resolved_sla_idx on tickets  (actual time=0.071..9.407 rows=13765 loops=1)
              Index Cond: (created_at >= (now() - '30 days'::interval))
              Heap Fetches: 0
              Buffers: shared hit=1 read=119
Execution Time: 41.420 ms
```

### Q2 — Active Backlog Aging (CTE `active_backlog`)

**Antes (sem índices da Fase 4):**
```text
Finalize GroupAggregate  (cost=11270.45..11276.32 rows=20 width=85) (actual time=23.213..25.871 rows=3 loops=1)
  Buffers: shared hit=3626
  ->  Gather Merge -> Sort -> Partial HashAggregate
        ->  Parallel Bitmap Heap Scan on tickets  (actual time=1.235..7.253 rows=9695 loops=3)
              Filter: (deleted_at IS NULL)
              Heap Blocks: exact=1270
              Buffers: shared hit=3610
              ->  Bitmap Index Scan on tickets_status_priority_created_idx  (actual time=3.277..3.278 rows=30000 loops=1)
Execution Time: 26.045 ms
```

**Depois (com `tickets_active_backlog_sla_idx`):**
```text
Finalize GroupAggregate  (cost=1000.44..3072.93 rows=20 width=85) (actual time=18.096..20.240 rows=3 loops=1)
  Buffers: shared hit=3 read=261
  ->  Gather Merge -> Partial GroupAggregate
        ->  Parallel Index Only Scan using tickets_active_backlog_sla_idx on tickets  (actual time=0.041..1.948 rows=9695 loops=3)
              Heap Fetches: 0
              Buffers: shared hit=3 read=261
Execution Time: 20.336 ms
```

### Q3 — First Response Time (30 dias, categoria `access`, CTE `recent_tickets` + `first_public_replies`)

**Antes (sem índices da Fase 4):**
```text
Aggregate  (cost=16170.13..16170.15 rows=1 width=48) (actual time=54.048..54.257 rows=1 loops=1)
  Buffers: shared hit=10440
  CTE recent_tickets
    ->  Gather -> Parallel Seq Scan on tickets t  (actual time=0.324..25.848 rows=593 loops=3)
          Rows Removed by Filter: 66073
          Buffers: shared hit=8399
  ->  Hash Left Join -> HashAggregate -> Hash Join
        ->  Hash (Memory Usage: 5712kB)
              ->  Seq Scan on ticket_comments tc  (actual time=0.022..20.557 rows=100000 loops=1)
                    Filter: (NOT is_internal)
                    Buffers: shared hit=2041
Execution Time: 55.276 ms
```

**Depois (com `tickets_category_status_created_active_idx` + `ticket_comments_first_public_reply_idx`):**
```text
Aggregate  (cost=7644.25..7644.26 rows=1 width=48) (actual time=7.048..7.054 rows=1 loops=1)
  Buffers: shared hit=5761 read=104
  CTE recent_tickets
    ->  Bitmap Heap Scan on tickets t  (actual time=0.443..1.699 rows=1780 loops=1)
          Buffers: shared hit=512 read=12
          ->  Bitmap Index Scan on tickets_category_status_created_active_idx  (actual time=0.388..0.389 rows=1780 loops=1)
                Buffers: shared read=12
  ->  Hash Left Join -> HashAggregate -> Nested Loop
        ->  Index Only Scan using ticket_comments_first_public_reply_idx on ticket_comments tc  (actual time=0.001..0.001 rows=1 loops=1780)
              Heap Fetches: 0
Execution Time: 7.312 ms
```
