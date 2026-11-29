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

## 3. Selected hosting and runtime pattern

### ERP and external orchestration

1. **ERP:** existing WordPress/PHP/MySQL application, unchanged as the business system of record.
2. **External orchestration:** a new, separate Cloudflare Worker + Workflows service. Do not modify the existing asset-only Worker named `erp`.
3. **D1:** execution metadata, idempotency records, compact agent-session summaries and approved non-sensitive knowledge metadata only. Never store authoritative ERP transactions, balances, payroll, personal documents or unrestricted conversation transcripts here.
4. **WordPress bridge:** narrow REST endpoints authenticate the external service and delegate to existing ERP domain services. External services never connect directly to the ERP MySQL database.
5. **AI model adapter:** provider-independent interface. Provider credentials are secrets, not source files. Free-tier model services must never receive payroll/employee/customer/supplier PII, secrets, or private business records.
6. **Development and verification:** Git branches, PRs and GitHub Actions with disposable synthetic fixtures. No production database in CI.

### Shared-host constraints

The ERP's shared-host request lifecycle must not depend on server cron, resident queue consumers, long-running PHP processes, or a permanently active agent. Background work must be initiated by authenticated webhooks or an external scheduler and processed in bounded, resumable steps. Existing import chunking and `import_jobs` / `import_rows` flows are reused where appropriate; do not invent a second importer.

### External service deployment state

The repository's prior account inventory recorded an asset-only `erp` Worker and no D1 database, Queue, Durable Object or DNS zone. These are dated observations, not current deployment proof. Re-read account inventory and pricing before provisioning. The new service must remain undeployed until its configuration, secrets, bindings, authentication, and contract tests are complete.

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
