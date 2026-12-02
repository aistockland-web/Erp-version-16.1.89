# Stockland ERP 16.2.18 — disposable HR vault verification

The canonical source now includes the Owner-approved SOP library and the disposable-only HR vault setup for browser/E2E acceptance.

The private HR vault uses its existing AES-256-GCM keyring contract. The installer verification workflow provisions a run-scoped test key and an owner-only private directory outside the disposable WordPress document root. The key is injected into that disposable site's wp-config via a non-logged environment variable, is never included in the repository or build output, and the vault directory is deleted by the browser-job cleanup trap.

This record exists to cause a fresh full 16.2.18 installer/browser verification on the merged source. It does not attest that the workflow has passed. Only the exact-source GitHub Actions run and its published package receipt can establish that result.

Production key management remains an explicit wp-config responsibility. No production installation, live database migration, or hosting deployment is performed by this build.
