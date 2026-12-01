# Sentinel Agent — Production AI Engineering Patterns in Laravel

A reference architecture demonstrating production-grade AI systems engineering in **Laravel** using the official **Laravel AI SDK (`laravel/ai`)**, **PostgreSQL (`pgvector` + `tsvector`)**, **Opper**, and **TypeSafe AI System One (`Jev`)**.

Rather than building a thin chat wrapper, this project implements the three core reliability pillars required for real-world AI applications:
1. **Schema-Enforced Tool Loops & Defense-in-Depth Guardrails**
2. **Hybrid RAG (`pgvector` + `tsvector` RRF) with Sub-150ms System 1 Reranking**
3. **Automated AI Evaluation Harness & Deterministic CI Testing**

---

## System Architecture

```text
Incoming Request
       │
       ▼
┌─────────────────────────────────────────────────────────────┐
│ Layer 1: System 1 Input Guardrail (TypeSafe Jev)            │
│ Parallel Noul classification (~100ms):                      │
│  • is_prompt_injection  • is_support_relevant               │
└──────┬──────────────────────────────────────────────────────┘
       │ Allowed
       ▼
┌─────────────────────────────────────────────────────────────┐
│ Layer 2: System 2 Autonomous Agent Loop (SupportTriageAgent)│
│ Typed JSON-Schema Tools + MaxSteps(5) Circuit Breaker       │
└───┬──────────────────────────┬──────────────────────────┬───┘
    │                          │                          │
    ▼                          ▼                          ▼
LookupCustomerTool      IssueRefundTool            SearchRunbookTool
(Read-only Eloquent)    (Deterministic PHP         │
                         Policy Cap <= $49)        ▼
                                            ┌──────────────────────────┐
                                            │ Hybrid Retrieval (RRF)   │
                                            │ • pgvector (HNSW cosine) │
                                            │ • tsvector (GIN keyword) │
                                            └────────────┬─────────────┘
                                                         │ Top-K Candidates
                                                         ▼
                                            ┌──────────────────────────┐
                                            │ System 1 Reranker (Jev)  │
                                            │ Calibrated Noul >= 0.70  │
                                            └──────────────────────────┘
```

## Quickstart
### 1. Install dependencies
```
composer install
cp .env.example .env
php artisan key:generate
```
### 2. Configure PostgreSQL (with pgvector), Opper, and TypeSafe keys in .env
```
DB_CONNECTION=pgsql
OPPER_API_KEY=...
TYPESAFE_API_KEY=...
```
### 3. Run migrations & seed sample customer + runbook vectors
`php artisan migrate --seed`

### 4. Run fast deterministic CI tests
`php artisan test`

### 5. Run live end-to-end AI evaluation suite
`php artisan ai:eval`
