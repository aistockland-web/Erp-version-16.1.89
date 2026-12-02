'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../../../src/stockland-erp-app');
const app = fs.readFileSync(path.join(root, 'assets/app.js'), 'utf8');
const rest = fs.readFileSync(path.join(root, 'includes/rest/class-rest-sop-library.php'), 'utf8');
const text = fs.readFileSync(path.join(root, 'includes/class-stockland-hr-document-text.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'resources/erp-sops/manifest.json'), 'utf8'));
const themes = ['blue','orange','purple','leaf'];
const checks = [
  ['all 24 bundled SOPs are Owner-approved', manifest.status === 'APPROVED' && manifest.documents.length === 24 && manifest.documents.every(x => x.status === 'APPROVED')],
  ['Owner approval is recorded without per-SOP legal evidence gate', manifest.owner_approval?.status === 'APPROVED' && /No additional per-SOP legal evidence pack/.test(manifest.owner_approval?.basis || '')],
  ['editable document content uses hidden revision-enabled WordPress storage', /register_post_type/.test(rest) && /supports'\s*=>\s*array\([^)]*revisions/s.test(rest) && /public'\s*=>\s*false/.test(rest)],
  ['only the active Stockland Owner can publish SOP revisions', /Stockland_Authority::is_owner\(\)\s*&&\s*Stockland_Authority::can_manage_hr\(\)/.test(rest) && /permission_callback'\s*=>\s*array\(\s*\$this,\s*'can_edit_sops'/.test(rest)],
  ['SOP revisions use optimistic locking and preserve previous WordPress revisions', /stockland_sop_version_conflict/.test(rest) && /wp_get_post_revisions/.test(rest) && /wp_update_post/.test(rest)],
  ['SOP updates and Word downloads are ERP-audited', /ERP_SOP_REVISED/.test(rest) && /ERP_SOP_DOWNLOAD/.test(rest)],
  ['server generates DOCX files from the current saved document', /build_docx/.test(rest) && /Content-Disposition: attachment/.test(rest)],
  ['Amharic Word downloads declare the Nyala font and am-ET language', /w:ascii="Nyala"/.test(text) && /w:lang w:val="am-ET"/.test(text)],
  ['HR workspace exposes an approved searchable SOP list and group dropdown', /function hrlcSopLibrary/.test(app) && /hrlcSopCategory/.test(app) && /data-sop-open/.test(app) && /ERP Policy & SOP Library/.test(app)],
  ['Amharic document editor supports Unicode reading, writing and formatting', /contenteditable="true"/.test(app) && /dir="auto"/.test(app) && /slSopInsertTable/.test(app) && /insertUnorderedList/.test(app)],
  ['SOP share, download, revision history and restore controls are wired', /openSopShare/.test(app) && /openSopHistory/.test(app) && /data-sop-restore/.test(app) && /downloadHRLSop/.test(app)],
  ['four workspace palettes are available', themes.every(x => new RegExp("id:'"+x+"'").test(app)) && !/id:'sapphire'/.test(app)]
];
let failed = 0;
for (const [label, ok] of checks) {
  console.log((ok ? 'PASS ' : 'FAIL ') + label);
  if (!ok) failed++;
}
if (failed) process.exit(1);
