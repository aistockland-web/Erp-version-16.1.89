# Stockland ERP 16.2.18 — canonical SOP/document-management build request

**Date:** 2 December 2026  
**Canonical branch:** `delivery/stockland-full-erp-completion-2026-11-11`  
**Starting point:** `bc8074c224b3bd200b3dddaf63b5f491545f2289`  
**Implementation merge:** `7d62f895c590f3997857d5ea13622c296fcac37e`  
**Disposable-vault CI merge:** `ca837fb307f8d33c73e14135955c8175f301744c`

## Owner decision applied

The Owner-approved 24 Amharic ERP SOPs are represented as approved, included in HR & People Operations, editable in Amharic/English, revision-controlled and downloadable as server-generated Word documents. SOP revision publication does not introduce another approval or legal-evidence ceremony. Statutory payroll legal-evidence and confidential personnel-record controls remain distinct.

## Scope in this canonical build

- Existing encrypted HR resource vault and server audit chain for SOPs and private HR documents.
- SOP import, Amharic editor, version history, transactional revision publication, access-link sharing and server-generated DOCX.
- Four local workspace themes: Blue, Orange, Purple and Leaf Green.
- Disposable SOP E2E and browser contract coverage.
- Disposable WordPress installer matrix provisions an ephemeral AES-256-GCM test keyring and a private vault outside the document root. The random test key is held only in the disposable wp-config; the vault is removed at job cleanup. Production keys remain separately configured and managed in wp-config.

## Verification and release instruction

Run the canonical 16.2.18 master installer WordPress verification and security/supply-chain workflows against the exact current delivery-branch checkout. The exact checkout must produce its own manifest, ZIP, checksum and provenance record. Do not reuse the pre-change installer SHA or claim the new installer/release until the exact-source build, five database/runtime combinations, browser/business E2E, backup/restore, upgrade checks, PHP 8.3/8.4 security scans, repository secret scan and SBOM verification have completed successfully.

This record does not authorize production installation, live database migration, or hosting deployment. Application version remains **16.2.18**.
