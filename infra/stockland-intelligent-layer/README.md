# Stockland Intelligent Layer — Worker Foundation

This is a separate, source-only Cloudflare Worker/Workflows project for Stockland ERP 16.2.18. It does not replace the WordPress ERP, does not connect to the ERP database, and is not deployed.

## Current scope

- Public \`GET /health\` readiness response.
- Signed \`POST /v1/dispatch\` intake using HMAC-SHA256, a timestamp window, a unique nonce, an idempotency key, and a SHA-256 hash of the exact raw body.
- Strict request size and schema limits. Only an opaque ERP job ID and one of three allowlisted operation names are accepted; document content, employee/customer data, report rows, credentials and arbitrary prompts are rejected.
- D1 stores only request hashes, opaque job references, Workflow IDs, status metadata and nonce expiry.
- A Workflow instance records \`WAITING_FOR_ERP_BRIDGE\`. This is deliberately a handoff marker: the WordPress REST bridge has not yet been added, so no ERP business operation is executed in this target.

## Local development

Requirements: Node.js 22.12 or later and npm.

\`\`\`sh
npm install
npm test
npx wrangler dev
\`\`\`

Wrangler uses its local D1 simulator by default. Apply the migration locally:

\`\`\`sh
npx wrangler d1 migrations apply DB --local
\`\`\`

Configure a local secret in an ignored \`.dev.vars\` file:

\`\`\`dotenv
AUTH_SECRET=replace-with-a-random-local-test-secret-at-least-32-characters
\`\`\`

Do not put production secrets in this repository or a CI artifact.

## Before any deployment

1. Review the WordPress REST bridge contract and implement server-side profile, capability, object and branch/location checks in the ERP.
2. Add the authenticated Worker-to-WordPress call and test both directions of the trust boundary.
3. Provision a separate D1 database and configure an actual resource ID in an environment-specific Wrangler configuration. The zero UUID in the checked-in config is a local-only placeholder and will not identify a remote database.
4. Set the Worker secret through Cloudflare secret storage; never in \`vars\`, source or Git.
5. Run local and CI tests, then require a separate deployment review and Owner-authorized infrastructure action.

The existing Cloudflare Worker named \`erp\` is an asset-only Worker and must remain separate and unchanged.

## Business safety

The Worker cannot approve or post POS, receiving, inventory movements, transfers, finance journals, payroll, payout or payment transactions. Daily POS remains subject to the assigned Branch Manager's final release authority. The D1 database is not an ERP business ledger or source of truth.
