// Draws a QR code (as inline SVG) inside every element with a data-qr attribute.
(function () {
  'use strict';
  document.querySelectorAll('[data-qr]').forEach((el) => {
    const qr = qrcode(0, el.dataset.qrLevel || 'M');
    qr.addData(el.dataset.qr, 'Byte');
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
  });
})();
