// Refreshes the status page every 30 seconds so operators see node outages quickly.
(function () {
  'use strict';
  if (document.querySelector('[aria-labelledby="ledger-h"]')) {
    setTimeout(function () { window.location.reload(); }, 30000);
  }
})();
