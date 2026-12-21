// WhatsApp settings (0.2.0): connect, "Save and check WhatsApp", channels per message, test WhatsApp.
// Env: STANDIN (SMS stand-in /api), WAMOCK (WhatsApp mock /v1).
const L = require('./lib');
(async () => {
  const s = await L.open(); const p = s.p; const T = s.TAG;
  const alerts = async (label) => console.log(label + ':', (await p.locator('.alert').allInnerTexts()).map(t => t.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' | '));
  await L.menu(p, '/improve/modules/manage');
  await L.legacy(p, `${s.BASE}/${s.ADMIN}/index.php?controller=AdminModules&configure=springedgesms`);
  console.log('WhatsApp panel present:', await p.locator('#se_wa_pnid').count());
  await p.fill('#se_api_key', 'test-key');
  await p.locator('summary').first().click(); await p.fill('#se_base_url', process.env.STANDIN);
  await p.fill('#se_admin_phones', '9000000001');
  await p.click('text=Save and refresh from SpringEdge'); await p.waitForLoadState('networkidle'); await alerts('sms connect');
  await p.selectOption('#se_sender', 'SEDEMO');
  await p.click('text=Save and refresh from SpringEdge'); await p.waitForLoadState('networkidle'); await alerts('sender');
  // WhatsApp: wrong WABA first, then the right one
  await p.fill('#se_wa_pnid', 'PNID-MOCK'); await p.fill('#se_wa_waba', 'WABA-WRONG');
  await p.locator('summary').nth(1).click(); await p.fill('#se_wa_base_url', process.env.WAMOCK);
  await p.click('text=Save and check WhatsApp'); await p.waitForLoadState('networkidle'); await alerts('wa check, wrong WABA');
  await p.fill('#se_wa_waba', 'WABA-MOCK');
  await p.click('text=Save and check WhatsApp'); await p.waitForLoadState('networkidle'); await alerts('wa check');
  const row = (k) => p.locator(`.se-row[data-key="${k}"]`);
  const waOpts = await row('state_4').locator('select[name$="[wa_template]"] option').allInnerTexts();
  console.log('WhatsApp template options:', JSON.stringify(waOpts));
  const smsPartHidden = async (k) => !(await row(k).locator('.se-sms-part').isVisible());
  const wa = async (k, channel, tpl, values, header, buttons, sms) => {
    await row(k).locator('input[type=checkbox]').check();
    await row(k).locator('select.se-channel').selectOption(channel);
    if (sms) { await row(k).locator('select.se-template').selectOption({ index: 1 });
      const ins = row(k).locator('.se-slots input'); for (let i = 0; i < await ins.count(); i++) await ins.nth(i).fill(sms[i] || ''); }
    await row(k).locator('select[name$="[wa_template]"]').selectOption(tpl);
    await row(k).locator('textarea[name$="[wa_values]"]').fill(values);
    if (header) await row(k).locator('input[name$="[wa_header]"]').fill(header);
    if (buttons) await row(k).locator('textarea[name$="[wa_buttons]"]').fill(buttons);
  };
  // Shipped: WhatsApp only. New order (customer): both. Welcome: WhatsApp, SMS if refused. Admin alert stays SMS.
  await wa('state_4', 'whatsapp', 'order_update|en', '{firstname}\n{reference}');
  console.log('SMS part hidden for a WhatsApp-only row:', await smsPartHidden('state_4'));
  await wa('state_1', 'both', 'festive_offer|en', '{firstname}', 'https://example.com/offer.jpg', 'offers/{reference}\nSAVE20', ['{firstname}', 'order {reference}']);
  await wa('welcome', 'whatsapp_sms', 'appointment_reminder|en', 'first_name={firstname}\ndate=today', '', '', ['{firstname}', 'PrestaShop']);
  await row('admin_new_order').locator('input[type=checkbox]').check();
  await row('admin_new_order').locator('select.se-template').selectOption({ index: 2 });
  for (const [i, v] of ['{reference}', '{total}', '{firstname}'].entries()) await row('admin_new_order').locator('.se-slots input').nth(i).fill(v);
  await p.screenshot({ path: `shots/${T}-30-wa-rows.png`, fullPage: true });
  await p.click('.panel-footer >> text=Save', { force: true }); await p.waitForLoadState('networkidle'); await alerts('save');
  for (const k of ['state_4', 'state_1', 'welcome', 'admin_new_order']) {
    console.log('persisted', k + ':', await row(k).locator('select.se-channel').inputValue(), '|', await row(k).locator('select[name$="[wa_template]"]').inputValue(),
      '|', JSON.stringify(await row(k).locator('textarea[name$="[wa_values]"]').inputValue()), '|', JSON.stringify(await row(k).locator('textarea[name$="[wa_buttons]"]').inputValue()));
  }
  // test WhatsApp
  await p.fill('#se_test_wa_phone', '98765 43210'); await p.selectOption('#se_test_wa_template', 'order_update|en'); await p.fill('#se_test_wa_values', 'Tester\nTEST-1');
  await p.click('text=Save and send test WhatsApp'); await p.waitForLoadState('networkidle'); await alerts('test WhatsApp');
  await p.screenshot({ path: `shots/${T}-31-wa-after-test.png`, fullPage: true });
  await s.b.close();
})();
