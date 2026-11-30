// End-to-end browser test of the offline enrolment kit and the registrar screens.
//
// Needs Node.js with Playwright, a running server and the demo accounts:
//   php -S 127.0.0.1:8099 -t public public/index.php
//   node tests/browser/enrolment.e2e.js http://127.0.0.1:8099 "<registrar.lagos password>" /tmp
// The password is in storage/demo-accounts.txt. Screenshots go to the folder given last.
//
// It changes data (enrols two people, resolves one mismatch, decides one duplicate),
// so run it against a development database only.
const { chromium } = require('playwright');
const [,, base, password, out] = process.argv;
const log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1100, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => log('PAGE ERROR', e.message));

  // 1. First visit online: kit downloads keys and caches itself.
  await page.goto(base + '/kit/');
  await page.waitForSelector('#enrol:not([hidden])');
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null || navigator.serviceWorker.ready);
  await page.reload();
  await page.waitForSelector('#enrol:not([hidden])');

  // 2. Go offline and reload: page must come from the service worker cache.
  await ctx.setOffline(true);
  await page.reload();
  await page.waitForSelector('#enrol:not([hidden])');
  log('offline badge:', await page.textContent('#net'));

  async function enrol(p) {
    await page.selectOption('#node', 'lagos');
    await page.fill('[name=first_name]', p.first);
    await page.fill('[name=last_name]', p.last);
    await page.fill('[name=date_of_birth]', p.dob);
    await page.check(`[name=sex][value=${p.sex}]`);
    await page.selectOption('#birth_state', 'Osun');
    await page.selectOption('#lga', 'Ikeja');
    await page.fill('[name=street]', '12 Allen Avenue');
    await page.fill('[name=phone]', '+2348031234567');
    if (p.bio) { await page.click('summary'); await page.fill('#bio_override', p.bio); }
    else await page.click('#capture');
    if (p.religion) { await page.selectOption('#religion', p.religion); await page.check('[name=religion_in_stats]'); }
    await page.check('[name=consent]');
    await page.click('#enrol button.primary');
    await page.waitForSelector('#slip:not([hidden])');
    const ref = await page.textContent('#slip-ref');
    await page.click('#next');
    return ref;
  }
  const refs = [];
  refs.push(await enrol({ first: 'Adaeze', last: 'Okoro', dob: '1994-03-12', sex: 'F', religion: 'CHRISTIANITY' }));
  refs.push(await enrol({ first: 'Temitope', last: 'Ogundipe', dob: '1976-11-30', sex: 'F', bio: 'BIO-00000001' }));
  log('slips:', refs.join(', '));
  log('queue while offline:', await page.textContent('#queue-count'));

  // 3. Nothing readable on the device.
  const stored = await page.evaluate(() => new Promise((res) => {
    const r = indexedDB.open('cis-kit', 1);
    r.onsuccess = () => { const q = r.result.transaction('packets').objectStore('packets').getAll(); q.onsuccess = () => res(JSON.stringify(q.result)); };
  }));
  log('plaintext name on device?', /Adaeze|Okoro|Ogundipe/.test(stored));
  await page.screenshot({ path: out + '/kit-offline.png', fullPage: false });

  // 4. Back online, sign in, upload.
  await ctx.setOffline(false);
  await page.goto(base + '/login');
  await page.fill('[name=username]', 'registrar.lagos');
  await page.fill('[name=password]', password);
  await page.click('button.primary');
  await page.waitForURL('**/registrar');
  await page.goto(base + '/kit/');
  await page.waitForFunction(() => /uploaded|Nothing to upload/.test(document.getElementById('upload-msg').textContent), null, { timeout: 10000 });
  log('after upload:', await page.textContent('#upload-msg'));

  // 5. Process the packets.
  await page.goto(base + '/registrar/enrolments');
  await page.click('form[action="/registrar/enrolments/process"] button');
  await page.waitForSelector('.banner.good');
  log('process:', (await page.textContent('.banner.good')).trim());
  const rows = await page.$$eval('table.list tbody tr', (trs) => trs.map((t) => [...t.children].map((c) => c.textContent.trim()).join(' | ')));
  rows.forEach((r) => log('  ', r));
  await page.screenshot({ path: out + '/enrolments.png', fullPage: true });

  // 6. Resolve a mismatch.
  await page.goto(base + '/registrar/mismatches?kind=NAME_ORDER');
  await page.click('table.list tbody tr td a');
  await page.screenshot({ path: out + '/mismatch.png', fullPage: true });
  await page.check('[value=NIMC_CORRECT]');
  await page.evaluate(() => document.querySelector('[name=evidence]').removeAttribute('required'));
  await page.click('form button.primary');
  await page.waitForSelector('.banner.bad');
  log('without evidence:', (await page.textContent('.banner.bad')).trim());
  await page.check('[value=NIMC_CORRECT]');
  await page.fill('[name=evidence]', 'Birth certificate LA/1990/00431 seen in person');
  await page.click('form button.primary');
  await page.waitForSelector('.banner.good');
  log('resolve:', (await page.textContent('.banner.good')).trim());

  // 7. Confirm a duplicate.
  await page.goto(base + '/registrar/duplicates');
  await page.click('table.list tbody tr td a');
  await page.screenshot({ path: out + '/duplicate.png', fullPage: true });
  await page.check('[value=CONFIRMED_DUPLICATE]');
  await page.check('[name=master] >> nth=0');
  await page.fill('[name=evidence]', 'Fingerprints re-taken at Ikeja centre; both slips seen');
  await page.click('form button.primary');
  await page.waitForSelector('.banner.good');
  log('duplicate:', (await page.textContent('.banner.good')).trim());

  await page.goto(base + '/registrar');
  await page.screenshot({ path: out + '/dashboard.png', fullPage: true });

  // 8. Phone width check.
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const pp = await phone.newPage();
  await pp.goto(base + '/kit/');
  await pp.waitForSelector('#enrol:not([hidden])');
  log('kit width at 390px:', await pp.evaluate(() => document.documentElement.scrollWidth));
  await pp.screenshot({ path: out + '/kit-phone.png', fullPage: false });
  await browser.close();
})().catch((e) => { console.error('E2E FAILED:', e.message); process.exit(1); });
