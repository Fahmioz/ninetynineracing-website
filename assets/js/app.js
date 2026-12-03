/* ============================================================
   NINETYNINERACING — Storefront interactions: catalog, modal, cart, signup
   ============================================================ */
(function () {
  'use strict';

  var CFG = window.NINE9R || { csrf: '' };
  var CUR = CFG.currency || { code: 'MYR', prefix: 'RM ', rate: 1, decimals: 2 };
  var money = function (n) {
    var value = (Number(n) || 0) * (Number(CUR.rate) || 1);
    var decimals = Number(CUR.decimals);
    if (isNaN(decimals)) decimals = 2;
    return String(CUR.prefix || 'RM ') + value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
  };

  /* ---------------- Mobile navigation ---------------- */
  var menuToggle = document.getElementById('menu-toggle');
  var mobileMenu = document.getElementById('mobile-menu');
  if (menuToggle && mobileMenu) {
    function setMobileMenuOpen(open, restoreFocus) {
      menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      menuToggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
      mobileMenu.hidden = !open;
      document.body.classList.toggle('mobile-menu-open', open);
      if (open) mobileMenu.querySelector('a').focus();
      else if (restoreFocus) menuToggle.focus();
    }

    menuToggle.addEventListener('click', function () {
      setMobileMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
    });
    mobileMenu.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a') : null;
      if (event.target === mobileMenu || (link && mobileMenu.contains(link))) {
        setMobileMenuOpen(false);
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
        setMobileMenuOpen(false, true);
      }
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 700 && menuToggle.getAttribute('aria-expanded') === 'true') {
        setMobileMenuOpen(false);
      }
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
    document.body.classList.add('ready');
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hidePageLoader);
  else hidePageLoader();
  window.addEventListener('load', hidePageLoader);
  setTimeout(hidePageLoader, 3000); // never trap the page behind the loader

  function showAction(text) {
    if (actionText) actionText.textContent = text || 'PROCESSING…';
    if (actionOverlay) actionOverlay.hidden = false;
  }
  function hideAction() { if (actionOverlay) actionOverlay.hidden = true; }

  /** Run an async action with a button spinner + global overlay. */
  function busy(btn, promise, text) {
    if (text) showAction(text);
    if (btn) { btn.classList.add('is-loading'); btn.disabled = true; }
    function settle() {
      hideAction();
      if (btn) { btn.classList.remove('is-loading'); btn.disabled = false; }
    }
    return promise.then(function (res) { settle(); return res; }, function (err) { settle(); throw err; });
  }

  /** POST to api.php and parse JSON. */
  function api(action, data) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('csrf_token', CFG.csrf);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  /* ---------------- Catalog filtering & sorting ---------------- */
  var grid = document.getElementById('product-grid');
  var cards = grid ? Array.prototype.slice.call(grid.querySelectorAll('.product-card')) : [];
  var tabs = Array.prototype.slice.call(document.querySelectorAll('.filter-tab'));
  var sort = document.getElementById('sort-select');
  var countEl = document.getElementById('catalog-count');
  var emptyEl = document.getElementById('empty-state');
  var activeFilter = 'ALL';

  function applyCatalog() {
    var visible = 0;
    var sorted = cards.slice();
    if (sort && sort.value === 'price-asc') sorted.sort(function (a, b) { return +a.dataset.price - +b.dataset.price; });
    else if (sort && sort.value === 'price-desc') sorted.sort(function (a, b) { return +b.dataset.price - +a.dataset.price; });
    else sorted.sort(function (a, b) { return +a.dataset.order - +b.dataset.order; });

    sorted.forEach(function (card) {
      var match = activeFilter === 'ALL' || card.dataset.category === activeFilter;
      card.hidden = !match;
      if (match) { visible++; grid.appendChild(card); }
    });
    if (countEl) countEl.textContent = 'SHOWING ' + visible + ' STYLE' + (visible === 1 ? '' : 'S');
    if (emptyEl) emptyEl.hidden = visible !== 0;
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      tabs.forEach(function (t) { t.classList.remove('active'); t.setAttribute('aria-selected', 'false'); });
      tab.classList.add('active');
      tab.setAttribute('aria-selected', 'true');
      activeFilter = tab.dataset.filter;
      applyCatalog();
      if (window.SCROLL_ENGINE) window.SCROLL_ENGINE.refresh();
    });
  });
  if (sort) sort.addEventListener('change', applyCatalog);

  /* ---------------- Per-card reflective flash ---------------- */
  cards.forEach(function (card) {
    var btn = card.querySelector('.flash-toggle');
    if (btn) btn.addEventListener('click', function () { card.classList.toggle('is-flash'); });
  });

  /* ---------------- Quick view modal ---------------- */
  var modal = document.getElementById('modal');
  var modalMedia = document.getElementById('modal-media');
  var modalMediaStage = document.getElementById('modal-media-stage');
  var modalDots = document.getElementById('modal-dots');
  var modalCount = document.getElementById('modal-count');
  var modalName = document.getElementById('modal-name');
  var modalSku = document.getElementById('modal-sku');
  var modalDesc = document.getElementById('modal-desc');
  var modalSpecs = document.getElementById('modal-specs');
  var modalSizes = document.getElementById('modal-sizes');
  var modalPrice = document.getElementById('modal-price');
  var qtyValue = document.getElementById('qty-value');
  var currentProduct = null;
  var currentSize = '';
  var qty = 1;

  function closeModal() {
    if (!modal) return;
    modal.hidden = true;
    document.body.classList.remove('modal-open');
  }

  /* ----- Swipeable product media inside the modal ----- */
  var activeTrack = null;

  function trackIndex(track) {
    if (!track || !track.children.length) return 0;
    return Math.max(0, Math.min(track.children.length - 1,
      Math.round(track.scrollLeft / Math.max(1, track.clientWidth))));
  }

  function updateGalleryUI() {
    if (!activeTrack) return;
    var n = activeTrack.children.length;
    var i = trackIndex(activeTrack);
    if (modalDots) {
      Array.prototype.forEach.call(modalDots.children, function (dot, idx) {
        dot.classList.toggle('active', idx === i);
      });
    }
    if (modalCount) {
      modalCount.textContent = String(i + 1).padStart(2, '0') + ' / ' + String(n).padStart(2, '0');
    }
  }

  function goToImage(index) {
    if (!activeTrack || !activeTrack.children.length) return;
    var n = activeTrack.children.length;
    var i = Math.max(0, Math.min(n - 1, index));
    activeTrack.scrollTo({ left: i * activeTrack.clientWidth, behavior: 'smooth' });
    updateGalleryUI();
  }

  function stepImage(dir) { goToImage(trackIndex(activeTrack) + dir); }

  function bindGallery(track) {
    var dragging = false, startX = 0, startScroll = 0;
    track.addEventListener('pointerdown', function (e) {
      // Touch devices use native scroll-snap; add mouse dragging for desktop.
      if (e.pointerType !== 'mouse' || e.button !== 0) return;
      dragging = true;
      startX = e.clientX;
      startScroll = track.scrollLeft;
      track.classList.add('is-dragging');
      try { track.setPointerCapture(e.pointerId); } catch (err) {}
    });
    track.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      track.scrollLeft = startScroll - (e.clientX - startX);
    });
    function endDrag(e) {
      if (!dragging) return;
      dragging = false;
      track.classList.remove('is-dragging');
      try { track.releasePointerCapture(e.pointerId); } catch (err) {}
      goToImage(trackIndex(track));
    }
    track.addEventListener('pointerup', endDrag);
    track.addEventListener('pointercancel', endDrag);
    track.addEventListener('lostpointercapture', endDrag);
    track.addEventListener('scroll', updateGalleryUI, { passive: true });
    track.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { e.preventDefault(); stepImage(1); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); stepImage(-1); }
    });
  }

  function renderGallery(track) {
    activeTrack = track && track.children.length ? track : null;
    if (modalDots) modalDots.innerHTML = '';
    if (modalMedia) modalMedia.classList.toggle('has-multiple', !!activeTrack && activeTrack.children.length > 1);
    if (!activeTrack) {
      if (modalCount) modalCount.textContent = '';
      return;
    }
    var n = activeTrack.children.length;
    for (var i = 0; i < n; i++) {
      var dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'media-dot';
      dot.setAttribute('data-dot', String(i));
      dot.setAttribute('aria-label', 'Image ' + (i + 1) + ' of ' + n);
      modalDots.appendChild(dot);
    }
    activeTrack.scrollLeft = 0;
    bindGallery(activeTrack);
    updateGalleryUI();
  }

  document.getElementById('modal-prev') && document.getElementById('modal-prev').addEventListener('click', function () { stepImage(-1); });
  document.getElementById('modal-next') && document.getElementById('modal-next').addEventListener('click', function () { stepImage(1); });
  modalDots && modalDots.addEventListener('click', function (e) {
    var dot = e.target.closest('[data-dot]');
    if (dot) goToImage(parseInt(dot.getAttribute('data-dot'), 10));
  });

  function openModal(card) {
    if (!modal || !card) return;
    try { currentProduct = JSON.parse(card.dataset.product); } catch (e) { return; }
    currentSize = '';
    qty = 1;

    // Reuse the card's rendered media (all uploaded images or SVG artwork).
    var source = card.querySelector('.media-normal');
    if (modalMediaStage) modalMediaStage.innerHTML = '';
    if (source) {
      var clone = source.cloneNode(true);
      clone.classList.remove('media-layer', 'media-normal');
      modalMediaStage.appendChild(clone);
    }
    renderGallery(modalMediaStage && modalMediaStage.querySelector('.product-media-track'));

    modalName.textContent = currentProduct.name;
    modalSku.textContent = 'SKU // ' + currentProduct.sku + (currentProduct.badge ? ' · ' + currentProduct.badge : '');
    modalDesc.textContent = currentProduct.description || '';
    modalPrice.textContent = money(currentProduct.price);
    modalSpecs.innerHTML = '';
    [currentProduct.material, currentProduct.fit].forEach(function (s) {
      if (s) { var el = document.createElement('span'); el.textContent = s; modalSpecs.appendChild(el); }
    });

    modalSizes.innerHTML = '';
    (currentProduct.sizes || []).forEach(function (size) {
      var soldOut = (currentProduct.sold_out || []).indexOf(size) !== -1;
      var pill = document.createElement('button');
      pill.type = 'button';
      pill.className = 'size-pill' + (soldOut ? ' sold-out' : '');
      pill.textContent = size;
      if (!soldOut) {
        pill.addEventListener('click', function () {
          Array.prototype.forEach.call(modalSizes.children, function (c) { c.classList.remove('selected'); });
          pill.classList.add('selected');
          currentSize = size;
        });
      } else {
        pill.disabled = true;
      }
      modalSizes.appendChild(pill);
    });
    // Auto-select first available size.
    var firstAvailable = Array.prototype.find.call(modalSizes.children, function (c) { return !c.classList.contains('sold-out'); });
    if (firstAvailable) { firstAvailable.classList.add('selected'); currentSize = firstAvailable.textContent; }

    qtyValue.textContent = '1';
    modal.hidden = false;
    document.body.classList.add('modal-open');
  }

  cards.forEach(function (card) {
    var addProduct = card.querySelector('.add-product');
    if (addProduct) addProduct.addEventListener('click', function () { openModal(card); });
  });
  modal && modal.querySelectorAll('[data-modal-close]').forEach(function (el) {
    el.addEventListener('click', closeModal);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
  document.getElementById('qty-minus') && document.getElementById('qty-minus').addEventListener('click', function () {
    qty = Math.max(1, qty - 1); qtyValue.textContent = qty;
  });
  document.getElementById('qty-plus') && document.getElementById('qty-plus').addEventListener('click', function () {
    qty = Math.min(20, qty + 1); qtyValue.textContent = qty;
  });
  document.getElementById('modal-add') && document.getElementById('modal-add').addEventListener('click', function () {
    if (!currentProduct) return;
    if (!currentSize) { alert('Please select an available size.'); return; }
    addToCart(currentProduct.id, currentSize, qty, this);
    closeModal();
  });

  /* ---------------- Cart drawer ---------------- */
  var drawer = document.getElementById('cart-drawer');
  var overlay = document.getElementById('drawer-overlay');
  var cartItemsEl = document.getElementById('cart-items');
  var cartEmpty = document.getElementById('cart-empty');
  var cartSubtotal = document.getElementById('cart-subtotal');
  var bagCount = document.getElementById('bag-count');
  var drawerCount = document.getElementById('drawer-count');
  var shippingFill = document.getElementById('shipping-fill');
  var shippingMsg = document.getElementById('shipping-message');
  var shippingRemaining = document.getElementById('shipping-remaining');
  var cart = [];

  function openDrawer() {
    if (!drawer) return;
    drawer.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    overlay.hidden = false;
    requestAnimationFrame(function () { overlay.classList.add('show'); });
    document.body.classList.add('drawer-open');
  }
  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
    overlay.classList.remove('show');
    setTimeout(function () { overlay.hidden = true; }, 300);
    document.body.classList.remove('drawer-open');
  }

  document.getElementById('bag-btn') && document.getElementById('bag-btn').addEventListener('click', openDrawer);
  document.getElementById('drawer-close') && document.getElementById('drawer-close').addEventListener('click', closeDrawer);
  overlay && overlay.addEventListener('click', closeDrawer);
  document.getElementById('empty-shop-link') && document.getElementById('empty-shop-link').addEventListener('click', function (e) {
    e.preventDefault(); closeDrawer(); document.getElementById('catalog').scrollIntoView({ behavior: 'smooth' });
  });

  function renderCart() {
    if (!cartItemsEl) return;
    cartItemsEl.innerHTML = '';
    var subtotal = 0;
    var units = 0;

    cart.forEach(function (item) {
      subtotal += Number(item.price) * Number(item.qty);
      units += Number(item.qty);
      var el = document.createElement('div');
      el.className = 'cart-item';
      var media = item.image
        ? '<img src="' + item.image + '" alt="">'
        : '<span style="font-family:monospace;font-size:10px;color:#52525B;text-align:center;padding:6px">' + (item.sku || 'NNR') + '</span>';
      el.innerHTML =
        '<div class="cart-item-media">' + media + '</div>' +
        '<div class="cart-item-info">' +
          '<button class="cart-item-remove" type="button" data-id="' + item.key + '">REMOVE</button>' +
          '<div class="cart-item-title">' + item.name + '</div>' +
          '<div class="cart-item-meta">SIZE ' + item.size + ' // SKU ' + item.sku + '</div>' +
          '<div class="cart-item-bottom">' +
            '<div class="cart-qty">' +
              '<button type="button" data-act="dec" data-id="' + item.key + '">&minus;</button>' +
              '<span>' + item.qty + '</span>' +
              '<button type="button" data-act="inc" data-id="' + item.key + '">+</button>' +
            '</div>' +
            '<span class="cart-item-price">' + money(Number(item.price) * Number(item.qty)) + '</span>' +
          '</div>' +
        '</div>';
      cartItemsEl.appendChild(el);
    });

    if (bagCount) bagCount.textContent = '[' + units + ']';
    if (drawerCount) drawerCount.textContent = '[' + units + ']';
    if (cartSubtotal) cartSubtotal.textContent = money(subtotal);
    if (cartEmpty) cartEmpty.style.display = cart.length ? 'none' : 'block';

    // Fixed J&T pickup zones: no cart-value threshold or free-shipping promise.
    if (shippingFill) shippingFill.style.width = '100%';
    if (shippingMsg) shippingMsg.textContent = 'FIXED J&T PICKUP SHIPPING';
    if (shippingRemaining) shippingRemaining.textContent = 'RM10+';
  }

  function loadCart() {
    api('cart_get', {}).then(function (res) {
      if (res.ok) { cart = res.cart || []; renderCart(); }
    }).catch(function () {});
  }

  function addToCart(id, size, qty, btn) {
    return busy(btn, api('cart_add', { id: id, size: size, qty: qty }), 'ADDING TO BAG…').then(function (res) {
      if (res.ok) { cart = res.cart || []; renderCart(); openDrawer(); }
      else alert(res.error || 'Could not add to bag.');
    });
  }

  // ADD PRODUCT opens quick view; bagging happens inside the modal.

  cartItemsEl && cartItemsEl.addEventListener('click', function (e) {
    var btn = e.target.closest('button');
    if (!btn) return;
    if (btn.classList.contains('cart-item-remove')) {
      busy(btn, api('cart_remove', { key: btn.dataset.id }), 'REMOVING ITEM…').then(function (res) { if (res.ok) { cart = res.cart; renderCart(); } });
    } else if (btn.dataset.act) {
      busy(btn, api('cart_update', { key: btn.dataset.id, act: btn.dataset.act }), 'UPDATING BAG…').then(function (res) { if (res.ok) { cart = res.cart; renderCart(); } });
    }
  });

  document.getElementById('checkout-btn') && document.getElementById('checkout-btn').addEventListener('click', function () {
    if (!cart.length) { alert('Your bag is empty.'); return; }
    closeDrawer();
    window.location.href = 'checkout.php';
  });

  /* ---------------- Drop alert signup ---------------- */
  var signup = document.getElementById('signup-form');
  if (signup) {
    signup.addEventListener('submit', function (e) {
      e.preventDefault();
      var input = document.getElementById('signup-email');
      var msg = document.getElementById('signup-msg');
      var value = (input.value || '').trim();
      if (value.length < 3) { msg.textContent = 'ENTER A VALID EMAIL OR PHONE NUMBER.'; return; }
      var submitBtn = signup.querySelector('button[type="submit"]');
      busy(submitBtn, api('subscribe', { contact: value }), 'SAVING YOUR SPOT…').then(function (res) {
        msg.textContent = res.ok ? 'YOU\'RE ON THE LIST. SEE YOU AT THE NEXT DROP.' : (res.error || 'SOMETHING WENT WRONG.');
        if (res.ok) input.value = '';
      }).catch(function () { msg.textContent = 'NETWORK ERROR — TRY AGAIN.'; });
    });
  }

  loadCart();
})();
