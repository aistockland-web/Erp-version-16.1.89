# Stockland ERP — Repository Agent Instructions

Read `AGENTS.md` before changing source. Its current Owner directive and the platform-independent architecture decision supersede older environment and hosting notes.

## Current product and source

- Product: the existing Stockland Ethiopia ERP 16.2.18 application. Do not invent a new product version.
- Canonical source: `delivery/stockland-full-erp-completion-2026-11-11`.
- Current isolated Owner-decision work: `owner/platform-independent-erp-capacity-2026-12-02`.
- The verified 16.2.18 reference installer is immutable. Never overwrite it, change its checksum, or represent a new artifact as the same package.
- Work in a dedicated branch and review PR. Do not merge, tag, release, install, migrate, or deploy without separate Owner authorization.

## Platform-independent ERP direction

Stockland ERP is a complete standard ERP product. Mature SaaS ERPs such as Odoo are capability and quality benchmarks, not required vendors or dependencies. Do not claim exact feature parity or multi-tenancy without implementation and test evidence.

Do not design around InfinityFree, a particular shared host, one domain/provider, fixed PHP quotas, Codespaces quotas, a container size, or free-tier limits. Production infrastructure may be paid and is selected separately by the Owner. Do not create compact/standard/full capacity profiles or arbitrary application upload/file-size/worksheet/import-row caps. Follow the actual runtime's configured resources and report them through diagnostics.

Use durable staging, incremental processing, resumable jobs, idempotency, bounded transaction units, and deployment-appropriate server-side workers for large and recurring work. Transaction batch size is not total job capacity. Scheduling, queues and automation must use replaceable interfaces/adapters; WordPress pseudo-cron and every external vendor are optional rather than mandatory.

Provider samples under deployment folders are historical or optional, not canonical dependencies.

## Product invariants

Preserve central warehouse and branch location authority, Product Master/SKU, retail and wholesale POS, Daily POS, Receiving/New Arrival, inventory movements, procurement, suppliers/customers, AP/AR, cash/bank, GL/PLEDGER, reports, HR/payroll, audit, privacy, and user access controls.

Keep Daily POS, Product Master, and Receiving imports separate. Branch Manager release is the final business approval for Daily POS; no upload, preview, automatic worker, or extra post-release approval may bypass or alter that authority. Preserve reconciliation, duplicate detection, exactly-once posting, locks, maker/checker, immutable financial/inventory history, and branch/location scope.

Preserve the established schema and data compatibility. Do not invent Ethiopian statutory rules or alter payroll/legal behavior without the evidence and approvals required by AGENTS.md.

## Engineering procedure

1. Inspect current source, branch history, related PRs, exact package files, and tests before editing.
2. Implement one coherent change with regression tests; retain the strongest verified compatible implementation.
3. Run syntax, PHPCS/WPCS, security, PHP 8.3/8.4, database compatibility, import workflow, UI/browser, and exact package checks appropriate to the changed files.
4. Read actual workflow/job logs. Distinguish PASS, FAIL, BLOCKED, NOT RUN, and OWNER INPUT.
5. Report exact branch, commit, paths, test outcomes, workflow run, artifact hash, and any remaining work.
6. Never suppress a failing gate or describe an untested feature as complete.

## Import capacity caveat

The current import preview/reconciliation implementation still materializes validated rows and intermediate collections in PHP memory. Removing fixed host quotas does not itself make the workflow unbounded. Do not claim high-volume SaaS-grade import throughput until incremental parse-to-staging and resumable worker execution are implemented and measured on representative datasets.
