# Stockland Intelligent Layer — Worker Foundation

This is a separate, source-only Cloudflare Worker/Workflows project for Stockland ERP 16.2.18. It does not replace WordPress, does not connect to ERP MySQL, and is not deployed.

## Current scope

- Public GET /health readiness response.
- Signed POST /v1/dispatch intake using HMAC-SHA256, a timestamp window, a unique nonce, an idempotency key, and a SHA-256 hash of the exact raw body.
- Strict request size and schema limits. Only an opaque ERP job ID and one of three allowlisted operation names are accepted; document content, employee/customer data, report rows, credentials and arbitrary prompts are rejected.
- D1 stores only request hashes, opaque job references, Workflow IDs, status metadata and nonce expiry.
- The Workflow has one active operation: ERP_REPORT_READ. It calls the narrow WordPress GET /wp-json/stockland/v16/agent/insights route using a WordPress Application Password belonging to a separately provisioned service account.
- The WordPress route requires the custom stockland_use_agent_bridge capability and an active Stockland ERP profile. It reuses existing dashboard insight queries, respects the current user's branch/location scope, returns aggregate-only results and removes individual sale rows.
- All other operations remain WAITING_FOR_ERP_BRIDGE; import validation, staging, reconciliation writes and all business posting operations are not connected.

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

Never commit production credentials. At deployment time, put AUTH_SECRET, ERP_BRIDGE_HMAC_SECRET, ERP_APP_USER and ERP_APP_PASSWORD into Cloudflare secret storage. ERP_BASE_URL is a deployment variable and must be HTTPS.

## WordPress service-account provisioning

No service account or capability is created by this source change. Before connecting the Worker to a real site, an Owner/administrator must separately create a dedicated WordPress service account, give it an active Stockland ERP profile with only its intended branch/location scope, add the stockland_use_agent_bridge capability to that specific account only, and create an Application Password for it. Do not give that capability to general staff, all Management, or every ERP role. Store the Application Password in Cloudflare secret storage, never in source, D1, logs or GitHub Actions artifacts.

Set the matching STOCKLAND_AGENT_BRIDGE_SECRET constant in wp-config.php or the STOCKLAND_AGENT_BRIDGE_SECRET environment variable; keep this HMAC key separate from the WordPress Application Password. The route is fail-closed until that secret and account exist. It verifies timestamp, nonce, idempotency key, HTTP method/path/query and body hash, and uses a bounded-expiry replay record in WordPress options. It is GET-only and returns aggregate retail sales insights. It does not return individual sales, personal names, payroll or HR data.

## Before any deployment

1. Review and test the WordPress service account, Application Password and capability assignment in a disposable WordPress environment.
2. Set the actual ERP_BASE_URL; configure secrets through Cloudflare secret storage only.
3. Provision a separate D1 database and configure an actual resource ID in an environment-specific Wrangler configuration. The zero UUID in the checked-in config is a local-only placeholder and will not identify a remote database.
4. Complete security tests and an exact-head review. Deployment remains a separate Owner-controlled action.
5. Re-read Cloudflare account inventory before provisioning. Do not change the existing asset-only Worker named erp.

## Business safety

The Worker cannot approve or post POS, receiving, inventory movements, transfers, finance journals, payroll, payout or payment transactions. Daily POS remains subject to the assigned Branch Manager's final release authority. The D1 database is not an ERP business ledger or source of truth.
