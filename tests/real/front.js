// Front office: register a customer, add an address with a mobile number, buy a demo product, pay by cheque.
const { chromium } = require('playwright');
const BASE = process.env.BASE, TAG = process.env.TAG, EMAIL = process.env.EMAIL || `asha.${Date.now()}@example.com`;
(async () => {
  const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: 1300, height: 1200 } })).newPage(); p.setDefaultTimeout(60000);
  const go = async (u) => { await p.goto(u); const a = p.locator('a:has-text("http")'); if ((await p.locator('body').innerText()).includes('This page has moved')) { await p.goto(await p.locator('a').first().getAttribute('href')); } await p.waitForLoadState('networkidle'); };
  const shot = (n) => p.screenshot({ path: `shots/${TAG}-${n}.png`, fullPage: true });
  await go(`${BASE}/index.php?controller=authentication&create_account=1`);
  await p.click('text=No account? Create one here'); await p.waitForLoadState('networkidle'); const g = p.locator('input[name=id_gender][value="2"]'); if (await g.count()) await g.check();
  await p.fill('input[name=firstname]', 'Asha'); await p.fill('input[name=lastname]', 'Rao');
  await p.fill('input[name=email]', EMAIL); await p.fill('input[name=password]', 'Zx9$kQ!mW7#pLr4vT2');
  for (const n of ['customer_privacy', 'psgdpr']) { const c = p.locator(`input[name=${n}]`); if (await c.count()) await c.check(); }
  await p.click('button[data-link-action=save-customer]'); await p.waitForLoadState('networkidle');
  await shot('09b-registered'); console.log('alerts:', (await p.locator('.alert, .help-block li').allInnerTexts()).join(' / ')); console.log('registered', EMAIL, p.url());
  await go(`${BASE}/index.php?id_product=1&controller=product`);
  await p.click('button.add-to-cart'); await p.waitForTimeout(2500);
  await go(`${BASE}/index.php?controller=order`); await p.waitForLoadState('networkidle');
  await shot('10-checkout-address');
  await p.fill('input[name=address1]', '12 MG Road'); await p.fill('input[name=city]', 'Mumbai'); await p.fill('input[name=postcode]', '400 001');
  const st = p.locator('select[name=id_state]'); if (await st.count()) await st.selectOption({ label: 'Maharashtra' });
  const ph = p.locator('input[name=phone]'); console.log('phone field present:', await ph.count()); if (await ph.count()) await ph.fill('98765 00002');
  await p.click('button[name=confirm-addresses]'); await p.waitForLoadState('networkidle'); await p.waitForTimeout(1500); await shot('10b-after-address'); console.log('addr alerts:', (await p.locator('.alert, .help-block li').allInnerTexts()).join(' / '));
  await p.click('button[name=confirmDeliveryOption]'); await p.waitForLoadState('networkidle');
  await shot('11-checkout-payment');
  const opt = p.locator('input[data-module-name=ps_checkpayment]'); await opt.check();
  await p.check('input#conditions_to_approve\\[terms-and-conditions\\]');
  await p.click('#payment-confirmation button'); await p.waitForLoadState('networkidle');
  await shot('12-order-confirmation');
  console.log('after order:', p.url()); console.log((await p.locator('#content-hook_order_confirmation, h3').first().innerText()).slice(0, 200));
  await b.close();
})();
