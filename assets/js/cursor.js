/* ============================================================
   NINETYNINERACING — technical reticle cursor
   Sharp accent brackets + white crosshair, with a bolder hover state.
   ============================================================ */
(function () {
  'use strict';

  var style = document.createElement('style');
  document.head.appendChild(style);

  function accentColor() {
    var fromBody = document.body && document.body.dataset.accent;
    if (fromBody) return fromBody;
    var fromRoot = getComputedStyle(document.documentElement).getPropertyValue('--accent-color');
    return (fromRoot || '').trim() || '#E10600';
  }

  function build(hover) {
    var size = 64, c = document.createElement('canvas');
    c.width = c.height = size;
    var x = c.getContext('2d');
    if (!x) return 'auto';
    x.clearRect(0, 0, size, size);

    var a = accentColor();
    var cx = 32, cy = 32;
    var r = hover ? 22 : 17;   // bracket distance from center
    var len = hover ? 9 : 7;   // bracket arm length
    var lw = hover ? 3 : 2;

    // Corner brackets — industrial / targeting HUD feel, tinted with the live accent.
    x.strokeStyle = a;
    x.lineWidth = lw;
    x.lineCap = 'square';
    [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(function (q) {
      var sx = cx + q[0] * r, sy = cy + q[1] * r;
      x.beginPath();
      x.moveTo(sx - q[0] * len, sy);
      x.lineTo(sx, sy);
      x.lineTo(sx, sy - q[1] * len);
      x.stroke();
    });

    // Fine white crosshair with a gap at the center.
    x.strokeStyle = '#F5F5F5';
    x.lineWidth = 1;
    var gap = hover ? 6 : 5, end = r - 5;
    [[1, 0], [-1, 0], [0, 1], [0, -1]].forEach(function (d) {
      x.beginPath();
      x.moveTo(cx + d[0] * gap, cy + d[1] * gap);
      x.lineTo(cx + d[0] * end, cy + d[1] * end);
      x.stroke();
    });

    // Center dot + optional faint targeting ring on interactive elements.
    x.fillStyle = a;
    x.beginPath();
    x.arc(cx, cy, hover ? 4 : 2.5, 0, Math.PI * 2);
    x.fill();
    if (hover) {
      x.globalAlpha = 0.35;
      x.strokeStyle = a;
      x.lineWidth = 1;
      x.beginPath();
      x.arc(cx, cy, 12, 0, Math.PI * 2);
      x.stroke();
      x.globalAlpha = 1;
    }

    return 'url("' + c.toDataURL('image/png') + '") 32 32, auto';
  }

  function apply() {
    var normal = build(false);
    var hover = build(true);
    var base = 'html.custom-cursor, html.custom-cursor *:not(input):not(textarea):not(select) { cursor: ' + normal + ' !important; }';
    var active = 'html.custom-cursor a, html.custom-cursor button, html.custom-cursor [role="button"], ' +
      'html.custom-cursor .filter-tab, html.custom-cursor .size-pill, html.custom-cursor .side-link, ' +
      'html.custom-cursor .frame-marker, html.custom-cursor .swatch { cursor: ' + hover + ' !important; }';
    style.textContent = base + active;
  }

  // A reticle cursor only makes sense with a real pointer. Touch devices keep
  // the native cursor/tap behaviour so nothing feels broken on mobile.
  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
  function sync() {
    if (finePointer.matches) {
      document.documentElement.classList.add('custom-cursor');
      apply();
    } else {
      document.documentElement.classList.remove('custom-cursor');
      style.textContent = '';
    }
  }
  sync();
  if (finePointer.addEventListener) finePointer.addEventListener('change', sync);
  else if (finePointer.addListener) finePointer.addListener(sync);
  document.addEventListener('themechange', function () { if (finePointer.matches) apply(); });
})();
