# Server environment the ERP needs (derived from ERP functions)

Status: engineering specification, 3 Dec 2026. The ERP is a self-contained WordPress plugin. This document is
the only place that defines what it needs. No hosting provider, cloud offer or outside service shapes the ERP.
Any server that meets the table below is a valid home; any that does not is not.

## 1. Hard requirements (enforced by the plugin header and installer)

| Item | Requirement | Why the ERP needs it |
|---|---|---|
| PHP | 8.3 or newer (8.4 supported) | Typed code, exact money arithmetic, XLSX/CSV streaming |
| WordPress | 6.8 or newer | REST, roles, media library (company logo), Cron |
| Database | MariaDB 10.6+ or MySQL 8.0+, InnoDB, utf8mb4 | Transactions for stock/ledger/payroll, `%i` identifier binding, row locks |
| PHP extensions | mysqli, mbstring, json, zip, xml/dom, gd or imagick, openssl, curl | XLSX import/export, logo handling, TLS |
| Transport | HTTPS only | Authenticated REST, cookies, PWA install |
| Scheduler | WordPress cron every minute (system cron preferred) | Import queue, agent queue, daily closes |

## 2. Sizing rules (computed from what the ERP does)

The ERP's heaviest work is: Daily POS and Product Master imports (up to 100,000 rows / 64 MB at the `full`
capacity profile), stock balance rebuilds, period reports, payroll runs and the integrity scan.

| Resource | Minimum for `full` profile | Recommended | Derivation |
|---|---|---|---|
| PHP `memory_limit` | 512 MB | 1 GB | XLSX of 100,000 rows is read in bounded chunks, but staging, validation and report builds hold working sets of several hundred MB |
| `max_execution_time` | 300 s (web), unlimited for CLI/cron | same | Import chunks and the integrity scan are resumable; no single request needs more |
| `upload_max_filesize` / `post_max_size` | 64 MB / 72 MB | 128 MB / 136 MB | Capacity profile maximum import file |
| PHP workers | 4 | 8+ | Branch POS users, report readers and one import at once; concurrency ≈ active users ÷ 5 |
| CPU | 2 vCPU | 4 vCPU | Report aggregation and payroll are CPU-bound during runs |
| RAM (whole server) | 4 GB | 8 GB | PHP 4 × 512 MB working sets + database buffer pool |
| InnoDB buffer pool | 1 GB | 2–4 GB | Keep hot stock, ledger and balance tables in memory |
| Disk | 20 GB SSD | 100 GB SSD | Database growth (ledger, audit chain, sales lines), uploads, logo, private HR vault, backups |
| Private vault | A directory outside the web root | same | HR documents are served only through authenticated routes |
| Backups | Nightly database dump + weekly file copy, kept off the server | same | Immutable audit chain and ledger must be recoverable |

Smaller servers still run the ERP: choose the `standard` or `compact` capacity profile in Settings and the
ERP lowers its own batch sizes to match. The profile is a setting of the ERP, not a property of any provider.

## 3. What the ERP does not need

No external scheduler, workflow tool, mail relay, AI service, storage bucket, CDN or second application.
Optional integrations (email sending, POS device folder agent) are the Owner's choice and are never required
for any ERP function.

## 4. Company identity

Company name, short name, tagline and logo are stored in ERP Settings (System Settings → Company identity) and
replace every on-screen, installed-app, login, report and export label. One package therefore serves any
company. Defaults describe the reference installation (Stockland Ethiopia) and can be replaced at any time.

## 5. Verification still owed

Sizing above is derived from the design limits and the current acceptance suites. A measured load test at the
recommended size (gate E14) is not yet run; its result may adjust the minimums.
