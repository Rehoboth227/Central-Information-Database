// Offline verifier for digital ID cards (compact JWT, ES256).
(function () {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const KEY = 'cis-issuer-key';
  let issuer = null;
  let stream = null;
  let shownNin = '';

  const b64 = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), (c) => c.charCodeAt(0));
  const text = (bytes) => new TextDecoder().decode(bytes);
  function safeGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function safeSet(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* ignore */ } }

  async function loadIssuer() {
    try {
      const res = await fetch('/api/verify/keys', { cache: 'no-store' });
      if (res.ok) { issuer = await res.json(); safeSet(KEY, JSON.stringify(issuer)); }
    } catch (e) { /* offline */ }
    if (!issuer) { const c = safeGet(KEY); issuer = c ? JSON.parse(c) : null; }
  }

  function showNetwork() {
    $('net').textContent = navigator.onLine ? 'Online' : 'Offline — signature check only';
    $('net').className = 'netpill ' + (navigator.onLine ? 'good' : 'bad');
  }

  async function verify(token) {
    const parts = token.trim().split('.');
    if (parts.length !== 3) throw new Error('This is not a Nigeria ID card code.');
    const header = JSON.parse(text(b64(parts[0])));
    if (header.alg !== 'ES256' || header.kid !== issuer.kid) throw new Error('The card was not signed by the recognised issuer.');
    const key = await crypto.subtle.importKey('jwk', { kty: 'EC', crv: 'P-256', x: issuer.jwk.x, y: issuer.jwk.y, ext: true },
      { name: 'ECDSA', namedCurve: 'P-256' }, false, ['verify']);
    const ok = await crypto.subtle.verify({ name: 'ECDSA', hash: 'SHA-256' }, key, b64(parts[2]), new TextEncoder().encode(parts[0] + '.' + parts[1]));
    if (!ok) throw new Error('The signature does not match: the card has been altered or forged.');
    const claims = JSON.parse(text(b64(parts[1])));
    const now = Math.floor(Date.now() / 1000);
    if (claims.iss !== issuer.iss) throw new Error('Wrong issuer.');
    if (claims.exp < now) throw new Error('The card expired on ' + new Date(claims.exp * 1000).toISOString().slice(0, 10) + '.');
    if (claims.nbf > now + 300) throw new Error('The card is not valid yet.');
    return claims;
  }

  async function onlineStatus(jti) {
    if (!navigator.onLine) return 'Not checked (offline). For high-value decisions, check again when online.';
    try {
      const res = await fetch('/api/verify/status/' + encodeURIComponent(jti), { cache: 'no-store' });
      const body = await res.json();
      return { active: 'No — the card is valid', revoked: 'YES — this card has been cancelled', expired: 'Expired', unknown: 'Not known to the issuer' }[body.status] || body.status;
    } catch (e) {
      return 'Not checked (no connection).';
    }
  }

  async function check(token) {
    const box = $('result');
    box.hidden = false;
    $('details').hidden = true;
    try {
      const claims = await verify(token);
      const s = claims.vc.credentialSubject;
      $('r-name').textContent = [s.given_name, s.middle_name, s.family_name].filter(Boolean).join(' ');
      $('r-dob').textContent = s.birthdate;
      $('r-sex').textContent = s.sex === 'M' ? 'Male' : 'Female';
      $('r-state').textContent = s.state || '–';
      shownNin = s.nin;
      $('r-nin').textContent = '•••••••' + s.nin.slice(-4);
      $('reveal').hidden = false;
      $('r-exp').textContent = new Date(claims.exp * 1000).toISOString().slice(0, 10);
      $('r-status').textContent = 'Checking…';
      $('details').hidden = false;
      const status = await onlineStatus(claims.jti);
      $('r-status').textContent = status;
      const revoked = /^YES/.test(status);
      box.className = 'card result ' + (revoked ? 'bad' : 'good');
      $('verdict').textContent = revoked ? 'Do not accept: cancelled card' : 'Genuine card';
      $('reason').textContent = revoked ? 'The signature is genuine, but the issuer has cancelled this card.' : 'Signed by the national identity issuer and not altered.';
    } catch (e) {
      box.className = 'card result bad';
      $('verdict').textContent = 'Do not accept';
      $('reason').textContent = e.message;
    }
    box.scrollIntoView({ block: 'nearest' });
  }

  async function startCamera() {
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    } catch (e) {
      $('reason').textContent = 'Camera not available. Paste the code instead.';
      $('result').hidden = false;
      return;
    }
    const video = $('video');
    video.srcObject = stream;
    video.hidden = false;
    $('stop').hidden = false;
    await video.play();
    const canvas = $('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const tick = () => {
      if (!stream) return;
      if (video.readyState === video.HAVE_ENOUGH_DATA) {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        ctx.drawImage(video, 0, 0);
        const code = jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
        if (code && code.data) { stopCamera(); check(code.data); return; }
      }
      requestAnimationFrame(tick);
    };
    tick();
  }

  function stopCamera() {
    if (stream) stream.getTracks().forEach((t) => t.stop());
    stream = null;
    $('video').hidden = true;
    $('stop').hidden = true;
  }

  async function start() {
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/verify/sw.js', { scope: '/verify/' }).catch(() => {});
    showNetwork();
    window.addEventListener('online', showNetwork);
    window.addEventListener('offline', showNetwork);
    await loadIssuer();
    if (!issuer || !crypto.subtle) { $('setup').hidden = false; return; }
    $('scan').addEventListener('click', startCamera);
    $('stop').addEventListener('click', stopCamera);
    $('paste').addEventListener('submit', (e) => { e.preventDefault(); check($('token').value); });
    $('reveal').addEventListener('click', () => { $('r-nin').textContent = shownNin; $('reveal').hidden = true; });
  }
  start();
})();
