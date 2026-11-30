/* Receipt page: preview the paper size, then print. Compact = 80 mm roll receipt, Standard = A4/Letter. */
(function () {
  'use strict';
  var body = document.body;
  var pageStyle = document.createElement('style');
  document.head.appendChild(pageStyle);

  function setPaper(kind) {
    body.setAttribute('data-paper', kind);
    // @page cannot be scoped by a class, so the print page size is written when the choice changes.
    pageStyle.textContent = kind === 'compact'
      ? '@page { size: 80mm 297mm; margin: 4mm; }'   // 'auto' height is not valid in browsers; roll printers cut at the content
      : '@page { size: auto; margin: 12mm; }';
    Array.prototype.forEach.call(document.querySelectorAll('[data-paper-choice]'), function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-paper-choice') === kind);
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-paper-choice]'), function (b) {
    b.addEventListener('click', function () { setPaper(b.getAttribute('data-paper-choice')); });
  });
  var printBtn = document.querySelector('[data-receipt-print]');
  if (printBtn) printBtn.addEventListener('click', function () { window.print(); });

  setPaper('standard');
})();
