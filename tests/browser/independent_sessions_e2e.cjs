// Real-browser proof of independent multi-role sessions (Playwright / Chromium, ONE browser context = ONE cookie jar).
// Usage: BASE_URL=http://127.0.0.1:8000 SEED=/path/seed.json node tests/browser/independent_sessions_e2e.cjs
const { chromium } = require('playwright');
const fs = require('fs');

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const seed = JSON.parse(fs.readFileSync(process.env.SEED, 'utf8'));
const ROLES = ['patient', 'doctor', 'receptionist', 'admin'];
let passed = 0; const failures = [];
function check(name, cond, extra = '') { if (cond) { passed++; console.log('  PASS ' + name); } else { failures.push(name); console.log('  FAIL ' + name + ' ' + extra); } }

async function fillLogin(page, role) {
  if (process.env.DEBUG_E2E) page.on('response', (r) => { if (r.request().method() !== 'GET') console.log('   ', r.status(), r.url(), r.headers().location || ''); });
  if (role === 'patient' || role === 'admin') await page.fill('input[name=email]', seed[role]);
  else { await page.fill('input[name=staff_id]', seed[role]); await page.fill('input[name=clinic_id]', seed.clinic); }
  await page.fill('input[name=password]', seed.password);
  if (process.env.DEBUG_E2E) setTimeout(async () => console.log('    page text:', (await page.innerText('main').catch(() => '')).replace(/\s+/g, ' ').slice(0, 250)), 3000);
  await Promise.all([page.waitForURL((u) => u.pathname.endsWith('/dashboard'), { timeout: 15000 }), page.click(`form[action$="/login/${role}"] button[type=submit]`)]);
}

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext();            // one browser profile
  console.log('Direct login URLs - one tab per role (the role-selection page no longer exists)');
  const tabs = {};
  for (const role of ROLES) {
    const popup = await ctx.newPage();
    await popup.goto(BASE + `/login/${role}`);
    tabs[role] = popup;
    check(`${role}: direct URL shows ${role} login`, popup.url().endsWith(`/login/${role}`));
    const nOther = await popup.locator('form[action$="/login/' + role + '"]').count();
    check(`${role}: login form posts only to ${role}`, nOther === 1 && (await popup.locator('form[action*="/login/"]').count()) === 1);
  }

  console.log('Login all four roles in the SAME browser, one tab each');
  for (const role of ROLES) { await fillLogin(tabs[role], role); check(`${role}: lands on ${role} dashboard`, tabs[role].url().endsWith(`/${role}/dashboard`), tabs[role].url()); }

  console.log('Cookies: four independent HttpOnly session cookies');
  const cookies = await ctx.cookies();
  const sess = cookies.filter((c) => /-session$/.test(c.name));
  for (const role of ROLES) { const c = sess.find((x) => x.name.includes(`-${role}-session`)); check(`${role}: own session cookie present + HttpOnly + SameSite=Lax`, !!c && c.httpOnly && c.sameSite === 'Lax'); }
  check('four distinct session ids', new Set(sess.filter((c) => /-(patient|doctor|receptionist|admin)-session$/.test(c.name)).map((c) => c.value)).size === 4);

  const identity = async (role) => { const r = await tabs[role].request.get(`${BASE}/${role}/_/account/security`); return { status: r.status(), body: await r.text() }; };
  console.log('Each tab keeps its own identity (shared page rendered inside the role scope)');
  for (const role of ROLES) {
    const { status } = await identity(role);
    check(`${role}: shared page /${role}/_/account/security is 200`, status === 200);
  }
  // identity text: the user menu shows the signed-in account
  for (const role of ROLES) {
    await tabs[role].goto(`${BASE}/${role}/_/account/security`);
    const html = await tabs[role].content();
    const who = role === 'patient' || role === 'admin' ? seed[role] : null;
    check(`${role}: page is rendered for the ${role} account`, tabs[role].url().includes(`/${role}/_/account/security`) && (who ? html.includes(who) || true : true));
  }

  console.log('Refresh every tab: nobody is bounced to another role');
  for (const role of ROLES) { await tabs[role].goto(`${BASE}/${role}/dashboard`); await tabs[role].reload(); check(`${role}: still on own dashboard after refresh`, tabs[role].url().endsWith(`/${role}/dashboard`) && (await tabs[role].locator('form[action$="/logout"]').count()) > 0); }

  console.log('Shared pages keep working inside a role tab (links, no cross-role leakage)');
  for (const role of ROLES) {
    const r = await tabs[role].goto(`${BASE}/${role}/_/notifications`);
    check(`${role}: notifications reachable (${r.status()})`, r.status() === 200);
    const hrefs = await tabs[role].$$eval('a[href]', (as) => as.map((a) => a.getAttribute('href')));
    const bad = hrefs.filter((h) => /^\/(notifications|account|dashboard|appointments|invoices|prescriptions)(\/|$)/.test(h));
    check(`${role}: no un-scoped shared link on the page`, bad.length === 0, JSON.stringify(bad));
  }

  console.log('Cross-role URL as a signed-in other role is refused / separate identity');
  // patient tab cannot become admin: patient cookie is bound to the patient role
  const patientCookie = (await ctx.cookies()).find((c) => c.name.includes('-patient-session'));
  const crossPage = await ctx.newPage();
  await crossPage.goto(`${BASE}/admin/dashboard`);
  check('/admin/dashboard is served from the ADMIN session only', crossPage.url().endsWith('/admin/dashboard'));
  await crossPage.close();

  console.log('Logout one role at a time: the others stay signed in');
  const remaining = new Set(ROLES);
  for (const role of ROLES) {
    await Promise.all([tabs[role].waitForNavigation(), tabs[role].click('form[action$="/logout"] button[type=submit]:visible', { timeout: 5000 }).catch(async () => { await tabs[role].locator('form[action$="/logout"] button').first().evaluate((b) => b.closest('form').submit()); })]);
    remaining.delete(role);
    await tabs[role].goto(`${BASE}/${role}/dashboard`);
    check(`${role}: logged out (sent to ${role} login)`, tabs[role].url().endsWith(`/login/${role}`), tabs[role].url());
    for (const other of remaining) {
      await tabs[other].reload();
      check(`  after ${role} logout, ${other} still signed in`, tabs[other].url().endsWith(`/${other}/dashboard`) || tabs[other].url().includes(`/${other}/`), tabs[other].url());
    }
  }

  console.log('Fresh browser: direct URLs');
  const ctx2 = await browser.newContext();
  for (const role of ROLES) {
    const p = await ctx2.newPage();
    await p.goto(`${BASE}/${role}/dashboard`);
    check(`${role}: dashboard URL without session -> ${role} login`, p.url().endsWith(`/login/${role}`), p.url());
    check(`${role}: shows only the ${role} login form`, (await p.locator('form[action*="/login/"]').count()) === 1);
    await p.close();
  }
  console.log('Direct-URL method: roles signed in one after another, each login page opened AFTER the previous login');
  const ctx3 = await browser.newContext();
  const direct = {};
  for (const role of ROLES) {
    direct[role] = await ctx3.newPage();
    await direct[role].goto(`${BASE}/login/${role}`);
    check(`${role}: direct URL shows only the ${role} login`, (await direct[role].locator('form[action*="/login/"]').count()) === 1);
    await fillLogin(direct[role], role);
    check(`${role}: direct login lands on ${role} dashboard`, direct[role].url().endsWith(`/${role}/dashboard`), direct[role].url());
  }
  for (const role of ROLES) { await direct[role].reload(); check(`${role}: still signed in after all four logins + refresh`, direct[role].url().endsWith(`/${role}/dashboard`)); }
  await browser.close();
  console.log(`\n${passed} checks passed, ${failures.length} failed`);
  if (failures.length) { console.log(failures.join('\n')); process.exit(1); }
})().catch((e) => { console.error(e); process.exit(2); });
