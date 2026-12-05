const { chromium } = require('playwright');
const seed = require(process.argv[2]);
const base = 'http://127.0.0.1:8123';
(async () => {
  const browser = await chromium.launch({ args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'] });
  const mk = async () => { const c = await browser.newContext({ permissions: ['camera', 'microphone'] }); return [c, await c.newPage()]; };
  const [pc, pp] = await mk(), [dc, dp] = await mk();
  const out = {}; const errors = [];
  for (const p of [pp, dp]) p.on('pageerror', (e) => errors.push(String(e)));
  // patient login
  await pp.goto(base + '/login/patient');
  await pp.fill('[name=email]', seed.patient_email); await pp.fill('[name=password]', seed.pw); await pp.click('form[action$="login/patient"] button[type=submit]');
  await pp.waitForLoadState('networkidle'); out.patientLanding = pp.url();
  await dp.goto(base + '/login/doctor');
  await dp.fill('[name=staff_id]', seed.doctor_code); await dp.fill('[name=clinic_id]', seed.clinic_code); await dp.fill('[name=password]', seed.pw);
  await dp.click('form[action$="login/doctor"] button[type=submit]'); await dp.waitForLoadState('networkidle'); out.doctorLanding = dp.url();
  const room = `${base}/consultations/${seed.appt}/video`;
  await pp.goto(room); await dp.goto(room);
  await pp.waitForSelector('#cc-join:not([disabled])', { timeout: 10000 }); await dp.waitForSelector('#cc-join:not([disabled])', { timeout: 10000 });
  out.readyText = await pp.textContent('#cc-video-status');
  await pp.click('#cc-join'); await dp.click('#cc-join');
  const connected = async (p) => p.waitForFunction(() => { const v = document.getElementById('cc-remote'); return v && v.srcObject && v.videoWidth > 0; }, null, { timeout: 30000 });
  await Promise.all([connected(pp), connected(dp)]);
  out.patientStatus = await pp.textContent('#cc-video-status'); out.doctorStatus = await dp.textContent('#cc-video-status');
  out.remoteVideo = await pp.evaluate(() => { const v = document.getElementById('cc-remote'); return [v.videoWidth, v.videoHeight]; });
  // mute / camera toggles
  await pp.click('#cc-mute'); out.mutePressed = await pp.getAttribute('#cc-mute', 'aria-pressed'); out.muteLabel = await pp.textContent('#cc-mute');
  await pp.click('#cc-camera'); out.camPressed = await pp.getAttribute('#cc-camera', 'aria-pressed');
  // storage / cache check
  out.storage = await pp.evaluate(() => [localStorage.length, sessionStorage.length]);
  // patient leaves; doctor sees waiting; patient rejoins and reconnects
  await pp.click('#cc-leave'); await dp.waitForFunction(() => /left|छोड़|છોડ|Waiting|प्रतीक्षा|રાહ/.test(document.getElementById('cc-video-status').textContent), null, { timeout: 15000 });
  out.afterLeaveDoctor = await dp.textContent('#cc-video-status');
  await pp.click('#cc-join'); await connected(pp); await connected(dp); out.reconnected = true;
  // doctor ends; patient sees ended
  await dp.click('#cc-end'); await pp.waitForFunction(() => /ended|समाप्त|સમાપ્ત/.test(document.getElementById('cc-video-status').textContent), null, { timeout: 15000 });
  out.patientAfterEnd = await pp.textContent('#cc-video-status');
  const r = await pp.evaluate(async (u) => (await fetch(u + '/join', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.getElementById('cc-video').dataset.token, Accept: 'application/json' } })).status, room);
  out.joinAfterEnd = r;
  out.pageErrors = errors;
  console.log(JSON.stringify(out, null, 1));
  await browser.close();
})().catch((e) => { console.error('FAIL', e); process.exit(1); });
