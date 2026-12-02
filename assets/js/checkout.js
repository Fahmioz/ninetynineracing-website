/* ============================================================
   NINETYNINERACING — fixed-rate J&T pickup checkout
   ============================================================ */
(function () {
  'use strict';

  var CFG = window.CHECKOUT || { csrf: '', configured: false, subtotal: 0, zones: {}, defaultZone: 'peninsular' };
  var SUBTOTAL = Number(CFG.subtotal) || 0;
  var ZONES = CFG.zones || {};
  var CUR = CFG.currency || { code: 'MYR', prefix: 'RM ', rate: 1, decimals: 2 };
  var FOREIGN = CUR.code && CUR.code !== 'MYR';

  function money(amount) {
    var decimals = Number(CUR.decimals);
    if (isNaN(decimals)) decimals = 2;
    var value = Number(amount || 0) * (Number(CUR.rate) || 1);
    return String(CUR.prefix || 'RM ') + value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
  }
  function baseMoney(amount) {
    return 'RM ' + Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function api(action, fields) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('csrf_token', CFG.csrf);
    Object.keys(fields || {}).forEach(function (key) {
      fd.append(key, fields[key]);
    });
    return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) {
        return r.json().catch(function () { return { ok: false, error: 'INVALID_RESPONSE', status: r.status }; });
      })
      .catch(function () { return { ok: false, error: 'NETWORK_ERROR' }; });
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
  function errorText(code) {
    var map = {
      INVALID_NAME: 'ENTER THE RECIPIENT NAME.',
      INVALID_PHONE: 'ENTER A VALID PHONE NUMBER.',
      INVALID_EMAIL: 'ENTER A VALID EMAIL ADDRESS.',
      INVALID_ADDRESS: 'ENTER THE STREET ADDRESS.',
      INVALID_CITY: 'ENTER THE CITY / TOWN.',
      INVALID_STATE: 'ENTER THE STATE / REGION.',
      INVALID_COUNTRY: 'SELECT A COUNTRY.',
      INVALID_COUNTRY_NAME: 'TYPE THE COUNTRY NAME.',
      INVALID_POSTCODE: 'ENTER A VALID POSTCODE.',
      INVALID_SHIPPING_ZONE: 'SELECT A SHIPPING ZONE.',
      INVALID_PAYMENT_METHOD: 'SELECT TNG QR OR DUITNOW QR.',
      NO_PROOF: 'UPLOAD YOUR PAYMENT RECEIPT.',
      INVALID_PROOF: 'UPLOAD A JPG, PNG OR WEBP RECEIPT.',
      PROOF_TOO_LARGE: 'RECEIPT MUST BE UNDER 4MB.',
      ORDER_SAVE_FAILED: 'COULD NOT SAVE THE ORDER. TRY AGAIN.',
      CHECKOUT_DISABLED: 'CHECKOUT IS TEMPORARILY DISABLED.',
      NETWORK_ERROR: 'NETWORK ERROR. YOUR BAG IS STILL INTACT. TRY AGAIN.',
      INVALID_RESPONSE: 'UNEXPECTED RESPONSE FROM THE SERVER. YOUR BAG IS STILL INTACT.',
      EMPTY_CART: 'YOUR BAG IS EMPTY. ADD AN ITEM AND TRY AGAIN.',
      EMPTY_CART_AFTER_SAVE: 'ORDER MAY BE SAVED. RELOAD BEFORE TRYING AGAIN.'
    };
    return map[code] || code || 'SOMETHING WENT WRONG. TRY AGAIN.';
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

  var zoneList = document.getElementById('co-rate-list');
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
  var countryInput = document.getElementById('co-country');
  var stateInput = document.getElementById('co-state');
  var phoneCountryInput = document.getElementById('co-phone-country');
  var COUNTRY_STATES = CFG.countryStates || {};

  var selectedZone = null;
  var selectedPayment = '';
  var proofBase64 = '';

  function zoneById(id) {
    return ZONES[id] || null;
  }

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
    var stateValue = fields.receiver_state === 'OTHER' ? (fields.receiver_state_other || '') : fields.receiver_state;
    if (stateValue.length < 2) return 'ENTER THE STATE / REGION.';
    if (fields.receiver_country === 'OTHER' && (fields.receiver_country_other || '').length < 2) {
      return 'TYPE THE COUNTRY NAME.';
    }
    if (fields.receiver_country === 'MY') {
      if (!/^[0-9]{4,5}$/.test(fields.receiver_postcode)) return 'ENTER A VALID MALAYSIAN POSTCODE.';
    } else if (!/^[A-Za-z0-9][A-Za-z0-9 -]{2,15}$/.test(fields.receiver_postcode)) {
      return 'ENTER A VALID POSTCODE.';
    }
    return '';
  }

  var subtotalEl = document.getElementById('co-subtotal');
  var totalBaseEl = document.getElementById('co-total-base');
  var payTotalAltEl = document.getElementById('co-pay-total-alt');
  function updateSummary(price) {
    var shipping = Number(price) || 0;
    var total = SUBTOTAL + shipping;
    if (subtotalEl) subtotalEl.textContent = money(SUBTOTAL);
    if (shippingEl) shippingEl.textContent = money(shipping);
    if (totalEl) totalEl.textContent = money(total);
    if (payTotalEl) payTotalEl.textContent = baseMoney(total); // real payable MYR amount
    if (totalBaseEl) { totalBaseEl.textContent = 'SETTLED IN MYR · ' + baseMoney(total); totalBaseEl.hidden = !FOREIGN; }
    if (payTotalAltEl) { payTotalAltEl.textContent = '≈ ' + money(total); payTotalAltEl.hidden = !FOREIGN; }
  }

  function refreshPlaceButton() {
    if (!placeBtn) return;
    var hasProof = !!proofBase64;
    placeBtn.disabled = !(selectedZone && selectedPayment && hasProof);
    if (hasProof && selectedPayment && selectedZone && step3) {
      step3.classList.add('is-active');
    }
  }

  /* ---------- Shipping zone selection ---------- */
  function selectZone(id, scroll) {
    var zone = zoneById(id);
    if (!zone || !zoneList) return;
    var input = zoneList.querySelector('input[name="shipping_zone"][value="' + id + '"]');
    if (!input) return;
    zoneList.querySelectorAll('.co-zone').forEach(function (row) {
      row.classList.toggle('is-selected', row.dataset.zone === id);
    });
    input.checked = true;
    selectedZone = zone;
    updateSummary(zone.price);
    refreshPlaceButton();
    if (step2) step2.classList.add('is-active');
    if (scroll) {
      var card = document.getElementById('co-shipping-card');
      if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  if (zoneList) {
    zoneList.querySelectorAll('.co-zone').forEach(function (row) {
      row.addEventListener('click', function () {
        selectZone(row.dataset.zone);
      });
    });
  }

  /* Populate states/provinces for the selected country. */
  function updateStateOptions() {
    if (!stateInput) return;
    var country = countryInput ? countryInput.value : 'MY';
    var states = COUNTRY_STATES[country] || [];
    var previous = stateInput.value;
    stateInput.innerHTML = '<option value="">SELECT STATE / REGION</option>';
    states.forEach(function (st) {
      var opt = document.createElement('option');
      opt.value = st.name || '';
      opt.textContent = st.name + (st.code ? ' (' + st.code + ')' : '');
      stateInput.appendChild(opt);
    });
    if (country === 'SG') {
      var sg = document.createElement('option'); sg.value = 'Singapore'; sg.textContent = 'Singapore'; stateInput.appendChild(sg);
    }
    if (states.length === 0 && country !== 'SG') {
      // No subdivisions known; allow OTHER / NOT LISTED manual.
    }
    var other = document.createElement('option'); other.value = 'OTHER'; other.textContent = 'OTHER / NOT LISTED'; stateInput.appendChild(other);
    if (previous) stateInput.value = previous;
    toggleStateOther();
  }
  function toggleStateOther() {
    var field = document.getElementById('co-state-other-field');
    var input = document.getElementById('co-state-other');
    var show = stateInput && stateInput.value === 'OTHER';
    if (field) field.hidden = !show;
    if (input) { input.required = show; if (show) input.focus(); }
  }
  /* Auto-match the zone when the address clearly points to another region. */
  function syncZoneFromAddress() {
    var country = countryInput ? countryInput.value : 'MY';
    if (country === 'SG' || country === 'BN') {
      selectZone('singapore_brunei');
      return;
    }
    if (country !== 'MY') { // any other country -> overseas zone
      selectZone('overseas');
      return;
    }
    var state = stateInput ? String(stateInput.value || '').trim().toLowerCase() : '';
    if (state === 'sabah' || state === 'sarawak' || state === 'labuan') {
      selectZone('east_malaysia');
      return;
    }
    if (selectedZone && selectedZone.id !== 'peninsular') {
      selectZone('peninsular');
    }
  }
  function toggleCountryOther() {
    var field = document.getElementById('co-country-other-field');
    var input = document.getElementById('co-country-other');
    var show = countryInput && countryInput.value === 'OTHER';
    if (field) field.hidden = !show;
    if (input) { input.required = show; if (show) input.focus(); }
  }
  function togglePhoneCountry() {
    // Default phone dial country to delivery country; customer can still override.
    if (!phoneCountryInput || !countryInput) return;
    var country = countryInput.value;
    if (country && country !== 'OTHER') {
      for (var i = 0; i < phoneCountryInput.options.length; i++) {
        if (phoneCountryInput.options[i].value === country) { phoneCountryInput.value = country; break; }
      }
    }
  }
  if (countryInput) {
    countryInput.addEventListener('change', updateStateOptions);
    countryInput.addEventListener('change', syncZoneFromAddress);
    countryInput.addEventListener('change', toggleCountryOther);
    countryInput.addEventListener('change', togglePhoneCountry);
  }
  if (stateInput) {
    stateInput.addEventListener('change', syncZoneFromAddress);
    stateInput.addEventListener('change', toggleStateOther);
    stateInput.addEventListener('blur', syncZoneFromAddress);
  }

  /* Enter inside a field should not reload the page. */
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var fields = deliveryFields();
    var problem = validateDelivery(fields);
    if (problem) {
      showError(formError, problem);
      return;
    }
    showError(formError, '');
    var card = document.getElementById('co-shipping-card');
    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });

  /* ---------- QR method + receipt ---------- */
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

  /* ---------- Save order for payment review (no AWB) ---------- */
  function recaptchaToken() {
    var key = CFG.recaptchaSiteKey || '';
    return new Promise(function (resolve) {
      if (!key || typeof grecaptcha === 'undefined' || !grecaptcha.execute) { resolve(''); return; }
      try {
        grecaptcha.ready(function () {
          grecaptcha.execute(key, { action: 'submit_quickform_order' })
            .then(function (token) { resolve(token || ''); })
            .catch(function () { resolve(''); });
        });
      } catch (e) { resolve(''); }
    });
  }
  if (placeBtn) {
    placeBtn.addEventListener('click', function () {
      if (!selectedZone) { showError(rateError, 'SELECT A SHIPPING ZONE FIRST.'); return; }
      if (!selectedPayment) { showError(paymentError, 'SELECT TNG QR OR DUITNOW QR.'); return; }
      if (!proofBase64) { showError(paymentError, 'UPLOAD YOUR PAYMENT RECEIPT.'); return; }

      var fields = deliveryFields();
      var problem = validateDelivery(fields);
      if (problem) {
        showError(formError, problem);
        var formCard = document.getElementById('co-delivery-form');
        if (formCard) formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }

      fields.shipping_zone = selectedZone.id;
      fields.payment_method = selectedPayment;
      fields.payment_proof_base64 = proofBase64;

      showError(rateError, '');
      showError(paymentError, '');
      busy(placeBtn, true);
      placeBtn.firstChild.textContent = 'VERIFYING… ';

      recaptchaToken().then(function (token) {
        if (!token) {
          busy(placeBtn, false);
          placeBtn.firstChild.textContent = 'PLACE ORDER ';
          showError(paymentError, 'RECAPTCHA VERIFICATION FAILED. CHECK CONNECTION AND TRY AGAIN.');
          return null;
        }
        fields.recaptcha_token = token;
        placeBtn.firstChild.textContent = 'BOOKING WITH EASYPARCEL… ';
        return api('ep_place_order', fields);
      }).then(function (res) {
        if (res === null) return;
        if (res.ok) { window.location.reload(); return; }
        busy(placeBtn, false);
        placeBtn.firstChild.textContent = 'PLACE ORDER ';
        var message = errorText(res.error);
        if (res.detail) message += ' — ' + res.detail;
        showError(paymentError, message + ' YOUR BAG IS INTACT.');
        showError(rateError, '');
      }).catch(function () {
        busy(placeBtn, false);
        placeBtn.firstChild.textContent = 'PLACE ORDER ';
        showError(rateError, 'NETWORK ERROR — YOUR BAG IS STILL INTACT. TRY AGAIN.');
      });
    });
  }

  /* Initial state: Peninsular Malaysia, RM10. */
  selectZone(CFG.defaultZone || 'peninsular');
  updateStateOptions();
  toggleCountryOther();
  toggleStateOther();
  togglePhoneCountry();
})();
