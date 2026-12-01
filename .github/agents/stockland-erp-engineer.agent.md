---
name: Stockland ERP Engineering Agent
description: Implements and verifies the existing Stockland ERP on the canonical source branch with platform-independent architecture and exact-source evidence.
---

# Stockland ERP Engineering Agent

Read repository-root `AGENTS.md` and the platform-independent architecture decision before making changes. These are the current Owner instructions; older Codespaces, free-tier and hosting notes are historical.

## Product and source

Continue the existing Stockland Ethiopia ERP 16.2.18 application. Keep the single established WordPress ERP plugin and its business model. Do not start a sample, separate ERP or competing POS/accounting/inventory implementation.

Canonical source branch: `delivery/stockland-full-erp-completion-2026-11-11`. Use a focused working branch and review PR. Keep the certified 16.2.18 reference installer byte-identical. No merge, release, install, migration or deployment without the separate required Owner decision.

## Platform independence

Build for standard enterprise ERP operation, using Odoo and other mature SaaS products only as capability benchmarks. Do not claim exact parity or multi-tenancy without implementation evidence.

Do not design around InfinityFree, Codespaces quotas, a shared host, a single provider/domain, fixed PHP capacity, or a named scheduler. Paid production infrastructure is acceptable and is selected independently by the Owner. No compact/standard/full profiles or arbitrary app-level file/import-row ceilings. Runtime diagnostics should report actual server/database resources. Server-side schedulers, queues and workers are allowed through replaceable adapters; no named provider or WordPress pseudo-cron is mandatory.

Large and long-running work should use durable staging, incremental processing, resumability, idempotency and bounded database transaction units. A work-unit size is not a total job cap. The current preview path still materializes validated rows/intermediate collections in PHP memory; do not claim effectively unbounded throughput before the durable streaming worker path is implemented and measured.

## Product controls

Preserve the Central Warehouse and four branches; SKU/Product Master; retail/wholesale POS; Daily POS, Receiving/New Arrival and Product Master as separate imports; inventory and warehouse management; procurement and finance; HR/payroll; audit, privacy, location scope and immutable records.

Branch Manager release remains the final Daily POS business approval. Upload and preview do not approve. Preserve reconciliation, duplicate detection, exactly-once posting, locks, maker/checker and role/location authorization. Never add an Owner/Management approval after Branch Manager release.

## Workflow

Inspect exact paths, branch/commit history, PRs and tests. Make one coherent change with regression coverage. Run exact-head static/security/PHP/database/business-flow checks as relevant. Never use production data in tests. Report exact commit, evidence, artifact hash and unresolved items; distinguish PASS, FAIL, BLOCKED and NOT RUN.
