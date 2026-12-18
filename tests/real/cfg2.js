// Settings page: connect to the stand-in, pick header and templates, set up rows, send a test SMS.
const L = require('./lib');
const STANDIN = process.env.STANDIN || 'http://se-ps-90-standin/api';
(async () => {
  const s = await L.open(); const p = s.p; const T = s.TAG;
  await L.menu(p, '/improve/modules/manage');
  await L.legacy(p, `${s.BASE}/${s.ADMIN}/index.php?controller=AdminModules&configure=springedgesms`);
  const msg = async (label) => console.log(label + ':', (await p.locator('.alert').allInnerTexts()).map(t => t.replace(/\s+/g, ' ').trim()).join(' | '));
  await p.fill('#se_api_key', 'GOOD');
  await p.click('summary'); await p.fill('#se_base_url', STANDIN); await p.selectOption('#se_callback_mode', 'on');
  await p.fill('#se_admin_phones', '9000000001, 9000000002');
  await p.click('text=Save and refresh from SpringEdge'); await p.waitForLoadState('networkidle'); await msg('connect');
  await p.selectOption('#se_sender', 'SEDEMO');
  await p.click('text=Save and refresh from SpringEdge'); await p.waitForLoadState('networkidle'); await msg('sender');
  const opts = await p.locator('.se-row').first().locator('select option').allInnerTexts(); console.log('template options:', JSON.stringify(opts));
  const row = (k) => p.locator(`.se-row[data-key="${k}"]`);
  const setup = async (k, tplIndex, slots) => {
    await row(k).locator('input[type=checkbox]').check();
    await row(k).locator('select.se-template').selectOption({ index: tplIndex });
    const inputs = row(k).locator('.se-slots input'); const n = await inputs.count();
    for (let i = 0; i < n; i++) { if (slots[i] !== undefined) await inputs.nth(i).fill(slots[i]); }
    return n;
  };
  console.log('slots shown after choosing template:', await setup('state_4', Number(process.env.SHIPPED_TEMPLATE || 2), JSON.parse(process.env.SHIPPED_SLOTS || '["{reference}", "{total}", "{tracking_number}"]')));
  await setup('admin_new_order', 2, ['{reference}', '{total}', '{firstname}']);
  await setup('welcome', 1, ['{firstname}', 'PrestaShop']);
  await setup('state_1', 1, ['{firstname}', 'order {reference}']);
  await setup('state_5', 1, ['{firstname}', 'delivered']);
  await p.screenshot({ path: `shots/${T}-04-rows.png`, fullPage: true });
  await p.click('.panel-footer >> text=Save', { force: true }); await p.waitForLoadState('networkidle'); await msg('save');
  console.log('persisted state_4:', await row('state_4').locator('select.se-template').inputValue(), '|', await row('state_4').locator('.se-slots input').evaluateAll(a => a.map(i => i.value)));
  // test send
  await p.fill('#se_test_phone', '98765 00001'); await p.selectOption('#se_test_template', { index: 1 }); await p.fill('#se_test_values', 'Tester\nPrestaShop');
  await p.click('text=Save and send test'); await p.waitForLoadState('networkidle'); await msg('test send');
  await p.screenshot({ path: `shots/${T}-05-after-test.png`, fullPage: true });
  await s.b.close();
})();
