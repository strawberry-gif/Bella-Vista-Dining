/* Renders each table's QR (URL taken from data-qr-url) with the bundled qrcode.min.js. */
(function () {
  'use strict';
  if (typeof QRCode === 'undefined') return;
  Array.prototype.forEach.call(document.querySelectorAll('[data-qr-url]'), function (el) {
    new QRCode(el, { text: el.getAttribute('data-qr-url'), width: 180, height: 180,
                     colorDark: '#1a1410', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
  });
})();
