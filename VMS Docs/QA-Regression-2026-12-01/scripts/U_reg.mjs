import fs from 'fs';
import { chromium } from 'playwright-core';
const OUTF = process.env.OUT; const SHOTS = process.env.SHOTS; const RUN = process.env.RUN;
fs.mkdirSync(SHOTS, { recursive: true });
const b = await chromium.launch({ executablePath: 'C:/Users/acer/AppData/Local/ms-playwright/chromium-1228/chrome-win64/chrome.exe' });
const rows = []; let n = 0;
const rec = (module, scenario, role, input, expected, ok, actual, shot = '') => { n += 1; rows.push({ id: `UI-${String(n).padStart(3, '0')}`, module, scenario, role, input, expected, actual, status: ok ? 'PASS' : 'FAIL', ref: shot }); console.log((ok ? 'PASS ' : 'FAIL ') + `UI-${String(n).padStart(3, '0')} ${module} | ${scenario}` + (ok ? '' : ' :: ' + actual)); };
const accounts = [['Admin', `qa-${RUN.toLowerCase()}.admin@example.test`, 'Qa-Admin-Pass-1', '/admin'], ['Custodian', `qa-${RUN.toLowerCase()}.c1@example.test`, 'Qa-Staff-Pass-1', '/custodian'], ['Maintenance', `qa-${RUN.toLowerCase()}.m1@example.test`, 'Qa-Staff-Pass-1', '/maintenance']];
const urls = {};
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const check = async (p) => p.evaluate(() => {
  const t = document.body.innerText;
  const bad = ['undefined', 'NaN', '[object Object]'].filter((w) => t.includes(w));
  const scrollers = [...document.querySelectorAll('*')].filter((el) => { const cs = getComputedStyle(el); return (cs.overflowX === 'auto' || cs.overflowX === 'scroll') && el.scrollWidth > el.clientWidth + 2 && el.clientWidth > 200; }).length;
  const filterBtn = [...document.querySelectorAll('button')].filter((x) => /^\s*(filter|apply)\s*$/i.test(x.innerText)).length;
  const tight = [...document.querySelectorAll('td')].filter((td) => { const bs = [...td.querySelectorAll('button')]; for (let i = 1; i < bs.length; i++) { const a = bs[i - 1].getBoundingClientRect(), d = bs[i].getBoundingClientRect(); if (a.width && Math.abs(a.top - d.top) < 6 && d.left - a.right < 3) return true; } return false; }).length;
  const cover = [...document.querySelectorAll('img')].filter((im) => im.getBoundingClientRect().width > 80 && getComputedStyle(im).objectFit === 'cover').length;
  const broken = [...document.querySelectorAll('img')].filter((im) => im.complete && im.naturalWidth === 0 && im.src).length;
  return { bad, pageOver: document.documentElement.scrollWidth - window.innerWidth, scrollers, filterBtn, tight, cover, broken, rows: document.querySelectorAll('tbody tr').length };
});
for (const [role, email, pw, base] of accounts) {
  const ctx = await b.newContext({ viewport: { width: 1366, height: 860 } });
  const p = await ctx.newPage(); const errs = [];
  p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text().slice(0, 120)); });
  p.on('pageerror', (e) => errs.push(String(e).slice(0, 120)));
  p.on('response', (r) => { if (r.status() >= 400 && r.url().includes('/api/') && r.status() !== 429) errs.push(`HTTP ${r.status()} ${r.url().replace(/^.*\/api/, '')}`); });
  await p.goto('http://localhost:5173/login', { waitUntil: 'networkidle' }).catch(() => {});
  await p.locator('input[type=email], input[name=email]').first().fill(email);
  await p.locator('input[type=password]').first().fill(pw);
  await p.getByRole('button', { name: /sign in|log in|login/i }).first().click();
  await p.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15000 }).catch(() => {});
  await p.waitForTimeout(2500);
  const landed = new URL(p.url()).pathname;
  rec('Sign in', `${role} signs in through the login form`, role, `${email}`, `lands on ${base}`, landed.startsWith(base), landed, '');
  await p.screenshot({ path: `${SHOTS}/${role}-00-dashboard.png` });
  const labels = async () => p.evaluate(() => [...document.querySelectorAll('aside a, aside button, .sidebar a, .sidebar button')].map((e) => (e.innerText || '').trim().split(String.fromCharCode(10)).pop().trim()).filter((t) => t && t.length < 40));
  const seen = new Set(); urls[role] = [];
  for (let round = 0; round < 3; round++) {
    const ls = [...new Set(await labels())].filter((l) => !seen.has(l));
    for (const label of ls) {
      seen.add(label);
      const el = p.locator('aside, .sidebar').locator(`a:has-text("${label}"), button:has-text("${label}")`).last();
      if (!(await el.count())) continue;
      errs.length = 0;
      await el.click({ timeout: 3000 }).catch(() => {});
      await p.waitForTimeout(1700);
      const r = await check(p); const shot = `${role}-${slug(label)}.png`;
      await p.screenshot({ path: `${SHOTS}/${shot}` });
      urls[role].push([label, new URL(p.url()).pathname + new URL(p.url()).search]);
      const issues = [r.bad.length && 'bad text ' + r.bad.join(','), r.pageOver > 1 && 'page scroll ' + r.pageOver, r.scrollers && 'inner scroll', r.filterBtn && 'Filter button', r.tight && 'tight icons', r.cover && 'cropped image', r.broken && 'broken image', errs.length && 'errors: ' + errs.slice(0, 2).join(' | ')].filter(Boolean);
      rec('Page sweep', `${role} opens "${label}"`, role, `${new URL(p.url()).pathname}${new URL(p.url()).search}`, 'no errors, no sideways scroll, no cropped photo, no tight icons', issues.length === 0, issues.join('; ') || `${r.rows} table rows shown`, shot);
      const eye = p.locator('tbody tr .btn-view-action, tbody tr button[aria-label^="View"]').first();
      if (await eye.count()) {
        errs.length = 0;
        await eye.click({ timeout: 3000 }).catch(() => {}); await p.waitForTimeout(1500);
        const r2 = await check(p); const shot2 = `${role}-${slug(label)}-detail.png`;
        await p.screenshot({ path: `${SHOTS}/${shot2}` });
        const is2 = [r2.bad.length && 'bad text', r2.pageOver > 1 && 'page scroll', r2.scrollers && 'inner scroll', r2.tight && 'tight icons', r2.cover && 'cropped image', r2.broken && 'broken image', errs.length && 'errors: ' + errs.slice(0, 2).join(' | ')].filter(Boolean);
        rec('Detail sweep', `${role} opens the first record of "${label}"`, role, new URL(p.url()).pathname, 'detail page loads cleanly', is2.length === 0, is2.join('; ') || 'ok', shot2);
        await p.goBack().catch(() => {}); await p.waitForTimeout(700);
      }
    }
  }
  await ctx.close();
}
// phone width: reuse the URLs found at desktop
for (const [role, email, pw] of accounts) {
  const ctx = await b.newContext({ viewport: { width: 390, height: 800 } });
  const r0 = await fetch('http://127.0.0.1:8001/api/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email, password: pw }) }).then((x) => x.json()).catch(() => ({}));
  const token = r0.access_token ?? r0.token;
  await ctx.addInitScript((x) => localStorage.setItem('token', x), token);
  const p = await ctx.newPage();
  for (const [label, path] of urls[role] ?? []) {
    await p.goto('http://localhost:5173' + path, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(1400);
    const r = await check(p); const shot = `phone-${role}-${slug(label)}.png`;
    await p.screenshot({ path: `${SHOTS}/${shot}` });
    const issues = [r.pageOver > 1 && 'page scroll ' + r.pageOver, r.scrollers && 'inner scroll', r.bad.length && 'bad text'].filter(Boolean);
    rec('Phone width (390 px)', `${role}: "${label}"`, role, path, 'no sideways scroll', issues.length === 0, issues.join('; ') || 'fits', shot);
  }
  await ctx.close();
}
await b.close();
fs.writeFileSync(OUTF, JSON.stringify({ rows }, null, 1));
const pass = rows.filter((r) => r.status === 'PASS').length;
console.log(`\nUI TOTAL ${rows.length}  PASS ${pass}  FAIL ${rows.length - pass}`);
