# Stockland Ethiopia ERP

Stockland Ethiopia ERP is a complete operational and financial ERP product built on the existing Stockland PHP/WordPress application and its web/PWA interface. It is a real ERP repository, not a sample application.

## Product architecture

The product is designed to operate independently of any particular hosting provider or infrastructure vendor. Production hosting is selected separately and may be paid. The application must use the server-side CPU, memory, storage, network, PHP, and database resources actually available in its deployment environment. It must not contain provider-specific capacity profiles or arbitrary shared-host ceilings.

Established ERP products such as Odoo are benchmarks for capability, usability, reliability, and operational maturity. They are not required runtime dependencies and must not be used to claim functionality that Stockland has not implemented and verified.

The canonical architecture and Owner decision are documented in [the platform-independent ERP architecture decision](docs/engineering/STOCKLAND_ERP_PLATFORM_INDEPENDENT_ARCHITECTURE_AND_CAPACITY_2026-12-02.md). The current verified application baseline and immutable artifact are governed by [AGENTS.md](AGENTS.md).

## Business scope

The existing ERP includes Product Master/SKU, central warehouse and branch inventory, receiving, requisitions, reservations, transfers, returns, damage, adjustments, physical counts, daily close, retail and wholesale POS, procurement, suppliers and customers, AP/AR, expenses, cash/bank, GL/PLEDGER, reports, HR/payroll, user/role/location scope, audit and private business resources.

Daily third-party POS, Product Master, and Receiving/New Arrival imports are distinct workflows. Daily POS release remains the Branch Manager's final business approval. Upload and preview never equal approval.

## Platform and operations

There is no required production hosting provider, domain vendor, scheduler vendor, container platform, AI provider, or external orchestration service. Server-side queues, schedulers, workers and automation may be used through replaceable adapters appropriate to the deployment. Provider-specific examples are optional or historical only.

The repository's historical `deploy/oracle-free/` example is not a canonical deployment recipe. Do not copy it as a required stack or treat its resource values as ERP requirements.

## Engineering and verification

Use the canonical delivery source and a dedicated work branch/PR for changes. Use isolated disposable QA environments and GitHub Actions; never use production data in tests. Keep real customer, employee, supplier, payroll, and company records out of test fixtures.

Typical repository checks include:

```bash
make packages-static
bash scripts/release/e2e/run_all.sh <disposable-wp-path>
```

Run only against a disposable WordPress site after reviewing the test preconditions. The suite's helper scripts and exact installer builder remain the authoritative execution contracts.

## Capacity implementation status

The import reader/controller has been updated to remove fixed shared-host upload and row ceilings and to use the active WordPress/PHP upload allowance. Parser security checks, access control, staging, audit, and bounded database transaction work units remain.

The current preview/reconciliation path still materializes validated rows and intermediate collections in PHP memory. Durable incremental parse-to-staging and resumable background processing are required before claiming high-volume or effectively unbounded imports. The running server's current configuration remains the actual resource boundary.

## Release boundary

The verified 16.2.18 reference installer is immutable. A branch or green CI run does not by itself authorize merge, release, migration, installation, or deployment. New build artifacts must be produced from their exact reviewed source commit and independently verified.
