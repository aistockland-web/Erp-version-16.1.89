# Stockland ERP application source

This directory contains the editable runtime source of the existing Stockland Ethiopia ERP 16.2.18 WordPress application. It is the real ERP plugin, not a demo, sample application or a separate replacement product.

## Source lineage and integrity

- The editable source tree was originally materialized from the verified 16.2.13 operational source package, with its per-file source intake manifest retained as lineage evidence.
- The application was subsequently advanced through cumulative delivery work to the existing 16.2.18 product line; consult the exact canonical delivery branch and commit history for the current source identity.
- The Owner-verified 16.2.18 installer remains a separate immutable reference artifact recorded in root `AGENTS.md`. Do not overwrite it or change its checksum.
- Plugin entry: `src/stockland-erp-app/stockland-inventory.php`.

The original 16.2.13 source package is historical lineage evidence. It is not a direction to reset the product to 16.2.13, to build a 16.2.15 candidate, or to replace the current 16.2.18 product.

## Platform-independent product architecture

The ERP is not designed around a particular hosting vendor, domain, shared-host quota, Codespaces allowance, container shape, PHP capacity profile, scheduler provider, or free-tier limit. Paid production infrastructure is acceptable and is selected independently by the Owner.

The application should use the resources made available by its deployment. Do not add arbitrary product-level upload, file-size, or total import-row caps. Use server-side queues/workers/schedulers through replaceable adapters. No external provider or WordPress pseudo-cron is mandatory.

Large imports require durable staging, incremental parsing, resumable jobs, idempotent retries, bounded database transaction units, and measurable resource usage. The current preview/reconciliation path still materializes validated rows and intermediate collections in PHP memory; it is not yet an effectively unbounded streaming pipeline. Do not claim otherwise until the next incremental parse-to-staging/worker work is implemented and tested.

## Business invariants

Preserve the five existing Stockland locations, Product Master/SKU identity, Central/User Warehouse Management, retail and wholesale POS, Daily POS, Receiving/New Arrival, inventory movements, procurement, AP/AR, accounting/GL/PLEDGER, HR/payroll, reports, user/role/location scope and audit history.

Daily POS, Product Master and Receiving/New Arrival stay separate workflows. Branch Manager release remains the final business approval for Daily POS. Upload/preview is not approval. Preserve reconciliation, duplicate detection, exactly-once posting, locks, maker/checker and immutable financial/stock history.

## Engineering rules

Read root `AGENTS.md` and the platform-independent architecture decision before source edits. Keep work on isolated branches/PRs. Use synthetic data in disposable QA only. Do not use the production site or production records for tests. Preserve existing schema/data compatibility; do not introduce destructive changes or statutory rules without the documented evidence/approval.

Run relevant PHP/JS/static/security checks, database compatibility and business workflow regressions on the exact branch commit. Report exact command, commit, test results and any remaining limits. A passing source check is not production acceptance.
