/* ============================================================
   NINETYNINERACING — display-currency switcher
   Payment stays in MYR; this changes displayed converted prices.
   ============================================================ */
(function () {
  'use strict';

  var COOKIE = 'nnr_currency';
  var selects = document.querySelectorAll('[data-currency-select]');
  if (!selects.length) return;

  function setCookie(code) {
    document.cookie = COOKIE + '=' + encodeURIComponent(code) +
      '; path=/; max-age=31536000; SameSite=Lax';
  }

  for (var i = 0; i < selects.length; i++) {
    (function (sel) {
      sel.addEventListener('change', function () {
        var code = sel.value;
        if (!/^[A-Z]{3}$/.test(code)) return;
        setCookie(code);
        // Keep the query in sync too, then reload server-rendered prices.
        var url = new URL(window.location.href);
        url.searchParams.set('currency', code);
        window.location.href = url.toString();
      });
    })(selects[i]);
  }
})();
