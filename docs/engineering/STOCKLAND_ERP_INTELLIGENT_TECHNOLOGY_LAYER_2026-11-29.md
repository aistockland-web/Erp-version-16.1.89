# Stockland ERP — Intelligent Technology Layer Execution

**Date:** 29 November 2026  
**Protected product:** Stockland Ethiopia ERP 16.2.18  
**Canonical application branch:** `delivery/stockland-full-erp-completion-2026-11-11`  
**Work branch:** `infra/stockland-intelligent-technology-layer-2026-11-29`

## 1. Objective

Add advanced, tool-connected intelligence and automation around the existing 16.2.18 ERP without replacing its WordPress/PHP/MySQL application, changing its business rules, or rewriting the protected installer. The result is one ERP with an external, separately deployable technology layer.

## 2. Protected invariants

- The 16.2.18 production installer/reference and its exact SHA-256 remain immutable.
- Product identity stays 16.2.18. Any later maintenance package has a new exact source commit, manifest, artifact ID and digest.
- WordPress/PHP/MySQL remains the authoritative source for Stockland users, permissions, operational records, stock, money, payroll, journals and audit history.
- Existing ERP domain services, approval paths, maker-checker controls, branch/location restrictions and idempotent transaction handling remain authoritative.
- No production installation, data mutation, DNS/origin change, secret provisioning or service deployment is included in a source-code work target.
- No in-app code-copy/paste agent or self-editing production agent is created. Codex engineering is repository-only, on isolated branches, using tests and PRs.
- Daily POS, Product Master and Receiving remain distinct import workflows. Only the assigned Branch Manager may release the Daily POS import.
- Agents may read authorized information, validate, stage, reconcile, explain and recommend. They may not autonomously approve or post POS, stock, receiving, transfers, accounting journals, payroll, payouts or payments.

## 3. Platform-independent product architecture and optional orchestration adapters

**Controlling Owner decision — 2 December 2026:** Stockland Ethiopia ERP 16.2.18 is a platform-independent, standalone ERP product. Cloudflare Free, Oracle Free, InfinityFree, Codespaces quotas and provider-specific resource limits are not product requirements or the default deployment architecture. The ERP must use the server and database resources available in the selected deployment environment without arbitrary product capacity profiles, while retaining parser/security protections and all business approval, audit and transaction controls.

### Product runtime and system of record

1. **ERP:** the existing WordPress/PHP/MySQL application remains the sole authoritative Stockland business system of record. Product operations, users, permissions, stock, money, payroll, journals, source documents and audit history remain in ERP-controlled services and tables.
2. **Integration boundary:** define narrow, provider-neutral HTTPS contracts. Any external adapter must authenticate separately, sign canonical requests, enforce idempotency/replay protection, apply ERP profile/capability/location scope in WordPress, and delegate only to existing ERP domain services.
3. **Current optional adapter:** `infra/stockland-intelligent-layer/` contains one source-only Cloudflare Worker/Workflows implementation. It is an optional adapter and can be replaced without changing ERP business logic or the bridge contract. It is not the product runtime and is not deployed.
4. **Optional metadata store:** the current adapter's D1 schema is limited to opaque execution/idempotency/nonce metadata and non-sensitive summaries. D1 is not required by the ERP; if another adapter is selected, its metadata store must obey the same minimization boundary. Never store authoritative sales, stock, money, journal, payroll, payment, customer/employee/supplier records or PII in an external metadata store.
5. **WordPress bridge:** external services never connect directly to ERP MySQL. The WordPress REST boundary authenticates the service separately from the human actor, checks the active ERP profile and location scope, and returns only the minimum authorized result.
6. **AI model adapter:** keep model-provider integration behind a provider-independent interface. Provider credentials are protected secrets, not source files. No model provider may receive payroll/employee/customer/supplier PII, secrets, private HR data or unapproved business records.
7. **Development and verification:** use repository branches, PRs and disposable synthetic GitHub Actions environments. No production database or business data is used in CI.

### Deployment-neutral runtime requirements

- Core ERP correctness must not depend on a particular cloud, external orchestrator, resident queue consumer, server cron, long-running PHP process or provider quota.
- Optional background adapters may use bounded, resumable jobs and authenticated webhooks/schedulers. The ERP database owns business job state and outcomes; external execution state is only a non-authoritative mirror.
- Respect the selected environment's actual server/database resources. Keep request parsing, payload sizes, execution batches, retries, leases and retention bounded for security and recoverability, but do not turn provider-specific limits into fixed product capacity profiles.
- A replacement adapter must preserve the same least-privilege operation allowlist, source-of-truth boundary, no-PII metadata rule, human approval controls, auditability and fail-closed behavior.

### Current optional Cloudflare adapter inventory — 2 December 2026

- Read-only account inventory found one existing Worker script named `erp`; its settings report no bindings. It remains the pre-existing asset-only Worker and was not modified.
- D1 databases: 0; Workflows: 0; KV namespaces: 0; Queues: 0; Durable Object namespaces: 0; Pages projects: 0; DNS zones returned: 0.
- The R2 list endpoint returned Cloudflare error 10042 (R2 must be enabled in the dashboard). No R2 action was taken.
- No Cloudflare resource, secret, D1 database, Workflow, custom domain, deployment or paid service was created.
- Cloudflare documentation is reference material only if this adapter is selected. The current docs describe configurable per-step retry/backoff/timeout and provider-specific Workflow retention; D1 Free currently lists 10 databases, 500 MB per database, 5 GB account storage and 7-day Time Travel. These figures are not Stockland product requirements and must be rechecked before any future provisioning.

## 4. Technology features to deliver

### A. ERP AI Copilot

- Natural-language questions answered from authenticated, role- and branch-scoped ERP query tools.
- Responses distinguish source facts, calculated metrics and AI recommendations.
- Show the source report/record identifiers and the period/location filters behind each answer.
- Read-only by default. A proposed action is represented as a draft or existing ERP workflow request, never an automatic transaction.

### B. Specialist agent orchestration

One coordinator invokes only the required specialist, rather than running every agent in parallel.

| Specialist | Allowed responsibility | Prohibited authority |
|---|---|---|
| Data Intake | Read approved email/files; extract, normalize, validate, deduplicate and stage data | No final import release or posting |
| ERP Intelligence | Query authorized ERP tools; explain KPIs and operational questions | No writes to business records |
| Operations & Reconciliation | Scheduled comparisons, exception detection, low-stock alerts and proposed replenishment/transfers | No stock movement, adjustment, journal or approval |
| Codex Engineering | Repository inspection, isolated code changes, tests, commits and PRs | No production ERP editing or production database access |

### C. Document and file intelligence

Support approved Gmail and Drive intake, Excel/CSV files, supplier invoices, delivery notes and scanned documents. Extraction and OCR results must include source file identity, confidence, validation errors and duplicate checks. Data flows into the relevant existing staging/import path and waits for its established human release step.

### D. Inventory and business intelligence

Add evidence-grounded analysis for demand by SKU/size/colour/branch, low-stock and excess-stock signals, slow-moving stock, branch transfer recommendations, sales trends and reconciliation variances. Computations must use defined ERP queries and validated formulas; the model explains the results rather than inventing figures.

### E. MCP and approved tool integration

Expose only purpose-built, least-privilege tools to AI systems. Tools must carry explicit read/stage/write semantics, role and location scope, payload schemas, audit metadata and approval requirements. A tool's existence does not confer permission to use it.

### F. Persistent compact memory

Persist task summaries, execution cursors, approved business terminology and references to approved SOPs. Retrieve only the small context relevant to the current user, role, branch and task. Keep personal, payroll, customer/supplier confidential and secret material out of model-provider memory and unprotected vector indexes.

### G. Observability and controls

Provide job/run state, source and destination IDs, retry counts, latency, failure reasons, workflow history, approval waiting state, provider/model usage and redacted audit events. Logs must exclude secrets, signatures, raw attachments and private PII.

## 5. WordPress bridge contract

Every external call must:

- use HTTPS and a dedicated secret held only in platform secret storage;
- sign a canonical request containing method, exact path, timestamp, nonce, idempotency key and body hash using HMAC-SHA256;
- reject invalid signatures, expired timestamps, reused nonces, malformed JSON and oversized payloads;
- enforce idempotency and bounded retries;
- authenticate the originating ERP service separately from the current human actor;
- apply the active ERP profile, capability, row/object and branch/location scope on the WordPress side;
- delegate to existing domain services, record an audit event and return a minimal result;
- fail closed when the service secret, permission profile, source record or requested capability is unavailable.

The external Worker may not choose an approver or impersonate an ERP employee. No REST route may offer an agent a generic SQL, arbitrary CRUD or arbitrary method-dispatch facility.

## 6. Durable job and workflow behavior

The ERP database owns any user-visible business job and its authoritative outcome. The orchestrator/D1 keeps a non-authoritative execution mirror.

Use explicit, bounded states such as `QUEUED`, `CLAIMED`, `RUNNING`, `WAITING_APPROVAL`, `RETRY_WAIT`, `COMPLETED` and `FAILED`. Store an opaque job ID, idempotency key/hash, current step/cursor, attempt count, lease/expiry, timestamps and a final receipt. Do not copy sensitive business payloads into D1. A retry must resume from a verified checkpoint and must not duplicate a business effect.

Cloudflare Workflows is for waiting, retry, orchestration and network-bound operations, not heavy CPU computation or a full Codex CLI runtime. Cron Triggers are merely wake-up/sweeper signals; they are not a substitute for durable business job state.

## 7. Delivery sequence

1. **Codex role alignment:** complete and verify the four existing role definitions against the active 16.2.18 instructions.
2. **Runtime foundation:** add a separate Worker/Workflows project, schema migrations for minimal execution metadata, health/readiness route, request authentication, idempotency and unit/contract tests.
3. **WordPress integration contract:** trace the actual plugin bootstrap and authority/service patterns; add only narrow read/stage REST capabilities with authorization tests.
4. **Data-intake pipeline:** wire Gmail/Drive and document/file intake to existing separate import staging paths; include duplicate detection and human release.
5. **ERP Copilot and specialist tools:** implement scoped query tools, source references, coordinator and compact memory retrieval.
6. **Operations intelligence:** implement discrepancy, demand and replenishment analysis and alerting as recommendations/exceptions.
7. **MCP integrations and control center:** expose approved tools and provide run state, observability and model cost/usage visibility.
8. **End-to-end verification:** test security, access denial, replay, idempotency, retries, workflow resumption, branch scope, importer separation, human approval and no autonomous posting. Deploy only after a separate Owner-controlled infrastructure configuration step.

## 8. Acceptance tests

- Protected 16.2.18 installer bytes and digest are unchanged.
- Four Codex roles consistently recognize the 16.2.18 baseline and repository-only engineering boundary.
- HMAC canonicalization, expiry, nonce replay, body hash, idempotency, payload limits and secret redaction are covered by automated tests.
- D1 migrations are repeat-safe and contain no authoritative Stockland business tables or PII fields.
- Workflow retries/resumption are bounded, observable and do not duplicate effects.
- WordPress bridge denies unauthenticated, expired, replayed, unauthorized, wrong-branch and wrong-object requests.
- Daily POS, Product Master and Receiving remain separate; Daily POS release is Branch Manager-only.
- Tests prove no agent path can approve or post POS, stock movement, receiving, journal, payroll, payment or payout operations.
- AI answers are grounded in authorized source records; recommendations are explicitly labeled and traceable.
- No production data or credentials appear in tests, logs, artifacts or provider requests.
- All CI outcomes are tied to the exact source commit. Skipped/blocked/not-run checks are not PASS.

## 9. Execution status at creation

- Dedicated Git working branch created.
- Four existing Codex agent role files updated to remove conflicting old-version assumptions and define the 16.2.18, isolated-runtime, least-privilege boundaries.
- Worker/Workflows implementation, WordPress bridge, runtime provisioning, and production deployment remain subsequent targets; they are not represented as completed by the role-file update.
- No plugin PHP/JS/CSS/SQL, installer ZIP, production site, production database, or Cloudflare account resource was changed.


## Execution update — source foundation added

