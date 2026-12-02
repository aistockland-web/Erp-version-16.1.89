# Stockland ERP 16.2.18 — Owner decision: SOP document management and workspace themes

**Decision date:** 2 December 2026  
**Product line:** Stockland ERP 16.2.18  
**Applies to:** ERP Policy & SOP Library, HR document workspace, shared document editor, downloadable document service and workspace appearance.

## Owner decision

The 24 supplied ERP SOPs are approved for use by the Owner. Their appearance as DRAFT_NOT_APPROVED in the bundled manifest and as “review drafts” in the HR screen was incorrect. The payload hashes demonstrate file integrity; they are not a request for the Owner to repeat approval already given in the project.

No per-SOP legal evidence bundle, new owner acceptance form, independent approval round, or special engineering release ceremony is required to make these 24 general business procedures available. The platform must reflect the existing approval decision and allow authorized management to maintain the documents through controlled revisions.

This decision concerns general ERP operating procedures and policies. It does not waive separate legal evidence and ratification rules for statutory payroll parameters, or access/approval protections for confidential employee contracts, identity records and personnel documents.

## Required user experience

The ERP Policy & SOP Library is part of **HR & People Operations**, not the Command Center dashboard. The library presents a searchable, responsive document list with language filtering and a compact per-document Actions menu.

Each Owner-approved SOP supports:
- Open and edit its text in the ERP, with Amharic (Geez script) and English Unicode support.
- Use document controls for bold, italic, headings, bullets, numbering and tables.
- Save a distinct version label and publish a new approved revision without a second SOP approval.
- Retain the previous version as SUPERSEDED, with a searchable version history, actor, timestamp and content SHA-256.
- Download a valid Word DOCX generated and served by the ERP server, including prior versions from the history view.
- Share an access pointer to the ERP through the existing social-share dialog. The document bytes themselves are never posted to public social platforms; recipients must authenticate and have the appropriate HR permission.

The general private HR-resource editor also receives the shared Amharic-capable document toolbar and server-side download behavior. Its existing independent approval process remains in place for private employee/personnel materials where that workflow is required.

## Implementation boundaries

The implementation stays inside the existing Stockland WordPress ERP plugin and uses its existing HR resource table, AES-256-GCM private file vault, SHA-256 integrity checks, REST authorization and append-only audit chain. It does not introduce another document store, separate application, public media upload path or vendor dependency.

The initial import is idempotent: the 24 checked-in DOCX payloads are verified against the manifest and stored in the encrypted HR vault as approved SOP resources. Later edits create new encrypted DOCX objects and a new HR resource row; the previous approved row is retained as a superseded version. Revision publication is atomic and audited. Server endpoints enforce access independently of the browser UI.

Owner/Management HR authority can revise SOPs. HR/Payroll viewing authority can read and download approved SOPs. An employee without HR authority cannot open the library or publish revisions. The revision service must reject reused version labels, empty or oversized content, stale-parent writes and failed audit writes.

## Workspace themes

Provide four persistent appearance choices throughout the existing frontend SaaS shell:
- **Blue** — balanced business blue.
- **Orange** — warm orange accent.
- **Purple** — premium purple accent.
- **Leaf Green** — natural green accent.

Theme preference is presentation-only and local to the signed-in browser. It does not change business records, permissions, workflows, ledger entries or audit history. Semantic status colors remain distinct from the selected brand accent.

## Verification expectations

The existing 16.2.18 engineering and release checks remain in force for actual source/package changes: PHP lint, JS syntax, CSS source/build/minified parity, installer manifest integrity, disposable MariaDB/MySQL WordPress verification, HR E2E, security, repository secret scan and SBOM integrity.

The SOP decision itself does not create a new legal-evidence or Owner approval gate. The disposable SOP E2E exercises initial migration, Amharic editing, new approved revision, immutable prior version, history, encrypted file storage, valid server-generated DOCX, audit events and rejection of a non-HR revision attempt. The browser UI contract runs on an intercepted same-origin HTTPS test route so theme selection and localStorage persistence are verified under browser security rules; it does not use a mock ERP dashboard or a remote service.

## Release and deployment boundary

The application version remains **16.2.18**. The installer is rebuilt from the exact verified source commit and receives its own package SHA-256 and provenance receipt. GitHub release publication does not install the plugin, migrate a live database or deploy to production.


## Production private-document key management

The existing HR document vault intentionally fails closed unless a 32-byte AES-256-GCM keyring and private storage directory are configured in wp-config.php. The production directory must be outside the document root, absolute, owner-only (0700), writable by PHP and free of symlink components. Example configuration (use a real path outside the public web root and a separately generated key; never use the CI key):

```php
define( 'STOCKLAND_PRIVATE_VAULT_DIR', '/absolute/private/path/stockland-hr-vault' );
define( 'STOCKLAND_PRIVATE_VAULT_KEYRING', array(
    'stockland-2026-01' => '64-hex-character-secret-key-generated-and-backed-up-out-of-band',
) );
define( 'STOCKLAND_PRIVATE_VAULT_ACTIVE_KEY_ID', 'stockland-2026-01' );
```

Generate key material outside source control with a cryptographically secure generator, retain it in the organization's approved secrets/key backup system, and keep retired key IDs in the keyring until all ciphertext using them has been rotated and backup recovery is verified. Never put the key in Git, ERP settings, database rows or build artifacts. The disposable CI workflow provisions a random run-scoped test key and a /tmp vault outside its WordPress document root, sets directory permissions to 0700, and removes that directory when the job ends; this does not configure or replace production secrets.
