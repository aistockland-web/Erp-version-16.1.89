---
name: stockland-erp-delivery
description: "Use for Stockland Ethiopia ERP 16.2.18 implementation, architecture, review, imports, POS, warehouse, finance, HR/payroll, testing and release evidence."
---

# Stockland ERP delivery

## Current authority

Read repository-root `AGENTS.md` and `docs/engineering/STOCKLAND_ERP_PLATFORM_INDEPENDENT_ARCHITECTURE_AND_CAPACITY_2026-12-02.md` first. Refresh exact GitHub branch/HEAD, source history, PRs, Actions, installer hashes and current evidence. Historical notes remain historical when superseded by a newer Owner decision.

The active product is the existing Stockland Ethiopia ERP 16.2.18 application. Canonical source branch: `delivery/stockland-full-erp-completion-2026-11-11`. The verified 16.2.18 reference installer is immutable. Implement reviewable changes in isolated branches/PRs. Do not merge, release, install, migrate or deploy without separate authorization.

## Platform-independent product architecture

Build a complete standard ERP with capability and operational maturity comparable to established SaaS ERPs such as Odoo. These are benchmarks, not dependencies. Do not claim exact parity or multi-tenancy unless implemented and tested.

Do not design around InfinityFree, any shared-host/free-tier quota, a specific domain/vendor, fixed PHP memory/upload/time quota, or fixed capacity profile. Paid production infrastructure is acceptable and selected independently. The ERP should use the actual server-side resources made available by its deployment. No compact/standard/full profiles and no arbitrary application file/import-row caps.

Server-side queues, workers, scheduling and automation are allowed. Use replaceable integration contracts and deployment-appropriate adapters; do not mandate WordPress pseudo-cron or any external provider. Large imports/jobs require durable staging, incremental processing, resumability, idempotency, bounded DB transaction units and exact audit history. The current preview layer still materializes validated rows in PHP memory; do not claim unbounded throughput before streaming-to-staging and resumable workers are implemented and measured.

## Business invariants

Preserve STOCKLAND ETHIOPIA and its five locations: CENTRAL WAREHOUSE, GORO BRANCH, GERJI BRANCH, MEXICO BRANCH and MEGENAGNA BRANCH. Preserve frontend-first ERP access, Command Center, retail/wholesale POS, SKU/brand/size/color, stock ledger, Central/User Warehouse Management, receiving, requisition, reservation, transfer, branch receipt/variance, return, damage, adjustment, physical count, daily close, supplier/customer/procurement/AP/AR/expenses/cash-bank/VAT/GL/PLEDGER, HR/payroll, SOP/private resources, reports, role/location scope, maker-checker and immutable history.

Daily POS, Product Master and Receiving/New Arrival are separate workflows. A Branch Manager release is the final Daily POS business approval. Upload/preview is not approval; do not add Owner/Management approval after that release. Preserve reconciliation, duplicate detection, exactly-once posting, locks, role scope, idempotency and audit.

## Engineering cycle

For each target: confirm business requirement and authority; trace UI/API/auth/domain/SQL/ledger/audit; inspect schema/data risk; implement a narrow source change; add a regression; run exact-head static/security/PHP/database/business workflow tests; read logs; commit and open/update the review PR. Do not weaken tests or report unrun checks as passed.

Use synthetic data only. Never run destructive schema/data work, payroll actions or tests against production. Preserve existing data and release baselines. Do not invent legal/statutory rules.

Report exact branch, commit, paths, test jobs, artifact digests and unresolved items. Distinguish PASS, FAIL, BLOCKED, NOT RUN and OWNER INPUT REQUIRED.
