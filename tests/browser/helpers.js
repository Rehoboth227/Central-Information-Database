// Shared helpers for the browser tests.
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

/** RFC 6238 code for a base32 secret; offset in 30-second steps. */
function totp(secret, offset = 0) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of secret) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const msg = Buffer.alloc(8);
  msg.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 1000 / 30) + offset));
  const h = crypto.createHmac('sha1', key).update(msg).digest();
  return String(((h.readUInt32BE(h[19] & 15) & 0x7fffffff) % 1000000)).padStart(6, '0');
}

/**
 * Signs an officer in: password, then the authenticator app. On first sign-in it sets the
 * app up and keeps the secret in <dir>/totp-<username>.txt for later runs.
 */
async function officerSignIn(page, base, username, password, dir) {
  const secretFile = path.join(dir, `totp-${username}.txt`);
  await page.goto(base + '/login');
  await page.fill('[name=username]', username);
  await page.fill('[name=password]', password);
  await page.click('button.primary');
  await page.waitForURL(/\/(security\/setup|login\/verify)/);
  if (page.url().includes('/security/setup')) {
    await page.goto(base + '/security/setup?totp=1');
    await page.click('details summary');
    const secret = (await page.textContent('details p.mono')).trim();
    fs.writeFileSync(secretFile, secret);
    await page.fill('[name=code]', totp(secret));
    await page.click('form[action="/security/totp"] button');
  } else {
    // Use the next step's code: the current one may already have been used (replay protection).
    await page.fill('[name=code]', totp(fs.readFileSync(secretFile, 'utf8').trim(), 1));
    await page.click('form button');
  }
  await page.waitForURL((u) => !/^\/(login|login\/verify|security\/setup|security\/totp)$/.test(u.pathname));
}

module.exports = { totp, officerSignIn };
