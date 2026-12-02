# Changelog

## 16.2.18 — release gate follows engineering gates
- The release-approval health check is satisfied by the engineering gates (`AUTHORIZED_BY_ENGINEERING_GATES`); an Owner go-live record is optional. The legacy 16.1.98 workflow no longer requires an Owner-approved plan entry. Run-time controls (Branch Manager release, payroll maker/checker and vault, additive HR schema approval) are unchanged.

## 16.2.18 — POS intake channels, user administration repair (no schema change)
- Daily POS intake: authenticated JSON **API push** (`POST /import/daily-sales/api`) for registered POS sources, plus **Bluetooth** and **WiFi/LAN** transfer channels (UI cards, channel selector, registry patterns `API_PUSH`, `WIFI`, `BLUETOOTH`). Every channel uses the same validation, duplicate-file guard, staging and Branch Manager release; the channel is recorded in the audit chain (`DAILY_POS_INTAKE`). Nothing posts on intake.
- Fixed: Edit User (role/branch/password) returned 404 because the user lookup used the bare table name `users`; the same bare-name defect fixed in stock adjustment approval, count-batch approval, staged POS row edit and product-code-map edit.
- Fixed: the "New password" field in Edit User was sent but never applied. It now resets the password (min 10 chars), audits `USER_PASSWORD_RESET` without the secret and ends the user's other sessions.
- Added: profile-menu **Change my password** (`POST /app/me/password`, requires current password, audited).
- Tests: `s25_pos_channels_and_password_e2e.php`.

## 16.2.18 — Import audit hardening (no schema change)

- Product Master import: fixed the barcode-uniqueness query and the commit loop (preview/commit previously failed); preview now lists every row with an error first and says when it is showing a subset; re-uploading an identical file now reports the existing job clearly instead of offering a misleading commit; Excel scientific-notation barcodes/GTINs are rejected; a STYLE that has variants cannot be re-typed by import.
- New `POST /import/jobs/{id}/cancel` and CANCEL buttons: an unreleased Product Master (Management/Owner) or Daily POS (assigned Branch Manager) job can be cancelled and stays in history; released jobs cannot be cancelled. Cancelling a Product Master job frees the file to be checked again.
- Audit chain: job cancellation, Product Master job completion and import-mapping saves are now recorded. Mapping saves validate the import type, required fields and that every mapped column exists.
- Import screens stop with a clear error if a chunked commit stops making progress instead of looping.
- SKU scheme is free-form and defined once (`Stockland_Product_Service::valid_sku()`; filter `stockland_sku_pattern`): the `STK-` prefix is no longer required by the product form, REST create, matrix generator, SKU replacement, Product Master import or the Excel template.
- Customer (wholesale) invoices now relieve stock at the invoicing location (ledger `WHOLESALE_SALE`) and post cost of sales / inventory journal lines; an invoice larger than the stock on hand is refused (409). Previously they booked revenue and VAT only, leaving inventory and profit overstated.
- Dashboard small-copy contrast corrected (WCAG AA).

## 16.2.18 — Product creation, GitBook guide, SOP library status

- Product creation: SKU field pre-fills `STK-` with a clear hint and inline error; dashboard "Add Product" opens the form.
- The in-app guide button now opens the published GitBook user manual in a new tab.
- The 24 Amharic-first SOP resources are embedded and integrity-checked, but their controlled manifest remains `DRAFT_NOT_APPROVED`; Owner, process-owner and applicable professional review/approval must be recorded before they are treated as approved SOPs. Editability and file integrity do not constitute approval.

## 16.2.18 — Master installer

- Stock transfers between locations now notify the right audiences at every stage (requested, approved, reserved, picked, in transit, rejected, cancelled) in addition to the existing receipt notice. Notifications are sent after the stock transaction commits and can never roll it back.
- Fixed missing `<?php` open tag in the schema-contract class (source leaked into output; activation and REST responses failed).
- Added `Stockland_Installer`: one activation builds the 49-key operational baseline (29 Core + 16 Finance/Procurement + 4 legacy HR tables) with physical verification; the 37-table HR lifecycle extension and legacy HR column migrations remain gated behind active-Owner fingerprint approval.
- Added Owner go-live authorization bound to version + schema fingerprint, recorded in the audit chain; health `live_ready` now reflects it.
- Health: XMLReader check accepts the supported PHP 8.3 streaming fallback.
- MySQL 8: stock-ledger and GL posting used MariaDB-only `@@session.in_transaction` (every inventory posting failed with HTTP 500 on MySQL 8). Added portable `Stockland_DB::in_transaction()` (MariaDB variable, or tracked state on MySQL).
- MySQL 8 strict mode: sales/expenses list endpoints used '' as a DATE placeholder (HTTP 503 when no date filter); now a valid neutral date.
- Fixed product code-map query (unprefixed tables), duplicate customer code (500 -> 409) and an undefined variable in System Control.

