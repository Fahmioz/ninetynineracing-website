/* ============================================================
   NINETYNINERACING — On-site EasyParcel checkout (hosted-form flow)
   ============================================================ */
(function () {
  'use strict';

  var CFG = window.CHECKOUT || { csrf: '', configured: false, subtotal: 0 };
  var SUBTOTAL = Number(CFG.subtotal) || 0;

  function money(amount) {
    return 'RM ' + Number(amount || 0).toFixed(2);
  }
  function api(action, fields) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('csrf_token', CFG.csrf);
    Object.keys(fields || {}).forEach(function (key) {
      fd.append(key, fields[key]);
    });
    return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  function showError(el, text) {
    if (!el) return;
    if (!text) { el.hidden = true; el.textContent = ''; return; }
    el.textContent = text;
    el.hidden = false;
  }
  function busy(btn, state) {
    if (!btn) return;
    btn.classList.toggle('is-loading', !!state);
    btn.disabled = !!state;
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------- Dismiss the confirmation when leaving the page ---------- */
  var confirmBack = document.getElementById('co-confirm-back-link');
  if (confirmBack) {
    confirmBack.addEventListener('click', function (e) {
      e.preventDefault();
      var fd = new FormData();
      fd.append('action', 'ep_clear_confirmation');
      fd.append('csrf_token', CFG.csrf || '');
      fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .catch(function () {})
        .then(function () { window.location.href = 'index.php'; });
    });
  }

  var form = document.getElementById('co-delivery-form');
  if (!form || !CFG.configured) return;

  var rateBtn = document.getElementById('co-rate-btn');
  var rateList = document.getElementById('co-rate-list');
  var placeholder = document.getElementById('co-rate-placeholder');
  var rateCount = document.getElementById('co-rate-count');
  var rateError = document.getElementById('co-rate-error');
  var formError = document.getElementById('co-form-error');
  var paymentError = document.getElementById('co-payment-error');
  var placeBtn = document.getElementById('co-place-btn');
  var shippingEl = document.getElementById('co-shipping');
  var totalEl = document.getElementById('co-total');
  var payTotalEl = document.getElementById('co-pay-total');
  var step2 = document.getElementById('co-step-2');
  var step3 = document.getElementById('co-step-3');
  var proofInput = document.getElementById('co-proof');
  var proofName = document.getElementById('co-proof-name');

  var selectedRate = null;
  var selectedPayment = '';
  var proofBase64 = '';

  function deliveryFields() {
    var fd = new FormData(form);
    var out = {};
    fd.forEach(function (value, key) { out[key] = String(value).trim(); });
    return out;
  }

  function validateDelivery(fields) {
    if (fields.receiver_name.length < 2) return 'ENTER THE RECIPIENT NAME.';
    if (!/^[0-9]{7,14}$/.test(String(fields.receiver_phone || '').replace(/[^0-9]/g, ''))) return 'ENTER A VALID PHONE NUMBER.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fields.receiver_email)) return 'ENTER A VALID EMAIL ADDRESS.';
    if (fields.receiver_addr1.length < 3) return 'ENTER THE STREET ADDRESS.';
    if (fields.receiver_city.length < 2) return 'ENTER THE CITY / TOWN.';
    if (!fields.receiver_state) return 'SELECT THE STATE.';
    if (!/^[0-9]{4,5}$/.test(fields.receiver_postcode)) return 'ENTER A VALID MALAYSIAN POSTCODE.';
    return '';
  }

  function updateSummary(price) {
    var shipping = price === null ? null : price;
    if (shippingEl) shippingEl.textContent = shipping === null ? '—' : money(shipping);
    if (totalEl) totalEl.textContent = money(SUBTOTAL + (shipping || 0));
    if (payTotalEl) payTotalEl.textContent = money(SUBTOTAL + (shipping || 0));
  }

  function refreshPlaceButton() {
    if (!placeBtn) return;
    var hasProof = !!proofBase64;
    placeBtn.disabled = !(selectedRate && selectedPayment && hasProof);
    if (hasProof && selectedPayment && selectedRate) {
      if (step3) step3.classList.add('is-active');
    }
  }

  /* ---------- Step 1: fetch live rates ---------- */
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var fields = deliveryFields();
    var problem = validateDelivery(fields);
    if (problem) { showError(formError, problem); return; }

    showError(formError, '');
    showError(rateError, '');
    if (placeholder) placeholder.textContent = 'CONTACTING EASYPARCEL FOR LIVE RATES…';
    busy(rateBtn, true);

    api('ep_rates', fields).then(function (res) {
      busy(rateBtn, false);
      if (!res.ok) {
        showError(rateError, (res.detail ? res.detail + ' — ' : '') + (res.error || 'COULD NOT LOAD RATES.'));
        if (placeholder) placeholder.textContent = 'NO RATES LOADED. CHECK THE DELIVERY DETAILS AND TRY AGAIN.';
        return;
      }

      var rates = res.rates || [];
      selectedRate = null;
      refreshPlaceButton();
      updateSummary(null);
      if (rateCount) rateCount.textContent = rates.length + ' SERVICE' + (rates.length === 1 ? '' : 'S') + ' AVAILABLE';
      if (!rates.length) {
        if (placeholder) placeholder.textContent = 'NO COURIER SERVICE COVERS THIS ROUTE. TRY A DIFFERENT POSTCODE.';
        if (rateList) { rateList.hidden = true; rateList.innerHTML = ''; }
        return;
      }

      if (placeholder) placeholder.hidden = true;
      rateList.innerHTML = rates.map(function (rate, i) {
        var label = [rate.courier, rate.service].filter(Boolean).join(' — ') || 'EASYPARCEL SERVICE';
        var meta = (rate.detail || 'STANDARD PARCEL').toUpperCase();
        return '' +
          '<label class="co-rate" data-index="' + i + '">' +
            '<input type="radio" name="service_id" value="' + esc(rate.service_id) + '">' +
            '<span class="co-rate-mark" aria-hidden="true">&#10003;</span>' +
            (rate.logo ? '<img class="co-rate-logo" src="' + esc(rate.logo) + '" alt="">' : '') +
            '<span class="co-rate-body">' +
              '<strong>' + esc(label) + '</strong>' +
              '<span>' + esc(meta) + '</span>' +
            '</span>' +
            '<span class="co-rate-price">' + esc(money(rate.price)) + '<small>PER PARCEL</small></span>' +
          '</label>';
      }).join('');
      rateList.hidden = false;
      if (step2) step2.classList.add('is-active');

      rateList.querySelectorAll('.co-rate').forEach(function (row) {
        row.addEventListener('click', function () {
          rateList.querySelectorAll('.co-rate').forEach(function (r) { r.classList.remove('is-selected'); });
          row.classList.add('is-selected');
          row.querySelector('input').checked = true;
          selectedRate = rates[Number(row.dataset.index)];
          updateSummary(selectedRate.price);
          refreshPlaceButton();
        });
      });
    }).catch(function () {
      busy(rateBtn, false);
      showError(rateError, 'NETWORK ERROR — CHECK YOUR CONNECTION AND TRY AGAIN.');
    });
  });

  /* ---------- Step 3: QR method + receipt ---------- */
  document.querySelectorAll('input[name="payment_method"]').forEach(function (input) {
    input.addEventListener('change', function () {
      document.querySelectorAll('.co-qr-card').forEach(function (card) { card.classList.remove('is-selected'); });
      if (input.checked) {
        selectedPayment = input.value;
        input.closest('.co-qr-card').classList.add('is-selected');
        showError(paymentError, '');
      }
      refreshPlaceButton();
    });
  });

  /* ---------- QR lightbox: tap a card to enlarge for scanning ---------- */
  var lightbox = document.getElementById('co-qr-lightbox');
  var lightboxImg = document.getElementById('co-qr-lightbox-img');
  var lightboxTitle = document.getElementById('co-qr-lightbox-title');

  function openQr(img) {
    if (!lightbox || !img || !img.dataset.qrSrc) return;
    if (lightboxImg) lightboxImg.src = img.dataset.qrSrc;
    if (lightboxTitle) lightboxTitle.textContent = img.dataset.qrLabel || 'QR CODE';
    lightbox.hidden = false;
    document.body.style.overflow = 'hidden';
    var closeBtn = lightbox.querySelector('.co-qr-lightbox-close');
    if (closeBtn) closeBtn.focus();
  }
  function closeQr() {
    if (!lightbox || lightbox.hidden) return;
    lightbox.hidden = true;
    if (lightboxImg) lightboxImg.src = '';
    document.body.style.overflow = '';
  }

  document.querySelectorAll('.co-qr-card').forEach(function (card) {
    card.addEventListener('click', function () {
      openQr(card.querySelector('img'));
    });
  });
  if (lightbox) {
    lightbox.querySelectorAll('[data-qr-close]').forEach(function (el) {
      el.addEventListener('click', closeQr);
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeQr();
  });

  if (proofInput) {
    proofInput.addEventListener('change', function () {
      var file = proofInput.files && proofInput.files[0];
      proofBase64 = '';
      if (proofName) proofName.textContent = 'NO FILE SELECTED';
      if (!file) { refreshPlaceButton(); return; }
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
        showError(paymentError, 'UPLOAD A JPG, PNG OR WEBP RECEIPT.');
        refreshPlaceButton();
        return;
      }
      if (file.size > 4 * 1024 * 1024) {
        showError(paymentError, 'RECEIPT MUST BE UNDER 4MB.');
        refreshPlaceButton();
        return;
      }
      var reader = new FileReader();
      reader.onload = function () {
        proofBase64 = String(reader.result || '');
        if (proofName) proofName.textContent = file.name.toUpperCase() + ' — READY';
        showError(paymentError, '');
        refreshPlaceButton();
      };
      reader.onerror = function () {
        showError(paymentError, 'COULD NOT READ THAT FILE.');
        refreshPlaceButton();
      };
      reader.readAsDataURL(file);
    });
  }

  /* ---------- Step 4: place order ---------- */
  if (placeBtn) {
    placeBtn.addEventListener('click', function () {
      if (!selectedRate) { showError(rateError, 'SELECT A COURIER SERVICE FIRST.'); return; }
      if (!selectedPayment) { showError(paymentError, 'SELECT TNG QR OR DUITNOW QR.'); return; }
      if (!proofBase64) { showError(paymentError, 'UPLOAD YOUR PAYMENT RECEIPT.'); return; }

      var fields = deliveryFields();
      var problem = validateDelivery(fields);
      if (problem) { showError(formError, problem); return; }

      fields.service_id = selectedRate.service_id;
      fields.payment_method = selectedPayment;
      fields.payment_proof_base64 = proofBase64;

      showError(rateError, '');
      showError(paymentError, '');
      busy(placeBtn, true);
      placeBtn.firstChild.textContent = 'BOOKING YOUR PARCEL… ';

      api('ep_place_order', fields).then(function (res) {
        if (res.ok) { window.location.reload(); return; }
        busy(placeBtn, false);
        placeBtn.firstChild.textContent = 'PLACE ORDER ';
        var message = (res.detail ? res.detail + ' — ' : '') + (res.error || 'ORDER FAILED.');
        showError(paymentError, message + ' YOUR BAG IS INTACT.');
        showError(rateError, '');
      }).catch(function () {
        busy(placeBtn, false);
        placeBtn.firstChild.textContent = 'PLACE ORDER ';
        showError(rateError, 'NETWORK ERROR — YOUR BAG IS STILL INTACT. TRY AGAIN.');
      });
    });
  }
})();
