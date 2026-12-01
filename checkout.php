<?php
/**
 * NINETYNINERACING — Themed on-site EasyParcel checkout.
 *
 * Mirrors the Ninetynine Racing hosted quickform: sender + receiver details,
 * parcel lines, live courier rates, TNG / DuitNow QR payment with receipt
 * upload, then the store's own success message. Booking uses the Open API.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/easyparcel.php';

no_store_headers();

$store = read_store();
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
$configured = ep_configured($ep);
$sender = $ep['sender'];
$form = ep_quickform_config($ep);
$formName = (string)($form['name'] ?? 'NINETYNINE RACING');
$formLogo = ep_safe_image((string)($form['logo'] ?? ''));
$tngQr = ep_safe_image((string)($form['tng_qr'] ?? ''));
$duitnowQr = ep_safe_image((string)($form['duitnow_qr'] ?? ''));
$successMessage = (string)($form['success_message'] ?? 'Thank you for shopping with us!');

function ep_money(float $amount): string
{
    return 'RM ' . number_format($amount, 2);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#080808">
  <meta name="robots" content="noindex, nofollow">
  <meta name="description" content="NINETYNINERACING — secure on-site checkout with live EasyParcel courier rates and QR payment.">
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
        <span class="section-kicker">// POWERED BY EASYPARCEL</span>
        <strong><?= e($formName) ?></strong>
      </div>
    </div>

    <div class="co-heading">
      <h1>SECURE YOUR <em>DROP.</em></h1>
      <p>Follow the same steps as the Ninetynine Racing order form — right here on our site. Live courier rates, QR payment, and tracking in one place.</p>
    </div>

    <?php if (empty($cart) && is_array($confirmation)): ?>
      <!-- ===== Confirmation / success message from the live form ===== -->
      <section class="co-confirm" aria-labelledby="co-confirm-title">
        <div class="co-confirm-mark" aria-hidden="true">&#10003;</div>
        <span class="section-kicker">// ORDER PLACED</span>
        <h2 id="co-confirm-title">ORDER <em>CONFIRMED.</em></h2>
        <p class="co-confirm-lead"><?= nl2br(e($successMessage)) ?></p>

        <div class="co-confirm-grid">
          <div class="co-confirm-cell"><span>EASYPARCEL ORDER</span><strong><?= e($confirmation['order_number'] ?: $confirmation['reference']) ?></strong></div>
          <div class="co-confirm-cell"><span>SHIPMENT</span><strong><?= e($confirmation['shipment_number'] ?: '—') ?></strong></div>
          <div class="co-confirm-cell"><span>TRACKING / AWB</span><strong><?= e($confirmation['parcel_number'] ?: 'PENDING') ?></strong></div>
          <div class="co-confirm-cell"><span>COURIER</span><strong><?= e($confirmation['courier'] ?: 'EASYPARCEL') ?></strong></div>
          <div class="co-confirm-cell"><span>SHIPPING PAID</span><strong><?= e(ep_money((float)($confirmation['price'] ?? 0))) ?></strong></div>
          <div class="co-confirm-cell"><span>ORDER TOTAL</span><strong><?= e(ep_money((float)($confirmation['subtotal'] ?? 0) + (float)($confirmation['price'] ?? 0))) ?></strong></div>
          <div class="co-confirm-cell"><span>PAID VIA</span><strong><?= e(strtoupper(str_replace('_', ' ', (string)($confirmation['payment_method'] ?? '')))) ?></strong></div>
          <div class="co-confirm-cell"><span>DESTINATION</span><strong><?= e($confirmation['recipient'] ?? '—') ?></strong></div>
          <div class="co-confirm-cell co-span-cell"><span>ORDER REFERENCE</span><strong><?= e($confirmation['reference'] ?? '') ?></strong></div>
        </div>

        <div class="co-confirm-actions">
          <?php
            $tracking = (string)($confirmation['tracking_url'] ?? '');
            if ($tracking === '' && !empty($confirmation['parcel_number'])) {
                $tracking = 'https://www.easyparcel.my/?ac=EPCheckParcel&parcel=' . rawurlencode((string)$confirmation['parcel_number']);
            }
          ?>
          <?php if ($tracking !== ''): ?>
            <a class="btn btn-accent co-track-btn" target="_blank" rel="noopener noreferrer" href="<?= e($tracking) ?>">TRACK YOUR PARCEL <span>&#8599;</span></a>
          <?php endif; ?>
          <?php if (!empty($confirmation['awb_url'])): ?>
            <a class="co-text-link" target="_blank" rel="noopener noreferrer" href="<?= e($confirmation['awb_url']) ?>">DOWNLOAD AWB &#8599;</a>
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
              <span class="section-kicker">// INTEGRATION STATUS</span>
              <h2>EASYPARCEL <em>NOT CONNECTED.</em></h2>
              <p>Connect your EasyParcel developer app in the admin panel to load live courier rates and book parcels from this page.</p>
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
                  <label class="co-field">PHONE NUMBER
                    <input type="tel" name="receiver_phone" autocomplete="tel" maxlength="20" placeholder="01X XXX XXXX" required>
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
                  <label class="co-field">STATE
                    <select name="receiver_state" autocomplete="address-level1" required>
                      <option value="">SELECT STATE</option>
                      <?php foreach (ep_malaysian_states() as $stateName): ?>
                        <option value="<?= e($stateName) ?>"><?= e(strtoupper($stateName)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="co-field">POSTCODE
                    <input type="text" name="receiver_postcode" autocomplete="postal-code" inputmode="numeric" maxlength="5" placeholder="50000" required>
                  </label>
                  <label class="co-field">COUNTRY
                    <input type="text" value="MALAYSIA" disabled aria-label="Country: Malaysia">
                  </label>
                </div>
                <button type="submit" class="btn btn-accent co-rate-btn" id="co-rate-btn">GET LIVE COURIER RATES <span>&#8599;</span></button>
                <div class="co-error" id="co-form-error" role="alert" hidden></div>
              </section>
            </form>

            <!-- ===== Step 2: courier ===== -->
            <section class="co-card" id="co-shipping-card">
              <div class="co-card-head"><h2>02 // SELECT SHIPPING</h2><span id="co-rate-count">AWAITING DELIVERY DETAILS</span></div>
              <div class="co-rate-placeholder" id="co-rate-placeholder">ENTER DELIVERY DETAILS TO LOAD LIVE RATES.</div>
              <div class="co-rate-list" id="co-rate-list" hidden></div>
              <div class="co-error" id="co-rate-error" role="alert" hidden></div>
            </section>

            <!-- ===== Step 3: QR payment (same options as the hosted form) ===== -->
            <section class="co-card" id="co-payment-card">
              <div class="co-card-head"><h2>03 // PAYMENT</h2><span>SCAN · PAY · UPLOAD RECEIPT</span></div>
              <div class="co-payment-intro">
                <p>Scan one of the QR codes below and pay the total shown in the order summary. Then upload your payment receipt to complete the order.</p>
                <div class="co-pay-total"><span>AMOUNT TO PAY</span><strong id="co-pay-total"><?= e(ep_money($subtotal)) ?></strong></div>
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
                  <p class="co-rate-placeholder">NO QR PAYMENT OPTIONS FOUND ON YOUR EASYPARCEL FORM. ADD THEM IN YOUR EASYPARCEL ACCOUNT.</p>
                <?php endif; ?>
              </div>
              <label class="co-upload">PAYMENT RECEIPT <span class="co-optional">(JPG / PNG / WEBP, MAX 4MB)</span>
                <input type="file" id="co-proof" accept="image/jpeg,image/png,image/webp">
              </label>
              <div class="co-proof-name" id="co-proof-name">NO FILE SELECTED</div>
              <div class="co-error" id="co-payment-error" role="alert" hidden></div>
            </section>

            <!-- ===== Step 4: place order ===== -->
            <section class="co-place">
              <div class="co-place-note">
                <strong>READY TO DISPATCH?</strong>
                <span>Your parcel is booked with EasyParcel once payment and shipping are confirmed.</span>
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
                    <b><?= e(ep_money($lineTotal)) ?></b>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="co-summary-totals">
              <div><span>SUBTOTAL</span><strong id="co-subtotal"><?= e(ep_money($subtotal)) ?></strong></div>
              <div><span>SHIPPING</span><strong id="co-shipping">&mdash;</strong></div>
              <div class="co-total-row"><span>TOTAL</span><strong id="co-total"><?= e(ep_money($subtotal)) ?></strong></div>
            </div>
            <p class="co-summary-note">Shipping is quoted live from EasyParcel. Prices in RM.</p>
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
    <span>SECURE CHECKOUT POWERED BY EASYPARCEL</span>
  </footer>

  <script>
    window.CHECKOUT = {
      csrf: <?= json_encode($csrf) ?>,
      configured: <?= json_encode($configured) ?>,
      subtotal: <?= json_encode($subtotal) ?>
    };
  </script>
  <script src="<?= asset_url('assets/js/checkout.js') ?>"></script>
</body>
</html>
