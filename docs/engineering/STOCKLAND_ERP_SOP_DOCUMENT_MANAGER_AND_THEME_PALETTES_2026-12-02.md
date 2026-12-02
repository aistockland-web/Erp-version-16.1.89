# Stockland ERP 16.2.18 — SOP document management and workspace palettes

**Owner direction recorded: 2 December 2026**

## Accepted document baseline

The 24 bundled ERP-wide SOPs are Owner-approved and appear as approved documents in **HR & Payroll → ERP Policy & SOP Library**. They are not draft documents awaiting a second approval pack. Publishing this library does not require individual per-SOP legal evidence or an additional engineering acceptance form.

## In-ERP document workflow

- The 24 Amharic Word files are converted into hidden, revision-enabled ERP document records when the Stockland Owner opens the library for the first time.
- The library is a searchable document list with group and language filters. It is not a Command Center dashboard tile or a grid of download-only cards.
- The Owner edits the document in the ERP using the Unicode-aware editor and publishes the next version directly. There is no extra document approval step.
- Every published version is retained in WordPress revision history. The UI shows version, timestamp and editor; an earlier revision can be restored as a new current version without deleting intervening history.
- A stale editor version is rejected rather than overwriting a newer revision.
- Publishing and downloading create Stockland ERP audit-chain events.
- Word downloads are served by the ERP server. The original bundled DOCX is preserved for version 1.0; revised content is built as a new DOCX on the server. The Word generator declares Nyala and Amharic language metadata.
- Social-share messages contain the document title/code and ERP entry link, not the body of internal procedures. Recipients still need an authorised ERP account.

The separate encrypted Private HR Document Library remains the place for confidential employee contracts and personnel files. SOPs and policies do not use the personal-document legal evidence workflow.

## Workspace palettes

The profile appearance picker offers Blue, Orange, Purple and Leaf Green. Palette selection is presentation-only and stored in the current browser. It does not change ERP business states, approval rules, accounting, inventory or payroll data.

## Implementation boundaries

- Product version remains **16.2.18**.
- The previously published 16.2.18 installer and checksum remain immutable.
- This maintenance work is committed on its own feature branch and is packaged only from its exact verified source commit.
- No live ERP installation, live employee data, payroll record or production setting is changed by the source/package build.
