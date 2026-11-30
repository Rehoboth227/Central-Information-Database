// End-to-end browser test of step 4: court orders, sealed police lookup, immigration travel ban,
// border desk, doctor routine and emergency access, citizen view and redress, court decision.
//
//   php -S localhost:8099 -t public public/index.php
//   node tests/browser/agencies.e2e.js http://localhost:8099 storage/demo-accounts.txt "<nin|dob|phone>" /tmp
// The third argument is one active Lagos person with a phone (see tests/browser/citizen.e2e.js).
// Writes to the development database.
const { chromium } = require('playwright');
const fs = require('fs');
const { officerSignIn } = require('./helpers');

const [,, base, accountsFile, personLine, out] = process.argv;
const [nin, dob, phone] = personLine.trim().split('|');
const pw = Object.fromEntries(fs.readFileSync(accountsFile, 'utf8').trim().split('\n').map((l) => l.split('\t').slice(0, 2)));
const log = (...a) => console.log(...a);
const tag = Date.now().toString(36).toUpperCase();
const inDays = (d) => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10);

(async () => {
  const browser = await chromium.launch();
  const as = async (user) => {
    const page = await (await browser.newContext()).newPage();
    page.on('pageerror', (e) => log('PAGE ERROR', e.message));
    await officerSignIn(page, base, user, pw[user], out);
    return page;
  };
  const banner = async (page) => (await page.textContent('.banner')).trim();

  // 1. Judge issues two orders.
  const judge = await as('judge.fct');
  const issue = async (ref, agency, scope) => {
    await judge.goto(base + '/court');
    await judge.fill('[name=reference]', ref);
    await judge.fill('[name=subject_nin]', nin);
    await judge.selectOption('[name=agency]', agency);
    await judge.selectOption('[name=scope]', scope);
    await judge.fill('[name=expires_on]', inDays(60));
    await judge.click('form:has([value=create]) button');
    log('court:', await banner(judge));
  };
  await issue(`FHC/ABJ/CS/${tag}/L`, 'NPF', 'LOOKUP');
  await issue(`FHC/ABJ/CS/${tag}/T`, 'NIS', 'TRAVEL_BAN');

  // 2. Police lookup: wrong order refused, right order works.
  const npf = await as('officer.npf');
  const lookup = async (ref) => {
    await npf.goto(base + '/security');
    await npf.fill('form[action="/security/lookup"] [name=nin]', nin);
    await npf.fill('form[action="/security/lookup"] [name=court_reference]', ref);
    await npf.fill('form[action="/security/lookup"] [name=purpose]', 'Case ' + tag);
    await npf.click('form[action="/security/lookup"] button');
  };
  await lookup(`FHC/ABJ/CS/${tag}/T`);
  log('police with immigration\'s order:', await banner(npf));
  await lookup(`FHC/ABJ/CS/${tag}/L`);
  log('police with its own order:', (await npf.textContent('.banner.warn')).trim().slice(0, 60) + '…');
  await npf.screenshot({ path: out + '/s4-lookup.png', fullPage: true });

  // 3. Immigration sets a travel ban.
  const nis = await as('officer.nis');
  await nis.goto(base + '/security');
  const f = 'form[action="/security/flags"]';
  await nis.fill(`${f} [name=nin]`, nin);
  await nis.selectOption(`${f} [name=flag_type]`, 'TRAVEL_BAN');
  await nis.fill(`${f} [name=court_reference]`, `FHC/ABJ/CS/${tag}/T`);
  await nis.fill(`${f} [name=reason]`, 'Suspect in an ongoing fraud case');
  await nis.fill(`${f} [name=review_on]`, inDays(14));
  await nis.fill(`${f} [name=expires_on]`, inDays(90));
  await nis.click(`${f} button`);
  log('flag beyond the order:', await banner(nis));
  await nis.fill(`${f} [name=nin]`, nin);
  await nis.selectOption(`${f} [name=flag_type]`, 'TRAVEL_BAN');
  await nis.fill(`${f} [name=court_reference]`, `FHC/ABJ/CS/${tag}/T`);
  await nis.fill(`${f} [name=reason]`, 'Suspect in an ongoing fraud case');
  await nis.fill(`${f} [name=review_on]`, inDays(14));
  await nis.fill(`${f} [name=expires_on]`, inDays(45));
  await nis.click(`${f} button`);
  log('flag:', await banner(nis));

  // 4. Border desk.
  const desk = await as('border.lagos');
  const borderCheck = async () => {
    await desk.goto(base + '/border');
    await desk.fill('[name=nin]', nin);
    await desk.click('form button.primary');
    return (await desk.textContent('.result p')).trim();
  };
  log('border:', await borderCheck());
  await desk.screenshot({ path: out + '/s4-border.png', fullPage: true });

  // 5. Doctor: routine, then emergency.
  const doc = await as('doctor.lagos');
  const open = async (mode, reason) => {
    await doc.goto(base + '/health');
    await doc.fill('[name=nin]', nin);
    await doc.check(`[name=mode][value=${mode}]`);
    await doc.fill('[name=reason]', reason);
    await doc.click('form button.primary');
    await doc.waitForURL('**/health/patient');
  };
  await open('ROUTINE', 'Outpatient consultation');
  await doc.fill('[name=complaint]', 'Itchy rash after antibiotics');
  await doc.fill('[name=diagnosis]', 'Drug allergy');
  await doc.fill('[name=allergy]', 'Penicillin');
  await doc.click('form:has([name=complaint]) button');
  await doc.waitForSelector('.banner.good');
  log('doctor allergy now shown:', (await doc.textContent('dd.alert')).trim());
  await open('EMERGENCY', 'Unconscious after a road accident');
  log('doctor emergency:', (await doc.textContent('.banner.warn')).trim().slice(0, 50) + '…');
  await doc.screenshot({ path: out + '/s4-patient.png', fullPage: true });

  // 6. The citizen: sees doctor and border, not the police; asks for redress.
  const cctx = await browser.newContext();
  const cp = await cctx.newPage();
  const cdp = await cctx.newCDPSession(cp);
  await cdp.send('WebAuthn.enable');
  await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
  await cp.goto(base + '/citizen');
  await cp.fill('[name=nin]', nin);
  await cp.fill('[name=dob]', dob);
  await cp.click('button.primary');
  await cp.waitForURL('**/citizen/code');
  const inbox = await cctx.newPage();
  await inbox.goto(base + '/dev/sms');
  const msgs = await inbox.$$eval('table.list tbody tr', (rows, ph) => rows.filter((r) => r.children[1].textContent === ph).map((r) => r.children[2].textContent), phone);
  log('patient SMS:', msgs.find((m) => /emergency/.test(m)));
  await cp.fill('[name=code]', msgs.find((m) => /code is/.test(m)).match(/(\d{6})/)[1]);
  await cp.click('button.primary');
  await cp.waitForURL(/\/(me|login\/verify)/);
  if (cp.url().includes('/login/verify')) { await cp.click('[data-passkey=login]'); } else { await cp.goto(base + '/security/setup'); await cp.click('[data-passkey=register]'); }
  await cp.waitForURL('**/me');
  const rows = await cp.$$eval('section[aria-labelledby="log-h"] tbody tr', (r) => r.map((x) => x.innerText.replace(/\s+/g, ' ')));
  log('citizen sees:', rows.slice(0, 4));
  log('citizen sees the police lookup?', rows.some((r) => /NPF|Police|Case /.test(r)));
  await cp.goto(base + '/me/redress');
  await cp.fill('[name=statement]', 'The fraud case against me was struck out by the court last week.');
  await cp.fill('[name=justice_reference]', 'MOJ/' + tag);
  await cp.click('form button.primary');
  log('redress:', await banner(cp));

  // 7. Court grants; border is clear.
  await judge.goto(base + '/court');
  await judge.check(`form:has-text("MOJ/${tag}") [value=GRANTED]`);
  await judge.fill(`form:has-text("MOJ/${tag}") [name=note]`, 'Case struck out');
  await judge.screenshot({ path: out + '/s4-court.png', fullPage: true });
  await judge.click(`form:has-text("MOJ/${tag}") button`);
  log('court:', await banner(judge));
  log('border after redress:', await borderCheck());
  await browser.close();
})().catch(async (e) => { console.error('E2E FAILED:', e.message); process.exit(1); });
