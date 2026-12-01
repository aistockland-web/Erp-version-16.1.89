# Go-live runbook — Stockland ERP 16.2.18

> **Deployment scope:** This runbook installs or updates the existing single-company STOCKLAND ETHIOPIA deployment only. It does not provision separate customer tenants or implement multi-tenant isolation. The Central Warehouse and Goro, Gerji, Mexico and Megenagna location seeds are Stockland-specific defaults, not generic new-customer defaults.

## Before installing
1. Take a full backup (files + database) and confirm it restores. Existing sites: note current table counts.
2. Confirm the supported PHP/database versions, required PHP extensions, HTTPS, writable storage, and the actual runtime resources available to the deployment. The ERP follows the configured server upload allowance and does not require a fixed 8 MB minimum or a particular host. Deactivate any older Stockland plugin copy first; do not delete data.

## Install
1. Upload the ZIP (Plugins → Add New → Upload) and activate on the existing Stockland instance. Fresh Stockland installs create and verify the 49-table operational baseline (29 Core/Operations, 16 Accounting/Procurement, four legacy HR/payroll tables). The 37-table HR lifecycle extension is separate and remains pending by default.
2. For an existing partial site, activation/setup completes the missing operational-baseline tables additively. If HR lifecycle creation or a legacy-HR column migration is required, the active Stockland Owner must review the exact schema version/fingerprint, confirm a restorable backup, and submit the required written reason through the Owner-only System Control approval path before the HR DDL runs. No HR lifecycle DDL is attempted without that approval.
3. Confirm System Control reports the operational baseline and HR lifecycle states separately. Nothing is dropped, truncated, renamed or reseeded by the documented add-only setup path.

## Configure (your data; the app does not invent it)
- Create WordPress users and assign Stockland roles and branch locations (Owner, Management, Warehouse, Branch Manager, Sales, Finance preparer/approver, HR).
- Load opening stock through the receiving/adjustment workflow and opening balances through Accounting.
- HR/Payroll: enter and approve the effective-dated Ethiopian statutory rule register (PAYE bands, pension rates) after qualified review before the first payroll run. Enter real compensation records.
- Process owners review the 24 SOP documents.

## Authorize
Owner: **System Control → Authorize live operation** (written reason) only after the operational baseline is complete and its integrity checks pass. Review the HR lifecycle readiness separately: operational readiness does not mean HR lifecycle DDL is approved or complete. Before enabling that extension, use the separate Owner-only approval tied to the exact schema fingerprint. Run the deep integrity scan from System Health (52 checks) and retain the result with the exact source/package evidence.

## Roll back
Restore the backup. Deactivating the plugin leaves all data in place.

## Separation of duties (by design)
Preparers cannot approve their own payments/invoices; the Owner does not prepare customer invoices. Use distinct users per role.

## Runtime compatibility and capacity

The ERP does not require a named hosting provider, a shared-host plan, or a fixed upload/memory/time quota. System Control reports the actual PHP, database, extension, upload, memory, and execution-time configuration. The effective upload allowance is determined by the active WordPress/PHP/server settings; the application does not impose a lower fixed file-size or total-row cap. The deployment operator chooses and sizes the production environment. Configure durable storage, backups, database capacity, and server-side workers/scheduling appropriate to expected workload. For large imports, use resumable staged processing and bounded database transactions; never bypass source reconciliation or Branch Manager release.
