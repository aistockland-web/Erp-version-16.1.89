// Browser contract for the real HR SOP library, formatting toolbar and four workspace themes.
// Usage: NODE_PATH=<playwright> node scripts/release/ui/sop_document_ui_contract.js
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const root = path.join(__dirname, '../../../src/stockland-erp-app');
const src = fs.readFileSync(path.join(root, 'assets/app.js'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'resources/erp-sops/manifest.json'), 'utf8'));
const cut = (from, to) => {
  const a = src.indexOf(from);
  const b = src.indexOf(to, a);
  if (a < 0 || b < 0) throw new Error('Source marker missing: ' + from);
  return src.slice(a, b);
};
const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
const items = manifest.documents.map(doc => ({
  id: doc.id, title: doc.title, owner: doc.owner, summary: doc.summary,
  version: '1.0', status: 'APPROVED', language: 'am-ET', editable: true, downloadable: true
}));
const code = [
  'const hrlcEsc = ' + esc.toString() + ';',
  'const esc = hrlcEsc;',
  'function hrlcSection(title,desc,body){return "<section data-sop-library><h2>"+hrlcEsc(title)+"</h2>"+body+"</section>"}',
  'window.__actions=[];window.toast=()=>{};',
  'function openStocklandSopEditor(code,title){window.__actions.push(["edit",code,title])}',
  'function openStocklandSopHistory(code,title){window.__actions.push(["history",code,title])}',
  'function openStocklandSopShare(code,title){window.__actions.push(["share",code,title])}',
  'async function downloadHRLSop(code){window.__actions.push(["download",code])}',
  cut('function hrlcSopLibrary(d){', 'async function downloadHRLSop'),
  cut('function documentEditorToolbarHtml(){', 'function bindDocumentToolbar'),
  cut('function bindSopLibrary(){', 'function hrlcLifecycleLists(d){'),
  'window.__sopHtml=hrlcSopLibrary({sops:{items:' + JSON.stringify(items) + '}});',
  cut('const slThemeOptions=[', 'function openThemePicker'),
  cut('function openThemePicker(){', '// Business dates must follow the browser/operator local calendar, not UTC.'),
  'window.__themeIds=slThemeOptions.map(x=>x.id);window.__toolbarHtml=documentEditorToolbarHtml();'
].join('\n');
let failures = 0;
const check = (label, ok, detail) => {
  console.log((ok ? 'PASS ' : 'FAIL ') + label + (ok ? '' : ' :: ' + JSON.stringify(detail)));
  if (!ok) failures++;
};
(async () => {
  const browser = await chromium.launch({headless:true});
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(String(e)));
  await page.route('https://stockland.test/**', route => route.fulfill({
    status:200, contentType:'text/html; charset=utf-8',
    body:'<!doctype html><html><head></head><body><main id="app"></main></body></html>'
  }));
  await page.goto('https://stockland.test/');
  await page.addScriptTag({content:code});
  await page.evaluate(() => {
    document.getElementById('app').innerHTML = window.__sopHtml;
    bindSopLibrary();
  });
  check('24 approved SOPs are rendered in the HR library',
    await page.$$eval('[data-sop-card]', els => els.length) === 24);
  check('each SOP has a compact actions dropdown',
    await page.$$eval('[data-sop-menu-toggle]', els => els.length) === 24);
  check('library exposes a search field and language filter',
    await page.$('#hrlcSopSearch') !== null && await page.$('#hrlcSopLanguageFilter') !== null);
  check('screen does not render old draft / approval-request wording',
    !/review drafts|DRAFT_NOT_APPROVED|independent approval/i.test(await page.textContent('[data-sop-library]')));
  const firstCode = items[0].id;
  await page.click('[data-sop-menu-toggle="' + firstCode + '"]');
  check('action dropdown opens accessibly',
    await page.$eval('[data-sop-menu="' + firstCode + '"]', e => !e.hidden) &&
    await page.$eval('[data-sop-menu-toggle="' + firstCode + '"]', e => e.getAttribute('aria-expanded') === 'true'));
  await page.click('[data-sop-edit="' + firstCode + '"]');
  check('edit action opens the selected SOP',
    await page.evaluate(() => window.__actions.some(x => x[0] === 'edit' && x[1] === 'STK-ERP-SOP-001')));
  await page.click('[data-sop-menu-toggle="' + firstCode + '"]');
  await page.click('[data-sop-history="' + firstCode + '"]');
  check('version history action targets the selected SOP',
    await page.evaluate(() => window.__actions.some(x => x[0] === 'history' && x[1] === 'STK-ERP-SOP-001')));
  const themes = await page.evaluate(() => window.__themeIds);
  check('exact four theme choices exist', themes.join(',') === 'blue,orange,purple,leaf', themes);
  await page.evaluate(() => { document.body.removeAttribute('data-sl-theme'); openThemePicker(); });
  check('Blue is visibly selected when no prior palette preference exists', await page.$eval('[data-sl-theme-choice="blue"]', el => el.classList.contains('active') && el.getAttribute('aria-pressed') === 'true'));
  await page.click('#slThemeClose');
  check('document toolbar provides common authoring controls',
    /data-doc-command="bold"/.test(await page.evaluate(() => window.__toolbarHtml)) &&
    /data-doc-command="h1"/.test(await page.evaluate(() => window.__toolbarHtml)) &&
    /data-doc-command="bullet"/.test(await page.evaluate(() => window.__toolbarHtml)) &&
    /data-doc-command="table"/.test(await page.evaluate(() => window.__toolbarHtml)));
  for (const theme of ['blue','orange','purple','leaf']) {
    const actual = await page.evaluate(t => {applySlTheme(t);return document.body.getAttribute('data-sl-theme')}, theme);
    check('theme can be selected and persisted: ' + theme, actual === theme && await page.evaluate(t => localStorage.getItem('stockland_erp_theme') === t, theme));
  }
  check('no browser JavaScript errors', errors.length === 0, errors);
  await browser.close();
  console.log(failures ? 'RESULT FAIL ('+failures+' failures)' : 'RESULT PASS: SOP document UI contract');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
