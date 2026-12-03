/* ============================================================
   NINETYNINERACING — Admin CMS interactions
   ============================================================ */
(function () {
  'use strict';

  var CFG = window.NINE9R_ADMIN || { csrf: '', products: [], lookbook: [], hero: {}, subscribers: [] };

  function post(action, formData) {
    var fd = formData || new FormData();
    fd.append('action', action);
    if (!fd.has('csrf_token')) {
      fd.append('csrf_token', CFG.csrf);
    }
    return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  function msg(el, text, error) {
    if (!el) return;
    el.textContent = text || '';
    el.classList.toggle('error', !!error);
  }
  function status(text) {
    var el = document.getElementById('save-status');
    if (el) { el.textContent = text; setTimeout(function () { el.textContent = ''; }, 2600); }
  }
  function reloadWithTab(tab) {
    sessionStorage.setItem('adminTab', tab);
    window.location.reload();
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------------- Loading feedback ---------------- */
  var pageLoader = document.getElementById('page-loader');
  var actionOverlay = document.getElementById('action-overlay');
  var actionText = document.getElementById('action-text');

  var loaderHidden = false;
  function hidePageLoader() {
    if (loaderHidden) return;
    loaderHidden = true;
    if (pageLoader) {
      pageLoader.classList.add('loaded');
      setTimeout(function () { pageLoader.style.display = 'none'; }, 600);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hidePageLoader);
  else hidePageLoader();
  window.addEventListener('load', hidePageLoader);
  setTimeout(hidePageLoader, 3000);

  function showAction(text) {
    if (actionText) actionText.textContent = text || 'PROCESSING…';
    if (actionOverlay) actionOverlay.hidden = false;
  }
  function hideAction() { if (actionOverlay) actionOverlay.hidden = true; }

  /** Run an async CMS action with a button spinner + global overlay. */
  function busy(btn, promise, text) {
    showAction(text || 'SAVING…');
    if (btn) { btn.classList.add('is-loading'); btn.disabled = true; }
    function settle() {
      hideAction();
      if (btn) { btn.classList.remove('is-loading'); btn.disabled = false; }
    }
    return promise.then(function (res) { settle(); return res; }, function (err) { settle(); throw err; });
  }

  /* ---------------- Login / logout ---------------- */
  var loginForm = document.getElementById('login-form');
  if (loginForm) {
    loginForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = document.getElementById('login-msg');
      var pinField = document.getElementById('login-pin');
      msg(out, 'CHECKING PIN…');
      if (pinField) pinField.value = pinField.value.trim();
      var fd = new FormData(loginForm);
      busy(loginForm.querySelector('button[type="submit"]'), post('login', fd), 'CHECKING PIN…').then(function (res) {
        if (res.ok) {
          msg(out, 'ACCESS GRANTED — LOADING DASHBOARD…');
          window.location.href = res.redirect || 'admin.php';
        } else {
          var error = (res.error === 'INVALID_PIN' || res.error === 'EMPTY_PIN')
            ? 'INVALID PIN — ACCESS DENIED. TRY AGAIN.'
            : (res.error === 'INVALID_CSRF' ? 'SESSION EXPIRED — RELOAD THE PAGE.' : 'LOGIN FAILED: ' + res.error);
          msg(out, error, true);
          if (pinField) { pinField.value = ''; pinField.focus(); }
        }
      }).catch(function () {
        msg(out, 'NETWORK ERROR — CHECK YOUR CONNECTION AND TRY AGAIN.', true);
      });
    });
  }
  var logout = document.getElementById('logout-btn');
  if (logout) logout.addEventListener('click', function () {
    busy(logout, post('logout'), 'LOGGING OUT…').then(function () { window.location.reload(); });
  });

  /* ---------------- Tabs ---------------- */
  var sideLinks = Array.prototype.slice.call(document.querySelectorAll('.side-link'));
  var panels = Array.prototype.slice.call(document.querySelectorAll('.tab-panel'));
  var titles = {
    theme: 'THEME & DYNAMIC SCROLL', products: 'PRODUCT CATALOG MANAGER',
    media: 'MAIN PAGE MEDIA MANAGER', easyparcel: 'EASYPARCEL SHIPPING',
    orders: 'ORDERS & PAYMENT PROOFS', backup: 'BACKUP, SUBSCRIBERS & RESET'
  };
  function activateTab(name) {
    sideLinks.forEach(function (l) { l.classList.toggle('active', l.dataset.tab === name); });
    panels.forEach(function (p) { p.classList.toggle('active', p.dataset.panel === name); });
    var t = document.getElementById('page-title');
    if (t) t.textContent = titles[name] || 'CONTROL PANEL';
    sessionStorage.setItem('adminTab', name);
  }
  sideLinks.forEach(function (l) { l.addEventListener('click', function () { activateTab(l.dataset.tab); }); });
  var savedTab = sessionStorage.getItem('adminTab');
  if (savedTab && titles[savedTab]) activateTab(savedTab);

  /* ---------------- Theme (color wheel + shared live theme) ---------------- */
  var picker = document.getElementById('color-picker');
  var hex = document.getElementById('accent-hex');
  var contrastChip = document.getElementById('contrast-chip');
  var livePreview = document.getElementById('live-preview');
  var rootStyle = document.documentElement.style;
  var savedAccent = (document.body.dataset.accent || (hex && hex.value) || '#E10600').toLowerCase();

  function luminance(hexColor) {
    var h = hexColor.replace('#', '');
    if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    var r = parseInt(h.slice(0, 2), 16), g = parseInt(h.slice(2, 4), 16), b = parseInt(h.slice(4, 6), 16);
    return (0.299 * r + 0.587 * g + 0.114 * b) / 255;
  }
  /** Preview a freely picked color on this admin page and the form readout. */
  function applyColor(color, fromPicker) {
    if (!/^#[0-9a-f]{6}$/i.test(color)) return false;
    color = color.toLowerCase();
    if (fromPicker && hex) hex.value = color.toUpperCase();
    else if (picker) picker.value = color;
    var contrast = luminance(color) > 0.58 ? '#080808' : '#FFFFFF';
    // Same CSS variables the storefront uses, mirrored onto the admin page.
    rootStyle.setProperty('--a-accent', color);
    rootStyle.setProperty('--a-accent-contrast', contrast);
    document.body.dataset.accent = color;
    document.body.dataset.accentContrast = contrast;
    if (contrastChip) {
      contrastChip.style.background = color;
      contrastChip.style.color = contrast;
      var cspan = contrastChip.querySelector('span');
      if (cspan) cspan.textContent = contrast;
    }
    if (livePreview) {
      livePreview.style.borderColor = color;
      var b = livePreview.querySelector('.btn-accent');
      if (b) { b.style.background = color; b.style.color = contrast; b.style.borderColor = color; }
    }
    document.dispatchEvent(new CustomEvent('themechange'));
    return true;
  }
  if (picker) picker.addEventListener('input', function () { applyColor(picker.value, true); });
  if (hex) hex.addEventListener('input', function () { applyColor(hex.value, false); });
  applyColor(savedAccent, false);

  var lerpSlider = document.getElementById('lerp-slider');
  if (lerpSlider) lerpSlider.addEventListener('input', function () {
    document.getElementById('lerp-value').textContent = lerpSlider.value;
  });

  var themeForm = document.getElementById('theme-form');
  if (themeForm) themeForm.addEventListener('submit', function (e) {
    e.preventDefault();
    busy(themeForm.querySelector('button[type="submit"]'), post('theme_save', new FormData(themeForm)), 'SAVING THEME…').then(function (res) {
      if (res.ok) {
        savedAccent = (res.accent_color || hex.value).toLowerCase();
        applyColor(savedAccent, false);
        if (res.contrast && contrastChip) {
          var cspan = contrastChip.querySelector('span');
          if (cspan) cspan.textContent = res.contrast;
        }
        status('SAVED ✓');
      } else {
        // Revert the live preview — the server did not accept the change.
        applyColor(savedAccent, false);
        status('SAVE FAILED');
        msg(document.getElementById('save-status'), 'SAVE FAILED: ' + (res.detail || res.error || 'UNKNOWN'), true);
      }
    }).catch(function () {
      applyColor(savedAccent, false);
      status('SAVE FAILED');
    });
  });

  /* ---------------- EasyParcel settings ---------------- */
  var epForm = document.getElementById('easyparcel-form');
  if (epForm) epForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var out = document.getElementById('easyparcel-msg');
    msg(out, 'SAVING EASYPARCEL SETTINGS…');
    busy(epForm.querySelector('button[type="submit"]'), post('easyparcel_save', new FormData(epForm)), 'SAVING…').then(function (res) {
      if (res.ok) {
        msg(out, 'SETTINGS SAVED — ' + (res.connected ? 'ACCOUNT CONNECTED.' : 'SAVE CREDENTIALS THEN CLICK CONNECT.'));
        status('SAVED ✓');
        var secretField = epForm.querySelector('input[name="client_secret"]');
        if (secretField && res.client_secret_set) secretField.value = '__KEEP__';
      } else {
        msg(out, 'SAVE FAILED: ' + (res.error || 'UNKNOWN'), true);
        status('SAVE FAILED');
      }
    }).catch(function () { msg(out, 'NETWORK ERROR — TRY AGAIN.', true); });
  });

  var epConnect = document.getElementById('ep-connect-btn');
  if (epConnect) epConnect.addEventListener('click', function () {
    var out = document.getElementById('easyparcel-msg');
    busy(epConnect, post('ep_oauth_start', new FormData()), 'OPENING EASYPARCEL…').then(function (res) {
      if (!res.ok || !res.url) {
        msg(out, 'SAVE YOUR CLIENT ID / SECRET FIRST.', true);
        return;
      }
      var popup = window.open(res.url, 'ep_oauth', 'width=560,height=720');
      if (!popup) { window.location.href = res.url; }
      else msg(out, 'AUTHORIZE IN THE NEW WINDOW — IT WILL CLOSE AUTOMATICALLY.');
    });
  });

  var epDisconnect = document.getElementById('ep-disconnect-btn');
  if (epDisconnect) epDisconnect.addEventListener('click', function () {
    var out = document.getElementById('easyparcel-msg');
    busy(epDisconnect, post('ep_oauth_disconnect', new FormData()), 'DISCONNECTING…').then(function (res) {
      if (res.ok) window.location.reload();
      else msg(out, 'DISCONNECT FAILED: ' + (res.error || 'UNKNOWN'), true);
    });
  });

  /* ---------------- Order review queue ---------------- */
  Array.prototype.slice.call(document.querySelectorAll('.order-action')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      var reference = btn.dataset.reference || '';
      var nextStatus = btn.dataset.status || '';
      if (!reference || !nextStatus) return;
      if (nextStatus === 'CANCELLED' && !window.confirm('Cancel order ' + reference + '? This keeps it in the list but marks it cancelled.')) {
        return;
      }
      var fd = new FormData();
      fd.append('reference', reference);
      fd.append('status', nextStatus);
      busy(btn, post('order_status', fd), 'UPDATING ORDER…').then(function (res) {
        if (res.ok) {
          status('SAVED ✓');
          reloadWithTab('orders');
        } else {
          status('FAILED: ' + (res.error || 'UNKNOWN'));
        }
      }).catch(function () {
        status('NETWORK ERROR');
      });
    });
  });

  /* ---------------- Order search + active/archived view ---------------- */
  var orderSearch = document.getElementById('order-search');
  var orderView = document.getElementById('order-view');
  var orderCount = document.getElementById('order-count');
  var orderCards = Array.prototype.slice.call(document.querySelectorAll('.order-card'));
  function filterOrders() {
    var q = (orderSearch ? orderSearch.value : '').toLowerCase().trim();
    var view = orderView ? orderView.value : 'active';
    var shown = 0;
    orderCards.forEach(function (card) {
      var archived = card.dataset.archived === '1';
      var viewMatch = view === 'all' || (view === 'archived' ? archived : !archived);
      var text = (card.textContent || '').toLowerCase();
      var searchMatch = q === '' || text.indexOf(q) !== -1;
      var match = viewMatch && searchMatch;
      card.hidden = !match;
      if (match) shown++;
    });
    if (orderCount) orderCount.textContent = shown + ' ORDER' + (shown === 1 ? '' : 'S') + ' SHOWN';
  }
  if (orderSearch) orderSearch.addEventListener('input', filterOrders);
  if (orderView) orderView.addEventListener('change', filterOrders);
  filterOrders();

  /* ---------------- Archive / restore / delete local order ---------------- */
  Array.prototype.slice.call(document.querySelectorAll('.order-archive, .order-restore')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      var reference = btn.dataset.reference || '';
      if (!reference) return;
      var archived = btn.classList.contains('order-archive');
      var fd = new FormData();
      fd.append('reference', reference);
      fd.append('archived', archived ? '1' : '0');
      busy(btn, post('order_archive', fd), archived ? 'ARCHIVING ORDER…' : 'RESTORING ORDER…').then(function (res) {
        if (res.ok) { status(archived ? 'ORDER ARCHIVED ✓' : 'ORDER RESTORED ✓'); reloadWithTab('orders'); }
        else { status('FAILED: ' + (res.error || 'UNKNOWN')); }
      }).catch(function () { status('NETWORK ERROR'); });
    });
  });
  Array.prototype.slice.call(document.querySelectorAll('.order-delete')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      var reference = btn.dataset.reference || '';
      if (!reference) return;
      if (!window.confirm('Permanently delete order ' + reference + '?\\n\\nThis removes the local order/proof record. It does NOT cancel any EasyParcel booking.')) return;
      var fd = new FormData();
      fd.append('reference', reference);
      busy(btn, post('order_delete', fd), 'DELETING ORDER…').then(function (res) {
        if (res.ok) { status('ORDER DELETED ✓'); reloadWithTab('orders'); }
        else { status('FAILED: ' + (res.error || 'UNKNOWN')); }
      }).catch(function () { status('NETWORK ERROR'); });
    });
  });

  /* ---------------- Retry an EasyParcel booking ---------------- */
  Array.prototype.slice.call(document.querySelectorAll('.order-book')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      var reference = btn.dataset.reference || '';
      if (!reference) return;
      if (!window.confirm('Send ' + reference + ' to EasyParcel for booking now?')) return;
      var fd = new FormData();
      fd.append('reference', reference);
      busy(btn, post('order_book_awb', fd), 'BOOKING WITH EASYPARCEL…').then(function (res) {
        if (res.ok) {
          status(res.awb_status === 'BOOKED' ? 'AWB BOOKED ✓' : 'BOOKING ATTEMPTED — CHECK STATUS');
          reloadWithTab('orders');
        } else {
          status('BOOKING FAILED: ' + (res.error || 'UNKNOWN'));
        }
      }).catch(function () {
        status('NETWORK ERROR');
      });
    });
  });

  /* ---------------- Product list ---------------- */
  var productList = document.getElementById('product-list');
  var productForm = document.getElementById('product-form');
  var productMsg = document.getElementById('product-msg');
  var productTitle = document.getElementById('product-form-title');

  /** Admin preview element for any image-or-video media slot. */
  function mediaTag(type, path) {
    if (!path) return '<span>SVG ARTWORK FALLBACK ACTIVE</span>';
    return (type === 'video' || /\.(mp4|webm)(\?|$)/i.test(path))
      ? '<video src="' + esc(path) + '" muted autoplay loop playsinline></video>'
      : '<img src="' + esc(path) + '" alt="">';
  }

  function thumbHtml(item) {
    if (item.image) {
      var isVid = item.image_type === 'video' || /\.(mp4|webm)$/i.test(item.image);
      return isVid
        ? '<video src="' + esc(item.image) + '" muted autoplay loop playsinline></video>'
        : '<img src="' + esc(item.image) + '" alt="">';
    }
    return item.artHtml || '';
  }

  /* ---- Reorderable product media (first thumbnail = first image shown) ---- */
  var mediaOrderEl = document.getElementById('media-order');
  var productMedia = [];

  function mediaItems(p) {
    if (p && p.images && p.images.length) {
      return p.images.map(function (m) {
        return { path: m.path || '', type: m.type || 'image' };
      });
    }
    if (p && p.image) return [{ path: p.image, type: p.image_type || 'image' }];
    return [];
  }

  function syncMediaOrder() {
    if (mediaOrderEl) mediaOrderEl.value = JSON.stringify(productMedia.map(function (m) { return m.path; }));
  }

  function paintMedia() {
    var prev = document.getElementById('product-preview');
    if (!prev) return;
    prev.classList.toggle('is-gallery', productMedia.length > 1);
    if (!productMedia.length) {
      prev.innerHTML = '<span>SVG ARTWORK FALLBACK ACTIVE</span>';
      syncMediaOrder();
      return;
    }
    prev.innerHTML = productMedia.map(function (m, i) {
      var isVid = m.type === 'video' || /\.(mp4|webm)(\?|$)/i.test(m.path);
      var tag = isVid
        ? '<video src="' + esc(m.path) + '" muted autoplay loop playsinline></video>'
        : '<img src="' + esc(m.path) + '" alt="">';
      return '<div class="preview-thumb" draggable="true" data-index="' + i + '">' +
        '<span class="thumb-order">' + (i + 1) + '</span>' +
        '<span class="thumb-actions">' +
          '<button type="button" class="thumb-move" data-move="-1" aria-label="Move earlier">&#8592;</button>' +
          '<button type="button" class="thumb-move" data-move="1" aria-label="Move later">&#8594;</button>' +
        '</span>' + tag + '</div>';
    }).join('');
    syncMediaOrder();
  }

  function setProductMedia(p) {
    productMedia = mediaItems(p);
    paintMedia();
  }

  function reorderMedia(from, to) {
    if (from < 0 || to < 0 || from >= productMedia.length || to >= productMedia.length || from === to) return;
    var moved = productMedia.splice(from, 1)[0];
    productMedia.splice(to, 0, moved);
    paintMedia();
  }

  var previewEl = document.getElementById('product-preview');
  var mediaDragIndex = -1;
  if (previewEl) {
    previewEl.addEventListener('dragstart', function (e) {
      var thumb = e.target.closest('.preview-thumb');
      if (!thumb) return;
      mediaDragIndex = parseInt(thumb.getAttribute('data-index'), 10);
      if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
    });
    previewEl.addEventListener('dragover', function (e) {
      if (e.target.closest('.preview-thumb')) e.preventDefault();
    });
    previewEl.addEventListener('drop', function (e) {
      var thumb = e.target.closest('.preview-thumb');
      if (!thumb || mediaDragIndex < 0) return;
      e.preventDefault();
      reorderMedia(mediaDragIndex, parseInt(thumb.getAttribute('data-index'), 10));
      mediaDragIndex = -1;
    });
    previewEl.addEventListener('dragend', function () { mediaDragIndex = -1; });
    previewEl.addEventListener('click', function (e) {
      var btn = e.target.closest('.thumb-move');
      if (!btn) return;
      var i = parseInt(btn.closest('.preview-thumb').getAttribute('data-index'), 10);
      reorderMedia(i, i + parseInt(btn.getAttribute('data-move'), 10));
    });
  }

  function renderProducts() {
    if (!productList) return;
    productList.innerHTML = '';
    CFG.products.forEach(function (p, i) {
      var row = document.createElement('div');
      row.className = 'sort-row';
      row.draggable = true;
      row.dataset.id = p.id;
      row.innerHTML =
        '<span class="sort-handle" title="Drag to reorder">⠿</span>' +
        '<div class="sort-thumb">' + thumbHtml(p) + '</div>' +
        '<div class="sort-info"><strong>' + esc(p.name) + '</strong><small>' + esc(p.sku) + ' // ' + esc(p.category) + ' // $' + esc(p.price) + '</small></div>' +
        '<div class="sort-actions">' +
          '<button type="button" data-act="up" title="Move up">↑</button>' +
          '<button type="button" data-act="down" title="Move down">↓</button>' +
          '<button type="button" data-act="edit" title="Edit">✎</button>' +
          '<button type="button" class="del" data-act="delete" title="Delete">×</button>' +
        '</div>';
      productList.appendChild(row);
    });
    if (!CFG.products.length) productList.innerHTML = '<div class="empty-note">NO PRODUCTS — ADD ONE WITH THE FORM.</div>';
    bindDragSort(productList, 'product_reorder');
  }

  function setChecks(name, values) {
    document.querySelectorAll('input[name="' + name + '"][type=checkbox]').forEach(function (c) {
      c.checked = (values || []).indexOf(c.value) !== -1;
    });
  }

  function fillProductForm(p) {
    document.getElementById('product-id').value = p.id;
    var f = productForm.elements;
    f.name.value = p.name || '';
    f.sku.value = p.sku || '';
    f.category.value = p.category || 'HOODIES';
    f.price.value = p.price || 0;
    f.badge.value = p.badge || '';
    f.material.value = p.material || '';
    f.fit.value = p.fit || '';
    f.description.value = p.description || '';
    f.art.value = p.art || 'reflective';
    f.image_type.value = p.image_type || 'image';
    f.image_url.value = (p.image && /^https?:/.test(p.image)) ? p.image : '';
    setChecks('sizes[]', p.sizes);
    setChecks('sold_out[]', p.sold_out);
    productTitle.textContent = 'EDIT PRODUCT';
    setProductMedia(p);
    productForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function resetProductForm() {
    productForm.reset();
    document.getElementById('product-id').value = '';
    productMedia = [];
    syncMediaOrder();
    var resetPrev = document.getElementById('product-preview');
    resetPrev.classList.remove('is-gallery');
    resetPrev.innerHTML = '<span>NO MEDIA — SVG ARTWORK WILL BE USED</span>';
    productTitle.textContent = 'ADD PRODUCT';
    msg(productMsg, '');
  }
  if (document.getElementById('product-reset')) document.getElementById('product-reset').addEventListener('click', resetProductForm);

  if (productForm) productForm.addEventListener('submit', function (e) {
    e.preventDefault();
    syncMediaOrder();
    busy(productForm.querySelector('button[type="submit"]'), post('product_save', new FormData(productForm)), 'SAVING PRODUCT…').then(function (res) {
      if (res.ok) { status('SAVED ✓'); reloadWithTab('products'); }
      else msg(productMsg, res.error || 'SAVE FAILED', true);
    });
  });

  if (productList) productList.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-act]');
    if (!btn) return;
    var id = btn.closest('.sort-row').dataset.id;
    var act = btn.dataset.act;
    if (act === 'edit') {
      var p = CFG.products.find(function (x) { return x.id === id; });
      if (p) fillProductForm(p);
    } else if (act === 'delete') {
      if (!confirm('Delete this product permanently?')) return;
      var fd = new FormData(); fd.append('id', id);
      busy(btn, post('product_delete', fd), 'DELETING PRODUCT…').then(function (res) { if (res.ok) reloadWithTab('products'); });
    } else if (act === 'up' || act === 'down') {
      var fd2 = new FormData(); fd2.append('id', id); fd2.append('direction', act === 'up' ? 'up' : 'down');
      busy(btn, post('product_move', fd2), 'REORDERING…').then(function (res) { if (res.ok) reloadWithTab('products'); });
    }
  });

  /* ---------------- Generic drag sorting ---------------- */
  function bindDragSort(container, action) {
    if (!container) return;
    var dragging = null;
    container.querySelectorAll('.sort-row').forEach(function (row) {
      row.addEventListener('dragstart', function () { dragging = row; row.classList.add('dragging'); });
      row.addEventListener('dragend', function () {
        row.classList.remove('dragging');
        container.querySelectorAll('.sort-row').forEach(function (r) { r.classList.remove('drag-over'); });
        if (!dragging) return;
        var ids = Array.prototype.map.call(container.querySelectorAll('.sort-row'), function (r) { return r.dataset.id; });
        var fd = new FormData();
        ids.forEach(function (id) { fd.append('ids[]', id); });
        busy(null, post(action, fd), 'SAVING ORDER…').then(function (res) { if (res.ok) status('ORDER SAVED ✓'); });
        dragging = null;
      });
      row.addEventListener('dragover', function (e) {
        e.preventDefault();
        if (!dragging || dragging === row) return;
        row.classList.add('drag-over');
        var box = row.getBoundingClientRect();
        var before = e.clientY < box.top + box.height / 2;
        container.insertBefore(dragging, before ? row : row.nextSibling);
      });
      row.addEventListener('dragleave', function () { row.classList.remove('drag-over'); });
    });
  }

  /* ---------------- Hero media ---------------- */
  var heroTypeTabs = Array.prototype.slice.call(document.querySelectorAll('#hero-type-tabs button'));
  var heroTypeInput = document.getElementById('hero-media-type');
  function setHeroType(type) {
    if (heroTypeInput) heroTypeInput.value = type;
    heroTypeTabs.forEach(function (b) { b.classList.toggle('active', b.dataset.type === type); });
  }
  heroTypeTabs.forEach(function (b) { b.addEventListener('click', function () { setHeroType(b.dataset.type); }); });
  if (heroTypeInput && CFG.hero) setHeroType(CFG.hero.media_type || 'grid');
  var heroPreview = document.getElementById('hero-preview');
  if (heroPreview && CFG.hero && CFG.hero.media_path) {
    var hp = (CFG.hero.media_type === 'video' || /\.(mp4|webm)$/i.test(CFG.hero.media_path))
      ? '<video src="' + esc(CFG.hero.media_path) + '" muted autoplay loop playsinline></video>'
      : '<img src="' + esc(CFG.hero.media_path) + '" alt="">';
    heroPreview.innerHTML = hp;
  } else if (heroPreview) heroPreview.innerHTML = '<span>DEFAULT TECHNICAL GRID ACTIVE</span>';

  var heroForm = document.getElementById('hero-form');
  if (heroForm) heroForm.addEventListener('submit', function (e) {
    e.preventDefault();
    busy(heroForm.querySelector('button[type="submit"]'), post('hero_media', new FormData(heroForm)), 'UPLOADING HERO MEDIA…').then(function (res) {
      msg(document.getElementById('hero-msg'), res.ok ? 'HERO MEDIA UPDATED.' : (res.error || 'FAILED'), !res.ok);
      if (res.ok) status('SAVED ✓');
    });
  });

  /* ---------------- Lookbook slides ---------------- */
  var slideList = document.getElementById('slide-list');
  var slideForm = document.getElementById('slide-form');
  var slideMsg = document.getElementById('slide-msg');

  function renderSlides() {
    if (!slideList) return;
    slideList.innerHTML = '';
    CFG.lookbook.forEach(function (s, i) {
      var row = document.createElement('div');
      row.className = 'sort-row';
      row.draggable = true;
      row.dataset.id = s.id;
      row.innerHTML =
        '<span class="sort-handle">⠿</span>' +
        '<div class="sort-thumb">' + (s.media_path
          ? mediaTag(s.media_type, s.media_path)
          : (s.artHtml || '')) + '</div>' +
        '<div class="sort-info"><strong>' + String(i + 1).padStart(2, '0') + ' // ' + esc(s.title) + '</strong><small>' + esc(s.caption || '') + '</small></div>' +
        '<div class="sort-actions">' +
          '<button type="button" data-act="up">↑</button><button type="button" data-act="down">↓</button>' +
          '<button type="button" data-act="edit">✎</button><button type="button" class="del" data-act="delete">×</button>' +
        '</div>';
      slideList.appendChild(row);
    });
    if (!CFG.lookbook.length) slideList.innerHTML = '<div class="empty-note">NO SLIDES — ADD ONE WITH THE FORM.</div>';
    bindDragSort(slideList, 'lookbook_reorder');
  }

  function fillSlideForm(s) {
    document.getElementById('slide-id').value = s.id;
    var f = slideForm.elements;
    f.title.value = s.title || '';
    f.caption.value = s.caption || '';
    f.art.value = s.art || 'look-1';
    f.media_type.value = s.media_type || 'image';
    f.media_url.value = (s.media_path && /^https?:/.test(s.media_path)) ? s.media_path : '';
    var prev = document.getElementById('slide-preview');
    prev.innerHTML = s.media_path
      ? mediaTag(s.media_type, s.media_path)
      : '<span>SVG ARTWORK FALLBACK ACTIVE</span>';
    slideForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function resetSlideForm() {
    slideForm.reset();
    document.getElementById('slide-id').value = '';
    document.getElementById('slide-preview').innerHTML = '<span>NO MEDIA — SVG ARTWORK WILL BE USED</span>';
    msg(slideMsg, '');
  }
  if (document.getElementById('slide-reset')) document.getElementById('slide-reset').addEventListener('click', resetSlideForm);

  if (slideForm) slideForm.addEventListener('submit', function (e) {
    e.preventDefault();
    busy(slideForm.querySelector('button[type="submit"]'), post('lookbook_save', new FormData(slideForm)), 'SAVING SLIDE…').then(function (res) {
      if (res.ok) { status('SAVED ✓'); reloadWithTab('media'); }
      else msg(slideMsg, res.error || 'SAVE FAILED', true);
    });
  });

  if (slideList) slideList.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-act]');
    if (!btn) return;
    var id = btn.closest('.sort-row').dataset.id;
    var act = btn.dataset.act;
    if (act === 'edit') {
      var s = CFG.lookbook.find(function (x) { return x.id === id; });
      if (s) fillSlideForm(s);
    } else if (act === 'delete') {
      if (!confirm('Delete this slide permanently?')) return;
      var fd = new FormData(); fd.append('id', id);
      busy(btn, post('lookbook_delete', fd), 'DELETING SLIDE…').then(function (res) { if (res.ok) reloadWithTab('media'); });
    } else if (act === 'up' || act === 'down') {
      var fd2 = new FormData(); fd2.append('id', id); fd2.append('direction', act === 'up' ? 'up' : 'down');
      busy(btn, post('lookbook_move', fd2), 'REORDERING…').then(function (res) { if (res.ok) reloadWithTab('media'); });
    }
  });

  /* ---------------- Subscribers & backup ---------------- */
  var subList = document.getElementById('subscriber-list');
  if (subList) {
    if (!CFG.subscribers.length) subList.innerHTML = '<div class="empty-note">NO SUBSCRIBERS YET.</div>';
    else CFG.subscribers.forEach(function (s) {
      var el = document.createElement('div');
      el.className = 'subscriber';
      el.innerHTML = '<span>' + esc(s.contact) + '</span><small>' + esc((s.created_at || '').replace('T', ' ').slice(0, 16)) + '</small>';
      subList.appendChild(el);
    });
  }

  var restoreForm = document.getElementById('restore-form');
  if (restoreForm) restoreForm.addEventListener('submit', function (e) {
    e.preventDefault();
    busy(restoreForm.querySelector('button[type="submit"]'), post('backup_import', new FormData(restoreForm)), 'RESTORING BACKUP…').then(function (res) {
      msg(document.getElementById('backup-msg'), res.ok ? 'BACKUP RESTORED. RELOADING…' : (res.error || 'RESTORE FAILED'), !res.ok);
      if (res.ok) setTimeout(function () { reloadWithTab('backup'); }, 900);
    });
  });

  var resetBtn = document.getElementById('reset-btn');
  if (resetBtn) resetBtn.addEventListener('click', function () {
    if (!confirm('FACTORY RESET? All products, slides, settings and subscribers will be deleted.')) return;
    if (!confirm('Are you absolutely sure? Download a backup first if needed.')) return;
    busy(resetBtn, post('reset_store'), 'RESETTING STORE…').then(function (res) { if (res.ok) reloadWithTab('theme'); });
  });

  renderProducts();
  renderSlides();
})();
