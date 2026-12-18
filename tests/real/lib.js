const { chromium } = require('playwright');
exports.open = async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1400, height: 1300 } }); const p = await ctx.newPage();
  p.setDefaultTimeout(90000);
  const BASE = process.env.BASE, ADMIN = process.env.ADMIN;
  await p.goto(`${BASE}/${ADMIN}/`);
  await p.fill('#email', 'admin@example.com'); await p.fill('#passwd', 'Passw0rd!2026'); await p.click('#submit_login');
  await p.waitForLoadState('networkidle');
  return { b, ctx, p, BASE, ADMIN, TAG: process.env.TAG };
};
// Back-office URLs need a token: take the sidebar link and go to it.
exports.menu = async (p, hrefPart) => { const h = await p.locator(`a[href*="${hrefPart}"]:not([href*="carts"]):not([href*="invoices"]):not([href*="credit"]):not([href*="delivery"]):not([href*="order-messages"])`).first().getAttribute('href'); await p.goto(new URL(h, p.url()).href); await p.waitForLoadState('networkidle'); };
// Legacy URLs without a token show an "invalid token" page in 8.x: accept it (we are the admin) and carry on.
exports.legacy = async (p, url) => {
  await p.goto(url); await p.waitForLoadState('networkidle');
  const yes = p.locator('a:has-text("Yes, I understand"), a:has-text("understand the risks")');
  if (await yes.count()) { await p.goto(new URL(await yes.first().getAttribute('href'), p.url()).href); await p.waitForLoadState('networkidle'); }
};
