# Stockland Intelligent Layer — Worker Foundation

> **Owner architecture decision — 2 December 2026:** Stockland Ethiopia ERP 16.2.18 is a platform-independent, standalone ERP product. This Cloudflare Worker/Workflows tree is one optional, replaceable orchestration adapter—not a required product runtime, hosting target, or default deployment architecture. WordPress/PHP/MySQL remains the sole ERP system of record. Replacing this adapter must not change ERP business logic, authority, audit, security, or transaction semantics. Cloudflare Free, Oracle Free, InfinityFree, Codespaces quotas, and provider-specific limits are not product requirements. The existing asset-only Worker named `erp` is separate and remains untouched. This tree is source-only and undeployed.

This is a separate, source-only Cloudflare Worker/Workflows project for Stockland ERP 16.2.18. It does not replace WordPress, does not connect to ERP MySQL, and is not deployed.

## Current scope

- Public GET /health readiness response.
- Signed POST /v1/dispatch intake using HMAC-SHA256, a timestamp window, a unique nonce, an idempotency key, and a SHA-256 hash of the exact raw body.
- Strict request size and schema limits. Only an opaque ERP job ID and `ERP_REPORT_READ` are accepted; `INTAKE_VALIDATE`, `ERP_INVENTORY_SUMMARY_READ`, `RECONCILIATION_SCAN` and all other operation names are rejected at ingress. Document content, employee/customer data, report rows, credentials and arbitrary prompts are rejected.
- D1 stores only request hashes, opaque job references, Workflow IDs, status metadata and nonce expiry.
- The Workflow has exactly one connected read-only operation: `ERP_REPORT_READ`, which calls GET /wp-json/stockland/v16/agent/insights/ using a WordPress Application Password belonging to a separately provisioned service account.
- A separate WordPress-only inventory route returns scoped aggregate counts, but it is not called by the Worker; `ERP_INVENTORY_SUMMARY_READ` is not accepted by Worker dispatch and requires a separately approved later target before any external connection.
- The WordPress route requires the custom stockland_use_agent_bridge capability and an active Stockland ERP profile. It reuses existing dashboard insight queries, respects the current user's branch/location scope, returns aggregate-only results and removes individual sale rows.
- All other operation names are rejected at Worker ingress. The Workflow keeps a defensive `WAITING_FOR_ERP_BRIDGE` fallback for any legacy/invalid event; intake validation, file ingestion, staging, reconciliation writes and all business posting operations remain disabled.

## Local development

Requirements: Node.js 22.12 or later and npm.

~~~sh
npm install
npm test
npx wrangler dev
~~~

Wrangler uses its local D1 simulator by default. Apply the migration locally:

~~~sh
npx wrangler d1 migrations apply DB --local
~~~

Configure local test values in an ignored .dev.vars file:

~~~dotenv
AUTH_SECRET=replace-with-a-random-local-test-secret-at-least-32-characters
ERP_BASE_URL=https://your-wordpress-site.example
ERP_APP_USER=dedicated-read-only-service-user
ERP_APP_PASSWORD=local-test-application-password
ERP_BRIDGE_HMAC_SECRET=replace-with-a-separate-local-bridge-secret-at-least-32-characters
~~~

Never commit production credentials. If the Owner explicitly selects this Cloudflare adapter, put AUTH_SECRET, ERP_BRIDGE_HMAC_SECRET, ERP_APP_USER and ERP_APP_PASSWORD into Cloudflare secret storage; keep ERP_BASE_URL as an HTTPS deployment variable. A replacement adapter must map the same distinct secrets to its own protected secret store. No provider is selected or provisioned by this source project.

## WordPress service-account provisioning

No service account or capability is created by this source change. Before connecting the Worker to a real site, an Owner/administrator must separately create a dedicated WordPress service account, give it an active Stockland ERP profile with only its intended branch/location scope, add the stockland_use_agent_bridge capability to that specific account only, and create an Application Password for it. Do not give that capability to general staff, all Management, or every ERP role. Store the Application Password in Cloudflare secret storage, never in source, D1, logs or GitHub Actions artifacts.

