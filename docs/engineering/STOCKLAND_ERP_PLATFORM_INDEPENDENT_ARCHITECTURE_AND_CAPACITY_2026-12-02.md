# Stockland ERP — Platform-Independent Architecture and Capacity Decision

**Owner decision date:** 2 December 2026  
**Product:** Stockland Ethiopia ERP 16.2.18  
**Status:** Active architecture direction for cumulative maintenance; not a release or deployment authorization

## 1. Product direction

Stockland ERP is to be developed and maintained as a complete, standard ERP product with the capabilities, reliability, extensibility, and operational maturity expected of established SaaS ERP systems. Mature platforms such as Odoo are capability and quality benchmarks. They are not required vendors, runtime dependencies, source-code templates, or evidence of parity. Do not claim exact feature parity unless each capability exists in Stockland and is verified.

The current product remains the existing Stockland ERP application and business model. This decision does not silently re-platform the product, create a new product/version, or assert multi-tenancy where the source does not implement it.

## 2. Platform independence

The ERP must not be designed around a particular hosting provider, domain, shared-host quota, container size, PHP memory/time/upload setting, account free-tier allowance, or infrastructure vendor.

InfinityFree and earlier shared-host assumptions are retired. Paid hosting and infrastructure are acceptable when required. The Owner selects the actual deployment environment independently of the product's architecture.

Do not create application capacity profiles such as compact, standard, or full. Do not set arbitrary product-level file-size or total import-row ceilings to accommodate a small host. The application should use the PHP, database, CPU, memory, storage, network, and upload resources actually made available by the selected deployment environment. Runtime ingress should respect genuine server configuration; do not add a lower application quota that merely repeats or reduces those runtime settings.

A runtime configuration diagnostic may report effective limits such as PHP upload allowance, memory, execution time, database version, and available extensions. It must report rather than silently redefine the deployment's resource configuration.

## 3. Capacity, import, and background processing

Large imports and recurring jobs must be engineered as durable ERP workflows rather than one oversized web request:

1. Receive and validate the source file or API payload against the active runtime and file-format/security rules.
2. Create a durable, idempotent import/job record and preserve the original source identity/hash and audit metadata.
3. Parse records incrementally and persist staging data in repeatable work units.
4. Reconcile source totals, duplicate identities, business date, branch, products, tax and validation outcomes before release.
5. Process committed work in bounded database transactions. A transaction work-unit size is an operational tuning choice, not a cap on the job's total rows.
6. Persist progress, retries, failures, resumability, and completion status. A retry must not duplicate stock movements, sales, ledger entries, or other effects.
7. Keep long-running work off browser requests where the workflow requires it.

The active deployment may provide the process scheduler, queue worker, service manager, command runner, or managed queue. The ERP should expose replaceable interfaces/adapters for scheduling and job execution. WordPress pseudo-cron may be supported as an adapter, but it is not the mandatory product scheduler. Likewise, no external cron, container system, cloud provider, Oracle, Cloudflare, n8n, or other named service is mandatory.

### Current-source qualification

The import reader changes in this work remove the fixed 8 MB upload default and fixed import/worksheet row ceilings. Upload allowance is obtained from WordPress's active upload configuration. XLSX archive-expansion ratio checks, ZIP structure validation, cell/row structural validation, authorization, and transactional work units remain.

**This change does not yet prove unlimited or fully streaming import throughput.** The current import preview/reconciliation controller still materializes validated rows and intermediate collections in PHP memory before durable staging. XLSX shared-string handling also retains a memory-backed representation. The effective server memory and request settings therefore remain the real runtime boundary, and sufficiently large files still require the next engineering step: incremental parse-to-staging, resumable job processing, bounded memory, and progress APIs. Do not describe high-volume or effectively unbounded import capability as complete until those changes are implemented and measured on representative data.

## 4. Integration and deployment independence

Keep integrations behind documented contracts and replaceable adapters. A different host, database service, queue, scheduler, AI provider, storage provider, mail provider, or POS connector should not require rewriting core business rules.

Optional provider adapters may be documented or used when they provide a concrete benefit. Provider-specific samples are never the canonical ERP architecture. The existing `deploy/oracle-free/` material is retained as historical reference only; it is not a selected hosting plan or mandatory deployment recipe.

Server-side scheduling and automation are permitted. The implementation should define job contracts, retry semantics, idempotency keys, observability, failure handling, and security boundaries independently of whichever deployment service runs the workers.

## 5. Business governance — unchanged

These controls are business requirements and remain mandatory regardless of server capacity:

- A Branch Manager's release is the final business approval for a Daily POS import. Uploading or previewing a file is not release approval. No extra Owner/Management approval is added after the Branch Manager release.
- Daily POS, Product Master, and Receiving/New Arrival remain distinct import workflows.
- Preserve source reconciliation, duplicate detection, exactly-once posting, transaction locks, idempotency, audit history, role and location scope, maker/checker, and immutable accounting/inventory records.
- Preserve existing authorization, privacy, HR/payroll safeguards, and all applicable fail-closed rules.

## 6. Protected application and release boundary

The Owner-verified Stockland ERP 16.2.18 reference installer remains byte-for-byte immutable. This architecture and source correction is isolated on:

`owner/platform-independent-erp-capacity-2026-12-02`

based on:

`delivery/stockland-full-erp-completion-2026-11-11`

No merge, product release, installer replacement, production installation, migration, or deployment is authorized by this document. Any new maintenance build must be built from its exact reviewed source commit and receive its own provenance, hashes, CI results, compatibility checks, backup/restore evidence, and release decision.

## 7. Acceptance evidence for this architecture

- No application-level compact/standard/full capacity profile or provider-specific import row/file ceiling remains.
- Import upload checks reflect the deployment's configured runtime allowance.
- Valid large input can be staged and reconciled without auto-posting or bypassing the Branch Manager release.
- Parser security checks reject malformed/unsafe archives and input; those checks are justified by format safety, not small-host capacity.
- Job processing uses durable staging, bounded transactions, idempotent retries, and measurable resource usage.
- Scheduler/worker contracts work with a deployment-appropriate implementation and can be replaced without changing ERP business rules.
- The full regression suite, PHP 8.3/8.4 checks, database compatibility, security scans, install/update checks, and exact-source artifact verification pass.

Until the remaining streaming and durable worker requirements have actual implementation and measured evidence, report them as unfinished engineering work, not completed SaaS-grade capacity.
