# Stockland Ethiopia ERP 16.2.18 — delivery and PR reconciliation

**Evidence date:** 9 December 2026  
**Product:** Existing Stockland Ethiopia ERP 16.2.18  
**Canonical branch:** `delivery/stockland-full-erp-completion-2026-11-11`  
**Canonical head examined:** `a1ac0cbf2a91edc1708a36d5144713e179064821`  
**Reconciliation branch:** `docs/stockland-pr-reconciliation-2026-12-09`

## Protected product and installer

The Owner-verified 16.2.18 reference installer remains an immutable reference:

- Actions artifact: `14764621822`
- Inner installer SHA-256: `54d510b2c6e15f060173d08a5ee1c3ff097b6cec5d2821a2fbdb08a398fa4601`
- Outer artifact ZIP SHA-256: `051535659f6ede6f829dc10eb43845fb66cf356ed3a495b2300572244c420879`

No PR cleanup change in this reconciliation branch rewrites, replaces or rebuilds that reference. The application identity remains **16.2.18**. Any future maintenance package must have its own exact source commit, artifact identity and digest; it must not be described as the protected reference.

## Qualification evidence

The following exact-head GitHub Actions results are recorded for PR #164 head `09c1f242cf3aa88d3f99da94657201a66c3a6579`:

| Check | Result | Evidence |
|---|---|---|
| Master-installer disposable WordPress verification | 6 required jobs passed | [Run 48237346769](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/48237346769) |
| Signed read-only WordPress bridge E2E | 4/4 passed | [Run 48237346839](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/48237346839) |
| Fail-closed security | 2/2 passed | [Run 48237346734](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/48237346734) |

The master-installer run exercised the installer built from the exact source checkout in disposable WordPress environments, the PHP/database matrix, browser smoke checks, business-workflow regression, private HR vault backup/restore and the 16.2.13-to-16.2.18 upgrade path. Its separate optional maintenance-installer artifact job was skipped; this is not a failed required qualification job and it did not alter the protected Owner reference.

The same master-installer workflow previously completed 6/6 on head `293bd731068e546993c86d5bd7ed35a14a040afd` in [run 47897314829](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/47897314829). Its database lanes reported 98 tables compared with zero row-count/checksum mismatches and successful synthetic private-vault recovery.

These GitHub jobs are disposable CI evidence. Production/site verification is an Owner-controlled evidence stream and is not represented as newly executed by this PR reconciliation session.

## Open PR disposition

| PR | Subject | Engineering disposition |
|---|---|---|
| [#164](https://github.com/aistockland-web/Erp-version-16.1.89/pull/164) | Intelligent technology layer | Keep open as the primary integration PR. Its exact-head installer, bridge E2E and fail-closed security checks pass. The work branch is 122 commits ahead and 38 behind the current canonical branch, and GitHub reports a dirty merge state. Reconcile changed application files against current canonical source before merge; do not mass-sync or merge automatically. |
| [#171](https://github.com/aistockland-web/Erp-version-16.1.89/pull/171) | Platform-independent capacity and automation | Keep open for controlled code review. Fixed the local Codex test assertion to match the validator's actual “one configured CLI thread” output and regenerated the plugin SBOM for the changed files. Those fixes are committed on the PR branch at `82625fc765e6c52ad45f891f79a50142111c1194`; no new exact-head Actions run was returned after those commits, so their rerun remains unverified. The branch is 38 commits ahead and 27 behind current canonical source; port only reviewed changes. The current preview path still materializes row collections in PHP memory, so do not claim unbounded import throughput until incremental durable staging and resumable processing are implemented and measured. |
| [#177](https://github.com/aistockland-web/Erp-version-16.1.89/pull/177) | Canonical disposable HR-vault verification | Superseded as a verification PR: its head is 5 commits ahead and 12 behind canonical, with no exact-head Actions run. The additional vault setup README text is already substantially present in the canonical README. Its accurate SOP search hint (“summary”, not “content”) is ported as a one-line UI copy correction plus matching SBOM update in this reconciliation branch. Close #177 after this replacement PR is visible; do not merge its stale branch wholesale. |
| [#145](https://github.com/aistockland-web/Erp-version-16.1.89/pull/145) | Final delivery hub, 18 November | Superseded by this current delivery record. Its 18 November document contains old installer identifiers and release/legal/SOP assumptions that were superseded by later Owner decisions. Its branch is 2 commits ahead and 164 behind current canonical source. Close it after this replacement PR is visible; do not merge the old record. |
| [#149](https://github.com/aistockland-web/Erp-version-16.1.89/pull/149) | Animated user-manual walkthroughs | Do not merge this ERP repository branch: the PR says the walkthroughs are already published in the GitBook manual, while its branch is 404 commits ahead and 6 behind `main` and contains a 384-file historical diff. Close as already published/superseded, preserving the published manual. |
| [#150](https://github.com/aistockland-web/Erp-version-16.1.89/pull/150) | GitBook read-only bridge add-on | Keep as a separate optional Draft add-on, outside the ERP installer and core release. Its source CI passed in [run 44644635952](https://github.com/aistockland-web/Erp-version-16.1.89/actions/runs/44644635952). Live host activation, real database requests and GitBook MCP registration have not been proven in the PR evidence. Those require a separately selected host, owner-controlled token and explicit live acceptance; they are not blockers for the standalone ERP. |

## Safety and integration boundaries

- WordPress/PHP/MySQL remains the only authoritative ERP system of record. Worker/D1 is optional and never connects directly to MySQL.
- The current optional external adapter exposes only `ERP_REPORT_READ`. No file intake, staging write or business posting operation is exposed to it.
- D1, if the Owner later selects the adapter, remains limited to opaque execution metadata and non-sensitive summaries.
- Agents cannot approve or post POS, receiving, stock movements, transfers, adjustments, journals, payroll, payments or payouts.
- Daily POS, Product Master and Receiving remain separate. The Branch Manager remains the sole Daily POS release approver.
- No production service user, capability, Application Password, HMAC secret, Cloudflare resource, D1 database, Workflow or deployment was provisioned during this reconciliation.
- No merge, formal release, production installation or deployment was performed.

## Changes in this reconciliation PR

1. Correct the ERP SOP search hint to say “summary”, matching the actual indexed fields (document ID, title, owner, summary and language).
2. Update the SPDX SBOM checksum and package verification code for the changed `assets/app.js` file.
3. Record the current six-PR inventory, exact tested heads, verified qualification evidence and safe disposition.

This PR is a documentation/low-risk UI-copy reconciliation. It does not replace the wider application-branch reconciliation required for #164 and #171.