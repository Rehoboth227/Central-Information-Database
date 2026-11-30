// Offline enrolment kit.
// Records are sealed with Web Crypto (ECDH P-256 + HKDF-SHA256 + AES-256-GCM) to the territory
// node's public key as soon as they are saved. Only sealed packets are kept on the device.
(function () {
  'use strict';

  const $ = (id) => document.getElementById(id);
  const enc = new TextEncoder();
  const CONFIG_KEY = 'cis-kit-config';
  let config = null;
  let session = { signed_in: false, csrf: null, user: null };

  // ---------- storage ----------
  function safeGet(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }
  function safeSet(key, value) { try { localStorage.setItem(key, value); } catch (e) { /* private mode */ } }

  function kitId() {
    let id = safeGet('cis-kit-id');
    if (!id) {
      const bytes = crypto.getRandomValues(new Uint8Array(4));
      id = 'KIT-' + Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').toUpperCase();
      safeSet('cis-kit-id', id);
    }
    return id;
  }

  function db() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open('cis-kit', 1);
      req.onupgradeneeded = () => req.result.createObjectStore('packets', { keyPath: 'id' });
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }
  async function store(mode, fn) {
    const d = await db();
    return new Promise((resolve, reject) => {
      const tx = d.transaction('packets', mode);
      const result = fn(tx.objectStore('packets'));
      tx.oncomplete = () => resolve(result && 'result' in result ? result.result : undefined);
      tx.onerror = () => reject(tx.error);
    });
  }
  const putPacket = (p) => store('readwrite', (s) => s.put(p));
  const deletePacket = (id) => store('readwrite', (s) => s.delete(id));
  const allPackets = () => store('readonly', (s) => s.getAll());

  // ---------- crypto ----------
  function b64url(buf) {
    let s = '';
    new Uint8Array(buf).forEach((b) => { s += String.fromCharCode(b); });
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  async function seal(node, payload) {
    const jwk = config.nodes.find((n) => n.id === node).jwk;
    const id = crypto.randomUUID();
    const capturedAt = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
    const kit = kitId();
    const nodeKey = await crypto.subtle.importKey('jwk', { kty: 'EC', crv: 'P-256', x: jwk.x, y: jwk.y, ext: true },
      { name: 'ECDH', namedCurve: 'P-256' }, false, []);
    const eph = await crypto.subtle.generateKey({ name: 'ECDH', namedCurve: 'P-256' }, true, ['deriveBits']);
    const shared = await crypto.subtle.deriveBits({ name: 'ECDH', public: nodeKey }, eph.privateKey, 256);
    const hkdf = await crypto.subtle.importKey('raw', shared, 'HKDF', false, ['deriveKey']);
    const key = await crypto.subtle.deriveKey(
      { name: 'HKDF', hash: 'SHA-256', salt: enc.encode(id), info: enc.encode('cis-enrolment-v1') },
      hkdf, { name: 'AES-GCM', length: 256 }, false, ['encrypt']);
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const aad = enc.encode([id, kit, node, capturedAt].join('|'));
    const ct = await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: aad }, key, enc.encode(JSON.stringify(payload)));
    const epk = await crypto.subtle.exportKey('jwk', eph.publicKey);
    return { v: 1, id, kit_id: kit, node, captured_at: capturedAt, epk: { x: epk.x, y: epk.y }, iv: b64url(iv), ct: b64url(ct) };
  }

  const reference = (env) => 'ENR-' + env.node.toUpperCase() + '-' + env.id.slice(0, 8).toUpperCase();

  // ---------- network ----------
  async function refreshConfig() {
    try {
      const res = await fetch('/api/kit/config', { cache: 'no-store' });
      if (res.ok) {
        config = await res.json();
        safeSet(CONFIG_KEY, JSON.stringify(config));
      }
    } catch (e) { /* offline: keep the cached copy */ }
    if (!config) {
      const cached = safeGet(CONFIG_KEY);
      config = cached ? JSON.parse(cached) : null;
    }
  }

  async function refreshSession() {
    try {
      const res = await fetch('/api/session', { credentials: 'same-origin', cache: 'no-store' });
      if (res.ok) session = await res.json();
    } catch (e) { /* offline */ }
    $('who').textContent = session.signed_in ? session.user.name : '';
  }

  function showNetwork() {
    const online = navigator.onLine;
    const pill = $('net');
    pill.textContent = online ? 'Online' : 'Offline — saving on this device';
    pill.className = 'netpill ' + (online ? 'good' : 'bad');
  }

  async function upload() {
    const msg = $('upload-msg');
    const waiting = await allPackets();
    if (!waiting.length) { msg.textContent = 'Nothing to upload.'; return; }
    if (!navigator.onLine) { msg.textContent = 'No connection. Records stay safely on this device.'; return; }
    await refreshSession();
    if (!session.signed_in) {
      msg.textContent = 'Sign in to upload. ';
      const a = document.createElement('a');
      a.href = '/login';
      a.textContent = 'Sign in';
      msg.appendChild(a);
      return;
    }
    let sent = 0;
    for (const p of waiting) {
      try {
        const res = await fetch('/api/enrolment/packets', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': session.csrf },
          body: JSON.stringify(p.envelope),
        });
        if (res.ok) {
          await deletePacket(p.id);
          sent++;
        } else {
          const body = await res.json().catch(() => ({}));
          msg.textContent = 'Stopped: ' + (body.error || ('server answered ' + res.status));
          break;
        }
      } catch (e) {
        msg.textContent = 'Connection lost. The rest will upload later.';
        break;
      }
    }
    if (sent) msg.textContent = sent + ' record' + (sent === 1 ? '' : 's') + ' uploaded to the data centre.';
    renderQueue();
  }

  // ---------- UI ----------
  function fillSelect(select, items, labelFn) {
    items.forEach((item) => {
      const o = document.createElement('option');
      o.value = item;
      o.textContent = labelFn ? labelFn(item) : item;
      select.appendChild(o);
    });
  }
  const pretty = (s) => s.replace(/_/g, ' ').replace(/\b(\w)(\w*)/g, (m, a, b) => a + b.toLowerCase()).replace('1 5m', '1.5M').replace(/(\d)k\b/gi, '$1k');

  function fillLgas() {
    const node = config.nodes.find((n) => n.id === $('node').value);
    const lga = $('lga');
    lga.textContent = '';
    fillSelect(lga, [''].concat(node.lgas), (v) => v || 'Choose…');
  }

  async function renderQueue() {
    const list = $('queue');
    const waiting = (await allPackets()).sort((a, b) => a.captured_at.localeCompare(b.captured_at));
    list.textContent = '';
    waiting.forEach((p) => {
      const li = document.createElement('li');
      const ref = document.createElement('span');
      ref.className = 'mono';
      ref.textContent = p.reference;
      li.appendChild(ref);
      li.appendChild(document.createTextNode(' · ' + new Date(p.captured_at).toLocaleString()));
      list.appendChild(li);
    });
    $('queue-count').textContent = String(waiting.length);
    $('upload').disabled = waiting.length === 0;
  }

  function formError(text) {
    const el = $('form-error');
    el.textContent = text;
    el.hidden = !text;
    if (text) el.scrollIntoView({ block: 'center' });
  }

  async function onSubmit(ev) {
    ev.preventDefault();
    const form = ev.target;
    formError('');
    if (!form.checkValidity()) {
      const bad = form.querySelector(':invalid');
      formError('Please check: ' + (bad.closest('label') ? bad.closest('label').firstChild.textContent.trim() : bad.name) + '.');
      bad.focus();
      return;
    }
    const data = new FormData(form);
    const dob = data.get('date_of_birth');
    if (dob > new Date().toISOString().slice(0, 10)) { formError('Date of birth cannot be in the future.'); return; }
    const bio = $('bio_override').value.trim() || $('biometric_ref').value;
    if (!bio && !$('no_prints').checked) { formError('Capture fingerprints, or tick “No usable fingerprints”.'); return; }

    const payload = {
      first_name: data.get('first_name').trim(), middle_name: data.get('middle_name').trim(), last_name: data.get('last_name').trim(),
      date_of_birth: dob, sex: data.get('sex'), birth_state: data.get('birth_state'), lga: data.get('lga'), street: data.get('street').trim(),
      phone: data.get('phone').trim(), email: data.get('email').trim(), father_nin: data.get('father_nin').trim(), mother_nin: data.get('mother_nin').trim(),
      biometric_ref: $('no_prints').checked ? '' : bio,
      religion: data.get('religion'), religion_in_stats: data.get('religion_in_stats') === 'on', income_bracket: data.get('income_bracket'),
      consent: data.get('consent') === 'on',
    };
    const envelope = await seal(data.get('node'), payload);
    const ref = reference(envelope);
    await putPacket({ id: envelope.id, reference: ref, captured_at: envelope.captured_at, envelope });

    // The slip shows the name from the form in memory; the stored packet holds no readable personal data.
    $('slip-ref').textContent = ref;
    $('slip-name').textContent = [payload.first_name, payload.middle_name, payload.last_name].filter(Boolean).join(' ');
    $('slip-time').textContent = new Date(envelope.captured_at).toLocaleString();
    const node = form.node.value;
    form.reset();
    form.node.value = node;
    fillLgas();
    $('captured').textContent = '';
    $('biometric_ref').value = '';
    form.hidden = true;
    $('slip').hidden = false;
    $('slip').scrollIntoView();
    renderQueue();
    if (navigator.onLine) upload();
  }

  async function start() {
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/kit/sw.js', { scope: '/kit/' }).catch(() => {});
    }
    showNetwork();
    window.addEventListener('online', () => { showNetwork(); upload(); });
    window.addEventListener('offline', showNetwork);

    await refreshConfig();
    await refreshSession();
    if (!config || !window.crypto || !crypto.subtle) {
      $('setup').hidden = false;
      if (config && !crypto.subtle) $('setup').textContent = 'This browser cannot seal records here. Open the kit over HTTPS.';
      return;
    }
    const nodeSel = $('node');
    config.nodes.forEach((n) => {
      const o = document.createElement('option');
      o.value = n.id;
      o.textContent = n.label;
      nodeSel.appendChild(o);
    });
    if (session.user && config.nodes.some((n) => n.id === session.user.node)) nodeSel.value = session.user.node;
    nodeSel.addEventListener('change', fillLgas);
    fillLgas();
    fillSelect($('birth_state'), [''].concat(config.states), (v) => v || 'Choose…');
    fillSelect($('religion'), config.religions, pretty);
    fillSelect($('income_bracket'), config.income_brackets, (v) => ({
      BELOW_50K: 'Below ₦50,000', '50K_150K': '₦50,000 – ₦150,000', '150K_500K': '₦150,000 – ₦500,000',
      '500K_1_5M': '₦500,000 – ₦1.5 million', ABOVE_1_5M: 'Above ₦1.5 million',
    })[v] || v);

    $('capture').addEventListener('click', () => {
      // Simulated scanner: a real kit calls the fingerprint device's SDK here.
      const bytes = crypto.getRandomValues(new Uint8Array(6));
      const ref = 'KIT-' + Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').toUpperCase();
      $('biometric_ref').value = ref;
      $('captured').textContent = 'Captured: 10 fingers, template ' + ref + ' (simulated)';
    });
    $('enrol').addEventListener('submit', onSubmit);
    $('next').addEventListener('click', () => { $('slip').hidden = true; $('enrol').hidden = false; $('enrol').first_name.focus(); });
    $('print').addEventListener('click', () => window.print());
    $('upload').addEventListener('click', upload);
    $('enrol').hidden = false;
    renderQueue();
    if (navigator.onLine) upload();
  }

  start();
})();
