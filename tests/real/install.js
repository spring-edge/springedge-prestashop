// Logs in to the back office and installs the module through Modules > Module Manager > Upload a module.
const { chromium } = require('playwright');
const BASE = process.env.BASE, ADMIN = process.env.ADMIN, ZIP = process.env.ZIP || '/zip/springedgesms.zip';
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1400, height: 1000 } }); const p = await ctx.newPage();
  p.setDefaultTimeout(90000);
  await p.goto(`${BASE}/${ADMIN}/`);
  await p.fill('#email', 'admin@example.com'); await p.fill('#passwd', 'Passw0rd!2026'); await p.click('#submit_login');
  await p.waitForLoadState('networkidle');
  const href = await p.locator('a[href*="/improve/modules/manage"]').first().getAttribute('href');
  await p.goto(href);
  await p.waitForLoadState('networkidle');
  await p.screenshot({ path: 'shots/dbg.png' }); console.log(p.url());
  await p.getByText('Upload a module').first().click();
  await p.waitForSelector('input[type=file]', { state: 'attached' });
  await p.setInputFiles('input[type=file]', ZIP);
  await p.waitForSelector('.module-import-success, .module-import-failure, #module-modal-import-success, .alert-danger', { timeout: 120000 });
  await p.screenshot({ path: `shots/${process.env.TAG}-02-upload.png` });
  console.log('upload result:', (await p.locator('#module-modal-import-body, .module-import-success-msg, .alert-danger').first().innerText()).slice(0, 300));
  await ctx.storageState({ path: 'state.json' });
  await b.close();
})();