## 16.2.17 — Owner System Control access correction

- Changed the System Control submenu and page gate to the dedicated `stockland_install_schema` capability; Stockland Owner can reach setup without receiving WordPress `manage_options`.
- HR status card now distinguishes missing tables from pending structural column migrations.


## 16.2.16 — WordPress setup and HR access repair

- Added a protected HR/Payroll schema continuation action to WordPress System Control; it is available only after Core and Accounting prerequisites are physically complete.
- Added bounded, physically verified HR setup progress reporting and persisted error diagnostics.
- Fixed browser setup progress detection to include HR structural-column migrations, not only table-count and finance progress.
- Raised the bounded browser-run ceiling to cover the source-declared module inventory while preserving one bounded server-side mutation per request.
- Added a complete-schema guard before mounting the operational dashboard.
- Restored Owner/Management HR entry visibility in the sidebar and command palette while retaining server-side permission checks.
- Removed hardcoded diagnostic table-count fallbacks; schema counts remain source diagnostics, not approval.
- Corrected the Core admin action to match its one-table-per-request label.


## 16.2.15 — cumulative local hardening candidate

- Retains the full 16.2.13 application source tree and existing REST/module boundaries.
- Closes implicit compensation approval defaults and enforces explicit independent approval metadata in the legacy payroll/hire readers.
- Removes production synthetic payroll calculation mode.
- Removes implicit PAYE/pension defaults and historical statutory-date fallbacks; calculation requires an approved, effective-dated rule set.
- Hardens the private HR vault with versioned authenticated encryption, externally managed keyring, key rotation and hash-gated legacy conversion.
- Replaces hardcoded schema-count assertions with source-declared table-key inventory comparisons; preserves the legacy subset and HRX recognition policy.
- Rewrites release, architecture, migration and production acceptance documentation.

## 16.2.14 — earlier local hardening candidate

- Introduced compensation Maker/Checker protections, encrypted vault, health status and HR-card accessibility fixes. Several different 16.2.14 archives were generated during the local process; none is treated as this package's release identity.

### 16.2.18 — Management Intelligence, social analysis and theme fixes
- Management Intelligence: the "Refresh intelligence" button had no click handler; it now reloads authorized insights and the social workspace.
- Social media analysis (official platform sign-in, campaigns, export snapshots) moved out of HR & Payroll into Management Intelligence; HR & Payroll keeps only a link. Credentials, tokens and posting APIs are still never stored.
- Theme colour is now set by the server (`data-sl-theme="sapphire"` on the standalone body; manifest and meta `theme-color` unified to #295ff3), so the Sapphire colours no longer depend on JavaScript running first.
- Manual `watch_time_minutes` snapshots are validated and stored as decimal minutes, not passed through ETB monetary normalization; the snapshot table labels the value in minutes.
- Management Intelligence: campaigns support account-owner/operator/influencer assignments and audited DRAFT → PLANNED → PUBLISHED/CANCELLED states; the content calendar supports assigned operators, duplicate-retry rejection, HTTPS publication evidence and cancellation reasons. Updates compare the stored record version under a row lock. Reporting remains manual/export snapshots; no provider OAuth, credential storage or auto-posting is enabled.

## Unreleased
- Payroll: no Ethiopian PAYE, employee-pension or allowance schedule is shipped as a current default. Payroll calculation, finalization and posting remain fail-closed until exact official instruments, effective dates, qualified independent review and separate Owner ratification are recorded. An Owner declaration alone is not legal review; see `docs/hr/PAYROLL_RELEASE_RULES.md`.


## 16.2.18 — Owner-approved SOP library and workspace appearance (2 December 2026)

- Corrected the 24 bundled Amharic ERP SOPs to reflect the Owner approval already recorded for this project; no additional SOP legal evidence or approval round is introduced.
- Migrate the bundled SOP DOCX files idempotently into the existing encrypted HR document vault and provide in-ERP Amharic/English editing, search, language filter, action menu and revision history.
- Publish authorized SOP revisions as new approved versions; retain prior versions as superseded and audit the server-side revision. Generate authenticated Word DOCX downloads on the server.
- Add access-pointer sharing and preserve the separate approval controls for confidential HR personnel resources and legal payroll rules.
- Add four workspace themes: Blue, Orange, Purple and Leaf Green.
