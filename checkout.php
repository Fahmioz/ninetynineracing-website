<?php
/**
 * NINETYNINERACING - Themed fixed-rate J&T pickup checkout with payment review.
 *
 * Sender + receiver details, four fixed J&T pickup zones, TNG / DuitNow QR
 * payment with receipt upload, then the store's own success message. Every
 * order is booked in EasyParcel at checkout and saved locally so the admin can
 * crosscheck the uploaded payment receipt against the EasyParcel booking.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/easyparcel.php';

no_store_headers();

$store = read_store();
nnr_currency_boot($store);
$currency = nnr_currency_client_config($store);
$isForeignCurrency = $currency['code'] !== 'MYR';
$ep = ep_settings($store);
$csrf = csrf_token();
$cart = array_values($_SESSION['cart'] ?? []);
$confirmation = $_SESSION['ep_last_order'] ?? null;

if (empty($cart) && empty($confirmation)) {
    header('Location: index.php');
    exit;
}

$subtotal = 0.0;
$units = 0;
foreach ($cart as $item) {
    $subtotal += (float)($item['price'] ?? 0) * (int)($item['qty'] ?? 0);
    $units += (int)($item['qty'] ?? 0);
}
$subtotal = round($subtotal, 2);

$accent = $store['theme']['accent_color'] ?? '#E10600';
$contrast = compute_contrast($accent);
$intensity = $store['theme']['scroll_intensity'] ?? 'full';
$lerp = (float)($store['theme']['scroll_lerp'] ?? 0.1);
$sender = $ep['sender'];
$form = ep_quickform_config($ep);
$formName = (string)($form['name'] ?? 'NINETYNINE RACING');
$formLogo = ep_safe_image((string)($form['logo'] ?? ''));
$tngQr = ep_safe_image((string)($form['tng_qr'] ?? ''));
$duitnowQr = ep_safe_image((string)($form['duitnow_qr'] ?? ''));
$successMessage = (string)($form['success_message'] ?? 'Thank you for shopping with us!');

$zones = ep_shipping_zones($ep);
$defaultZoneId = 'peninsular';
$defaultZone = $zones[$defaultZoneId] ?? reset($zones);
$defaultShipping = (float)($defaultZone['price'] ?? 0);
$paymentTotal = round($subtotal + $defaultShipping, 2);

// No OAuth call is made at checkout any more: the page only needs the
// payment QR images (or the form fallbacks) to take a receipt.
$configured = !empty($ep['enabled']) && ($tngQr !== '' || $duitnowQr !== '');

function ep_money(float $amount): string
{
    return nnr_base_money($amount);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#080808">
  <meta name="robots" content="noindex, nofollow">
  <meta name="description" content="NINETYNINERACING - secure checkout with fixed J&amp;T pickup zone rates, QR payment, and admin-verified payment receipts.">
  <title>CHECKOUT // NINETYNINERACING</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800;900&family=Barlow:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root {
      --bg-primary: #080808;
      --bg-elevated: #111111;
      --bg-surface-hover: #1A1A1A;
      --border-subtle: #222222;
      --border-strong: #383838;
      --text-primary: #F5F5F5;
      --text-secondary: #A1A1AA;
      --text-muted: #52525B;
      --accent-color: <?= e($accent) ?>;
      --accent-contrast: <?= e($contrast) ?>;
      --font-display: 'Barlow Condensed', 'Arial Narrow', sans-serif;
      --font-body: 'Barlow', sans-serif;
      --font-mono: 'IBM Plex Mono', monospace;
    }
  </style>
  <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('assets/css/checkout.css') ?>">
</head>
<body class="checkout-body" data-scroll-intensity="<?= e($intensity) ?>" data-scroll-lerp="<?= e($lerp) ?>">

  <!-- ===== Themed checkout header ===== -->
  <header class="co-header">
    <div class="co-header-inner">
      <a href="index.php" class="co-brand" aria-label="Back to NINETYNINERACING storefront">
        <span class="co-brand-top">NINETYNINE</span>
        <span class="co-brand-bottom">racing</span>
      </a>
      <div class="co-header-status">
        <span class="co-status-dot" aria-hidden="true"></span>
        <span>SECURE CHECKOUT</span>
      </div>
      <?= nnr_currency_select_html('co-currency', $store) ?>
      <a href="index.php" class="co-back-link">&#8592; BACK TO STORE</a>
    </div>
    <div class="co-progress-line" aria-hidden="true"></div>
  </header>

  <main class="co-main">
    <!-- ===== Store identity, copied from the live EasyParcel form ===== -->
    <div class="co-store-bar">
      <?php if ($formLogo !== ''): ?>
        <img src="<?= e($formLogo) ?>" alt="<?= e($formName) ?>">
      <?php endif; ?>
      <div>
        <span class="section-kicker">// SECURE ORDER DESK</span>
        <strong><?= e($formName) ?></strong>
      </div>
    </div>

    <div class="co-heading">
      <h1>SECURE YOUR <em>DROP.</em></h1>
      <p>Choose your destination zone, pay by QR, and upload your receipt. Your order is booked with J&amp;T via EasyParcel at checkout and saved here so our team can crosscheck your payment receipt.</p>
    </div>

    <?php if (empty($cart) && is_array($confirmation)): ?>
      <!-- ===== Confirmation: EasyParcel booking + payment crosscheck ===== -->
      <?php
        $statusKey = (string)($confirmation['status'] ?? 'AWAITING_PAYMENT_REVIEW');
        $statusLabel = ep_order_statuses()[$statusKey] ?? 'AWAITING PAYMENT REVIEW';
        $awbStatus = (string)($confirmation['awb_status'] ?? '');
        $parcelNumber = trim((string)($confirmation['parcel_number'] ?? ''));
        $trackingUrl = trim((string)($confirmation['tracking_url'] ?? ''));
        if ($trackingUrl === '' && $parcelNumber !== '') {
            $trackingUrl = 'https://www.easyparcel.my/?ac=EPCheckParcel&parcel=' . rawurlencode($parcelNumber);
        }
        $awbUrl = trim((string)($confirmation['awb_url'] ?? ''));
        $orderNumber = trim((string)($confirmation['order_number'] ?? ''));
        $receiverInfo = is_array($confirmation['receiver'] ?? null) ? $confirmation['receiver'] : [];
        $destination = implode(', ', array_filter([
            trim((string)($receiverInfo['address_1'] ?? '')),
            trim((string)($receiverInfo['address_2'] ?? '')),
            trim((string)($receiverInfo['city'] ?? '')),
            trim((string)($receiverInfo['state'] ?? '')),
            trim((string)($receiverInfo['postcode'] ?? '')),
            trim((string)($confirmation['country_name'] ?? ($receiverInfo['country_code'] ?? ''))),
        ], static fn($v) => $v !== ''));
        $booked = $awbStatus === 'BOOKED';
      ?>
      <section class="co-confirm" aria-labelledby="co-confirm-title">
        <div class="co-confirm-mark" aria-hidden="true">&#10003;</div>
        <span class="section-kicker">// ORDER RECEIVED + RECEIPT RECEIVED</span>
        <h2 id="co-confirm-title">ORDER <em>RECEIVED.</em></h2>
        <p class="co-confirm-lead"><?= nl2br(e($successMessage)) ?></p>
        <p class="co-confirm-note">
          <?php if ($booked): ?>
            YOUR J&amp;T AWB IS CREATED AND SAVED IN EASYPARCEL. YOUR PAYMENT RECEIPT IS NOW WITH OUR TEAM FOR VERIFICATION — WE SEND TRACKING BY EMAIL AFTER PAYMENT IS CONFIRMED.
          <?php else: ?>
            YOUR ORDER AND PAYMENT RECEIPT ARE SAVED. THE ORDER IS SENT TO EASYPARCEL FOR ADMIN REVIEW — NO AWB IS PRINTED YET.
          <?php endif; ?>
        </p>

        <div class="co-confirm-grid">
          <div class="co-confirm-cell co-span-cell"><span>ORDER REFERENCE</span><strong><?= e($confirmation['reference'] ?? '') ?></strong></div>
          <div class="co-confirm-cell"><span>STATUS</span><strong class="co-status-pending"><?= e($statusLabel) ?></strong></div>
          <div class="co-confirm-cell"><span>EASYPARCEL ORDER</span><strong><?= e($orderNumber !== '' ? $orderNumber : 'PENDING') ?></strong></div>
          <div class="co-confirm-cell"><span>AWB / TRACKING</span><strong><?= e($parcelNumber !== '' ? $parcelNumber : 'PENDING') ?></strong></div>
          <div class="co-confirm-cell"><span>COURIER</span><strong><?= e($confirmation['courier'] ?: 'J&T PICKUP') ?></strong></div>
          <div class="co-confirm-cell"><span>SHIPPING ZONE</span><strong><?= e($confirmation['shipping_label'] ?? '—') ?></strong></div>
          <div class="co-confirm-cell"><span>SHIPPING PAID</span><strong><?= e(nnr_money((float)($confirmation['price'] ?? 0), null, $store)) ?><?= $isForeignCurrency ? ' <small class="co-money-base">' . e(ep_money((float)($confirmation['price'] ?? 0))) . '</small>' : '' ?></strong></div>
          <div class="co-confirm-cell"><span>ORDER TOTAL</span><strong><?= e(nnr_money((float)($confirmation['total'] ?? ((float)($confirmation['subtotal'] ?? 0) + (float)($confirmation['price'] ?? 0))), null, $store)) ?><?= $isForeignCurrency ? ' <small class="co-money-base">' . e(ep_money((float)($confirmation['total'] ?? ((float)($confirmation['subtotal'] ?? 0) + (float)($confirmation['price'] ?? 0))))) . ' · CHARGED IN MYR</small>' : '' ?></strong></div>
          <div class="co-confirm-cell"><span>PAID VIA</span><strong><?= e(strtoupper(str_replace('_', ' ', (string)($confirmation['payment_method'] ?? '')))) ?></strong></div>
          <div class="co-confirm-cell"><span>RECIPIENT</span><strong><?= e($confirmation['recipient'] ?? '—') ?></strong></div>
          <div class="co-confirm-cell co-span-cell"><span>DELIVERY ADDRESS</span><strong><?= e($destination !== '' ? $destination : '—') ?></strong></div>
        </div>

        <div class="co-confirm-actions">
          <?php if ($trackingUrl !== ''): ?>
            <a class="btn btn-accent" target="_blank" rel="noopener noreferrer" href="<?= e($trackingUrl) ?>">TRACK YOUR PARCEL <span>&#8599;</span></a>
          <?php endif; ?>
          <?php if ($awbUrl !== ''): ?>
            <a class="co-text-link" target="_blank" rel="noopener noreferrer" href="<?= e($awbUrl) ?>">DOWNLOAD AWB &#8599;</a>
          <?php endif; ?>
          <?php if (!empty($confirmation['proof'])): ?>
            <a class="co-text-link" target="_blank" rel="noopener noreferrer" href="<?= e($confirmation['proof']) ?>">VIEW PAYMENT RECEIPT &#8599;</a>
          <?php endif; ?>
          <a class="btn btn-ghost co-pdf-btn" href="api.php?action=ep_receipt_pdf" download>DOWNLOAD RECEIPT (PDF) &#8595;</a>
        </div>
        <a class="co-back-link co-confirm-back" id="co-confirm-back-link" href="index.php">&#8592; CONTINUE SHOPPING</a>
      </section>
    <?php else: ?>
      <div class="co-steps" aria-label="Checkout steps">
        <span class="co-step is-active"><i>01</i> DETAILS</span>
        <span class="co-step-line" aria-hidden="true"></span>
        <span class="co-step" id="co-step-2"><i>02</i> SHIPPING</span>
        <span class="co-step-line" aria-hidden="true"></span>
        <span class="co-step" id="co-step-3"><i>03</i> PAYMENT</span>
        <span class="co-step-line" aria-hidden="true"></span>
        <span class="co-step"><i>04</i> CONFIRM</span>
      </div>

      <div class="co-layout">
        <div class="co-primary">
          <?php if (!$configured): ?>
            <!-- ===== Setup notice ===== -->
            <section class="co-setup">
              <span class="section-kicker">// PAYMENT SETUP</span>
              <h2>PAYMENT QR <em>NOT READY.</em></h2>
              <p>Add your TNG or DuitNow QR images in the EasyParcel settings so customers can scan and upload a payment receipt. Shipping uses the fixed zone rates below.</p>
              <div class="co-setup-actions">
                <a class="btn btn-accent" href="admin.php">OPEN ADMIN SETTINGS <span>&#8599;</span></a>
                <?php if (!empty($ep['quickform_url'])): ?>
                  <a class="co-text-link" target="_blank" rel="noopener noreferrer" href="<?= e($ep['quickform_url']) ?>">OR USE THE HOSTED FORM &#8599;</a>
                <?php endif; ?>
              </div>
              <p class="co-hint">Only your own Ninetynine Racing form link is shown here.</p>
            </section>
          <?php else: ?>
            <!-- ===== Step 1: sender + receiver ===== -->
            <form class="co-form" id="co-delivery-form" novalidate>
              <datalist id="co-state-list"></datalist>
              <section class="co-card">
                <div class="co-card-head"><h2>01 // PARCEL DETAILS</h2><span>SENDER &amp; RECEIVER</span></div>
                <div class="co-sender-block">
                  <span class="co-mini-kicker">FROM / SENDER</span>
                  <strong><?= e($sender['name'] ?? 'NINETYNINERACING') ?></strong>
                  <span><?= e(trim(($sender['address_1'] ?? '') . ' ' . ($sender['address_2'] ?? ''))) ?: 'ADDRESS SET IN ADMIN' ?></span>
                  <span><?= e($sender['city'] ?? '') ?><?= !empty($sender['state']) ? ', ' . e($sender['state']) : '' ?> <?= e($sender['postcode'] ?? '') ?></span>
                </div>
                <div class="co-field-grid">
                  <label class="co-field co-span-2">RECIPIENT NAME
                    <input type="text" name="receiver_name" autocomplete="name" maxlength="100" placeholder="FULL NAME" required>
                  </label>
                  <label class="co-field">PHONE COUNTRY
                    <select name="receiver_phone_country_code" id="co-phone-country" autocomplete="tel-country-code" required>
                      <?php foreach (ep_phone_country_codes() as $phoneCode): ?>
                        <option value="<?= e($phoneCode['code']) ?>"<?= ($phoneCode['code'] ?? '') === 'MY' ? ' selected' : '' ?>><?= e(($phoneCode['dial'] ?? '') . ' ' . ($phoneCode['name'] ?? $phoneCode['code'])) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="co-field">PHONE NUMBER
                    <input type="tel" name="receiver_phone" autocomplete="tel-national" maxlength="24" placeholder="PHONE NUMBER" required>
                  </label>
                  <label class="co-field">EMAIL ADDRESS
                    <input type="email" name="receiver_email" autocomplete="email" maxlength="150" placeholder="YOU@EMAIL.COM" required>
                  </label>
                  <label class="co-field co-span-2">COMPANY <span class="co-optional">OPTIONAL</span>
                    <input type="text" name="receiver_company" autocomplete="organization" maxlength="60" placeholder="TEAM / COMPANY">
                  </label>
                  <label class="co-field co-span-2">ADDRESS LINE 1
                    <input type="text" name="receiver_addr1" autocomplete="address-line1" maxlength="150" placeholder="STREET ADDRESS" required>
                  </label>
                  <label class="co-field co-span-2">ADDRESS LINE 2 <span class="co-optional">OPTIONAL</span>
                    <input type="text" name="receiver_addr2" autocomplete="address-line2" maxlength="150" placeholder="UNIT, SUITE, BUILDING">
                  </label>
                  <label class="co-field">CITY / TOWN
                    <input type="text" name="receiver_city" autocomplete="address-level2" maxlength="80" placeholder="CITY" required>
                  </label>
                  <label class="co-field">STATE / REGION
                    <select name="receiver_state" id="co-state" autocomplete="address-level1" required>
                      <option value="">SELECT STATE / REGION</option>
                    </select>
                    <span class="co-field-hint">States/provinces update with country; choose OTHER / NOT LISTED for manual.</span>
                  </label>
                  <label class="co-field co-span-2" id="co-state-other-field" hidden>STATE / REGION NAME
                    <input type="text" name="receiver_state_other" id="co-state-other" autocomplete="address-level1" maxlength="60" placeholder="E.G. NEW YORK">
                    <span class="co-field-hint">Used when your state/province isn't listed.</span>
                  </label>
                  <label class="co-field">POSTCODE
                    <input type="text" name="receiver_postcode" autocomplete="postal-code" maxlength="12" placeholder="50000 / 10001 / SW1A 1AA" required>
                  </label>
                  <label class="co-field">COUNTRY
                    <select name="receiver_country" id="co-country" autocomplete="country" required>
                      <?php foreach (ep_countries() as $code => $name): ?>
                        <option value="<?= e($code) ?>"><?= e($name) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="co-field co-span-2" id="co-country-other-field" hidden>COUNTRY / REGION NAME
                    <input type="text" name="receiver_country_other" id="co-country-other" autocomplete="country-name" maxlength="80" placeholder="TYPE THE COUNTRY (E.G. UNITED STATES)">
                    <span class="co-field-hint">Used when your country isn't listed above.</span>
                  </label>
                </div>
                <p class="co-form-note">YOUR DETAILS ARE SAVED WITH THE ORDER. CHOOSE A SHIPPING ZONE BELOW, PAY BY QR, THEN UPLOAD YOUR RECEIPT.</p>
                <div class="co-error" id="co-form-error" role="alert" hidden></div>
              </section>
            </form>

            <!-- ===== Step 2: fixed J&T pickup shipping zone ===== -->
            <section class="co-card" id="co-shipping-card">
              <div class="co-card-head"><h2>02 // SHIPPING ZONE</h2><span>FIXED RATE · J&amp;T PICKUP</span></div>
              <p class="co-zone-note">PICK THE ZONE THAT MATCHES YOUR DELIVERY ADDRESS. THE COURIER IS ALWAYS J&amp;T PICKUP — NO LIVE RATE SHOPPING, NO SURPRISES.</p>
              <div class="co-rate-list co-zone-list" id="co-rate-list">
                <?php foreach ($zones as $zoneId => $zone): ?>
                  <?php
                    $isDefault = $zoneId === $defaultZoneId;
                    $basePrice = ep_money((float)$zone['price']);
                    $priceLabel = nnr_money((float)$zone['price'], null, $store);
                    $priceUnit = $isForeignCurrency ? 'FLAT RATE · ' . $basePrice : 'FLAT RATE';
                    if (!empty($zone['price_max'])) {
                        $priceUnit = 'BASE / UP TO ' . nnr_money((float)$zone['price_max'], null, $store);
                        if ($isForeignCurrency) {
                            $priceUnit .= ' · ' . $basePrice . ' / ' . ep_money((float)$zone['price_max']);
                        }
                    }
                  ?>
                  <label class="co-rate co-zone <?= $isDefault ? 'is-selected' : '' ?>" data-zone="<?= e($zoneId) ?>">
                    <input type="radio" name="shipping_zone" value="<?= e($zoneId) ?>" <?= $isDefault ? 'checked' : '' ?>>
                    <span class="co-rate-mark" aria-hidden="true">&#10003;</span>
                    <span class="co-rate-body">
                      <strong><?= e($zone['label']) ?></strong>
                      <span><?= e($zone['courier']) ?> &middot; <?= e($zone['note']) ?></span>
                    </span>
                    <span class="co-rate-price"><?= e($priceLabel) ?><small><?= e($priceUnit) ?></small></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <p class="co-zone-footnote">THE J&amp;T AWB IS CREATED IN EASYPARCEL AT CHECKOUT. WE ALSO SAVE YOUR ORDER HERE TO CROSSCHECK YOUR PAYMENT RECEIPT.</p>
              <div class="co-error" id="co-rate-error" role="alert" hidden></div>
            </section>

            <!-- ===== Step 3: QR payment (same options as the hosted form) ===== -->
            <section class="co-card" id="co-payment-card">
              <div class="co-card-head"><h2>03 // PAYMENT</h2><span>SCAN · PAY · UPLOAD RECEIPT</span></div>
              <div class="co-payment-intro">
                <p>Scan one of the QR codes below and pay the total shown in the order summary. Then upload your payment receipt to complete the order.</p>
                <div class="co-pay-total">
                  <span>AMOUNT TO PAY <em>(SETTLED IN MYR)</em></span>
                  <strong id="co-pay-total"><?= e(ep_money($paymentTotal)) ?></strong>
                  <small class="co-pay-total-alt" id="co-pay-total-alt"<?= $isForeignCurrency ? '' : ' hidden' ?>><?= e('≈ ' . nnr_money($paymentTotal, null, $store)) ?></small>
                </div>
              </div>
              <div class="co-qr-grid">
                <?php if ($tngQr !== ''): ?>
                  <label class="co-qr-card" title="Tap to enlarge the QR code">
                    <input type="radio" name="payment_method" value="tng_qr">
                    <img src="<?= e($tngQr) ?>" alt="Touch 'n Go QR code" loading="lazy"
                         data-qr-src="<?= e($tngQr) ?>" data-qr-label="TOUCH 'N GO QR">
                    <span>TOUCH 'N GO</span>
                    <small>TAP TO ENLARGE &#8599;</small>
                  </label>
                <?php endif; ?>
                <?php if ($duitnowQr !== ''): ?>
                  <label class="co-qr-card" title="Tap to enlarge the QR code">
                    <input type="radio" name="payment_method" value="duitnow_qr">
                    <img src="<?= e($duitnowQr) ?>" alt="DuitNow QR code" loading="lazy"
                         data-qr-src="<?= e($duitnowQr) ?>" data-qr-label="DUITNOW QR">
                    <span>DUITNOW</span>
                    <small>TAP TO ENLARGE &#8599;</small>
                  </label>
                <?php endif; ?>
                <?php if ($tngQr === '' && $duitnowQr === ''): ?>
                  <p class="co-rate-placeholder">NO QR PAYMENT OPTIONS FOUND. ADD YOUR TNG OR DUITNOW QR IN THE ADMIN EASYPARCEL SETTINGS.</p>
                <?php endif; ?>
              </div>
              <label class="co-upload">PAYMENT RECEIPT <span class="co-optional">(JPG / PNG / WEBP, MAX 4MB)</span>
                <input type="file" id="co-proof" accept="image/jpeg,image/png,image/webp">
              </label>
              <div class="co-proof-name" id="co-proof-name">NO FILE SELECTED</div>
              <div class="co-error" id="co-payment-error" role="alert" hidden></div>
            </section>

            <!-- ===== Step 4: book in EasyParcel + save for payment crosscheck ===== -->
            <section class="co-place">
              <div class="co-place-note">
                <strong>READY TO SUBMIT?</strong>
                <span>We book your J&amp;T pickup in EasyParcel and save the order here for payment-receipt verification. If the booking fails, our team books it manually.</span>
              </div>
              <button type="button" class="btn btn-accent co-place-btn" id="co-place-btn" disabled>PLACE ORDER <span>&#8599;</span></button>
            </section>
          <?php endif; ?>
        </div>

        <!-- ===== Order summary ===== -->
        <aside class="co-summary" aria-label="Order summary">
          <div class="co-card co-summary-card">
            <div class="co-card-head"><h2>YOUR ORDER</h2><span><?= (int)$units ?> ITEM<?= $units === 1 ? '' : 'S' ?></span></div>
            <div class="co-summary-items">
              <?php foreach ($cart as $item): ?>
                <?php
                  $image = (string)($item['image'] ?? '');
                  $lineTotal = (float)$item['price'] * (int)$item['qty'];
                ?>
                <div class="co-summary-item">
                  <div class="co-summary-media">
                    <?php if ($image !== ''): ?><img src="<?= e($image) ?>" alt="" loading="lazy">
                    <?php else: ?><span><?= e($item['sku'] ?? 'NNR') ?></span><?php endif; ?>
                  </div>
                  <div class="co-summary-info">
                    <strong><?= e($item['name'] ?? 'PRODUCT') ?></strong>
                    <span>SIZE <?= e($item['size'] ?? '—') ?> &middot; QTY <?= (int)$item['qty'] ?></span>
                    <b><?= e(nnr_money($lineTotal, null, $store)) ?></b>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="co-summary-totals">
              <div><span>SUBTOTAL</span><strong id="co-subtotal"><?= e(nnr_money($subtotal, null, $store)) ?></strong></div>
              <div><span>SHIPPING · J&amp;T PICKUP</span><strong id="co-shipping"><?= e(nnr_money($defaultShipping, null, $store)) ?></strong></div>
              <div class="co-total-row"><span>TOTAL</span><strong id="co-total"><?= e(nnr_money($paymentTotal, null, $store)) ?></strong></div>
              <small class="co-total-base" id="co-total-base"<?= $isForeignCurrency ? '' : ' hidden' ?>>SETTLED IN MYR · <?= e(ep_money($paymentTotal)) ?></small>
            </div>
            <p class="co-summary-note">Fixed J&amp;T pickup rates. <strong>Payment is collected in MYR (RM)</strong>; converted prices are indicative. Your AWB is booked in EasyParcel at checkout; payment is crosschecked separately.</p>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </main>

  <!-- ===== QR scan lightbox ===== -->
  <div class="co-qr-lightbox" id="co-qr-lightbox" hidden role="dialog" aria-modal="true" aria-label="Enlarged QR code">
    <div class="co-qr-lightbox-backdrop" data-qr-close></div>
    <div class="co-qr-lightbox-panel">
      <button type="button" class="co-qr-lightbox-close" data-qr-close aria-label="Close QR code">&times;</button>
      <span class="section-kicker" id="co-qr-lightbox-title">QR CODE</span>
      <img id="co-qr-lightbox-img" src="" alt="Enlarged payment QR code">
      <p>SCAN TO PAY &middot; THEN UPLOAD YOUR RECEIPT</p>
      <button type="button" class="co-qr-lightbox-done" data-qr-close>DONE</button>
    </div>
  </div>

  <footer class="co-footer">
    <span>NINETYNINE<span class="co-footer-accent">RACING</span> // EST. 2024</span>
    <span>SECURE CHECKOUT · PAYMENT REVIEW · J&amp;T PICKUP</span>
  </footer>

  <script>
    window.CHECKOUT = {
      csrf: <?= json_encode($csrf) ?>,
      configured: <?= json_encode($configured) ?>,
      subtotal: <?= json_encode($subtotal) ?>,
      defaultZone: <?= json_encode($defaultZoneId) ?>,
      currency: <?= json_encode($currency, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      recaptchaSiteKey: <?= json_encode('6Lc3HX4rAAAAAIecr7-da9xDbgscuEupPwFNkXdt') ?>,
      countryStates: <?= json_encode((function () { $map = []; foreach (ep_countries() as $code => $name) { if ($code !== 'OTHER') $map[$code] = ep_country_states($code); } return $map; })(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      zones: <?= json_encode(array_map(static fn($z) => [
        'id' => $z['id'],
        'label' => $z['label'],
        'price' => (float)$z['price'],
      ], $zones), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
    };
  </script>
  <script src="https://www.google.com/recaptcha/api.js?render=6Lc3HX4rAAAAAIecr7-da9xDbgscuEupPwFNkXdt" async defer></script>
  <script src="<?= asset_url('assets/js/currency.js') ?>"></script>
  <script src="<?= asset_url('assets/js/checkout.js') ?>"></script>
</body>
</html>