Set the matching STOCKLAND_AGENT_BRIDGE_SECRET constant in wp-config.php or the STOCKLAND_AGENT_BRIDGE_SECRET environment variable; keep this HMAC key separate from the WordPress Application Password. The route is fail-closed until that secret and account exist. It verifies timestamp, nonce, idempotency key, HTTP method/path/query and body hash, and uses a bounded-expiry replay record in WordPress options. It is GET-only and returns aggregate retail sales insights. It does not return individual sales, personal names, payroll or HR data.

## Before enabling this optional Cloudflare adapter

1. Review and test the WordPress service account, Application Password and capability assignment in a disposable WordPress environment.
2. Set the actual ERP_BASE_URL; configure secrets through Cloudflare secret storage only.
3. Provision a separate D1 database and configure an actual resource ID in an environment-specific Wrangler configuration. The zero UUID in the checked-in config is a local-only placeholder and will not identify a remote database.
4. Complete security tests and an exact-head review. Deployment remains a separate Owner-controlled action.
5. Re-read Cloudflare account inventory before provisioning. Do not change the existing asset-only Worker named erp.

## Business safety

The Worker cannot approve or post POS, receiving, inventory movements, transfers, finance journals, payroll, payout or payment transactions. Daily POS remains subject to the assigned Branch Manager's final release authority. The D1 database is not an ERP business ledger or source of truth.


## Runtime retention and hosting compatibility

- Worker ingress nonce records expire after 10 minutes. Each authenticated dispatch prunes at most 500 expired nonce rows.
- D1 workflow metadata is non-authoritative. Each authenticated dispatch prunes at most 100 rows older than 30 days. The ERP remains authoritative for any user-visible job or business outcome.
- This Cloudflare adapter currently retains successful Workflow state for one day and errored state for three days. Its bridge step retries at most twice with a 10-second exponential backoff and a 30-second step timeout; 401/403 and other permanent responses are terminal. These are adapter-specific settings, not ERP product capacity or retention requirements. A replacement must preserve bounded retries and retention using its own supported controls.
- The D1 schema contains only opaque execution IDs, hashes, status and timestamps. It does not contain ERP sales, stock, finance, payroll, payment or personal records.

WordPress Application Passwords are a WordPress core feature (introduced in WordPress 5.6). They authenticate REST requests with HTTP Basic Authentication and must be sent over HTTPS. The selected hosting path must officially support authenticated server-to-server REST requests and preserve the `Authorization` header. The disposable local HTTP test proves WordPress behavior only; it does not prove any live hosting provider's network path. Do not bypass provider security controls. If the selected host does not support the required requests, keep this optional adapter disconnected or select a supported deployment path. See the [WordPress REST authentication guide](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/) and [Application Passwords guide](https://developer.wordpress.org/advanced-administration/security/application-passwords/).

No Application Password, HMAC secret, D1 database, Workflow resource or Worker deployment is created by this source project. The Owner must verify the real hosting path before provisioning any credentials.


## ERP-native document intake and validation — no external dependency

The primary document and import paths are built into the existing Stockland ERP 16.2.18 WordPress/PHP application. Authenticated ERP users upload files directly through the existing in-app import screens and REST routes. Gmail, Google Drive, Cloudflare Worker/Workflows, and third-party document services are **not required** to operate any core ERP document or import workflow. An external source connector may be added later as an optional convenience, but it must feed the same ERP-native path and must not become the system of record.

### Existing native business paths

- **Daily POS:** POST `/wp-json/stockland/v16/import/daily-sales/preview` accepts CSV and XLSX using `Stockland_CSV` / `Stockland_XLSX`. Existing code checks upload validity, headers/mappings, rows, branch and business date, totals and SHA-256 idempotency, then stores the import job and normalized rows in the ERP's `stock_import_jobs` / `stock_import_rows` tables. Preview is not posting. The separate commit route remains restricted to the assigned Branch Manager, who is the final and sole Daily POS release approver.
- **Product Master:** POST `/wp-json/stockland/v16/import/products/preview` accepts XLSX through the existing Product Master parser, mapping, identity/duplicate/business validation and SHA-256 idempotency. It stages `PRODUCT_MASTER` jobs/rows separately. Physical stock and quantity fields are rejected; those quantities belong to warehouse receiving. Existing Management/Owner commit authority is unchanged.
- **Receiving:** this is not a third generic spreadsheet import. It remains the ERP's Central Warehouse purchase-order process: Management entry, separate Owner approval by a different user, then an active Warehouse Manager accepts actual quantities through the existing approved-PO receive route. Direct free-form receipt creation/completion continues to return HTTP 409 `purchase_order_required`.

