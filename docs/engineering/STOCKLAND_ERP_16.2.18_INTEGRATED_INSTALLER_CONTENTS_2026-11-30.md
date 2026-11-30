# Stockland Ethiopia ERP 16.2.18 — Integrated Installer Contents

**Date:** 30 November 2026  
**Product identity:** Stockland Ethiopia ERP 16.2.18  
**Purpose:** Define the single one-pack maintenance installer composition and its execution boundaries.

## 1. One application, one installer

The maintenance package remains the existing Stockland WordPress ERP plugin and its deterministic one-pack ZIP. It does not create a second ERP, a new product version, or a stand-alone agent product.

The installer is assembled from the exact reviewed source checkout. It includes both the ERP-native Agent Configuration Room and the reviewed intelligent technology source tree in the same ZIP. The installer has its own exact source commit, manifest, artifact ID and SHA-256. The earlier Owner-verified 16.2.18 reference artifact is not rewritten or reused as the new package.

## 2. What ships inside the installer

| Component | Package location | Status in 16.2.18 |
|---|---|---|
| Existing Stockland ERP application, screens, REST/domain services, schema lifecycle and audit | `stockland-erp-app/` | Existing system of record; preserved |
| ERP-native Agent Configuration Room and specialist templates | Plugin UI and `includes/rest/class-rest-app.php` | Installed; configuration-only, audited, activation disabled |
| Scoped retail aggregate insights | WordPress REST route `/wp-json/stockland/v16/agent/insights/` | Tested read-only route |
| Scoped inventory aggregate summary | WordPress REST route `/wp-json/stockland/v16/agent/inventory-insights/` | Tested read-only route |
| Cloudflare Worker entry, HMAC security, idempotency and Workflow orchestration source | `resources/intelligent-layer/worker/src/` | Included as source; deployed separately |
| D1 migrations | `resources/intelligent-layer/worker/migrations/` | Metadata-only source; local CI migration only |
| Agent operation and intake contracts | `resources/intelligent-layer/worker/contracts/` | Retail/inventory read contracts; document intake contract disabled |
| Node regression suite and locked package metadata | `resources/intelligent-layer/worker/test/`, `package*.json` | Included for repeatable verification |
| Wrangler configuration and operations runbook | `resources/intelligent-layer/worker/wrangler.jsonc`, `README.md` | Disabled template; zero D1 UUID; no deployment |

The four Codex role configs are deliberately not shipped to the ERP runtime: they are repository-only engineering instructions. They remain isolated under `.codex/agents/`.

## 3. What the package does not activate

The two tested WordPress bridge operations return authorized aggregate information only. The Agent Configuration Room can manage configuration metadata and validate configuration, but cannot activate a specialist or call a model. No provider credential is stored or configured.

Data Intake, ERP Intelligence beyond the two existing aggregates, Operations/Reconciliation alerts, MCP tool lifecycle, persistent memory, model adapters and runtime observability remain staged for separate, safe implementation. Gmail/Drive intake remains disabled until approved runtime connectors, explicit source scopes, private encrypted storage/recovery and ERP audit controls exist.

Daily POS, Product Master and Receiving remain separate. Agents cannot release or post any import, stock movement, transfer, adjustment, receiving, journal, payroll, payment or payout. The assigned Branch Manager remains the final and sole Daily POS release approver.

## 4. External infrastructure is not fabricated by a WordPress ZIP

The Worker source is included inside the plugin ZIP, but it runs only in a Cloudflare Worker/Workflows environment. Uploading or activating the WordPress plugin does not create a Worker, D1 database, Workflow, binding, DNS entry or secret. The Worker has no direct connection to WordPress MySQL.

Owner-only prerequisites before external runtime provisioning are:
- dedicated WordPress service user with an active ERP profile and one intended branch/location scope;
- `stockland_use_agent_bridge` assigned to that service account only, never added to a general ERP role;
- revocable WordPress Application Password;
- separate Cloudflare `AUTH_SECRET` and `ERP_BRIDGE_HMAC_SECRET`, and WordPress `STOCKLAND_AGENT_BRIDGE_SECRET`;
- HTTPS host support for server-to-server REST with Authorization-header preservation;
- separate Cloudflare D1 and Workflow resources, using current official limits and account inventory.

No credentials or Cloudflare resources are created by the installer build. The current InfinityFree shared-hosting API-access limitation must be checked against the actual hosting route; do not bypass provider protections. No model spend or external PII transfer is introduced.

## 5. Integrity, provenance and release boundary

The deterministic builder copies only the explicitly allowlisted Worker files and the existing plugin tree. It rejects missing bundle files, symlinks, an enabled public Workers.dev/preview configuration, or a non-placeholder D1 database ID. The regenerated `RELEASE_MANIFEST.json` records the exact source commit and per-file byte counts/SHA-256 values, including the embedded Worker bundle.

The PR workflow runs installer package contract tests, builds from the exact PR merge checkout, validates ZIP CRC and all manifest hashes, and uploads an Actions artifact only after disposable WordPress/PHP/database and folder-agent checks pass. This is a review artifact, not a formal GitHub Release. It does not merge, install, activate or deploy to production.

**Immutable reference:** artifact `14764621822`; installer SHA-256 `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`. The new maintenance ZIP is a separate byte sequence with a new SHA-256 and artifact identity.
