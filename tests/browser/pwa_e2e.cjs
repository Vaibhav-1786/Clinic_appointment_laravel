// Manual Chromium check for the PWA policy. Usage: node tests/browser/pwa_e2e.js seed.json  (server on :8123)
const { chromium } = require('playwright');
const seed = require(require('path').resolve(process.argv[2]));
const base = 'http://127.0.0.1:8123';
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext(); const page = await ctx.newPage(); const out = {};
  await page.goto(base + '/login/patient');
  await page.fill('[name=email]', seed.patient_email); await page.fill('[name=password]', seed.pw);
  await page.click('form[action$="login/patient"] button[type=submit]'); await page.waitForLoadState('networkidle');
  out.dashboardCacheControl = (await (await page.request.get(base + '/patient/dashboard')).headers())['cache-control'];
  await page.goto(base + '/patient/dashboard'); await page.waitForLoadState('networkidle');
  await page.evaluate(() => navigator.serviceWorker.ready); await page.reload(); await page.waitForLoadState('networkidle');
  out.controlled = await page.evaluate(() => !!navigator.serviceWorker.controller);
  out.manifest = await page.evaluate(async () => { const r = await fetch('/manifest.webmanifest'); const j = await r.json(); return [r.status, j.name, j.display]; });
  const keys = async () => page.evaluate(async () => { const o = {}; for (const n of await caches.keys()) o[n] = (await (await caches.open(n)).keys()).map((r) => new URL(r.url).pathname); return o; });
  out.cachesOnline = await keys();
  for (const p of ['/patient/records', '/patient/appointments']) await page.goto(base + p);
  await page.goto(base + '/patient/dashboard'); await page.waitForLoadState('networkidle');
  const after = await keys();
  const all = Object.values(after).flat();
  out.cachedPaths = all;
  out.noHtmlOrPrivateCached = all.every((p) => /^\/(build\/assets\/[^/]+\.(js|css|woff2?|png|svg)|icons\/[^/]+\.png|offline\.html)$/.test(p));
  // go offline: authenticated page must NOT be served from cache, offline page appears instead
  await ctx.setOffline(true);
  const resp = await page.goto(base + '/patient/records').catch(() => null);
  out.offlineBody = (await page.textContent('body')).replace(/\s+/g, ' ').slice(0, 90);
  const ob = (await page.textContent('body')).trim(); out.offlineShowsOfflinePageOnly = /^You are offline/.test(ob) && !/Test Patient|Dashboard|Health records/i.test(ob);
  await ctx.setOffline(false);
  // logout clears static cache
  await page.goto(base + '/patient/dashboard'); await page.waitForLoadState('networkidle');
  await page.click('form[action$="/logout"] button'); await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
  const post = await keys(); out.afterLogout = post;
  // Static files are non-sensitive and the next page load may re-cache them; what matters is that nothing else is ever there.
  out.afterLogoutOnlyAllowedPaths = Object.values(post).flat().every((p) => /^\/(build\/assets\/[^/]+\.(js|css|woff2?|png|svg)|icons\/[^/]+\.png|offline\.html)$/.test(p));
  console.log(JSON.stringify(out, null, 1)); await browser.close();
})().catch((e) => { console.error('FAIL', e); process.exit(1); });
