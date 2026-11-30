#!/usr/bin/env node
'use strict';

// Post-schema browser acceptance for HR/payroll.
// Runs only after s16_payroll_cycle.php has enabled the lifecycle tables and
// seeded synthetic fixtures in the disposable CI WordPress database.
// Verifies the enabled UI, draft creation, fail-closed statutory gate, and
// persistence of the DRAFT state after a blocked calculation attempt.

const { chromium } = require('playwright');

const [baseArg, user, password, screenshotPath = '/tmp/hr-payroll-ui.png'] = process.argv.slice(2);
if (!baseArg || !user || !password) {
  console.error('usage: hr_payroll_ui_acceptance.js <base-url> <wp-user> <qa-password> [screenshot]');
  process.exit(2);
}

const base = new URL(baseArg);
const at = (pathname) => new URL(pathname, base.origin).toString();
const failures = [];
const pass = (message) => console.log('PASS ' + message);
const fail = (message) => {
  failures.push(message);
  console.log('FAIL ' + message);
};

(async () => {
  let browser;
  try {
    browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    // WordPress login/admin pages are outside this ERP UI test. Start capturing
    // browser errors only once navigation to the standalone ERP app begins.
    let erpAppActive = false;
    let generationAttemptStarted = false;
    let expectedBlockedGenerationObserved = false;
    page.on('pageerror', (error) => {
      if (!erpAppActive || !new URL(page.url()).pathname.startsWith('/stockland-erp-app/')) return;
      fail('uncaught ERP-app browser exception at ' + page.url() + ': ' + (error.stack || error.message));
    });
    page.on('console', (message) => {
      if (!erpAppActive || !new URL(page.url()).pathname.startsWith('/stockland-erp-app/') || message.type() !== 'error') return;
      // Chromium emits a generic console error for the expected 409 response.
      // The response listener independently validates its exact method and route.
      if (generationAttemptStarted && /\b409\b/i.test(message.text())) return;
      fail('ERP-app browser console error at ' + page.url() + ': ' + message.text());
    });
    page.on('requestfailed', (request) => {
      if (erpAppActive && new URL(page.url()).pathname.startsWith('/stockland-erp-app/') && /hr|payroll/i.test(request.url())) {
        fail('HR/payroll request failed: ' + request.method() + ' ' + request.url() + ' :: ' + (request.failure()?.errorText || 'unknown'));
      }
    });
    page.on('response', (response) => {
      if (!erpAppActive || !new URL(page.url()).pathname.startsWith('/stockland-erp-app/') || !/hr|payroll/i.test(response.url()) || response.status() < 400) return;
      const path = new URL(response.url()).pathname;
      const expectedBlockedGeneration = response.request().method() === 'POST'
        && /\/hr\/payroll-runs\/\d+\/generate$/.test(path)
        && response.status() === 409;
      if (expectedBlockedGeneration) {
        expectedBlockedGenerationObserved = true;
        return;
      }
      fail('HR/payroll HTTP ' + response.status() + ': ' + response.url());
    });

    await page.goto(at('/wp-login.php'), { waitUntil: 'domcontentloaded' });
    await page.locator('#user_login').fill(user);
    await page.locator('#user_pass').fill(password);
    await Promise.all([
      page.waitForURL((url) => url.pathname.includes('/wp-admin/'), { waitUntil: 'domcontentloaded' }),
      page.locator('#wp-submit').click(),
    ]);
    pass('disposable ERP Management-role login');

    erpAppActive = true;
    await page.goto(at('/stockland-erp-app/'), { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => {
      const root = document.querySelector('#stockland-app');
      return window.StocklandApp?.user?.logged_in === true && /Welcome back,/i.test(root?.innerText || '');
    }, null, { timeout: 45000 });
    pass('authenticated standalone ERP shell hydrated');

    const hrEntry = page.locator('[data-view="hr"]:visible').first();
    if (!(await hrEntry.count())) throw new Error('enabled HR navigation/action is not visible after the schema E2E');
    await hrEntry.click();
    await page.waitForTimeout(2500);
    const uiDiagnostic = await page.evaluate(async () => {
      const app = window.StocklandApp || {};
      const content = document.querySelector('#sl-content .sl-content-inner');
      const apiBaseValue = String(app.api_v16 || String(app.api || '').replace('/v1', '/v16'));
      let setup = { error: 'REST base unavailable' };
      try {
        const apiBase = new URL(apiBaseValue, window.location.href);
        apiBase.pathname = apiBase.pathname.replace(/\/+$/, '') + '/setup/status';
        const response = await fetch(apiBase.href, {
          method: 'GET',
          credentials: 'same-origin',
          headers: { 'X-WP-Nonce': String(app.nonce || '') },
          cache: 'no-store'
        });
        const raw = await response.text();
        let data = null;
        try { data = JSON.parse(raw); } catch (_error) {}
        setup = { url: apiBase.href, http: response.status, data, raw: raw.slice(0, 1200) };
      } catch (error) {
        setup = { error: String(error && error.message || error) };
      }
      return {
        view: document.body.getAttribute('data-sl-view'),
        pending: !!document.querySelector('[data-hr-schema-pending-page]'),
        hrRoot: !!document.querySelector('#hrPage'),
        content: String(content?.innerText || '').slice(0, 2400),
        setup
      };
    });
    console.log('HR UI BOOT DIAGNOSTIC ' + JSON.stringify(uiDiagnostic));
    if (uiDiagnostic.pending) {
      throw new Error('HR lifecycle remains behind its schema gate after S16: ' + JSON.stringify(uiDiagnostic.setup));
    }
    if (!uiDiagnostic.hrRoot) {
      throw new Error('HR view did not render #hrPage after S16: ' + JSON.stringify(uiDiagnostic));
    }
    await page.waitForFunction(() => {
      const text = document.querySelector('#hrPage')?.innerText || '';
      return text.includes('Frozen payroll runs & legal gate') || text.includes('HR & Payroll unavailable:');
    }, null, { timeout: 45000 });
    const hrBootText = await page.locator('#hrPage').innerText();
    if (hrBootText.includes('HR & Payroll unavailable:')) {
      throw new Error('HR lifecycle bootstrap failed: ' + hrBootText.slice(0, 1600));
    }
    if (!hrBootText.includes('Frozen payroll runs & legal gate')) {
      throw new Error('HR lifecycle UI did not finish rendering: ' + hrBootText.slice(0, 1600));
    }
    pass('enabled HR & Payroll workspace rendered after lifecycle schema approval');

    const hrRoot = page.locator('#hrPage');
    const employeeSection = page.locator('#hrPage details.sl-hrlc-section')
      .filter({ hasText: 'Employee master' }).first();
    if (!(await employeeSection.evaluate((el) => el.open))) {
      await employeeSection.locator(':scope > summary').click();
    }
    const initialText = await hrRoot.innerText();
    for (const label of [
      'Employee master',
      'Frozen payroll runs & legal gate',
    ]) {
      if (initialText.includes(label)) pass('HR/payroll UI exposes ' + label);
      else fail('HR/payroll UI is missing section: ' + label);
    }
    if (/Some HR\/payroll data could not be loaded for this user|HR & Payroll unavailable/i.test(initialText)) {
      fail('one or more HR/payroll bootstrap endpoints failed for the ERP Management session');
    } else {
      pass('HR/payroll bootstrap loaded without access errors');
    }
    const syntheticEmployeeRow = employeeSection.locator('tr').filter({ hasText: 'Synthetic Employee One' }).first();
    if (await syntheticEmployeeRow.isVisible()) {
      pass('synthetic employee master rows are visible in the UI');
    } else {
      fail('synthetic employee fixture is not visible in the HR employee master UI');
    }

    const payrollSection = page.locator('#hrPage details.sl-hrlc-section')
      .filter({ hasText: 'Frozen payroll runs & legal gate' }).first();
    if (!(await payrollSection.evaluate((el) => el.open))) {
      await payrollSection.locator(':scope > summary').click();
    }
    const payrollText = await hrRoot.innerText();
    for (const label of [
      'Recipient payout batches',
      'Statutory remittance obligations',
      'Private HR document library',
    ]) {
      if (payrollText.includes(label)) pass('expanded payroll UI exposes ' + label);
      else fail('expanded payroll UI is missing section: ' + label);
    }
    if (/Some HR\/payroll data could not be loaded for this user|HR & Payroll unavailable/i.test(payrollText)) {
      fail('one or more HR/payroll bootstrap endpoints failed for the ERP Management session');
    } else {
      pass('payroll cycle endpoints loaded without access errors');
    }

    const form = page.locator('#hrPage form[data-hrcycle-form="create-run"]');
    if (!(await form.count())) throw new Error('Create payroll run draft form is missing');
    const formDetails = form.locator('xpath=ancestor::details[1]');
    if (!(await formDetails.evaluate((el) => el.open))) await formDetails.locator('summary').click();
    await form.locator('[name="period_key"]').fill('2026-12');
    await form.locator('[name="start_date"]').fill('2026-12-01');
    await form.locator('[name="end_date"]').fill('2026-12-31');
    await form.locator('[name="run_kind"]').selectOption('NORMAL');
    await form.locator('[name="idempotency_key"]').fill('hr-payroll-ui-smoke-202612');
    await form.locator('button[type="submit"]').click();

    if (!(await payrollSection.evaluate((el) => el.open))) {
      await payrollSection.locator(':scope > summary').click();
    }
    const newRunRow = page.locator('#hrPage .sl-hrlc-cycle tr').filter({ hasText: '2026-12' }).first();
    await newRunRow.waitFor({ state: 'visible', timeout: 30000 });
    pass('UI creates and refreshes a synthetic payroll-run draft');

    const generate = newRunRow.locator('[data-hrcycle-action="generate-run"]');
    if (!(await generate.count())) throw new Error('new DRAFT run does not expose the Generate action');
    generationAttemptStarted = true;
    const generationResponse = page.waitForResponse((response) => {
      if (response.request().method() !== 'POST') return false;
      try {
        return /\/hr\/payroll-runs\/\d+\/generate$/.test(new URL(response.url()).pathname);
      } catch (_error) {
        return false;
      }
    }, { timeout: 30000 });
    await generate.click();
    const blocked = await generationResponse;
    if (blocked.status() === 409 && expectedBlockedGenerationObserved) {
      pass('UI receives HTTP 409 on the exact payroll-generation route when no verifiable legal opinion/rule bundle is available');
    } else {
      fail('generation without verifiable legal evidence did not produce the expected exact-route HTTP 409 (status=' + blocked.status() + ', route_observed=' + expectedBlockedGenerationObserved + ')');
    }

    // Reload and re-enter HR so the assertion reads persisted server state.
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => window.StocklandApp?.user?.logged_in === true, null, { timeout: 45000 });
    await page.locator('[data-view="hr"]:visible').first().click();
    await page.waitForFunction(() => {
      const text = document.querySelector('#hrPage')?.innerText || '';
      return text.includes('Frozen payroll runs & legal gate') || text.includes('HR & Payroll unavailable:');
    }, null, { timeout: 45000 });
    const persistedBootText = await page.locator('#hrPage').innerText();
    if (!persistedBootText.includes('Frozen payroll runs & legal gate')) {
      throw new Error('HR lifecycle UI failed after reload: ' + persistedBootText.slice(0, 1600));
    }
    const persistedSection = page.locator('#hrPage details.sl-hrlc-section')
      .filter({ hasText: 'Frozen payroll runs & legal gate' }).first();
    if (!(await persistedSection.evaluate((el) => el.open))) {
      await persistedSection.locator(':scope > summary').click();
    }
    const persistedRow = page.locator('#hrPage .sl-hrlc-cycle tr').filter({ hasText: '2026-12' }).first();
    await persistedRow.waitFor({ state: 'visible' });
    const persistedText = await persistedRow.innerText();
    if (/\bDRAFT\b/.test(persistedText)) {
      pass('server state remains DRAFT after blocked generation');
    } else {
      fail('blocked generation changed persisted run state: ' + persistedText);
    }

    await page.screenshot({ path: screenshotPath, fullPage: true });
    pass('post-schema HR/payroll browser screenshot captured');
    await context.close();
  } catch (error) {
    fail('HR/payroll browser acceptance aborted: ' + error.message);
  } finally {
    if (browser) await browser.close();
  }

  console.log(failures.length ? 'RESULT FAIL (' + failures.length + ')' : 'RESULT PASS: HR/payroll post-schema UI');
  process.exit(failures.length ? 1 : 0);
})().catch((error) => {
  console.error(error);
  process.exit(2);
});
