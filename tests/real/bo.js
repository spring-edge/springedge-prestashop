// Back office: change an order to Shipped, use the order-page panel, open the SMS log and refresh its status.
const L = require('./lib');
const ORDER = process.env.ORDER || '6';
(async () => {
  const s = await L.open(); const p = s.p; const T = s.TAG;
  await L.menu(p, '/sell/orders/');
  await p.goto(new URL(await p.locator(`a[href*="/sell/orders/${ORDER}/view"]`).last().getAttribute('href'), p.url()).href); await p.waitForLoadState('networkidle');
  await p.screenshot({ path: `shots/${T}-20-order.png`, fullPage: true });
  console.log('panel present:', await p.locator('#springedgesms-order-panel').count());
  // 1. status change to Shipped
  await p.selectOption('#update_order_status_action_input', { label: process.env.STATUS || 'Shipped' });
  await p.click('#update_order_status_action_btn'); await p.waitForLoadState('networkidle');
  console.log('status flash:', (await p.locator('.alert-success').allInnerTexts()).join(' / ').replace(/\s+/g, ' '));
  // 2. manual send from the panel (Shipped message)
  const panel = p.locator('#springedgesms-order-panel');
  console.log('panel rows after status change:', (await panel.locator('tbody tr').allInnerTexts()).map(t => t.replace(/\s+/g, ' ')).join(' || '));
  await panel.locator('select[name=event]').selectOption({ label: process.env.STATUS || 'Shipped' });
  await panel.locator('button[name=submitSpringedgeOrderSms]').click(); await p.waitForLoadState('networkidle');
  console.log('after manual send, url:', p.url().replace(/token=[^&]+/, 'token=…'));
  console.log('flash:', (await p.locator('.alert').allInnerTexts()).join(' / ').replace(/\s+/g, ' '));
  await p.screenshot({ path: `shots/${T}-21-after-manual.png`, fullPage: true });
  // 3. the SMS log
  await L.menu(p, 'controller=AdminSpringedgeSmsLog');
  await p.screenshot({ path: `shots/${T}-22-log.png`, fullPage: true });
  console.log('log rows:', await p.locator('table.table tbody tr').count());
  await p.click('button[name=submitSpringedgeRefresh]'); await p.waitForLoadState('networkidle');
  console.log('refresh:', (await p.locator('.alert').allInnerTexts()).join(' / ').replace(/\s+/g, ' '));
  await p.screenshot({ path: `shots/${T}-23-log-refreshed.png`, fullPage: true });
  console.log((await p.locator('table.table tbody').innerText()).replace(/[ \t]+/g, ' ').slice(0, 900));
  await s.b.close();
})();