- Working branch: `infra/stockland-intelligent-technology-layer-2026-11-29`.
- Pull request: [#164 — Isolate Stockland 16.2.18 intelligent technology layer](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164).
- The branch is 18 commits ahead of the exact canonical base `b61cd19614a64194cc46e89a60d968f6b6695e7e` and has no commits behind it at the latest comparison.
- Added a separate Worker/Workflow source project at `infra/stockland-intelligent-layer/`.
- Added an HMAC-SHA256 signed ingress contract with timestamp expiry, unique nonce, idempotency key, body hash, strict operation allowlist and bounded body reads.
- Added D1 migrations for opaque job/Workflow references, hashes, state and short-lived nonce records only. No ERP business data or PII tables are defined.
- Added a Workflow handoff state `WAITING_FOR_ERP_BRIDGE`. This target does not process business records; the WordPress REST bridge is not yet implemented.
- Added Node security/contract tests and an exact-branch GitHub Actions workflow that runs tests, generates binding types, applies migrations to local D1, and bundles in dry-run mode only.
- The checked-in Wrangler config uses a zero UUID placeholder, disables Workers.dev and preview URLs, and does not contain an account-specific deployment target. Do not deploy it.
- Cloudflare account read-back still shows only the pre-existing asset-only `erp` Worker and no D1 database. The existing Worker was not edited and no Cloudflare resource was created.
- Test/CI state at this update: GitHub connector returned no workflow runs or combined status checks for the new exact head; therefore the tests and dry-run bundle are **NOT RUN / NOT VERIFIED** from this session. Do not treat source files or a pending CI trigger as PASS.

## Next implementation targets

1. Verify and correct the new Worker CI job, package-lock reproducibility and Wrangler configuration against the exact PR head.
2. Trace the live 16.2.18 plugin bootstrap, REST registration, authority/profile/location checks and reusable job/import services.
3. Implement the narrow WordPress bridge with HMAC verification, job ownership/scope checks, and read/stage-only operations.
4. Connect Workflows to that bridge with resumable, bounded processing and exact authorization/approval regression tests.
5. Add approved document intake and grounded read-only assistant tools, followed by MCP and operations dashboards.

No Worker was deployed; no D1 database, secret, DNS change, production host connection, live transaction or production data mutation was performed.


## Execution update — first ERP bridge integration

- Added a dedicated GET route at /wp-json/stockland/v16/agent/insights.
- The route requires the custom WordPress capability stockland_use_agent_bridge and an active Stockland ERP profile. The capability is not granted by code to any existing role; an Owner must separately provision a dedicated service user, assign only its intended location scope and add this capability to that user.
- The route delegates to the existing dashboard_insights query, so existing branch/location scope is applied. It returns only retail aggregate insights, category totals, branch totals and date trend. The recent individual-sale array is explicitly removed before the response is returned.
- The Cloudflare Workflow now has one executable operation, ERP_REPORT_READ, which calls the route over HTTPS using a WordPress Application Password from Cloudflare secret storage. The app-password identity is checked by WordPress and its custom capability/profile checks remain mandatory.
- The Worker validates the returned contract and rejects unknown fields, PII-like record arrays or invalid source/mode metadata. The response result is retained only as Workflow state for the short workflow lifecycle; D1 stores only status and opaque identifiers/hashes.
- All other operations still stop at WAITING_FOR_ERP_BRIDGE. The current source does not expose import create/commit routes or any posting authority to an agent.
- No WordPress service account, Application Password, Cloudflare secret, D1 database, custom Worker, DNS configuration or deployment has been provisioned.

### Authentication clarification

- Agent/client → Worker: HMAC-SHA256 with timestamp, nonce, idempotency key, exact body hash, bounded payload and D1 replay tracking.
- Worker → WordPress read-only insights: HTTPS plus a dedicated WordPress Application Password, enforced by WordPress authentication, the one-user custom capability and Stockland active-profile/location checks. This read-only route has no business write side effects. Any future Worker-to-WordPress mutation must use its own signed/idempotent request contract and the existing business-service approval controls; the current Application Password route must not be expanded into a generic write API.

### Exact-head CI update

- Codex role/configuration check passed on the current branch.
- WordPress bridge contract job passed: PHP 8.3 syntax lint and dedicated Python contract assertions.
- Earlier Worker run passed all eight steps: Node HMAC tests, Wrangler binding/type generation, local D1 migration and dry-run bundle. That pass applied to the Worker foundation before the latest bridge workflow extension.
- The latest exact-head Worker, PHP 8.3/8.4 security/runtime and 16.2.18 disposable WordPress/database installer/E2E jobs were still running at the time of this update. They are not recorded as PASS here.


## Exact-head verification update — current PR head

- Current PR head at this record: `54e8e0c4043cf67db49183600bafceaff0dd0d9c`.
- Intelligent Layer workflow [run 46204251720 — SUCCESS](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46204251720):
  - Worker security/local binding job: PASS — HMAC/request contract tests, Wrangler binding/type generation, clean local D1 migration and non-deploying bundle check.
  - WordPress read-only bridge contract: PASS — PHP 8.3 lint and least-privilege route contract assertions.
- Free-plan Codex configuration workflow [run 46204251791 — SUCCESS](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46204251791): devcontainer/TOML, Codex sandbox roles and policy regressions pass.
- Windows branch-folder agent contract job in [installer verification run 46204251823]: PASS.
- The cumulative WordPress/database verification workflow [run 46204251823] is still IN PROGRESS. Disposable WordPress installation and browser/business/backup/restore steps are not all complete; no overall E2E PASS is claimed.
- The PHP 8.3/8.4 fail-closed security gates [run 46204251772] are still IN PROGRESS; no overall security PASS is claimed.
- Separate earlier Worker foundation run [46203996367] was a successful eight-step pass, but run 46204251720 is the newer exact-head Worker + bridge verification.
- Repository compare remains based on exact source commit `b61cd19614a64194cc46e89a60d968f6b6695e7e`, with 28 commits ahead and 0 behind at the last comparison.

These outcomes verify source and CI behavior only. They do not establish a production deployment, a configured WordPress service account, or a live agent session.


## Repository connector branch-scope correction

During the response-contract test extraction, the GitHub file-creation connector placed two newly-created helper files on the repository default branch despite the supplied working-branch parameter. This was detected by comparing commit ancestry and verifying the PR branch did not contain those files. Both files were immediately deleted from the default branch; a read-back confirmed both paths are absent there. The final response-contract helpers and tests are now embedded in existing `src/security.js` and `test/security.test.js` files on the dedicated working branch. No ERP PHP source, installer ZIP, manifest, or production data was changed by this correction. The default branch history retains the add/delete commits; its current file tree no longer contains either helper file.


## Two-way bridge authentication update

The read-only Worker-to-WordPress call now uses both WordPress Application Password authentication and a separate HMAC-SHA256 request signature. The signed canonical fields are method, path, sorted query string, timestamp, nonce, idempotency key and SHA-256 body hash. WordPress checks a five-minute timestamp window, validates the signature with `STOCKLAND_AGENT_BRIDGE_SECRET`, atomically records each nonce in a uniquely named WordPress option, rejects replay and prunes at most 100 expired nonce entries per request. The Worker uses a separate `ERP_BRIDGE_HMAC_SECRET` secret; it is not the same value as the inbound `AUTH_SECRET` or the WordPress Application Password.

The read-only service remains GET-only and returns aggregate retail insights. No HMAC or Application Password is configured in source or CI, and no credential has been created. WordPress service-account provisioning and secret placement remain separate owner-controlled setup steps.

The current exact-head Worker/bridge CI run after this authentication update has not yet completed; only prior source-head results are valid evidence until the latest head passes again.


## Execution target — signed read-only bridge runtime acceptance and bounded retention

**Target scope:** add a real disposable WordPress REST integration test for the signed `GET /wp-json/stockland/v16/agent/insights` route; make PHP and Worker query canonicalization byte-identical; prove the service capability is not inherited from any existing role; and bound D1/Workflow state retention without changing the protected installer or production environment.

### Implementation record

- Added `ci/qa/agent_bridge_integration.php`, invoked only after the exact-source installer has been installed and the 49-key operational baseline is complete in the disposable WordPress/MySQL/MariaDB matrix.
- Synthetic QA-only fixtures cover a dedicated subscriber-based service user, active Branch Manager ERP profile, one explicit active location assignment, two branch locations and two synthetic closed-sale rows. The test removes its rows, profiles, users and nonce options in a `finally` block.
- The route matrix checks valid HMAC, missing signature, expired timestamp, invalid HMAC, replayed nonce, no dedicated capability, inactive ERP profile and an out-of-scope location. The success response must contain only aggregate insight fields, omit `recent_sales` and contain no personal/individual-sale fields.
- The test checks that no existing WordPress role receives `stockland_use_agent_bridge`, and checks the bounded `wp_options` nonce cleanup (100 expired options per request).
- Added a fixed PHP/Worker HMAC test vector. Worker query canonicalization now sorts keys and uses RFC3986 encoding to match PHP `ksort` + `http_build_query(..., PHP_QUERY_RFC3986)`.
- Added D1 metadata pruning: at most 500 expired nonce rows and 100 workflow-metadata rows older than 30 days per authenticated dispatch. Added the corresponding metadata index migration.
- Configured Workflow state retention to one day after success and three days after error. The existing bridge step remains bounded at two retries, 10-second exponential delay and 30-second timeout. No business write or approval path was added.

### Hosting and owner-controlled boundary

WordPress Application Passwords are core-supported from WordPress 5.6 and use HTTP Basic Authentication over HTTPS. The actual host must pass the `Authorization` header and permit inbound server-to-server REST API calls. InfinityFree's published free-hosting support notice states that its browser-security layer blocks automated inbound REST API/cURL/third-party API requests. If that is the current ERP origin, the production bridge is **BLOCKED by the hosting path** until the provider confirms a supported exception or the Owner selects an API-capable hosting route. Do not bypass the provider's browser-security control.

Owner-only prerequisites remain unchanged: create a dedicated WordPress service user; give it an active Stockland ERP profile and only its intended location scope; assign `stockland_use_agent_bridge` to that user only; create a revocable WordPress Application Password; configure the matching HMAC secrets in protected WordPress configuration and Cloudflare secret storage; provision a separate D1 database and Workflow binding; and verify authenticated REST reachability over the actual HTTPS host. None of those credentials or resources is provisioned by this PR.

### Verification state at this target

- Read-only Cloudflare account inventory checked 2026-11-29: **no D1 databases exist**; the only Worker script listed is the existing `erp` asset Worker. It was not changed. No new resource was created.

- Source implementation: **COMMITTED TO THE DEDICATED PR BRANCH**.
- Disposable WordPress signed-route integration: **CI PENDING** until the exact-head master-installer WordPress matrix completes.
- Worker unit tests, local D1 migration and dry-run bundle: **CI PENDING** on the new exact head.
- PHP 8.3/8.4 security/runtime and fail-closed gates: **CI PENDING** on the new exact head.
- Production hosting Application Password/Authorization-header reachability: **BLOCKED / OWNER HOST CONFIRMATION REQUIRED**.
- Cloudflare resource provisioning, secrets and deployment: **NOT RUN**.
- Protected Owner-verified 16.2.18 reference installer: unchanged; no release, merge or production install is authorized by this target.


## Execution update — 29 November 2026, exact-head verification

### Repository and protected reference

- Refreshed PR [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164) from GitHub rather than relying on the earlier recorded head.
- Source branch: `infra/stockland-intelligent-technology-layer-2026-11-29`; canonical base: `delivery/stockland-full-erp-completion-2026-11-11`.
- Exact base SHA at this verification: `b61cd19614a64194cc46e89a60d968f6b6695e7e`.
- Exact tested PR head before this execution-record/test update: `8c9ce1672dfbe14de2e9561014b0e865831e3a49`.
- Owner-verified immutable 16.2.18 reference remains artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. This PR does not contain or change the protected installer ZIP. No production install, deployment, secret provisioning or live data access occurred.

### Exact-head Actions results

All listed runs were refreshed against the exact tested head above and completed successfully:

| Workflow | Run | Result |
| --- | --- | --- |
| Stockland Intelligent Layer | [46229637728](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46229637728) | PASS — Worker security/local D1 checks and WordPress read-only bridge contract |
| Codex configuration | [46229637739](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46229637739) | PASS |
| 16.2.18 fail-closed security | [46229637747](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46229637747) | PASS — PHP 8.3 and 8.4 |
| 16.2.18 security/runtime | [46229637727](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46229637727) | PASS — PHP 8.3 and 8.4 |
| 16.2.18 master-installer WordPress verification | [46229637800](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46229637800) | PASS — five disposable WordPress/database/PHP matrix jobs; artifact publication was SKIPPED for the PR event |

The signed read-only bridge integration ran successfully in all five WordPress matrix jobs. Each printed:

- PASS valid HMAC, expiry, missing/invalid signature, replay, dedicated capability, active profile, location scope and aggregate-only response.
- PASS bounded WordPress `wp_options` nonce cleanup (100 expired entries per request).
- PASS PHP/Worker canonical HMAC test vector.

The integration uses synthetic QA-only users, branch locations and closed-sale fixtures. It verifies that the response excludes `recent_sales` and personal fields. No live ERP user, sales row, secret or production database was used. The exact-head test also confirms that the custom bridge capability is not added to any existing WordPress role.

### Bridge, retry and retention review

- Worker-to-WordPress signing parity is covered by the shared canonical test vector. The Worker signs method, exact path, canonical query, timestamp, nonce, idempotency key and empty GET body hash. WordPress validates the same request components.
- WordPress replay protection uses an atomic unique `wp_options` insert keyed by a SHA-256 nonce digest. Expired entries are pruned in batches of at most 100 per request.
- Worker D1 nonce entries expire after 10 minutes and cleanup is capped at 500 rows per authenticated dispatch. D1 workflow metadata is non-authoritative and older than 30 days is pruned in batches of at most 100.
- Cloudflare Workflow binding retention is configured to one day after success and three days after error. Its ERP GET step has a 30-second per-attempt timeout, two retries with 10-second exponential backoff (three total attempts). Permanent 401/403 and other non-retryable HTTP responses terminate without repeated retries.
- Cloudflare's current Workflows documentation confirms that `retries.limit` is the number of retries in addition to the initial attempt, and that the configured `default_retention` values control persisted instance-state retention. References: [step retries](https://developers.cloudflare.com/workflows/build/sleeping-and-retrying/), [Workflow retention configuration](https://developers.cloudflare.com/workers/wrangler/configuration/), [Workflow limits](https://developers.cloudflare.com/workflows/reference/limits/).
- D1 migration schemas contain only opaque job/instance identifiers, hashes, operation/status and timestamps, plus nonce/expiry metadata. No ERP business rows, inventory balances, financial journals, payroll, payment or PII columns are present.

### Current Cloudflare account inventory — read only

Inventory was refreshed on 29 November 2026:

- Existing Worker `erp`: asset-only (`has_assets=true`, `has_modules=false`); invocation logs enabled and query-string redaction enabled.
- D1 databases: 0.
- Cloudflare Workflows: 0.
- No new service resources or secrets were created. The existing `erp` Worker was not changed.

The checked-in Worker configuration remains intentionally undeployable: `workers_dev=false`, `preview_urls=false`, and the D1 binding retains its zero-UUID local placeholder. No production or preview deployment was attempted.

### WordPress Application Password and host compatibility

WordPress core Application Passwords are supported from WordPress 5.6 and authenticate REST calls with HTTP Basic Authentication over HTTPS. The actual hosting path must preserve the `Authorization` header and allow server-to-server REST requests. Reference: [WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/) and [Application Passwords](https://developer.wordpress.org/advanced-administration/security/application-passwords/).

The repository README records that InfinityFree free-hosting browser security blocks automated REST/API clients. A separate hosting path was reported in an older Owner handoff, but the current origin/host and its ability to accept authenticated server-to-server REST requests have not been independently verified. Therefore Application Password support is **CODE-SUPPORTED / HOST PATH NOT VERIFIED**. Do not attempt to bypass provider browser-security controls. No credential should be created until the actual host is confirmed as API-capable.

### Reproducibility finding

`infra/stockland-intelligent-layer/package.json` pins Wrangler directly to `4.169.0`, but there is no committed `package-lock.json`; the current Worker CI uses `npm install`. Direct dependency version is pinned, but the full transitive dependency graph is not yet lockfile-reproducible. This is **OPEN** and must be corrected before provisioning or deployment. No deployment is authorized or attempted.

### Next safe target — document-intake contract guardrails

The next implementation target is a connector-gated document-intake contract, not a new importer:

1. The authorized ERP user must explicitly select the destination. The model must not infer a posting destination from an attachment.
2. Daily POS remains its existing `DAILY_SALES` preview/staging path. Only the assigned Branch Manager can release a READY/PARTIAL job; uploading or validating never releases it.
3. Product Master remains its separate `PRODUCT_MASTER` preview/staging path. Management/Owner retain its existing commit authority. Product Master cannot set stock quantities; physical stock belongs to Warehouse Receiving.
4. Receiving remains the approved Central Warehouse purchase-order flow: Management entry, independent Owner approval, then an active Warehouse Manager records actual accepted quantities against the approved PO. Legacy free-form receipt creation/completion returns `purchase_order_required` and HTTP 409.
5. The Worker currently accepts only the opaque `erp_job_id` and allowlisted operation; `INTAKE_VALIDATE` remains `WAITING_FOR_ERP_BRIDGE`. No Worker route calls the Daily POS release, Product Master commit, PO receive, or a generic SQL/CRUD endpoint.
6. Connector reads must be read-only and scoped to approved Gmail labels/Drive folders. Do not mark, move, label, delete, send or reply to mail. Keep attachment bytes out of D1, logs, provider model prompts and unapproved storage. Preserve source identity and SHA-256 in a controlled audit record; retain the original file only in an Owner-approved encrypted/private storage path.
7. The current ChatGPT tool inventory exposes Gmail actions but no Google Drive connector. No mailbox was read and no OAuth app credentials exist in this repository. End-to-end Gmail/Drive intake is therefore **BLOCKED** until a supported Drive connector and approved runtime OAuth/storage path exist.

Regression coverage has been added to `ci/qa/test_intelligent_agent_bridge_contract.py` to keep the three existing import/receiving paths separate and to ensure the external intake operation remains disabled until its own bridge contract and tests exist. This is a static contract guard, not proof of a working Gmail/Drive connector.

### Owner-controlled prerequisites still open

- Dedicated WordPress service account with an active ERP profile and only its intended branch/location scope.
- Assign `stockland_use_agent_bridge` to that service account only; do not add it to existing roles.
- Create a revocable WordPress Application Password for that account.
- Configure separate secrets: Cloudflare `AUTH_SECRET`, Cloudflare `ERP_BRIDGE_HMAC_SECRET`, WordPress `STOCKLAND_AGENT_BRIDGE_SECRET`, and the ERP Application Password in Cloudflare secret storage. None is committed or provisioned.
- Verify the actual WordPress host supports authenticated server-to-server REST over HTTPS.
- Recheck Cloudflare account inventory, plan/limits and official documentation immediately before any D1/Workflow provisioning. The current inventory is zero D1/Workflow resources.
- Add a committed lockfile and switch CI to a clean `npm ci` workflow before any deployment.

### Notion execution record

The controlling Notion pages were searched and read. The workspace's previously reported block quota prevents reliable creation/appending of a new execution record; no new Notion page was created. This repository plan and PR remain the current engineering record until the Notion quota is resolved.


## Execution target — deterministic Worker dependency lock

**Target opened:** 29 November 2026  
**Base source SHA:** `369577a8e9178e7b3eaf30c56cdfa93951e79c1f`  
**Target branch:** `infra/stockland-intelligent-technology-layer-2026-11-29`  
**Scope:** Generate the npm lockfile from the exact Node 22 CI checkout, review the resolved dependency graph, commit the lockfile, and change the Worker verification job from `npm install` to `npm ci`.

**Reason:** The direct Wrangler dependency is pinned to `4.169.0`, but the project previously had no committed `package-lock.json`; therefore transitive dependencies were not reproducible across CI runs. This must be closed before any Cloudflare provisioning or deployment.

**Expected files:** `.github/workflows/stockland-intelligent-layer.yml`, `infra/stockland-intelligent-layer/package-lock.json`, and this execution plan.

**Acceptance:** The lockfile is generated by npm in the exact Node 22 CI environment; the lockfile is reviewed for the pinned Wrangler version and package integrity; a follow-up exact-head run must pass `npm ci`, Worker unit tests, Wrangler type generation, local-only D1 migrations, and Worker dry-run bundling. No remote deployment, secrets, D1 database, Workflow resource, ERP transaction, or protected installer change is part of this target.

**Safety:** Keep the original 16.2.18 reference installer unchanged. Keep the branch and PR review-only. Do not use Codespaces, production credentials, paid services, or external business data. Do not enable any business write operation.

**Notion record:** The controlling Notion decisions were fetched and reviewed, but the workspace currently prevents creation/appending of a durable execution block due its block quota. This repository plan is being used as the execution record until that quota is resolved.

**Status before implementation:** IN PROGRESS — exact-head lockfile bootstrap job committed; generated lockfile not yet reviewed or committed; final `npm ci` gate NOT RUN.


### Execution update — deterministic Worker dependency lock

- The exact-branch bootstrap checkout was `295a356290fb336404d65017b2841db094ed9ef6`; its source-tree SHA was `178975bca0fcbcf4be9d324abd8ee23533f2e240`.
- Node/npm used by the generator: Node `v22.23.5`, npm `10.9.9`.
- Generated `package-lock.json`: lockfile format v3, 134 package records, Wrangler remains exactly `4.169.0`, file size 68,474 bytes, SHA-256 `b0c16546c7eab4c75b60e3eaa370de09ff64793a5a7b2db618e234bf9f63cb6b`.
- Exact-source bootstrap workflow [run 46232441351](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232441351) passed the generated-lockfile clean install (`npm ci`), Worker tests, Wrangler type generation, local D1 migration, and dry-run bundle. The job also committed the generated file to this isolated branch; commit `330ce8ffea25d5da66e2824badfaf18acdc9dbff` (`build: lock Worker dependency graph [skip ci]`).
- Artifact `15298302195` contains the exact lockfile and source receipt; outer artifact SHA-256 `48f632bdf8728909f09d5446f8ac7594c47fa2696d224d96bbb636202f7e9534`.
- The temporary lockfile bootstrap job is being removed now. The permanent Worker CI install step will use `npm ci` against the committed lockfile.
- Final exact-head CI after removing the bootstrap job and switching the permanent workflow to `npm ci`: **PENDING**.
- No deployment, resource creation, secret provisioning, production data access, or protected installer modification occurred.


### Execution update — lockfile finalization and workflow isolation

- The lockfile is committed at `330ce8ffea25d5da66e2824badfaf18acdc9dbff`; the branch copy is 68,474 bytes, lockfile v3, 134 package records, and pins Wrangler `4.169.0`.
- The temporary lockfile bootstrap job has been removed. The permanent Worker job now uses `npm ci --no-audit --no-fund`.
- During the final workflow review, an escaped expression was found in the concurrency group: `\${{ github.event.pull_request.number || github.ref }}`. That made the group literal rather than PR-specific and could cause unrelated runs to cancel one another. The final workflow commit will correct it to a real GitHub Actions expression, `${{ github.event.pull_request.number || github.ref }}`.
- Current pre-fix source head: `561b69b40f02523bfe1f55f04a83082008a493f6`.
- Final exact-head verification after the concurrency correction: **PENDING**.


## Exact-head verification — 29 November 2026

**Tested PR head:** `1dbcbfa1b9d8aa6597428d2a75318e2781a9e728`  
**Canonical base:** `delivery/stockland-full-erp-completion-2026-11-11` at `b61cd19614a64194cc46e89a60d968f6b6695e7e`  
**PR:** [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164), open, Draft, unmerged.

All exact-head workflows associated with this PR head completed successfully:

| Gate | Exact-head run | Result |
| --- | --- | --- |
| Intelligent Layer | [46232675922](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232675922) | PASS — `npm ci`, 18 Worker tests, Wrangler types, local D1 migration and Worker dry-run |
| Codex configuration | [46232676002](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232676002) | PASS |
| Fail-closed security | [46232675917](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232675917) | PASS — PHP 8.3 and 8.4 |
| Security/runtime | [46232675924](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232675924) | PASS — PHP 8.3 and 8.4 |
| Master-installer WordPress verification | [46232675926](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46232675926) | PASS — five disposable WordPress/database/PHP jobs and Windows folder-agent contract; artifact publication SKIPPED for PR event |

The signed read-only bridge integration passed in the five disposable WordPress/database/PHP jobs. The test covers valid HMAC, missing/expired/invalid signatures, replayed nonce, dedicated capability, active/inactive profile, in-scope/out-of-scope location, aggregate-only response with personal fields and `recent_sales` excluded, bounded nonce cleanup, and the PHP/Worker canonical HMAC vector. The test uses synthetic QA-only data.

The final Worker workflow now uses the committed lockfile with `npm ci`. The concurrency group expression is valid and scoped to the PR number (or branch ref for push runs), preventing unrelated PR executions from sharing a literal group.

The master-installer verification workflow builds a disposable test package from the PR checkout to exercise the existing install/upgrade test harness; it does not publish a PR installer artifact. The protected Owner-verified reference artifact `14764621822` and inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601` remain unchanged. The PR changed-file list contains no installer ZIP.

**Disposition:** READ-ONLY INTELLIGENT LAYER BASELINE TESTED PASS. PR remains Draft and unmerged. This does not authorize deployment, credential provisioning, production installation, or business posting.

**Remaining external prerequisites:** dedicated WordPress service account with active scoped ERP profile; one-user-only capability assignment; revocable Application Password; separate HMAC secrets in approved secret storage; owner-confirmed API-capable HTTPS host with Authorization-header preservation; and separate Cloudflare D1/Workflow resources. Cloudflare inventory remains 0 D1 and 0 Workflows; existing `erp` Worker remains asset-only. No secrets or resources were created.

**Next target:** design and test a connector-gated document-intake contract only. Gmail/Drive source access and private file storage remain blocked until an approved Drive connector and an Owner-approved encrypted/private storage path are available. The existing Daily POS, Product Master, and Receiving staging paths remain distinct; no automatic release, commit, receipt, inventory movement, journal, payroll, payment, or payout is enabled.


## Execution target — connector-gated document-intake contract (29 November 2026)

**Target opened against PR head:** `75700a28fe7ae060ea1f0ed62c37045545eafa59`  
**Canonical base:** `delivery/stockland-full-erp-completion-2026-11-11` at `b61cd19614a64194cc46e89a60d968f6b6695e7e`  
**PR:** [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164), open, Draft, unmerged.

### Pre-target review

- Read the current dated directive at the top of `AGENTS.md` and the complete latest intelligent technology-layer execution plan from the exact PR branch.
- Searched and read the applicable Notion decisions: [Source Intake Fail-Closed Correction — 14 Nov 2026](https://app.notion.com/p/4186db0f767e81a5964de4ec57246ca4), [Cloudflare Free Plan & Exact 16.2.18 Environment — 14 Nov 2026](https://app.notion.com/p/4186db0f767e81e8a860dedddd3f8cd3), [Canonical Release Audit & Acceptance Gates](https://app.notion.com/p/3fc6db0f767e81f2a3bbe644048054f9), and [16.2.13 Cumulative Deep Audit & Release Reconciliation — 9 Nov 2026](https://app.notion.com/p/4136db0f767e81ee87cec44eac9c4340). No newer matching document-intake decision was returned by the workspace search. The Notion workspace's existing block quota still prevents creation/appending of a durable execution record; this repository plan is the execution record until that quota is resolved.
- Refreshed PR metadata, changed-file list, branch ref, discussions, reviews, review threads, exact-head workflow runs and job logs. PR #164 has no comments, reviews or inline review threads at this checkpoint.
- The protected Owner-verified installer remains artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. The PR changed-file list contains no installer ZIP.

### Exact-head signed read-only bridge verification

All five latest PR-triggered workflows associated with exact head `75700a28fe7ae060ea1f0ed62c37045545eafa59` completed successfully:

| Gate | Run | Result |
| --- | --- | --- |
| Stockland Intelligent Layer | [46233034703](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46233034703) | PASS — Worker security, local-only D1 migration, dry-run bundle and WordPress bridge contract |
| Codex configuration | [46233034736](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46233034736) | PASS |
| 16.2.18 security/runtime | [46233034712](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46233034712) | PASS — PHP 8.3 and 8.4 |
| 16.2.18 fail-closed security | [46233034665](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46233034665) | PASS — PHP 8.3 and 8.4 |
| Master-installer WordPress verification | [46233034660](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46233034660) | PASS — five disposable WordPress/database/PHP matrix jobs; PR artifact publication skipped |

The signed WordPress read-only bridge integration passed in all five matrix jobs. Each job log confirms valid HMAC; missing, expired and invalid signatures rejected; nonce replay rejected; dedicated capability required; active profile required; out-of-scope location rejected; aggregate-only response with `recent_sales` and personal fields excluded; bounded `wp_options` nonce cleanup; and PHP/Worker canonical HMAC parity. Synthetic QA users, locations and closed-sale fixtures only. The integration also verifies the bridge capability is not assigned to any existing WordPress role by default.

The master-installer logs contain expected 4xx/5xx observations during the explicitly labelled 16.2.13 pre-upgrade baseline phase, including the legacy procurement receipt failure. The same receipt workflow passed with HTTP 200 and replay protection in the exact 16.2.18 disposable installation; the in-place upgrade, 86-table snapshot comparison, gated HR migration and resilience checks then passed. These expected legacy baseline observations are not current 16.2.18 failures and are not silently relabelled as successful baseline transactions.

### Next target scope

Create a machine-readable, **contract-only and disabled** document-intake specification plus static regression tests. This target does not implement a connector, file downloader, OCR/model pipeline, importer, new WordPress REST route, or business mutation.

Expected files:
- `infra/stockland-intelligent-layer/contracts/document-intake.v1.json`
- `ci/qa/test_document_intake_contract.py`
- `infra/stockland-intelligent-layer/README.md`
- This execution plan.

Acceptance requirements:
1. Gmail and Google Drive are declared read-only and restricted to Owner-approved labels/folders. No mark-read, label, move, delete, send, reply, share, create or update operation is permitted. The current runtime connector inventory has Gmail actions but no supported Google Drive connector; neither mailbox nor Drive content is read by this target.
2. The authorized ERP user must explicitly select exactly one destination: `DAILY_SALES`, `PRODUCT_MASTER`, or `RECEIVING`. Missing, ambiguous or unsupported destination fails closed. The model may suggest but must never infer or select a destination.
3. Daily POS intake can only prepare a preview for the existing `/wp-json/stockland/v16/import/daily-sales/preview` path. It cannot call the commit/release path; the assigned Branch Manager remains the final and sole Daily POS release approver.
4. Product Master intake can only prepare a preview for the existing `/wp-json/stockland/v16/import/products/preview` path. It cannot call commit; existing Management/Owner authority remains in force. Product Master must never set physical stock quantities.
5. Receiving remains the existing Central Warehouse purchase-order process: Management entry, separate Owner approval, then an active Warehouse Manager records actual accepted quantities against an approved PO. Free-form receipt creation/completion remains rejected with `purchase_order_required` / HTTP 409. The external intake layer cannot invoke the receive route.
6. Attachment bytes, message bodies and document content must not enter Worker requests, D1, execution logs, model prompts or unapproved storage. Source identity and content SHA-256, if later captured, belong only in an approved ERP-controlled audit record. File download remains disabled until an Owner-approved encrypted/private storage path and recovery controls exist.
7. Worker dispatch remains limited to `erp_job_id` and `operation`; `INTAKE_VALIDATE` remains `WAITING_FOR_ERP_BRIDGE`. No generic SQL/CRUD, direct MySQL, or business posting endpoint is added.
8. Static tests verify the contract against the existing WordPress import/receiving routes and the Worker allowlist/inert workflow behavior. Static contract tests are not described as live Gmail/Drive integration tests.

**Safety:** no production files/data, user mail, Drive content, personal/HR/customer/supplier data, OAuth credentials, secrets, private storage, Cloudflare resources or deployments. Do not alter the existing `erp` asset Worker. No change to POS/Product Master/Receiving business approval or posting behavior.

**Status at target opening:** signed read-only insights integration PASS on exact head; document-intake connector execution BLOCKED by absent supported Drive connector and unapproved encrypted/private file storage; contract-only implementation NOT YET COMMITTED.


### Execution result — connector-gated document-intake contract

**Implementation code head:** `e6760e02bb85cd69372ed4da8601a2dbd95259d1`  
**PR:** [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164), still open and Draft.

Committed target files:
- `infra/stockland-intelligent-layer/contracts/document-intake.v1.json` — machine-readable, explicitly disabled contract.
- `ci/qa/test_document_intake_contract.py` — nine static fail-closed tests covering source scope, explicit destination, all three existing ERP paths, inert Worker intake operation, content/PII exclusions and Owner gates.
- `infra/stockland-intelligent-layer/README.md` — operational boundaries and enablement prerequisites.
- `.github/workflows/stockland-intelligent-layer.yml` — runs both bridge and document-intake static contract tests on the feature branch and PR.
- This plan — target opening and result record.

Relevant commits:
- Plan-first target record: `ccaa336fb321c125bd87986c2416782f13354f71`
- Contract manifest: `bd1c3506e7bfa445ac286ec1eec52d474c394b4d`
- Static test: `c53a3f4d6da4a745d2bd39b89084e8e5bf2e8060`
- CI wiring: `700b4f83491b4b5a191f72a2a522e1121ecee93d`
- Manifest format correction: `1a53940517413c49aacbaf2c5aeb1c4d010c443e`
- README boundaries: `dc6420e3671607a51b70ea6a8089050e6ced85cc`
- Test root-cause fix: `e6760e02bb85cd69372ed4da8601a2dbd95259d1`

### Exact-head CI evidence on implementation head `e6760e02bb85cd69372ed4da8601a2dbd95259d1`

| Gate | Run | Result |
| --- | --- | --- |
| Intelligent Layer, including Worker and both Python contract suites | [46234743131](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234743131) | PASS — 18 Worker tests; 20 Python tests; Wrangler types; local-only D1 migration; dry-run bundle |
| Codex configuration | [46234743075](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234743075) | PASS |
| PHP 8.3/8.4 security and runtime | [46234743157](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234743157) | PASS |
| PHP 8.3/8.4 fail-closed security | [46234743096](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234743096) | PASS |
| WordPress/database/PHP/browser/upgrade acceptance | [46234743107](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234743107) | PASS — all five disposable matrix jobs plus Windows branch-folder contract job |

The first contract-test attempt, run [46234667062](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46234667062), exposed one test-only failure: the static receiving-route matcher used a double-escaped regex literal and did not match the actual PHP route string. The full job log was read. The test was corrected to match the repository's actual literal; no PHP business code was changed. The exact implementation-head rerun above passed all 20 Python tests.

The five final WordPress matrix logs each independently confirm the signed read-only bridge tests passed: valid signature, expiry, missing/invalid signature, replayed nonce, dedicated capability, active profile, assigned-location scope, aggregate-only response, bounded nonce cleanup and PHP/Worker canonical HMAC parity. They also confirm the 16.2.18 synthetic procurement receipt and replay returned HTTP 200. MySQL 8's 16.2.13 pre-upgrade baseline section records the expected legacy receipt HTTP 500; the harness labels it as expected baseline behaviour, then the 16.2.18 post-upgrade path and snapshot/resilience checks pass. No failure was hidden or reclassified.

The master-installer workflow's `Publish downloadable one-pack installer artifact` job was **SKIPPED** for this PR. Disposable test builds/evidence were not promoted. The protected Owner-verified installer artifact `14764621822` and digest `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601` remain the immutable reference; the PR changed-file list contains no installer ZIP.

### Target disposition

| Item | State |
| --- | --- |
| Signed read-only insights route and disposable integration | PASS |
| Connector-gated document-intake contract and static regression tests | PASS |
| Daily POS / Product Master / Receiving separation | PASS — contract matches existing routes and authorities |
| Gmail ERP-runtime OAuth and Owner-approved label scope | NOT CONFIGURED |
| Google Drive connector and Owner-approved folder scope | BLOCKED — no supported Drive connector in current tool inventory |
| Owner-approved encrypted/private file storage, key rotation, recovery and encrypted backup | BLOCKED — not provisioned or approved |
| Actual Gmail/Drive intake, attachment download, OCR or file parsing | NOT RUN / DISABLED |
| Cloudflare D1/Workflow provisioning, secrets and deployment | NOT RUN — no provisioning authorized; account inventory will be rechecked before any future provisioning |
| Live ERP / production data / production credentials | NOT ACCESSED |
| PR merge, formal release, install or deployment | NOT PERFORMED |

Remaining Owner-controlled prerequisites for the existing read-only Worker bridge are unchanged: a dedicated WordPress service user with an active scoped ERP profile/location; assignment of `stockland_use_agent_bridge` to that user only (never an existing role); its WordPress Application Password; matching inbound/outbound HMAC secrets in the supported WordPress environment and Cloudflare secret store; and separate Cloudflare D1/Workflow resources. No credential or resource was created.

Document-intake enablement additionally requires Owner-approved Gmail labels and runtime OAuth, a supported Drive connector and folder scope, encrypted private storage plus key/recovery/backup controls, an explicit destination-selection UI and exact-head integration/security tests. Until then, no mailbox or Drive content is read and the Worker `INTAKE_VALIDATE` operation remains inert.

**Next engineering target after this contract:** grounded read-only ERP intelligence beyond the existing aggregate insights route. It must be separately planned and must not add generic SQL/CRUD or business write capabilities.


## Execution target — Agent Configuration Room foundation (30 November 2026)

**Target branch:** `infra/stockland-intelligent-technology-layer-2026-11-29`  
**Product boundary:** existing Stockland ERP 16.2.18; protected reference installer remains immutable.

### Planned implementation

Deliver the first ERP-native Agent Configuration Room increment in the existing PWA and WordPress/PHP control plane:

- A Management/Owner-only configuration page using the existing `stockland_manage_settings` capability.
- A versioned agent registry stored as configuration metadata in the existing WordPress options store; no new ERP business tables.
- Specialist templates for Product/Catalog, Inventory/WMS, Retail/POS, Wholesale/Procurement, Finance Intelligence, HR/Payroll, Management Intelligence, Data Intake and Operations/Reconciliation.
- A capability catalogue that marks only the existing aggregate-only retail insights capability as available. Other capabilities remain planned and unassignable.
- Model-provider preferences without API-key or credential fields. Providers remain unconfigured until a separately secured Model Gateway exists.
- Draft, suspended and retired configuration states. Activation is fail-closed while the Worker runtime is source-only and undeployed.
- Configuration-only validation, explicitly not a live model evaluation or an agent execution.
- Append-only audit events for create/update/validation; no business transaction or approval route is added.

### Expected source changes

- `src/stockland-erp-app/includes/rest/class-rest-app.php`: scoped GET/POST configuration endpoints; strict allowlists; no generic SQL/CRUD; configuration validation; audit events.
- `src/stockland-erp-app/assets/app.js`: native Agent Configuration Room navigation, registry view, specialist templates, edit/duplicate/retire, save and configuration-validation interactions.
- `ci/qa/test_agent_platform_room_contract.py`: contract assertions for authorization, supported capability set, non-executable states, audit and UI integration.
- `.github/workflows/stockland-intelligent-layer.yml`: exact-source PHP/JavaScript and control-plane contract checks.
- This document: implementation and exact-head verification receipt.

### Acceptance and safety boundary

- Only Owner and Management profiles with the existing settings capability can use the configuration endpoints.
- Unknown configuration fields, unapproved capabilities, unsupported roles, secrets and an ACTIVE status are rejected.
- The only assignable capability is the already implemented scoped read-only aggregate insight tool. It does not grant data access by itself; the existing dedicated service-user/WordPress bridge controls remain mandatory.
- The room cannot approve/release/post POS, Product Master, Receiving, stock movements, journals, payroll, payouts or payments.
- No new service resources, secrets, provider calls, Gmail/Drive content reads, production data access, installer rebuild, merge, release or deployment are part of this target.
- Runtime execution, orchestration, compact memory, knowledge connectors, real model evaluation and operational observability remain subsequent work and must not be shown as available.

**Target disposition at opening:** PLANNED — no implementation changes in this record yet.


## Implementation update — ERP-native Agent Configuration Room foundation

- Added a Management/Owner control-plane interface in the existing 16.2.18 PWA, gated by the existing `stockland_manage_settings` capability.
- Added strict configuration endpoints for registry read, agent profile save and configuration-only validation. Profiles are metadata in an existing WordPress option; no new ERP business tables, alternate identity system, generic CRUD or SQL tool were added.
- Added nine specialist templates, a capability/tool catalogue, provider preferences and explicit knowledge/runtime readiness states. Only the already implemented aggregate-only retail insights capability is assignable.
- Added Draft, Suspended and Retired configuration states. The API rejects Active; no activation, model call, provider request or workflow execution is possible from the room.
- Agent configuration changes and validation receipts append to the existing Stockland audit chain. Saves use a bounded advisory lock and database transaction.
- Added static control-plane contract tests and exact-source JavaScript/PHP checks to the intelligent-layer workflow.
- The room's Validate Configuration action is a deterministic metadata check only. It is not the Evaluation Centre, a live model evaluation or an agent run.

### Remaining platform work

The complete platform is not yet finished. Specialist runtime/orchestration, provider adapters and protected secret storage, approval-aware workflow execution, knowledge connectors, approved Gmail/Drive intake, persistent compact memory, the real Evaluation Centre, MCP exposure, operational observability, Cloudflare resource provisioning and authenticated live-host bridge setup remain subsequent targets. The current Worker stays undeployed, provider credentials remain absent, and no production ERP data or installer bytes are changed.

### Exact-head acceptance for this increment

Record the implementation commit and exact Actions outcomes after the branch update. Pending, skipped or not-run checks must not be called PASS.


### First exact-head CI correction

The first run on implementation head `66a4471eb552ba4d7074c2e04fd85ceee867f1ae` passed PHP 8.3 syntax and Worker checks but failed the newly added Node syntax step because a single-quoted UI string contained an unescaped apostrophe. The failure was confined to new PWA presentation text; no ERP business route or installer file was changed. The registry loader was also hardened so an unavailable registry shows a retry state instead of continuously retrying. Both corrections are included in the next exact-head commit; the full job must pass before this increment is treated as verified.


### Exact-head verification — Agent Configuration Room implementation

**Implementation commit:** `5dbba16833355154424139cef361644f3d190381`  
**Workflow:** [Stockland Intelligent Layer run #46326888115](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46326888115) — **SUCCESS**.

| Check | Exact result |
|---|---|
| PHP 8.3 syntax — `class-rest-app.php` | PASS — no syntax errors |
| Node 22 syntax — ERP PWA `app.js` | PASS |
| Python bridge, document-intake and Agent Room contracts | PASS — 27 tests |
| Worker HMAC/request contracts | PASS |
| Wrangler binding/type generation | PASS |
| D1 migrations | PASS — applied to the local CI simulator only |
| Worker bundle | PASS — dry-run only; no deployment |

The initial run on the preceding code commit failed at the Node syntax step because a new UI help sentence contained an unescaped apostrophe. The sentence was corrected, the failed retry-loop behavior was guarded, and the corrected exact-head run above passed both jobs. No ERP business rule or production installer was changed in that correction.

**Verified scope:** PHP syntax, JavaScript syntax, source-contract assertions, Worker tests, local D1 migration and dry-run bundling. This is not authenticated live-host acceptance, a deployed Agent Platform, an end-to-end model call, or production authorization.


## Execution target — branch-scoped inventory summary read contract (30 November 2026)

**Opening source:** PR #164 head `eca72d8f753f0cddd73ce0f528228086646308db`; canonical base `b61cd19614a64194cc46e89a60d968f6b6695e7e`.

### Objective

Close the implementation and verification gap for the second narrowly scoped ERP read-only intelligence operation, `ERP_INVENTORY_SUMMARY_READ`. Its PHP route and Worker handler are already present on the opening branch head, but they are not accepted until the contract, regression suite and exact-head CI pass.

### Required behavior

- Only authenticated `GET /wp-json/stockland/v16/agent/inventory-insights` is exposed; no query filters, generic SQL, CRUD, file intake or write route.
- The bridge service identity must have an active, explicitly assigned branch-scoped Stockland ERP profile and at least one active location. Owner, Management and Auditor company-wide profiles are not eligible for this service identity, even if the custom bridge capability is manually assigned.
- The existing `stockland_use_agent_bridge` capability remains per-user only and is never added to existing roles.
- The fixed aggregate query reads the ERP stock ledger, active reservations and in-transit transfer quantities. It returns at most 50 assigned locations and no SKU, variant, product, transfer, employee, customer, supplier, payroll or other person-level rows.
- Active Product Master SKU count is a global catalog count repeated as context per authorized location; the top-level total counts it once, not once per location. Physical, reserved, available, inbound and over-reserved location metrics are summed across the authorized locations.
- Worker response validation requires exact keys, unique location IDs, consistent catalog counts, finite quantities and matching aggregate totals. Response bytes remain bounded. The operation remains read-only and source-only.
- The existing retail-insights route keeps its separate period/location query contract. Daily POS, Product Master and Receiving remain separate and unchanged.

### Regression and acceptance

- Add the missing machine-readable inventory-summary contract referenced by the existing Python suite.
- Correct the document-intake static assertion so the inert intake operation remains blocked while the two explicitly implemented read-only operations remain allowed.
- Extend disposable WordPress integration with synthetic-only negative authorization cases, inventory HMAC/replay checks, assigned-location isolation, aggregate reconciliation and forbidden-field assertions.
- Test the global catalog-count total across multiple locations in Worker unit tests.
- Run Worker/Python contracts, PHP lint, WordPress/database/browser acceptance, PHP 8.3/8.4 runtime/security and fail-closed gates on the exact branch head. Read all failures and repair root causes.
- No external account resources, credentials, model providers, production data, installer artifact, release, merge or deployment are part of this target.

**Opening evidence:** Intelligent Layer push run [#46361740791](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46361740791) failed on `eca72d8f753f0cddd73ce0f528228086646308db`. Full WordPress bridge contract job log identified two test/contract defects: the referenced inventory contract file was missing, and the document-intake test still expected the former single-operation Worker condition. PHP lint, JavaScript syntax, Worker tests, Wrangler type generation, local D1 migration and dry-run bundle passed in that run. This target remains **IN PROGRESS / NOT ACCEPTED** until corrected exact-head CI evidence is recorded.


### Implementation review — inventory aggregate semantics and Agent Room capability parity

**Review source:** PR #164 opening head `260773106b05c9380f360c7285e7ce1326e516da`.

- The first inventory integration failure at [run #46361740791](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46361740791) was read in full. It was a missing contract file plus a stale document-intake assertion; the current branch contains the contract and the two-operation assertion.
- A subsequent source review found that the Worker validator summed the global Product Master catalog count across every location, while the PHP endpoint intentionally counts that global catalog once in top-level totals. The validator is corrected to require the same catalog count on each location, compare the top-level value once, and sum only location metrics.
- The regression suite now covers multi-location consistency, a correctly single-counted global catalog, double-count rejection, inconsistent per-location catalog counts, empty scope, forbidden row-level fields, mismatched totals and the 50-location bound.
- The Agent Configuration Room catalogue and validator expose two assignable read-only capabilities now implemented by explicit scoped contracts: retail aggregate insights and branch-scoped inventory summary. UI help text is aligned; all other capabilities remain planned/disabled. Audience selection still grants no ERP access and does not replace the dedicated service-account authorization.
- Exact-head Worker, Python, PHP, disposable WordPress/database/browser, PHP 8.3/8.4 security and fail-closed workflows are **PENDING** for the corrected commit. The preceding run #46326888115 tested the earlier Agent Room implementation commit only; it is not evidence for the inventory contract.
- No production ERP data, Owner credentials, Cloudflare resource, installer, live site, or business transaction was accessed or changed.


## Integrated 16.2.18 installer composition — 30 November 2026

The Agent and Technology layer is now an explicit part of the **same one-pack 16.2.18 maintenance installer**, not a competing product or a stand-alone WordPress integration ZIP.

- The existing ERP plugin remains the one application and system of record. Its ERP-native Agent Configuration Room, specialist templates, role/audience configuration, capability catalogue, audit trail, signed read-only retail insights route and aggregate inventory route are included in the plugin source.
- The deterministic master-installer builder additionally packages the reviewed Cloudflare Worker/Workflows source under `resources/intelligent-layer/worker/` inside the same installer ZIP. The bundle includes Worker entry, HMAC/security logic, bounded Workflow orchestration, retention helper, D1 metadata-only migrations, read-operation and disabled-intake contracts, pinned npm lockfile, tests, Wrangler template and runbook.
- The service source is present in the WordPress plugin archive for one-pack distribution and traceability. It is **not executed by PHP**, does not connect to ERP MySQL and does not deploy itself. Cloudflare Worker, D1 and Workflow resources remain separately provisioned infrastructure, requiring explicit Owner control and current account/plan verification.
- The Agent Configuration Room is still configuration-only. The only assignable capabilities are the tested, scoped, aggregate-only retail insights and inventory summary reads. Agent activation, model calls, document download, Gmail/Drive ingestion, business writes and posting remain disabled.
- The four `.codex/agents` files remain repository engineering configuration, not customer-facing installer payload. No Developer Agent or self-editing production agent is installed.
- The separate Workbench overlay ZIP is not used as the master package source: its duplicated installer copies have conflicting digests, and its direct OpenAI provider gateway is not part of the selected no-model-spend/Worker-boundary runtime. The safe ERP-native Agent Configuration Room and tested Worker source are instead bundled by the canonical builder.
- New package identity is the exact tested source checkout, regenerated manifest, installer SHA-256 and Actions artifact ID. The original Owner-verified reference artifact `14764621822` / SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601` remains immutable and separate.
- PR verification will upload a draft Actions artifact only after the full disposable WordPress/PHP/database and Windows-folder checks pass. It will not create a GitHub Release/tag, merge the PR, install or deploy to production.

### Installer acceptance gates

1. The plugin version header, runtime constant and manifest all remain `16.2.18`.
2. Archive CRC, exact member inventory and SHA-256 of each plugin and Worker source file match the exact source checkout.
3. The Worker bundle includes no `.dev.vars`, real credentials, private keys, application data, D1 production identifiers, or deployed Cloudflare resource.
4. D1 migrations remain limited to opaque workflow/idempotency and nonce metadata; no business ledger, stock, finance, payroll, payment or personal record tables.
5. The WordPress installer E2E continues to install the same single plugin archive and verifies the Agent Configuration Room/read-only bridge while the Worker source remains inert.
6. The Actions maintenance artifact is distinct from the immutable reference installer; its SHA-256 and artifact ID are recorded without a formal Release or production action.


## Execution target — exact-head CI repair after one-pack integration (1 December 2026)

**Status at planning:** IN PROGRESS — two independent exact-head CI defects identified; implementation not yet committed.

### Source checkpoint
- Repository: `aistockland-web/Erp-version-16.1.89`
- Canonical delivery branch at inspection: `471bfc55a4100b2b3fe330de305c50e3f3941515`
- Dedicated work branch opening SHA: `a10e2aa5a7f1e5026d2432eaf130a1f0c5d90528`
- PR #164 is closed, unmerged and still marked Draft. Its actual head differs from the older recorded `fa23e02e...`.
- Work branch comparison to current canonical delivery: 99 commits ahead / 10 behind. The ten newer canonical commits include a root installer ZIP and checksum-sidecar change. Do not merge or copy those artifacts into this repair; the immutable Owner reference remains Actions artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`.
- Notion execution-record update was attempted on the current engineering record but Notion rejected block creation because the workspace reached its free block limit. No Notion content was created or changed. This repository plan is the fallback record for this target.

### Failure evidence and root causes
- Master-installer WordPress/PHP E2E run [#46423600946](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46423600946) failed in all disposable DB/PHP matrix jobs at `scripts/release/tests/intelligent_layer_package_contract.py`: the test searched for `INTAKE_VALIDATE` in `src/index.js` + `src/workflow.js`, while the dispatcher allowlist correctly declares it in `src/security.js` and the Workflow deliberately leaves it in `WAITING_FOR_ERP_BRIDGE`. This is a stale test assertion, not an enabled intake path.
- Supply-chain run [#46423601007](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46423601007) failed because `src/stockland-erp-app/SBOM.spdx.json` is stale against exact plugin source bytes. The repository secret/history scan passed.
- Intelligent Layer [#46423601011](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46423601011), source-only disposable WordPress bridge E2E [#46423601046](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46423601046), PHP 8.3/8.4 runtime/security [#46423600999], and fail-closed security [#46423601076] passed on opening SHA `a10e2aa5...`. They do not substitute for a rerun after the repair.

### Planned changes
1. Update `scripts/release/tests/intelligent_layer_package_contract.py` to assert the dispatcher allowlist in `src/security.js`, prove only the two implemented scoped read operations enter the ERP bridge, and prove `INTAKE_VALIDATE` and `RECONCILIATION_SCAN` remain staged/fail-closed.
2. Regenerate `src/stockland-erp-app/SBOM.spdx.json` from the exact plugin source with `scripts/release/generate_sbom.py`; do not hand-edit hashes, modify the release manifest, or alter installer artifacts.
3. Append the exact repair commit and exact-head verification receipt to this execution plan.

### Acceptance
- `python3 scripts/release/generate_sbom.py src/stockland-erp-app --check` — PASS.
- `python3 -m unittest scripts/release/tests/intelligent_layer_package_contract.py` — PASS.
- Exact final work-branch SHA passes the Intelligent Layer workflow, signed disposable WordPress bridge integration, master-installer WordPress/PHP/database matrix, PHP 8.3/8.4 runtime/security, fail-closed security, and supply-chain SBOM/secret gates.
- Preserve PHP/Worker canonical HMAC parity, timestamp and nonce replay checks, 100-entry bounded WordPress nonce cleanup, per-user-only bridge capability, active profile and assigned-location scope, aggregate-only response, and disposable Application Password HTTP Basic authentication.
- Worker retry policy remains bounded (2 retries, exponential delay, 30-second step timeout); D1 retains only opaque execution metadata with bounded nonce/workflow cleanup and 30-day workflow metadata expiry; Workflow retention remains 1 day success / 3 days error.
- Live host support, production credentials, Cloudflare resource provisioning and secrets remain OWNER INPUT. No external provider/model spend, Gmail/Drive access, production data, generic SQL/CRUD, business writes, installer rebuild, merge, formal release, install or deployment.

**Scope is CI/test/SBOM provenance only.** Daily POS, Product Master and Receiving remain separate; Branch Manager remains the sole Daily POS release approver. WordPress/PHP/MySQL remains the only ERP system of record.

## Execution update — 1 December 2026: signed-query hardening and refreshed infrastructure inventory

### Refreshed repository state
- PR [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164) is still **OPEN and Draft** (confirmed by an `is:open` PR search); it remains unmerged.
- Dedicated work branch HEAD after the focused QA change: `af07289235a9d7238f422edb80e553ef4bb93ea6`.
- Canonical delivery branch HEAD: `471bfc55a4100b2b3fe330de305c50e3f3941515`.
- Merge base: `2fec5bae0af45180e57e93965405c117e0114710`; current comparison: **102 commits ahead / 10 behind**. Do not merge, rebase or copy canonical installer bytes into this work branch.
- The immutable Owner reference remains artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. No installer file, manifest, checksum sidecar or release artifact was changed or rebuilt by this target.

### Focused source change
- Commit `af07289235a9d7238f422edb80e553ef4bb93ea6` changes only `ci/qa/agent_bridge_integration.php`.
- Added signed synthetic negative cases for an unsupported query key and a non-scalar query value. Both must be rejected with HTTP 400 before any report is returned.
- No WordPress runtime PHP, Worker source, database schema, business workflow, installer or production environment was modified by this commit.

### Exact-head CI evidence and status
The following successful runs were read in full on the immediately preceding code head `f951698e8a6e2288237eb87bf5f3467e5a498efd`; they are useful regression evidence but are **not** a pass for the later test-only commit:
- [Runtime/security run #46587681703](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46587681703) — **PASS** on PHP 8.3 and 8.4; lint, secret scan, CSS consistency, pipeline-failure propagation and planted-secret negative controls passed.
- [Fail-closed security run #46587681699](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46587681699) — **PASS** on PHP 8.3 and 8.4; security scans, pipefail negative controls and planted-secret rejection passed.
- [Disposable WordPress bridge E2E run #46587681758](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46587681758) — **PASS**, all four matrix jobs completed: MariaDB 10.11 and MySQL 8.0 × PHP 8.3 and 8.4. The signed bridge integration, local Application Password Basic authentication, location isolation, aggregate-only response, HMAC parity and nonce cleanup all passed. The initial local-server readiness probe emitted connection-refused messages before the server started; the final integration step passed in every matrix lane.
- No failed job existed in those three polled runs, so there was no failure log/root-cause repair to perform for that snapshot.

For the current work HEAD `af07289235a9d7238f422edb80e553ef4bb93ea6`, the GitHub connector returned no PR-triggered workflow records and the combined commit-status query returned no status entries. Therefore the new unsupported/non-scalar query regression cases and the current-head Intelligent Layer, master-installer WordPress/PHP, PHP 8.3/8.4 security and disposable bridge E2E workflows are **NOT VERIFIED** on this exact SHA. Do not carry the preceding-head PASS labels forward. No current-head failed job was available to inspect.

### Security implementation review
- PHP and Worker sign the same ordered fields: uppercase method, exact request path, sorted RFC3986 query string, timestamp, nonce, idempotency key and SHA-256 body hash. Shared PHP/JavaScript test vectors cover both retail and inventory routes.
- WordPress replay prevention uses a SHA-256 nonce-derived unique option name and atomic `add_option(..., false)` insertion (non-autoloaded). Expired options are removed in a bounded batch of 100; the disposable test creates 102 expired entries and proves the remaining two are removed by the next request.
- Worker-side pruning is bounded to 500 expired request nonces and 100 old workflow rows per invocation. D1 workflow metadata retention is 30 days. Wrangler Workflow instance retention is configured to one day on success and three days on error.
- The ERP bridge step uses two retries, a 10-second exponential delay and a 30-second timeout. Only temporary 429/5xx and thrown network failures retry; authorization failures and invalid responses terminate.
- The local disposable WordPress integration creates and deletes its own Application Password and sends an actual loopback HTTP Basic-auth request. This proves the disposable WordPress path, not the real shared-host path. Support for authenticated HTTPS server-to-server requests and Authorization-header forwarding remains **OWNER INPUT**.
- The custom `stockland_use_agent_bridge` capability is not assigned to any existing role by default. Company-wide Owner, Management and Auditor profiles are denied for this branch-scoped service identity.

### Refreshed Cloudflare read-only inventory — 1 December 2026
The connected Cloudflare account was read without creating or changing resources:
- Only the existing Worker script `erp` is present; it is asset-backed, has no modules, and reports a blank deployment ID. It was not edited.
- D1 databases: **0**. Workflows: **0**. KV namespaces: **0**. Queues: **0**. Durable Object namespaces: **0**.
- The R2 list endpoint returned HTTP 403 / error 10042 (“Please enable R2 through the Cloudflare Dashboard”), consistent with R2 not being enabled. No R2 action was taken.
- Current Cloudflare documentation lists D1 Workers Free allowances of 5 million rows read/day, 100,000 rows written/day, 5 GB total storage and 10 databases. References: [Workers pricing](https://developers.cloudflare.com/workers/platform/pricing/) and [Workflows retry documentation](https://developers.cloudflare.com/workflows/build/sleeping-and-retrying/).
- No D1, Workflow, secret, KV, Queue, Durable Object, R2, DNS or deployment resource was provisioned. Recheck current inventory and plan limits immediately before any future provisioning.

### Owner-only prerequisites and next safe boundary
- Owner must create a dedicated WordPress service user, give it an active Stockland ERP profile and only the intended branch/warehouse scope, and individually assign `stockland_use_agent_bridge`.
- Owner must create/revoke its WordPress Application Password and provision matching, separate inbound `AUTH_SECRET`, outbound `ERP_BRIDGE_HMAC_SECRET` and WordPress `STOCKLAND_AGENT_BRIDGE_SECRET` through protected configuration/secret stores. None is present in source.
- Owner must confirm the actual hosting path supports authenticated HTTPS server-to-server REST requests; do not bypass provider security controls.
- Document intake remains **BLOCKED / OWNER INPUT** until approved Gmail and Drive connector scopes, an explicit destination, private encrypted storage and ERP source-audit controls are available. No mailbox or Drive content was accessed. The available connector inventory exposes Gmail but no Drive connector; Gmail was not used without approved scope.
- When exact-head read-only bridge gates are verified, proceed to one intake connector and one existing staging path at a time. Daily POS, Product Master and Receiving remain distinct. The assigned Branch Manager remains the final and sole Daily POS release approver.
- WordPress/PHP/MySQL remains the only ERP system of record. Agents may read, validate, stage, explain, reconcile and recommend; they cannot approve or post POS, receiving, stock movement, transfers, adjustments, journals, payroll, payments or payouts. D1 stores only opaque execution metadata. No PII, HR/payroll data, real business transactions, external model spend, production credentials, merge, formal release, installation or deployment is permitted by this target.

### Notion execution record
The prior attempt to create a new Notion page was rejected because the workspace had reached its free block limit. A targeted update to the existing Stockland Cloudflare/16.2.18 Notion page subsequently succeeded and records the exact-head checkpoint, the owner-only prerequisites and the refreshed Cloudflare inventory. No new page was created.


## Execution target — exact-head bridge privacy assertions and CI trigger coverage (2 December 2026)

### Opening source and current refs
- Repository: `aistockland-web/Erp-version-16.1.89`.
- Dedicated work branch opening SHA: `e92ea0db6c537e753ce6e6cbc3845bac414b84b7`.
- Canonical delivery branch current ref: `bc8074c224b3bd200b3dddaf63b5f491545f2289`.
- Merge base: `2fec5bae0af45180e57e93965405c117e0114710`; compare: 103 commits ahead / 11 behind. PR #164 API base snapshot remains `471bfc55a4100b2b3fe330de305c50e3f3941515`; do not rebase, bulk-sync or copy installer bytes.
- PR #164 remains OPEN, unmerged and Draft.
- Protected Owner reference remains artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`.

### Exact-head Actions snapshot on e92ea0d
- [Stockland Intelligent Layer #46590382934](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46590382934) — PASS; Worker security/local binding and WordPress read-only bridge contract jobs.
- [Stockland 16.2.18 security/runtime #46590383084](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46590383084) — PASS on PHP 8.3 and 8.4.
- Source-only disposable WordPress bridge E2E, full master-installer WordPress/PHP/database verification and the separate fail-closed workflow did not run on e92. The commit changed only documentation; existing path filters require bridge test/source changes, and the master-installer workflow's push branch filter did not include this dedicated branch. These are NOT RUN, not failed.
- No failed jobs were returned for the two completed runs; their four jobs completed successfully.

### Planned corrective target
1. Extend the recursive aggregate-response privacy deny-list in `ci/qa/agent_bridge_integration.php` to reject person-identifying keys such as first/last/full/display name, username, user/WP IDs, contact/person identifiers, phone/mobile/email/address and actor/approver metadata. Add synthetic self-checks for the deny-list. Preserve existing valid/missing/expired/invalid HMAC, nonce replay, capability, active-profile, assigned-location, company-wide-role, recent-sales, aggregate-only, PHP/Worker vector, bounded nonce cleanup and disposable Application Password coverage.
2. Add the dedicated infrastructure branch to the master-installer WordPress verification push branches, and include the signed integration test in its push and pull-request path filters.
3. Add the signed integration test to the master-installer security/runtime push filter and fail-closed security pull-request filter so future test-only commits cannot skip those checks.
4. Append exact commit/run receipts and the hosting boundary after the implementation commit and exact-head Actions complete.

### Acceptance for the next exact work-branch SHA
- Stockland Intelligent Layer workflow.
- Source-only disposable WordPress/PHP bridge E2E across the configured MariaDB/MySQL and PHP matrix.
- Master-installer WordPress/PHP/database verification on the dedicated branch.
- PHP 8.3/8.4 runtime/security and separate fail-closed security gates.
- Read complete logs for every failure, fix root causes, and rerun affected workflows. Do not carry previous-head PASS results forward.
- The master-installer workflow may build a distinct disposable 16.2.18 maintenance test package from its exact checkout; it must not alter, overwrite, reidentify or publish the immutable Owner reference artifact.

### Hosting compatibility finding
WordPress Application Passwords authenticate REST requests with HTTP Basic over HTTPS. InfinityFree's free-hosting support notice states that automated inbound API clients, WordPress REST API, cURL and third-party services are blocked by its browser-security layer, with no per-endpoint exception. Do not bypass this control. The local disposable WordPress Basic-auth test proves WordPress behavior only; it does not prove the external Worker-to-WordPress bridge can operate against an InfinityFree free-hosted origin. A hosting path that officially permits authenticated server-to-server REST requests is an Owner prerequisite before credentials or Cloudflare resources are provisioned.

### Notion and safety record
- The existing Cloudflare/16.2.18 Notion page was fetched, but the attempted target-plan insertion was rejected because the Notion workspace has exhausted its free block allowance. No Notion content changed; this repository execution plan is the durable fallback for this target.
- No production credentials/data, real business transaction, PII, private HR data, external model spend, Cloudflare resource, secret, Worker deployment, installer-reference mutation, merge, formal release, install or production deployment. WordPress/PHP/MySQL remains the only ERP system of record; D1 remains opaque metadata only; no generic SQL/CRUD or business-posting authority. Daily POS, Product Master and Receiving remain separate; the assigned Branch Manager remains the sole Daily POS release approver.


## Execution update — exact-head matrix and external-operation scope correction (2 December 2026)

### Verified source snapshot before this correction
- Dedicated work branch HEAD: `9f8cd3c5559d344fa11c119615f7829c732b3909`.
- Canonical delivery branch HEAD: `bc8074c224b3bd200b3dddaf63b5f491545f2289`; merge base `2fec5bae0af45180e57e93965405c117e0114710`; compare: 105 commits ahead / 11 behind.
- PR #164 is OPEN, Draft and unmerged. Its API base snapshot remains `471bfc55a4100b2b3fe330de305c50e3f3941515`; do not rebase or synchronize automatically.
- Protected Owner artifact remains `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`.

### Exact-head Actions on 9f8cd3c — all PASS
- [Master installer WordPress verification #46817321009](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46817321009) — PASS: Windows branch-folder contract plus MariaDB 10.11 / PHP 8.3, MariaDB 10.11 / PHP 8.4, MariaDB 11.4 / PHP 8.4, MySQL 8.0 / PHP 8.3 and MySQL 8.0 / PHP 8.4. The exact-source disposable install, business workflow regression, backup/restore drill, upgrade-path acceptance and browser smoke all passed. The separate “Build exact-head maintenance installer (Actions artifact only)” job was skipped for this push event; the verification matrix built and tested a distinct disposable package in its ephemeral runner. It did not modify or replace the Owner reference artifact.
- [Stockland Intelligent Layer #46817321187](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46817321187) — PASS: Worker security/local bindings and WordPress read-only bridge contract.
- [Disposable WordPress bridge E2E #46817321103](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46817321103) — PASS: MariaDB 10.11 and MySQL 8.0 × PHP 8.3 and 8.4, all four jobs.
- [Fail-closed security #46817321214](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46817321214) — PASS on PHP 8.3 and 8.4.
- [Runtime/security #46817321048](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46817321048) — PASS on PHP 8.3 and 8.4.
- No job failed; therefore there was no failed-job log/root-cause repair in this snapshot. The E2E log contained an initial loopback readiness connection-refused probe before the local server started; the integration step subsequently passed. The successful lane confirmed HMAC expiry/missing/invalid/replay, capability, active profile, location scope, aggregate-only output, bounded nonce cleanup and PHP/Worker vectors. The Application Password HTTP Basic test in this prior snapshot exercised the WordPress-only inventory route, not the active retail insights route; the next commit corrects that coverage.

### Scope mismatch found during source review
Despite the previous execution note saying only `ERP_REPORT_READ` was connected, the actual Worker dispatch validator also accepted `ERP_INVENTORY_SUMMARY_READ`, `INTAKE_VALIDATE` and `RECONCILIATION_SCAN`; the Workflow actively called the WordPress inventory-insights route as a second read-only operation. This contradicts the current Owner instruction that **only `ERP_REPORT_READ` is connected** and all intake/reconciliation operations remain disabled at the external bridge. The passing tests on 9f8cd3c do not waive that scope correction.

### Corrective implementation in this commit
1. Restrict Worker ingress to exactly `ERP_REPORT_READ`; reject `INTAKE_VALIDATE`, `ERP_INVENTORY_SUMMARY_READ`, `RECONCILIATION_SCAN` and all other operation names before D1/Workflow creation.
2. Remove the inventory URL/payload helpers from the Worker security module and remove the inventory dispatch branch from the Workflow. Keep a defensive `WAITING_FOR_ERP_BRIDGE` return for legacy/invalid Workflow events; only the retail insights URL is called.
3. Retain the separately scoped WordPress inventory endpoint as a WordPress-only route contract and direct disposable regression test, but mark it explicitly not connected to the Worker. Restrict the D1 operation check to `ERP_REPORT_READ` only.
4. Change the disposable Application Password HTTP Basic test to call the actual connected `GET /wp-json/stockland/v16/agent/insights/?period=7d` route and assert branch scope, aggregate-only mode, absence of `recent_sales` and absence of personal fields. The inventory route remains a separate direct WordPress test, not a Worker operation.
5. Update the static/Node tests and runbook so no test or document claims multiple active Worker operations.

### Acceptance for the corrected exact work-branch SHA
- Repeat Intelligent Layer, disposable WordPress/PHP E2E, master-installer WordPress/PHP/database, PHP 8.3/8.4 runtime/security and fail-closed security workflows on the corrected exact SHA.
- Read complete logs for every failure and fix/re-run. Verify the dispatch validator rejects all unconnected operations, and the signed Application Password HTTP path now exercises retail insights rather than the WordPress-only inventory endpoint.
- Keep the Worker source-only; no D1/Workflow resource, secret, service user, Application Password or deployment is provisioned. No production data, PII, private HR data or synthetic live transaction is used.
- InfinityFree's free-hosting provider notice continues to prohibit automated inbound REST/API clients; do not bypass its security layer. A supported authenticated server-to-server hosting path remains Owner input before provisioning.
- No protected installer bytes/digest change, no new product version line, no merge, no formal release, no production install/deployment. Keep PR #164 Draft.

### Durable execution record
The Notion workspace's free block limit rejected the attempted insertion into the existing Cloudflare/16.2.18 page. No Notion content changed and no retry was made. This repository execution plan and PR #164 are the durable records for the corrective target.


## Execution target — disabled-operation contract regression and exact-head CI repair (2 December 2026)

### Opening refs and boundaries
- Work branch opening HEAD: `a9393311f3dc4a0d30b1911581114db889495ccf`; parent: `9f8cd3c5559d344fa11c119615f7829c732b3909`.
- Canonical delivery branch HEAD: `bc8074c224b3bd200b3dddaf63b5f491545f2289`; merge base: `2fec5bae0af45180e57e93965405c117e0114710`; compare: 106 commits ahead / 11 behind.
- PR #164 is OPEN, Draft and unmerged. Its recorded base snapshot remains `471bfc55a4100b2b3fe330de305c50e3f3941515`; do not rebase, synchronize, merge or copy canonical installer bytes.
- Protected Owner reference remains artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. Never rebuild, replace or change this artifact or digest.

### Exact-head Actions on a939331
- Stockland Intelligent Layer [run #46818500054](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46818500054): Worker security/local binding job PASS; WordPress read-only bridge contract job FAIL.
- Master-installer WordPress verification [run #46818500070](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46818500070): Windows branch-folder contract PASS; five MariaDB/MySQL + PHP 8.3/8.4 static-safety jobs FAIL before package build/install/browser/business/backup/upgrade steps.
- Source-only disposable WordPress bridge E2E [run #46818500043](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46818500043): four MariaDB/MySQL × PHP 8.3/8.4 static-contract jobs FAIL before WordPress installation/integration.
- PHP 8.3/8.4 security/runtime [run #46818500081](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46818500081): PASS.
- Fail-closed security [run #46818500062](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46818500062): PASS.
- Full logs for every failed job were read. All failures share one stale assertion in `ci/qa/test_document_intake_contract.py`: it expected `INTAKE_VALIDATE` to appear in Worker ingress even though the corrected implementation now accepts exactly `ERP_REPORT_READ`. This is a regression-test expectation defect, not a runtime failure. No WordPress integration or business E2E step ran in the failed workflows.

### Targeted correction
1. Change the document-intake static contract test to keep `INTAKE_VALIDATE` as a disabled future operation contract while asserting that Worker ingress accepts exactly `ERP_REPORT_READ` and rejects `INTAKE_VALIDATE`, `ERP_INVENTORY_SUMMARY_READ`, `RECONCILIATION_SCAN` and unknown operations.
2. Preserve the defensive Workflow `WAITING_FOR_ERP_BRIDGE` fallback for legacy/invalid events. No intake, inventory bridge, reconciliation or business-posting operation is enabled.
3. Recheck the recursive aggregate-response privacy deny-list and synthetic self-checks for names, usernames, user/WP IDs, contact/person identifiers, phone/mobile/email/address and actor/approver attribution. Extend only if a concrete uncovered key pattern is found.
4. Ensure test-only changes trigger the relevant PR and push workflows: master WordPress verification, source-only bridge E2E, Intelligent Layer, PHP runtime/security and fail-closed security.
5. Run focused Python/Node/PHP checks, then all five exact-head Actions workflows. Read every failed job log, repair the root cause and rerun. Do not carry prior-head PASS results forward.

### Safety and owner prerequisites
- All tests use the disposable WordPress site and synthetic QA fixtures only.
- WordPress/PHP/MySQL remains the only ERP system of record; no Worker direct MySQL access. D1 remains metadata-only.
- No secrets, dedicated service user, capability assignment, Application Password, D1 database, Workflow resource or deployment is provisioned.
- The actual hosting path's support for authenticated HTTPS server-to-server requests remains OWNER INPUT. Do not bypass provider security controls.
- Daily POS, Product Master and Receiving remain separate; the assigned Branch Manager remains the final and sole Daily POS release approver.
- No production data, PII, private HR data, live business transaction, paid service/model spend, protected installer change, merge, formal release, installation or production deployment.


## Execution update — exact-head bridge acceptance and platform-independence correction (2 December 2026)

### Opening repository refs and immutable boundary

- Work branch before this target: `4e99bd0a6da51d13fa04f5212233615e48ecbca0`.
- Canonical delivery branch: `bc8074c224b3bd200b3dddaf63b5f491545f2289`; merge base: `2fec5bae0af45180e57e93965405c117e0114710`; comparison: 110 commits ahead / 11 behind. Do not rebase, bulk-sync or merge automatically.
- PR #164 remains OPEN, Draft and unmerged. Its API base snapshot still reports `471bfc55a4100b2b3fe330de305c50e3f3941515`; the live delivery branch ref is the newer `bc8074c...`. Keep this divergence explicit.
- Protected Owner reference remains Actions artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. It was not read-modified, replaced or rebuilt.

### Exact-head Actions on `4e99bd0a6da51d13fa04f5212233615e48ecbca0` — all PASS

- [Stockland Intelligent Layer #46820777120](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46820777120) — PASS.
- [Source-only disposable WordPress bridge E2E #46820777143](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46820777143) — PASS across MariaDB 10.11 / MySQL 8.0 × PHP 8.3 / 8.4 (four lanes).
- [Master-installer WordPress verification #46820777091](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46820777091) — PASS: Windows branch-folder contract and five disposable WordPress/database/PHP lanes. The optional exact-head maintenance-installer artifact job was skipped for this push; no artifact build/publication is claimed.
- [PHP 8.3/8.4 runtime/security #46820777082](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46820777082) — PASS on both PHP versions.
- [Fail-closed security #46820777189](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46820777189) — PASS on PHP 8.3 and 8.4.
- All five runs have exact `head_sha=4e99bd0a6da51d13fa04f5212233615e48ecbca0`. The master verification logs also passed the disposable install/upgrade, 86-table/52-of-52 integrity checks, backup/restore drills, no-op/resume/lock checks, and existing HR schema fail-closed controls. This is CI evidence, not production acceptance.

### Signed read-only bridge coverage

- The disposable WordPress test creates a dedicated synthetic service user, active branch-scoped ERP profile, individual `stockland_use_agent_bridge` capability and a disposable Application Password. It verifies no existing WordPress role receives the capability by default.
- Retail insights route tests cover valid, missing, expired and invalid HMAC; replayed nonce; missing capability; inactive profile; missing/mismatched/out-of-scope location; unsupported query key; non-scalar query value; aggregate-only output; exclusion of `recent_sales`; recursive personal-field deny-list; and bounded 100-option nonce cleanup.
- The test performs a real loopback HTTP Basic Application Password request to the signed retail-insights GET route and verifies branch scope and aggregate-only output. This proves disposable WordPress behavior only; actual hosting-path Authorization-header and authenticated HTTPS server-to-server compatibility remains OWNER INPUT.
- PHP/Worker canonical HMAC vectors match. The Worker connects exactly one operation, `ERP_REPORT_READ`. Inventory insights remains a separate WordPress-only GET contract and is not connected to Worker dispatch. Intake, reconciliation, staging writes and all business posting operations remain disabled.

### Failed-job root causes read and corrected on the preceding commits

- Earlier document-intake and Intelligent Layer jobs failed on stale static assertions that expected `INTAKE_VALIDATE` and `ERP_INVENTORY_SUMMARY_READ` to appear in Worker source after the approved dispatcher had been narrowed to exactly `ERP_REPORT_READ`. The tests were corrected to assert that those operations remain disabled and are rejected at ingress.
- The later package-contract failure was a double-escaped regular expression that could not match the existing `ERP_REPORT_READ` allowlist. Commit `4e99bd0a6da51d13fa04f5212233615e48ecbca0` corrected the matcher using bounded string indexing and a literal operation extraction. The five exact-head workflows above then passed.
- Full failed-job logs were retrieved for the affected matrix lanes; the repeated failures shared these two test-expectation defects, not a production runtime or business-data failure.

### Optional Cloudflare inventory and current documentation

- Read-only Cloudflare inventory on 2 December found one existing asset-only `erp` Worker, no bindings, no D1, Workflows, KV, Queues, Durable Objects, Pages projects or DNS zones. R2 returned error 10042 because R2 is not enabled. No provisioning or deployment was attempted.
- Current Cloudflare docs (retrieved 2 December; D1 limits page last updated 30 November 2026) document provider-specific D1 limits and Workflows retry/retention behavior. These are optional-adapter facts only; they do not constrain Stockland ERP product architecture.
- The Owner's 2 December platform-independence decision supersedes historical Cloudflare-Free/InfinityFree/Codespaces deployment assumptions. This Worker/Workflow source remains one optional replaceable adapter.

### Next safe boundary and prerequisites

- Document intake remains contract-only and disabled. Gmail runtime OAuth/Owner-approved label scope is not configured; no Drive connector is available in the current connected-tool inventory; file download/private encrypted storage, key recovery and ERP-controlled source audit are not implemented. No mailbox or Drive content was accessed.
- Before connecting the external bridge, the Owner must choose a hosting path that officially supports authenticated HTTPS REST requests, create the dedicated service account with an active scoped ERP profile, assign the custom capability individually, create a revocable Application Password, and provision the three separate HMAC/Application Password secrets in the chosen protected secret store. If Cloudflare is selected, recheck its account inventory/docs and provision separate D1/Workflow resources only under explicit Owner control.
- No Worker direct MySQL access, generic SQL/CRUD endpoint, model PII transfer, paid service/model spend, production credential/data, live business transaction, production deployment, merge or formal release. Daily POS, Product Master and Receiving remain separate; the assigned Branch Manager remains the final and sole Daily POS release approver.

### Notion record limitation

The attempt to append this checkpoint to the existing Notion architecture page was rejected by Notion because the workspace has exhausted its free block allowance. No Notion content changed. This repository execution plan and PR #164 are the durable records; do not retry Notion block creation automatically.


## Execution checkpoint — refreshed repository refs and document-intake boundary (6 December 2026)

### Opening refs
- Active directive: `AGENTS.md` dated 28 November 2026 was read first. It keeps product identity at 16.2.18, prohibits Codespaces, and preserves the Owner reference installer byte-for-byte.
- Work branch: `infra/stockland-intelligent-technology-layer-2026-11-29`, exact ref HEAD `dc893acba8b6c2c3fa07567c14557a4ddcf68a4f`.
- Canonical delivery branch live ref: `86be7c124e891bde4110b1644c8cff571a2fe012`.
- Current compare: 111 commits ahead, 35 behind; merge base `2fec5bae0af45180e57e93965405c117e0114710`. PR #164's stored base snapshot remains `471bfc55a4100b2b3fe330de305c50e3f3941515`, which is not the current live delivery head. Do not rebase, merge, or bulk-sync automatically.
- PR #164 remains OPEN, Draft and unmerged. Head `dc893acba8b6c2c3fa07567c14557a4ddcf68a4f`.

### Exact-head CI evidence rechecked
- Intelligent Layer run [46823314969](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46823314969): 2/2 jobs successful.
- Disposable WordPress bridge E2E [46823314944](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46823314944): 4/4 jobs successful (MariaDB 10.11 and MySQL 8.0 × PHP 8.3 and 8.4).
- Fail-closed security [46823314955](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46823314955): 2/2 jobs successful.
- PHP runtime/security [46823314950](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46823314950): 2/2 jobs successful.
- Master-installer disposable verification [46823314927](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/46823314927): 6 successful jobs; optional exact-head maintenance-installer artifact job skipped. No installer artifact was produced by that skipped job.
- No failed jobs were present in these five runs; no failure log/root-cause repair was required for this checkpoint. A fresh commit-associated workflow-run query returned no additional runs; the evidence above is the existing recorded run set, not a newly triggered run.

### Document-intake source review
- Re-read `ci/qa/test_document_intake_contract.py` and `infra/stockland-intelligent-layer/contracts/document-intake.v1.json`.
- Contract remains `CONTRACT_ONLY_NOT_ENABLED`; Gmail runtime OAuth is not configured and Drive is blocked for lack of a supported connector.
- Connector permissions are read-only metadata listing/reading; no mailbox modification, Drive download/share, attachment bytes to Worker/D1, document content in model prompts/logs, or source identifiers/content hashes in D1 are permitted.
- Destination must be explicitly selected by an authorized ERP user. Missing, ambiguous or unsupported destination rejects closed. Daily Sales, Product Master and Receiving remain separate and point only to their existing ERP workflows. Daily POS release remains assigned Branch Manager-only.
- Worker ingress and Workflow remain restricted to exactly `ERP_REPORT_READ`; `INTAKE_VALIDATE`, inventory bridge dispatch and reconciliation dispatch remain disabled. No intake operation is activated by this checkpoint.

### Owner-controlled prerequisites still outstanding
- Approved Gmail OAuth runtime and exact label scope.
- Supported Drive connector and exact owner-approved folder IDs.
- Owner-approved encrypted private file storage, key rotation/recovery and encrypted backup proof.
- ERP-controlled source identity, digest/audit implementation and destination authorization in the existing import paths.
- For any external Worker bridge activation: selected hosting path officially supporting authenticated HTTPS server-to-server requests, dedicated scoped WordPress service account, individually assigned bridge capability, revocable Application Password and separately provisioned HMAC secrets. No credentials/resources are provisioned here.

### Protected and production boundaries
- Owner reference artifact remains `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. It was not downloaded, modified, rebuilt or replaced in this target.
- No production ERP/database access or mutation, synthetic live transaction, PII/private HR data transfer, external model spend, Cloudflare resource/secret/deployment, merge, formal release or production installation/deployment.
- This is a documentation-only checkpoint; it does not claim new application functionality or a fresh CI run.



## Execution checkpoint — 7 December 2026 scheduled engineering review

### Refs and governing instructions
- Re-read the 28 November 2026 directive at the top of `AGENTS.md` before this target. Product remains Stockland Ethiopia ERP 16.2.18; Codespaces are prohibited; the Owner reference installer is immutable.
- Re-read this execution plan through its 6 December checkpoint.
- The dedicated branch is `infra/stockland-intelligent-technology-layer-2026-11-29`; canonical delivery branch is `delivery/stockland-full-erp-completion-2026-11-11`.
- PR #164 remains OPEN and Draft. The last documented PR snapshot records head `dc893acba8b6c2c3fa07567c14557a4ddcf68a4f`. A subsequent documentation commit `cdba2ed184c779acd751a526c90f9b337f1842fa` exists and has push-triggered Actions runs; verify the live PR head/ref again before any source-changing operation.
- Current compare against delivery branch: 112 commits ahead / 38 behind; merge base `2fec5bae0af45180e57e93965405c117e0114710`. Current delivery base ref reported by compare: `a1ac0cbf2a91edc1708a36d5144713e179064821`. Do not rebase, bulk-sync, or merge automatically.

### Exact commit Actions evidence
Documentation-only commit: `cdba2ed184c779acd751a526c90f9b337f1842fa`.
- [Stockland Intelligent Layer #47615368956](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/47615368956) — 2/2 jobs PASS.
- [PHP 8.3/8.4 security and runtime #47615369031](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/47615369031) — 2/2 jobs PASS.
- [Master-installer disposable WordPress verification #47615368963](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/47615368963) — 6 jobs PASS across Windows branch-folder contract and disposable MySQL/MariaDB + PHP 8.3/8.4 lanes. The optional exact-head maintenance-installer artifact job was SKIPPED; no installer was built or published.
- Exact commit-associated push query returned these three runs. No new exact-commit push runs were returned for the separate bridge E2E or fail-closed workflow. The previous recorded bridge E2E #46823314944 (4/4 PASS) and fail-closed #46823314955 (2/2 PASS) are on the earlier `dc893ac...` source head, not the `cdba2ed...` documentation commit. Do not represent them as rerun on cdba.
- All jobs in the three current runs completed successfully; no failure logs required repair.

### Document-intake review
- Re-read `ci/qa/test_document_intake_contract.py`, `infra/stockland-intelligent-layer/contracts/document-intake.v1.json`, and the Worker runbook.
- The contract remains `CONTRACT_ONLY_NOT_ENABLED`. Gmail runtime OAuth and approved label scope are not configured; Drive remains blocked because no supported connector/folder authorization is available.
- No connector access, file download, private storage, intake validation, or ERP staging write was performed. No source content or PII entered Worker, D1, logs, or model prompts.
- The three ERP destinations remain separate: Daily POS preview only (Branch Manager is final and sole release approver); Product Master preview only (existing Management/Owner commit authority); Receiving has no external receive action and preserves PO/Owner/Warehouse Manager sequence.
- Worker dispatch remains exactly `ERP_REPORT_READ`; no intake, inventory bridge, reconciliation dispatch, generic SQL/CRUD or direct MySQL access.

### Owner-only prerequisites
- Approved Gmail runtime OAuth and exact label scope.
- Supported Drive connector and exact Owner-approved folder scope.
- Owner-approved encrypted private storage, key rotation/recovery and encrypted backup proof.
- ERP-controlled source identity/digest audit and explicit destination authorization.
- For external Worker activation only: supported hosting path for authenticated HTTPS server-to-server requests, dedicated scoped WordPress user/profile, individually assigned capability, revocable Application Password and separately provisioned secrets. No credentials or resources were provisioned.

### Protected boundary and disposition
- Owner reference artifact `14764621822`, inner SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`, remains untouched. No rebuild, replacement, download, install, or deployment.
- No production ERP/database access or mutation, no Cloudflare resource/secret/deployment, no paid service/model spend, no merge, no formal release.
- This checkpoint records existing evidence and owner prerequisites; it does not claim a new application feature or a fresh bridge/security run on `cdba2ed...`.


## Owner architecture correction — ERP-native document intake (7 December 2026)

The earlier connector-gated document-intake note in this plan and the original `document-intake.v1.json` overstated Gmail/Drive and separate encrypted storage as prerequisites. That was an architecture error and is superseded by this decision.

**Stockland ERP 16.2.18 is standalone.** Its core document intake and validation must run inside the existing ERP plugin on the selected ERP host. Gmail, Google Drive, Cloudflare Worker/Workflows and any third-party document service are optional adapters only. Absence of any such connector must not disable the core ERP.

### Existing implementation verified on the branch

- Daily POS has in-product authenticated CSV/XLSX upload, separate preview and commit routes, existing CSV/XLSX parsing, header/mapping and business-row validation, branch/date scope, SHA-256 idempotency, and ERP-native `stock_import_jobs` / `stock_import_rows` staging. Upload/preview is not posting; the assigned Branch Manager remains the final and sole release approver.
- Product Master has its own XLSX preview/commit routes, mapping and product-identity validation, SHA-256 idempotency, and separate `PRODUCT_MASTER` staging in the ERP. Physical stock/quantity columns are rejected. Existing Management/Owner commit authority remains.
- Receiving is not a shared document-import destination. It stays in the existing Central Warehouse purchase-order process: Management enters the PO, a different Owner approves, and the active Warehouse Manager accepts actual quantities through the approved-PO receive route. Direct manual receipt creation/completion remains rejected.
- The same ERP plugin includes `Stockland_HR_Private_Vault`: AES-256-GCM V1/V2, keyring/key IDs, MIME/size checks, SHA-256 integrity, atomic encrypted writes, outside-public-webroot path checks and owner-only filesystem permissions. This is native same-host storage, not a separate storage provider. Preserve the configured keys and encrypted vault backup together for recovery/rotation.
- Existing extraction is format-specific: CSV/XLSX parsers for business imports; DOCX/TXT text extraction in `Stockland_HR_Document_Text`. PDF/images are accepted by the HR vault, but this source does not implement general PDF/OCR/image text extraction. Do not claim OCR or general document understanding where no parser exists.
- Original Daily POS/Product Master upload bytes are processed from PHP request temporary files; their source filename/hash and normalized staged rows are stored in ERP MySQL. Do not claim that the original spreadsheets are archived in the private HR vault.

### Boundary for the optional intelligent layer

The Worker remains disconnected from file bytes, the three import routes and all business writes. Its only connected operation remains `ERP_REPORT_READ`. Worker/D1/logs/model prompts must not receive document bytes, PII, source IDs/hashes or business records. `INTAKE_VALIDATE` being disabled at the external Worker ingress does **not** mean native ERP intake is disabled. No generic SQL/CRUD or direct MySQL capability is permitted.

### Regression target and scope

This target corrects the machine-readable contract, its regression tests, this runbook and the optional Worker README. It does not add a second import engine or external storage adapter, change the native business routes, change approval authority, alter database schema, change the product version, or touch the protected installer.

Expected checks: JSON parse; Python document-intake contract tests; PHP static route/source contracts; Intelligent Layer; disposable WordPress bridge E2E; PHP 8.3/8.4 security/runtime; fail-closed security; and master-installer disposable verification on the exact new commit. Historical optional artifact-build skip is not a failure and does not replace the immutable Owner reference.



## Execution target — native private HR vault backup and recovery (7 December 2026)

### Baseline and exact previous verification
- Starting work-branch HEAD: b95f02b123fa74dbb8cc636acbc7e01c09a1586a.
- Completed ERP-native intake correction: https://github.com/aistockland-web/Erp-version-16.1.89/commit/b95f02b123fa74dbb8cc636acbc7e01c09a1586a
- Exact-head Intelligent Layer workflow 47893860456: 2/2 PASS.
- Exact-head disposable WordPress bridge E2E 47893860267: 4/4 PASS (MariaDB 10.11 and MySQL 8.0 × PHP 8.3 and 8.4).
- Exact-head PHP runtime/security 47893860332: 2/2 PASS.
- Exact-head fail-closed security 47893860411: 2/2 PASS.
- Exact-head master-installer disposable verification 47893860304: 6/6 PASS. Optional maintenance-installer artifact job 146894164500 was SKIPPED; no new maintenance artifact was produced. The protected Owner installer remains immutable.
- PR #164 remains OPEN / Draft / unmerged.

### Gap reproduced by source inspection
The existing scripts/release/backup_restore_check.sh exports and restores the MySQL database and compares every table checksum/row count, but it did not back up files stored by Stockland_HR_Private_Vault outside the public web root. A database backup alone therefore could not establish private-vault recovery. The native vault already supports AES-256-GCM V2, keyring IDs, SHA-256 verification and explicit key rotation; this target adds missing end-to-end recovery evidence.

### Implementation
- Add a disposable WP-CLI recovery test using one synthetic TXT fixture; create and verify it through the actual native Stockland_HR_Private_Vault::store_content() and ::resolve() APIs.
- Extend the existing database backup/restore drill to separately archive the encrypted same-host private-vault directory. The key backup is held separately in a mode-0600 disposable file and is never bundled into the ciphertext archive or uploaded as an Actions artifact.
- Deliberately remove the synthetic key from the disposable WordPress configuration and assert the vault refuses decryption with hr_private_vault_key_missing; then restore the separately held test key and encrypted archive, decrypt the restored fixture, verify the approved SHA-256 and remove the synthetic QA object.
- Add an exact-head contract regression and wire the same-host test into the existing master-installer disposable CI workflow. No external storage server, Gmail, Drive, Cloudflare resource, generic service or model call is introduced.

### Changed paths
ci/qa/private_vault_backup_restore.php, scripts/release/backup_restore_check.sh, ci/qa/test_document_intake_contract.py, infra/stockland-intelligent-layer/contracts/document-intake.v1.json, infra/stockland-intelligent-layer/README.md, .github/workflows/master-installer-wordpress-verify.yml, and this execution plan.

No ERP runtime PHP/JS, business routes, database schema, approval roles, product version or protected installer bytes are changed. Only disposable synthetic files and a synthetic transient test key are used by CI.

### Acceptance
Exact-head Python contract suite; PHP syntax; Bash syntax and DB backup guard tests; JSON parse; Intelligent Layer, WordPress bridge E2E, PHP 8.3/8.4 security/runtime, fail-closed security, and master-installer disposable verification. The master backup step must prove database restore and encrypted private-vault/key restore separately. Optional installer artifact generation remains skipped/disabled for this target.


## Execution target — native Stockland Agent Workspace and guarded read-only runtime (8 December 2026)

### Exact baseline and immutable installer
- PR #164 work-branch HEAD was refreshed immediately before the target: \`293bd731068e546993c86d5bd7ed35a14a040afd\`. The previously supplied \`fa23e02e91f43561e1ee5eb01924c886428ace59\` is not the current branch ref.
- The active product remains Stockland Ethiopia ERP **16.2.18**.
- Immutable Owner installer: inner SHA-256 \`54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601\`; outer Actions artifact SHA-256 \`051535659f6ede6f829dc10eb43845fb66cf356ed3a495b2300572244c420879\`. This target does not build, replace, rewrite, merge, release, install or deploy the protected reference.

### Gap established from source and screenshots
- The former Agent Configuration Room only saved profile metadata and produced a configuration-validation receipt. It rejected ACTIVE profiles and did not call a model.
- The oversized camera/audio/video panel in the supplied screenshots is not present in this ERP repository's checked-in \`assets/app.js\`; the media controls therefore were not a functional native ERP agent implementation.
- The existing deep-health checks treated any detected outbound HTTP request as a core ERP provider dependency and failed routes based on advisor/AI/hub substrings instead of validating an explicit route allowlist.

### Native ERP target implementation
- Promote Agent Workspace to a first-class ERP navigation entry; configuration remains protected by existing \`stockland_manage_settings\`. No new capability is added to any role by default.
- Add a compact expandable Stockland Agent launcher in the native ERP frontend. It obtains only active agents assigned to the current authenticated Stockland profile, sends one user-initiated question, displays safe source labels and keeps messages only in the current browser page. No persistent transcript or generic memory is created.
- Add native WordPress/PHP \`GET /app/agent-platform/available\` and \`POST /app/agent-platform/chat\` endpoints. Both require \`Stockland_Authority::assert_profile()\`; role assignment comes from the active ERP profile, not an arbitrary WordPress role.
- Implement one fixed-host OpenAI Responses adapter, gated by three Owner-controlled server constants/environment values: \`STOCKLAND_AGENT_OPENAI_API_KEY\`, \`STOCKLAND_AGENT_OPENAI_MODEL\`, and \`STOCKLAND_AGENT_MODEL_CALLS_ENABLED=true\`. The key is never accepted from the UI, returned to the UI, persisted in WordPress options, sent to D1, or written to logs.
- The native PHP runtime requires no Cloudflare Worker, D1 or Workflow resource for simple user-initiated read-only chat. The external Worker remains disconnected from business writes and continues to expose only its documented read operation.
- Only the existing aggregate methods \`agent_insights()\` (removes \`recent_sales\`) and \`agent_inventory_insights()\` may attach current ERP context. They use the current active profile's scope. No generic SQL, CRUD, unapproved tool call, file-byte, POS/Product Master/Receiving intake or posting operation is exposed.
- Direct email/phone and private-identifier prompts are rejected before an optional provider request. Requests use the fixed HTTPS Responses endpoint, TLS verification, no redirects, 20-second timeout, 128 KiB response cap, 700 output tokens and \`store=false\`. Only explicit user submission can call the provider.
- The native launcher intentionally does not render camera, microphone, live-stream or recording buttons. Those source pipelines are not implemented in this ERP branch; Product Master SKU/barcode scan remains a separate business workflow.
- Health checks separately prove no external provider dependency in mandatory POS/inventory/ledger/accounting/HR/import/product modules, verify the optional model gateway's safety markers, and identify unapproved advisor/AI routes. Existing diagnostic keys remain as backward-compatible aliases with corrected semantics.

### Owner-only prerequisites
1. Define \`STOCKLAND_AGENT_OPENAI_API_KEY\` in trusted \`wp-config.php\` or server environment.
2. Define \`STOCKLAND_AGENT_OPENAI_MODEL\` in the same trusted server configuration.
3. Set \`STOCKLAND_AGENT_MODEL_CALLS_ENABLED=true\` only after explicit Owner authorization for provider processing and potential API spend.
4. In ERP Agent Workspace create/save a specialist profile, assign only the available read-only aggregate capability or capabilities, select OpenAI, and activate only when the server reports READY.
5. Assign the active profile only to the correct Stockland ERP roles. Location scope remains enforced by the existing Stockland authority and aggregate methods.

No secret, paid provider account, model call, new Cloudflare resource, D1 database, Workflow deployment, production data, or Owner credential is provisioned by this source target.

### Exact-head acceptance
- \`python3 -m unittest ci/qa/test_agent_platform_room_contract.py\`
- \`node --check src/stockland-erp-app/assets/app.js\`
- Existing master-installer verification syntax-checks all plugin PHP and will execute the new test in its disposable matrix.
- The provider is not called in CI. A separate HTTP-mocked WordPress integration test is required before claiming provider-response behavior verified. Owner-controlled server values are still required for live use.
- The third-party/injected widget shown in the supplied screenshots is not present in this repository. Its source plugin/theme/script must be identified from the live WordPress asset inventory before attempting to remove it; this branch adds the compact native widget but does not claim to remove that external component.

PR #164 remains OPEN / Draft / unmerged pending exact-head Actions and runtime/security verification.
