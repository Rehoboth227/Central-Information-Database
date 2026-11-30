(function () {
  'use strict';
  const $ = (id) => document.getElementById(id);
  let session = null;
  let path = [];

  async function call() {
    const body = new URLSearchParams({ sessionId: session, phoneNumber: $('phone').value, serviceCode: '*000*1#', text: path.join('*') });
    $('screen').textContent = 'Please wait…';
    try {
      const res = await fetch('/api/ussd', { method: 'POST', body });
      const reply = await res.text();
      $('screen').textContent = reply.replace(/^(CON|END) /, '');
      if (reply.startsWith('END') || !res.ok) { session = null; path = []; }
    } catch (e) {
      $('screen').textContent = 'Connection problem. Try again.';
      session = null; path = [];
    }
  }

  $('send').addEventListener('click', () => {
    if (!session) {
      session = 'SIM-' + Date.now();
      path = [];
    } else {
      path.push($('reply').value.trim());
    }
    $('reply').value = '';
    call();
    $('reply').focus();
  });
  $('end').addEventListener('click', () => { session = null; path = []; $('screen').textContent = 'Session ended. Dial the pilot code to start.'; });
  $('reply').addEventListener('keydown', (e) => { if (e.key === 'Enter') $('send').click(); });
})();
