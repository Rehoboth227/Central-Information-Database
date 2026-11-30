// Passkey (WebAuthn) buttons: data-passkey="register" or data-passkey="login".
(function () {
  'use strict';
  const csrf = document.querySelector('meta[name="csrf"]').content;
  const msg = document.getElementById('passkey-msg');
  const toBytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), (c) => c.charCodeAt(0));
  const toB64url = (buf) => btoa(String.fromCharCode.apply(null, new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  async function post(url, body) {
    const res = await fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(body || {}),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'The server answered ' + res.status);
    return data;
  }

  function show(text) {
    if (msg) { msg.textContent = text; msg.hidden = false; }
  }

  async function register(button) {
    const opts = await post('/api/passkey/register-options');
    opts.challenge = toBytes(opts.challenge);
    opts.user.id = toBytes(opts.user.id);
    opts.excludeCredentials = opts.excludeCredentials.map((c) => ({ ...c, id: toBytes(c.id) }));
    const cred = await navigator.credentials.create({ publicKey: opts });
    const label = document.getElementById('passkey-label');
    const done = await post('/api/passkey/register', {
      id: toB64url(cred.rawId),
      clientDataJSON: toB64url(cred.response.clientDataJSON),
      attestationObject: toB64url(cred.response.attestationObject),
      label: label ? label.value : 'Passkey',
    });
    window.location.href = done.redirect;
  }

  async function login() {
    const opts = await post('/api/passkey/login-options');
    opts.challenge = toBytes(opts.challenge);
    opts.allowCredentials = opts.allowCredentials.map((c) => ({ ...c, id: toBytes(c.id) }));
    const cred = await navigator.credentials.get({ publicKey: opts });
    const done = await post('/api/passkey/login', {
      id: toB64url(cred.rawId),
      clientDataJSON: toB64url(cred.response.clientDataJSON),
      authenticatorData: toB64url(cred.response.authenticatorData),
      signature: toB64url(cred.response.signature),
    });
    window.location.href = done.redirect;
  }

  document.querySelectorAll('[data-passkey]').forEach((button) => {
    if (!window.PublicKeyCredential) {
      button.disabled = true;
      show(msg && msg.dataset.unsupported ? msg.dataset.unsupported : 'This browser does not support passkeys. Use an authenticator app instead.');
      return;
    }
    button.addEventListener('click', async () => {
      button.disabled = true;
      try {
        await (button.dataset.passkey === 'register' ? register(button) : login());
      } catch (e) {
        show(e.name === 'NotAllowedError' ? (msg.dataset.cancelled || 'The passkey request was cancelled or timed out.') : e.message);
        button.disabled = false;
      }
    });
  });
})();