The POS/Product Master upload files are parsed from the request's PHP temporary upload file. The ERP retains the source filename/hash and normalized staged rows in its own MySQL tables; the import process does not claim to archive the original uploaded spreadsheet bytes.

### Native private documents and extraction

The existing `Stockland_HR_Private_Vault` is part of the same ERP plugin and runs on the selected ERP host. It does not require a separate storage service. It encrypts private HR document objects with AES-256-GCM (versioned envelopes/key IDs), verifies MIME and size, writes ciphertext atomically, enforces an absolute private directory outside the public web root, and uses owner-only directory/file permissions. Protected keyring configuration remains outside plugin source/database; keep the keyring and private vault backup recoverable together before rotation or restore. The MySQL backup covers only database-resident metadata and does not capture ciphertext stored outside the web root. The exact-head disposable master-installer verification separately archives the encrypted vault directory, simulates missing-key fail-closed behavior, restores the key from a separate protected QA copy, restores the ciphertext, decrypts the fixture, and verifies its SHA-256. This is a same-host ERP backup/recovery proof, not an external storage dependency; production key material must never be placed in installer or CI artifacts. This is specifically the private HR document vault, not an archive for POS/Product Master source files.

Extraction claims are deliberately format-specific:
- CSV/XLSX: the existing Stockland parsers are used by the two business import workflows for field mapping, row validation and staging.
- DOCX/TXT: the existing `Stockland_HR_Document_Text` extracts text for controlled in-ERP editing/rebuild, using safe XML parsing for DOCX.
- PDF and common image formats may be stored in the private HR vault, but a general PDF/OCR/image-text extraction pipeline is not claimed by this source tree.

### Optional external source connectors

Gmail and Google Drive integrations are currently disabled/not configured. Their absence does not block native upload, validation, staging, private HR document storage or existing receiving approval. Any future optional connector must be read-only at the source, explicitly selected/authorized by an ERP user, and pass its output into the existing destination-specific ERP validation flow. It must not choose a business destination autonomously, skip existing authorization, or perform commit/release/receive operations.

### External Worker boundary

The Worker/Workflow adapter is optional, source-only and undeployed. Its only connected operation remains `ERP_REPORT_READ`. It does not receive document bytes, PII, import source identifiers/hashes, sales/stock/money/journal/payroll/payment records, or normalized business rows. D1 remains limited to opaque execution metadata and non-sensitive summaries. `INTAKE_VALIDATE` stays disabled at the external bridge; this does not disable the ERP-native upload and staging routes described above. No generic SQL/CRUD endpoint or Worker-to-MySQL access is introduced.


## Included in the integrated Stockland ERP 16.2.18 installer

The deterministic one-pack builder copies this reviewed Worker/Workflow source tree into the same WordPress plugin ZIP at:

`stockland-erp-app/resources/intelligent-layer/worker/`

The package includes the Worker entry/security/workflow/retention source, D1 metadata-only migrations, operation contracts, Node test suite, npm lockfile, Wrangler template and this runbook. It is shipped as source for the separately hosted Cloudflare runtime; WordPress does not execute or deploy Worker code.

The Wrangler configuration is required to keep `workers_dev` and preview URLs disabled and to retain the zero-UUID D1 placeholder. No account ID, production secret, D1 resource or Workflow resource is embedded. If Cloudflare is explicitly selected, provisioning, secret configuration and Worker deployment remain separate Owner-controlled steps after the selected ERP host is proven to support the signed HTTPS bridge and current Cloudflare docs/account inventory are rechecked. If another orchestrator is selected, apply the same controls through that provider's supported interfaces.

The original Owner-verified 16.2.18 reference installer remains immutable. Any future 16.2.18 maintenance artifact must have its own exact source commit, artifact identity and SHA-256; this documentation change does not build or publish an installer.
