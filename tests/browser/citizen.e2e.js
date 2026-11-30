// End-to-end browser test of step 3: officer second factor, citizen sign-in with SMS code and
// passkey (Chromium virtual authenticator), access log, consents, digital ID card, offline
// verifier, tamper detection and USSD.
//
// Use a host name, not an IP address: browsers refuse passkeys on IP addresses.
//   php -S localhost:8099 -t public public/index.php
//   node tests/browser/citizen.e2e.js http://localhost:8099 "<registrar.lagos password>" "<mismatchId|nin|dob|phone|name>" /tmp
// The fourth argument is one row of:
//   SELECT m.id, trim(p.nin), p.date_of_birth, p.phone, p.first_name FROM mismatch_queue m JOIN persons p ON p.id = m.person_id
//   WHERE m.status = 'OPEN' AND p.home_node = 'lagos' AND p.phone IS NOT NULL AND p.status = 'active' LIMIT 1
const { chromium } = require('playwright');
const { totp, officerSignIn } = require('./helpers');
const fs = require('fs');
const [,, base, officerPw, personLine, out] = process.argv;
const [mismatchId, nin, dob, phone, firstName] = personLine.trim().split('|');
const log = (...a) => console.log(...a);

(async () => {
  const browser = await chromium.launch();
  const officer = await browser.newContext();
  const op = await officer.newPage();
  op.on('pageerror', (e) => log('PAGE ERROR', e.message));

  // 1. Officer: password, then second factor (set up on first sign-in).
  await officerSignIn(op, base, 'registrar.lagos', officerPw, out);
  log('officer signed in with second factor ->', new URL(op.url()).pathname);
  // Open the person's mismatch so it appears in their access log.
  await op.goto(base + '/registrar/mismatches/' + mismatchId);
  // A code that was already used is refused (replay protection).
  const secret = fs.readFileSync(out + '/totp-registrar.lagos.txt', 'utf8').trim();
  await op.click('button.link');
  await op.goto(base + '/login');
  await op.fill('[name=username]', 'registrar.lagos');
  await op.fill('[name=password]', officerPw);
  await op.click('button.primary');
  await op.waitForURL('**/login/verify');
  // officerSignIn just used the next step's code; the same code must not work twice.
  await op.fill('[name=code]', totp(secret, 1));
  await op.click('form button');
  await op.waitForSelector('.banner.bad');
  log('same code used twice ->', (await op.textContent('.banner.bad')).trim().slice(0, 45) + '…');

  // 2. Citizen: NIN + DOB + SMS code (level 1).
  const citizen = await browser.newContext();
  const cp = await citizen.newPage();
  cp.on('pageerror', (e) => log('PAGE ERROR', e.message));
  const cdp = await citizen.newCDPSession(cp);
  await cdp.send('WebAuthn.enable');
  await cdp.send('WebAuthn.addVirtualAuthenticator', { options: {
    protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true,
  } });
  const smsCode = async (page) => {
    await page.goto(base + '/dev/sms');
    const body = await page.$$eval('table.list tbody tr', (rows, ph) => rows.map((r) => [r.children[1].textContent, r.children[2].textContent]).filter((r) => r[0] === ph).map((r) => r[1]), phone);
    return body[0].match(/code is (\d{6})/)[1];
  };
  const citizenStart = async () => {
    await cp.goto(base + '/citizen');
    await cp.fill('[name=nin]', nin);
    await cp.fill('[name=dob]', dob);
    await cp.click('button.primary');
    await cp.waitForURL('**/citizen/code');
    const code = await smsCode(await citizen.newPage());
    await cp.fill('[name=code]', code);
    await cp.click('button.primary');
  };
  await citizenStart();
  await cp.waitForURL('**/me');
  log('citizen level 1 sees:', (await cp.textContent('h2.h3 >> nth=1')).trim());

  // Add a passkey -> level 2.
  await cp.goto(base + '/security/setup');
  await cp.click('[data-passkey=register]');
  await Promise.race([cp.waitForURL('**/me'), cp.waitForSelector('#passkey-msg:not([hidden])').then(async () => { throw new Error('passkey: ' + await cp.textContent('#passkey-msg')); })]);
  log('after passkey:', (await cp.textContent('.banner.good')).trim());
  const logRows = await cp.$$eval('section[aria-labelledby="log-h"] tbody tr', (rows) => rows.map((r) => r.innerText.replace(/\s+/g, ' ')));
  log('access log:', logRows.slice(0, 2));
  await cp.screenshot({ path: out + '/s3-me.png', fullPage: true });

  // Consents.
  await cp.check('[name="consent[BANK_VERIFICATION]"]');
  await cp.click('#consents ~ form button, form[action="/me/consents"] button');
  await cp.waitForSelector('.banner.good');
  log('consent:', (await cp.textContent('.banner.good')).trim());

  // 3. Digital ID card.
  await cp.goto(base + '/me/id');
  await cp.click('form button.primary');
  await cp.waitForSelector('.qr svg');
  const token = await cp.inputValue('textarea.token');
  log('ID token length', token.length);
  await cp.screenshot({ path: out + '/s3-id.png', fullPage: true });

  // 4. Verifier: online, then offline, then a tampered card.
  const vctx = await browser.newContext();
  const vp = await vctx.newPage();
  vp.on('pageerror', (e) => log('PAGE ERROR', e.message));
  await vp.goto(base + '/verify/');
  await vp.waitForFunction(() => navigator.serviceWorker.controller || navigator.serviceWorker.ready);
  await vp.reload();
  const check = async (t) => {
    await vp.evaluate(() => { document.querySelector('details').open = true; });
    await vp.fill('#token', t);
    await vp.click('#paste button');
    await vp.waitForFunction(() => !/Checking/.test(document.getElementById('r-status').textContent) || document.getElementById('details').hidden);
    return [(await vp.textContent('#verdict')).trim(), (await vp.textContent('#r-status')).trim()];
  };
  log('verify online:', await check(token));
  await vp.screenshot({ path: out + '/s3-verify.png', fullPage: true });
  await vctx.setOffline(true);
  await vp.reload();
  log('verify offline:', await check(token));
  const tampered = token.slice(0, 120) + (token[120] === 'A' ? 'B' : 'A') + token.slice(121);
  log('verify tampered:', (await check(tampered))[0], '-', (await vp.textContent('#reason')).trim());
  await vctx.setOffline(false);

  // 5. Citizen signs in again: SMS code + passkey.
  await cp.click('button.link');
  await citizenStart();
  await cp.waitForURL('**/login/verify');
  await cp.click('[data-passkey=login]');
  await cp.waitForURL('**/me');
  log('citizen second sign-in with passkey -> /me; log rows now', await cp.$$eval('section[aria-labelledby="log-h"] tbody tr', (r) => r.length));

  // 6. USSD from a basic phone.
  const up = await (await browser.newContext()).newPage();
  await up.goto(base + '/ussd/');
  await up.fill('#phone', phone);
  await up.click('#send');
  await up.waitForFunction(() => /Get my NIN/.test(document.getElementById('screen').textContent));
  await up.fill('#reply', '2'); await up.click('#send');
  await up.waitForFunction(() => /DDMMYYYY/.test(document.getElementById('screen').textContent));
  await up.fill('#reply', dob.slice(8, 10) + dob.slice(5, 7) + dob.slice(0, 4)); await up.click('#send');
  await up.waitForFunction(() => /SMS/.test(document.getElementById('screen').textContent));
  log('USSD:', (await up.textContent('#screen')).trim());
  await up.screenshot({ path: out + '/s3-ussd.png' });
  await up.goto(base + '/dev/sms');
  log('latest SMS:', (await up.textContent('table.list tbody tr td:nth-child(3)')).trim());
  await browser.close();
})().catch((e) => { console.error('E2E FAILED:', e.message); process.exit(1); });
