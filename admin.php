<?php
/**
 * NINETYNINERACING — Admin CMS dashboard.
 */
require_once __DIR__ . '/includes/config.php'; // session_start() runs here, before any output.
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/art.php';
require_once __DIR__ . '/includes/easyparcel.php';

no_store_headers();

/**
 * Native HTML form fallback (works even if JavaScript fails).
 * The AJAX path posts the same fields to api.php and reloads on success.
 */
$loginError = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['form'] ?? '') === 'login') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $loginError = 'SESSION EXPIRED — RELOAD THE PAGE AND TRY AGAIN.';
    } elseif (verify_pin(trim((string)($_POST['pin'] ?? '')))) {
        $_SESSION['admin_logged_in'] = true;
        header('Location: admin.php');
        exit;
    } else {
        $loginError = 'INVALID PIN — ACCESS DENIED. TRY AGAIN.';
    }
}

$store = read_store();
$ep = ep_settings($store);
$csrf = csrf_token();
$loggedIn = admin_logged_in();
$orders = $loggedIn ? read_orders() : [];

// The admin panel uses the exact same saved theme as the storefront.
$adminAccent = $store['theme']['accent_color'] ?? '#E10600';
$adminContrast = compute_contrast($adminAccent);
$adminIntensity = $store['theme']['scroll_intensity'] ?? 'full';
$adminLerp = (float)($store['theme']['scroll_lerp'] ?? 0.1);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>NINETYNINERACING // ADMIN CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --a-accent: <?= e($adminAccent) ?>;
      --a-accent-contrast: <?= e($adminContrast) ?>;
    }
  </style>
  <link rel="stylesheet" href="<?= asset_url('assets/css/admin.css') ?>">
</head>
<body class="admin-body" data-accent="<?= e($adminAccent) ?>" data-accent-contrast="<?= e($adminContrast) ?>" data-scroll-intensity="<?= e($adminIntensity) ?>" data-scroll-lerp="<?= e($adminLerp) ?>">

<!-- ===== Page / action loading indicators ===== -->
<div class="page-loader" id="page-loader" aria-hidden="true">
  <div class="loader-inner">
    <div class="loader-lockup"><span>NINETYNINE</span><i>racing</i></div>
    <div class="loader-bar"><span></span></div>
    <p>LOADING CONTROL PANEL</p>
  </div>
</div>
<div class="action-overlay" id="action-overlay" hidden>
  <div class="action-card"><span class="spinner"></span><span id="action-text">PROCESSING…</span></div>
</div>

<?php if (!$loggedIn): ?>
  <!-- ================= LOGIN ================= -->
  <div class="login-wrap">
    <form class="login-card" id="login-form" method="post" action="admin.php">
      <a href="index.php" class="login-logo brand-lockup" aria-label="Back to storefront">
        <span class="brand-top">NINETYNINE</span>
        <span class="brand-bottom">racing</span>
      </a>
      <div class="login-kicker">// CONTROL PANEL</div>
      <h1>ADMIN ACCESS</h1>
      <p>Enter your admin PIN to manage the storefront.</p>
      <input type="hidden" name="form" value="login">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <label>PIN / PASSWORD
        <input type="password" name="pin" id="login-pin" inputmode="numeric" autocomplete="current-password" placeholder="••••" required autofocus>
      </label>
      <button type="submit" class="btn-accent">UNLOCK CMS &#8599;</button>
      <?php if ($loginError !== ''): ?>
        <div class="login-msg login-msg-server" role="alert"><?= e($loginError) ?></div>
      <?php endif; ?>
      <div class="login-msg" id="login-msg" role="status"></div>
      <a href="index.php" class="back-link">&#8592; BACK TO STOREFRONT</a>
    </form>
  </div>
<?php else: ?>
  <!-- ================= DASHBOARD ================= -->
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a href="index.php" class="side-logo brand-lockup" aria-label="Back to storefront">
        <span class="brand-top">NINETYNINE</span>
        <span class="brand-bottom">racing</span>
        <small>CMS / V1.0</small>
      </a>
      <nav class="side-nav" id="side-nav">
        <button class="side-link active" data-tab="theme"><span>01</span> THEME &amp; SCROLL</button>
        <button class="side-link" data-tab="products"><span>02</span> PRODUCT CATALOG</button>
        <button class="side-link" data-tab="media"><span>03</span> MEDIA MANAGER</button>
        <button class="side-link" data-tab="easyparcel"><span>04</span> EASYPARCEL</button>
        <button class="side-link" data-tab="orders"><span>05</span> ORDERS</button>
        <button class="side-link" data-tab="backup"><span>06</span> BACKUP &amp; DATA</button>
      </nav>
      <div class="side-foot">
        <a href="index.php" target="_blank">VIEW STOREFRONT &#8599;</a>
        <button id="logout-btn">[ LOG OUT ]</button>
      </div>
    </aside>

    <main class="admin-main">
      <header class="admin-topbar">
        <div>
          <div class="kicker">NINETYNINERACING // CONTROL PANEL</div>
          <h1 id="page-title">THEME &amp; DYNAMIC SCROLL</h1>
        </div>
        <div class="topbar-status"><span class="status-dot"></span> SYSTEM ONLINE <i id="save-status"></i></div>
      </header>

      <!-- ---------- TAB 1: THEME ---------- -->
      <section class="tab-panel active" data-panel="theme">
        <form id="theme-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <div class="panel-grid">
            <div class="panel-card">
              <h2>ACCENT COLOR</h2>
              <p class="hint">Click the color tile to open the full color wheel and choose any color. The hex value and readable contrast update live, and the theme is applied to both the storefront and this panel.</p>
              <div class="color-row">
                <label class="wheel-field" title="Open the color wheel">
                  <input type="color" name="color_picker" id="color-picker" value="<?= e($store['theme']['accent_color']) ?>" aria-label="Accent color wheel">
                  <small>COLOR WHEEL</small>
                </label>
                <div class="hex-readout">
                  <span>HEX VALUE</span>
                  <input type="text" name="accent_color" id="accent-hex" value="<?= e($store['theme']['accent_color']) ?>" maxlength="7" spellcheck="false" inputmode="text" aria-label="Hex color value" pattern="#[0-9a-fA-F]{6}">
                </div>
                <div class="contrast-chip" id="contrast-chip">Aa <span><?= e($store['theme']['accent_contrast']) ?></span></div>
              </div>
              <div class="live-preview" id="live-preview">
                <span>PREVIEW // NINETYNINERACING</span>
                <button type="button" class="btn-accent">EXPLORE DROP 01</button>
              </div>
            </div>

            <div class="panel-card">
              <h2>DYNAMIC SCROLL</h2>
              <label class="field">INTENSITY
                <select name="scroll_intensity">
                  <?php foreach (['full' => 'FULL — ALL EFFECTS', 'subtle' => 'SUBTLE — REDUCED MOTION', 'minimal' => 'MINIMAL — NATIVE SCROLL'] as $v => $lbl): ?>
                    <option value="<?= $v ?>" <?= ($store['theme']['scroll_intensity'] ?? 'full') === $v ? 'selected' : '' ?>><?= $lbl ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="field">SMOOTHNESS (LERP) — <span id="lerp-value"><?= e($store['theme']['scroll_lerp']) ?></span>
                <input type="range" name="scroll_lerp" id="lerp-slider" min="0.05" max="0.25" step="0.01" value="<?= e($store['theme']['scroll_lerp']) ?>">
              </label>
            </div>

            <div class="panel-card span-2">
              <h2>CURRENCY DISPLAY</h2>
              <p class="hint">The selector on the storefront and checkout changes displayed prices. <strong>Payment is always collected in MYR (RM)</strong>; converted amounts are indicative. Rates are 1 MYR = ? currency.</p>
              <label class="field">DEFAULT CURRENCY
                <select name="currency_default">
                  <?php foreach (nnr_currencies($store) as $code => $meta): ?>
                    <option value="<?= e($code) ?>" <?= ($store['currency']['default'] ?? 'MYR') === $code ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <div class="field-row currency-rates">
                <?php foreach (nnr_currencies($store) as $code => $meta): ?>
                  <?php if ($code === 'MYR') continue; ?>
                  <label class="field">RATE · <?= e($code) ?>
                    <input type="number" name="currency_rate_<?= e($code) ?>" min="0.0001" max="1000" step="0.0001" value="<?= e(number_format((float)$meta['rate'], 4)) ?>">
                  </label>
                <?php endforeach; ?>
              </div>
              <p class="hint">MYR rate is fixed at 1. Leave values as-is if you don't need live FX; users can still choose which currency to display.</p>
            </div>

            <div class="panel-card span-2">
              <h2>COPY &amp; ANNOUNCEMENTS</h2>
              <label class="field">INFINITE ANNOUNCEMENT TICKER TEXT
                <input type="text" name="announcement" value="<?= e($store['theme']['announcement']) ?>" maxlength="300">
              </label>
              <div class="field-row">
                <label class="field">HERO HEADLINE (use \n for line break)
                  <input type="text" name="hero_headline" value="<?= e($store['hero']['headline']) ?>" maxlength="300">
                </label>
                <label class="field">HERO CTA TEXT
                  <input type="text" name="hero_cta_text" value="<?= e($store['hero']['cta_text']) ?>" maxlength="100">
                </label>
              </div>
              <label class="field">HERO SUBHEADLINE
                <textarea name="hero_subheadline" rows="2" maxlength="500"><?= e($store['hero']['subheadline']) ?></textarea>
              </label>
              <div class="panel-card span-2" style="padding:0;border:0;background:transparent;">
                <h2>STOREFRONT TEXT</h2>
                <p class="hint">Edit the public storefront copy. Blank fields are allowed; unset fields fall back to defaults.</p>
                <?php foreach (default_storefront() as $sfKey => $sfDefault): ?>
                  <label class="field"><?= e(strtoupper(str_replace('_', ' ', $sfKey))) ?>
                    <textarea name="storefront_<?= e($sfKey) ?>" rows="2" maxlength="300"><?= e((string)($store['storefront'][$sfKey] ?? $sfDefault)) ?></textarea>
                  </label>
                <?php endforeach; ?>
              </div>
              <button type="submit" class="btn-accent save-btn">SAVE THEME &amp; SETTINGS &#8599;</button>
            </div>
          </div>
        </form>
      </section>

      <!-- ---------- TAB 2: PRODUCTS ---------- -->
      <section class="tab-panel" data-panel="products">
        <div class="panel-grid">
          <div class="panel-card">
            <div class="card-head"><h2 id="product-form-title">ADD PRODUCT</h2><button type="button" class="ghost-btn" id="product-reset">+ NEW PRODUCT</button></div>
            <form id="product-form" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="id" id="product-id">
              <input type="hidden" name="media_order" id="media-order">
              <div class="field-row">
                <label class="field">NAME<input type="text" name="name" required maxlength="150"></label>
                <label class="field">SKU<input type="text" name="sku" maxlength="60" placeholder="NNR-XXX-000"></label>
              </div>
              <div class="field-row">
                <label class="field">CATEGORY
                  <select name="category">
                    <?php foreach (['HOODIES', 'OUTERWEAR', 'TEES', 'ACCESSORIES'] as $c): ?><option><?= $c ?></option><?php endforeach; ?>
                  </select>
                </label>
                <label class="field">PRICE (RM)<input type="number" name="price" min="0" step="0.01" value="0"></label>
              </div>
              <label class="field">BADGE<input type="text" name="badge" maxlength="60" placeholder="NEW DROP / BEST SELLER / blank"></label>
              <div class="field-row">
                <label class="field">MATERIAL / GSM<input type="text" name="material" maxlength="150"></label>
                <label class="field">FIT<input type="text" name="fit" maxlength="150"></label>
              </div>
              <label class="field">DESCRIPTION<textarea name="description" rows="3" maxlength="1000"></textarea></label>
              <label class="field">EDITORIAL ART FALLBACK
                <select name="art">
                  <?php foreach (['reflective', 'phantom', 'track', 'utility', 'telemetry', 'schematic', 'balaclava', 'carabiner'] as $a): ?>
                    <option value="<?= $a ?>"><?= strtoupper($a) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <div class="field-row">
                <div class="field">AVAILABLE SIZES<div class="check-row" id="size-checks">
                  <?php foreach (['S','M','L','XL','XXL','ONE SIZE'] as $s): ?>
                    <label><input type="checkbox" name="sizes[]" value="<?= $s ?>"> <?= $s ?></label>
                  <?php endforeach; ?>
                </div></div>
                <div class="field">SOLD OUT SIZES<div class="check-row" id="sold-checks">
                  <?php foreach (['S','M','L','XL','XXL','ONE SIZE'] as $s): ?>
                    <label><input type="checkbox" name="sold_out[]" value="<?= $s ?>"> <?= $s ?></label>
                  <?php endforeach; ?>
                </div></div>
              </div>
              <div class="field-row">
                <label class="field">MEDIA TYPE<select name="image_type"><option value="image">PHOTO / IMAGE</option><option value="video">VIDEO (MP4 / WEBM)</option></select></label>
                <label class="field">OR EXTERNAL URL<input type="url" name="image_url" placeholder="https://..."></label>
              </div>
              <label class="field">UPLOAD PHOTOS OR VIDEOS (JPG, PNG, WEBP, MP4, WEBM)<input type="file" name="image_file[]" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm" multiple></label>
              <label class="check-line"><input type="checkbox" name="clear_image" value="1"> Clear existing image / use SVG artwork</label>
              <p class="hint">MEDIA ORDER — drag thumbnails or use the arrows; the first one displays first on the storefront.</p>
              <div class="upload-preview" id="product-preview"></div>
              <button type="submit" class="btn-accent save-btn">SAVE PRODUCT &#8599;</button>
              <div class="form-msg" id="product-msg"></div>
            </form>
          </div>

          <div class="panel-card">
            <div class="card-head"><h2>ORGANIZE PRODUCTS</h2><span class="hint">Drag rows or use arrows</span></div>
            <div class="sortable-list" id="product-list"></div>
          </div>
        </div>
      </section>

      <!-- ---------- TAB 3: MEDIA ---------- -->
      <section class="tab-panel" data-panel="media">
        <div class="panel-grid">
          <div class="panel-card">
            <h2>HERO MEDIA</h2>
            <p class="hint">Upload a looping background photo or video, paste a URL, or restore the default technical grid.</p>
            <div class="type-tabs" id="hero-type-tabs">
              <button type="button" data-type="grid" class="active">DEFAULT GRID</button>
              <button type="button" data-type="image">PHOTO</button>
              <button type="button" data-type="video">VIDEO</button>
            </div>
            <form id="hero-form" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="media_type" id="hero-media-type" value="<?= e($store['hero']['media_type']) ?>">
              <label class="field">EXTERNAL URL<input type="url" name="media_url" placeholder="https://..."></label>
              <label class="field">UPLOAD FILE<input type="file" name="media_file" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm"></label>
              <div class="upload-preview" id="hero-preview"></div>
              <button type="submit" class="btn-accent save-btn">APPLY HERO MEDIA &#8599;</button>
              <div class="form-msg" id="hero-msg"></div>
            </form>
          </div>

          <div class="panel-card">
            <h2>LOOKBOOK / GALLERY SLIDES</h2>
            <p class="hint">Add slides to the horizontal runway. The frame counter and runway length update automatically.</p>
            <form id="slide-form" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="id" id="slide-id">
              <div class="field-row">
                <label class="field">TITLE<input type="text" name="title" maxlength="100" placeholder="NIGHT SHIFT"></label>
                <label class="field">MEDIA TYPE<select name="media_type"><option value="image">PHOTO / IMAGE</option><option value="video">VIDEO (MP4 / WEBM)</option></select></label>
              </div>
              <label class="field">CAPTION / RIDER NOTE<input type="text" name="caption" maxlength="300"></label>
              <label class="field">ART FALLBACK<select name="art">
                <?php foreach (['look-1','look-2','look-3','look-4'] as $a): ?><option value="<?= $a ?>"><?= strtoupper($a) ?></option><?php endforeach; ?>
              </select></label>
              <label class="field">EXTERNAL URL<input type="url" name="media_url" placeholder="https://..."></label>
              <label class="field">UPLOAD FILE<input type="file" name="media_file" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm"></label>
              <label class="check-line"><input type="checkbox" name="clear_media" value="1"> Clear existing media / use artwork</label>
              <div class="upload-preview" id="slide-preview"></div>
              <div class="btn-row">
                <button type="submit" class="btn-accent save-btn">SAVE SLIDE &#8599;</button>
                <button type="button" class="ghost-btn" id="slide-reset">+ NEW SLIDE</button>
              </div>
              <div class="form-msg" id="slide-msg"></div>
            </form>
          </div>

          <div class="panel-card span-2">
            <div class="card-head"><h2>GALLERY SLIDE ORDER</h2><span class="hint">Drag rows or use arrows</span></div>
            <div class="sortable-list" id="slide-list"></div>
          </div>
        </div>
      </section>

      <!-- ---------- TAB 4: EASYPARCEL ---------- -->
      <?php
        $epConnected = ep_configured($ep);
        $epSecretSet = trim((string)$ep['client_secret']) !== '';
        $epRedirect = trim((string)($ep['redirect_uri'] ?? '')) !== ''
            ? (string)$ep['redirect_uri'] : ep_default_redirect_uri();
        $epFormConfig = ep_quickform_config($ep);
        $epZones = ep_shipping_zones($ep);
      ?>
      <section class="tab-panel" data-panel="easyparcel">
        <form id="easyparcel-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <div class="panel-grid">
            <div class="panel-card">
              <h2>OAUTH CONNECTION</h2>
              <p class="hint">EasyParcel credentials let checkout quote and book the cheapest J&amp;T service automatically, and keep your hosted form's QR/success assets available. Orders are also saved locally for payment-receipt crosschecking. Credentials and tokens live in <code>data/store.json</code> and are never sent to the browser. The environment (Sandbox / Live) follows the account you authorize.</p>
              <label class="check-line"><input type="checkbox" name="enabled" value="1" <?= !empty($ep['enabled']) ? 'checked' : '' ?>> ENABLE ON-SITE EASYPARCEL CHECKOUT</label>
              <label class="field">CLIENT ID
                <input type="text" name="client_id" maxlength="120" autocomplete="off" spellcheck="false"
                       value="<?= e($ep['client_id'] ?? '') ?>" placeholder="FROM DEVELOPER HUB APP">
              </label>
              <label class="field">CLIENT SECRET
                <input type="password" name="client_secret" maxlength="200" autocomplete="off" spellcheck="false"
                       value="<?= $epSecretSet ? '__KEEP__' : '' ?>"
                       placeholder="<?= $epSecretSet ? 'LEAVE AS __KEEP__ TO RETAIN' : 'FROM DEVELOPER HUB APP' ?>">
              </label>
              <label class="field">REDIRECT URI
                <input type="text" name="redirect_uri" maxlength="500" spellcheck="false" value="<?= e($epRedirect) ?>">
              </label>
              <p class="hint">Add the exact Redirect URI above to your Developer Hub app's <em>Allowed Redirect URIs</em>, then save the credentials before connecting.</p>
              <div class="btn-row">
                <button type="button" class="btn-accent" id="ep-connect-btn">CONNECT WITH EASYPARCEL &#8599;</button>
                <?php if ($epConnected): ?><button type="button" class="ghost-btn" id="ep-disconnect-btn">DISCONNECT</button><?php endif; ?>
              </div>
              <div class="status-line">
                <span class="hint">STATUS:</span>
                <strong><?= $epConnected ? 'CONNECTED' : 'NOT CONNECTED' ?></strong>
                <span class="hint">·</span>
                <strong><?= $epSecretSet ? 'SECRET SAVED' : 'SECRET MISSING' ?></strong>
              </div>
            </div>

            <div class="panel-card">
              <h2>NINETYNINE FORM / QR PAYMENT</h2>
              <p class="hint">The themed checkout copies this form's look: store logo, TNG QR, DuitNow QR and success message are loaded from your live EasyParcel form.</p>
              <label class="field">FORM UUID
                <input type="text" name="quickform_uuid" maxlength="40" spellcheck="false"
                       value="<?= e($ep['quickform_uuid'] ?? '') ?>" placeholder="156a97b3-...">
              </label>
              <label class="field">HOSTED FORM LINK (FALLBACK)
                <input type="url" name="quickform_url" maxlength="500" spellcheck="false"
                       value="<?= e($ep['quickform_url'] ?? '') ?>" placeholder="https://go.easyparcel.com/...">
              </label>
              <p class="hint">Your Ninetynine Racing link is pre-filled. The Ghostreaper link is not used anywhere.</p>
              <label class="field">STORE NAME ON FORM
                <input type="text" name="form_name" maxlength="150" value="<?= e($ep['form']['name'] ?? '') ?>">
              </label>
              <label class="field">STORE LOGO URL
                <input type="text" name="form_logo" maxlength="500" value="<?= e($ep['form']['logo'] ?? '') ?>">
              </label>
              <label class="field">TNG QR IMAGE URL
                <input type="text" name="form_tng_qr" maxlength="500" value="<?= e($ep['form']['tng_qr'] ?? '') ?>">
              </label>
              <label class="field">DUITNOW QR IMAGE URL
                <input type="text" name="form_duitnow_qr" maxlength="500" value="<?= e($ep['form']['duitnow_qr'] ?? '') ?>">
              </label>
              <label class="field">SUCCESS MESSAGE
                <textarea name="form_success_message" rows="3" maxlength="1000"><?= e($ep['form']['success_message'] ?? '') ?></textarea>
              </label>
              <label class="field">SSL CERTIFICATE CHECK
                <select name="ssl_verify">
                  <option value="1" <?= ($ep['ssl_verify'] ?? true) ? 'selected' : '' ?>>ON (RECOMMENDED)</option>
                  <option value="0" <?= !($ep['ssl_verify'] ?? true) ? 'selected' : '' ?>>OFF — LOCAL TESTING ONLY</option>
                </select>
              </label>
              <div class="ep-qr-status">
                <span>FORM NAME</span><strong><?= e($epFormConfig['name'] ?? '—') ?></strong>
                <span>TNG QR</span><strong><?= !empty($epFormConfig['tng_qr']) ? 'LOADED' : 'MISSING' ?></strong>
                <span>DUITNOW QR</span><strong><?= !empty($epFormConfig['duitnow_qr']) ? 'LOADED' : 'MISSING' ?></strong>
              </div>
            </div>

            <div class="panel-card">
              <h2>SENDER / PICKUP ADDRESS</h2>
              <p class="hint">Used as the pickup origin when checkout books the J&amp;T shipment. If automatic booking fails, book it manually in EasyParcel.</p>
              <label class="field">NAME
                <input type="text" name="sender_name" maxlength="100" value="<?= e($ep['sender']['name'] ?? '') ?>">
              </label>
              <label class="field">COMPANY
                <input type="text" name="sender_company" maxlength="100" value="<?= e($ep['sender']['company'] ?? '') ?>">
              </label>
              <div class="field-row">
                <label class="field">PHONE
                  <input type="text" name="sender_phone" maxlength="20" value="<?= e($ep['sender']['phone_number'] ?? '') ?>">
                </label>
                <label class="field">EMAIL
                  <input type="text" name="sender_email" maxlength="150" value="<?= e($ep['sender']['email'] ?? '') ?>">
                </label>
              </div>
              <label class="field">ADDRESS LINE 1
                <input type="text" name="sender_addr1" maxlength="150" value="<?= e($ep['sender']['address_1'] ?? '') ?>">
              </label>
              <label class="field">ADDRESS LINE 2
                <input type="text" name="sender_addr2" maxlength="150" value="<?= e($ep['sender']['address_2'] ?? '') ?>">
              </label>
              <div class="field-row">
                <label class="field">CITY
                  <input type="text" name="sender_city" maxlength="80" value="<?= e($ep['sender']['city'] ?? '') ?>">
                </label>
                <label class="field">STATE
                  <select name="sender_state">
                    <?php foreach (ep_malaysian_states() as $stateName): ?>
                      <option value="<?= e($stateName) ?>" <?= ($ep['sender']['state'] ?? '') === $stateName ? 'selected' : '' ?>><?= e(strtoupper($stateName)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
              </div>
              <label class="field">POSTCODE
                <input type="text" name="sender_postcode" maxlength="10" value="<?= e($ep['sender']['postcode'] ?? '') ?>">
              </label>
            </div>

            <div class="panel-card span-2">
              <h2>FIXED J&amp;T PICKUP SHIPPING RATES</h2>
              <p class="hint">Customers pick one of these four fixed zones. At checkout the server books the cheapest J&amp;T service in EasyParcel for the address, then saves the order here so the payment proof can be crosschecked.</p>
              <div class="field-row">
                <?php foreach ($epZones as $zoneId => $zone): ?>
                  <label class="field"><?= e($zone['label']) ?> (RM)
                    <input type="number" name="zone_price_<?= e($zoneId) ?>" min="0" max="100000" step="0.01" value="<?= e(number_format((float)$zone['price'], 2, '.', '')) ?>">
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="panel-card span-2">
              <h2>PARCEL DEFAULTS</h2>
              <p class="hint">Applied to every checkout. Parcel value is always taken from the cart subtotal, never from the browser.</p>
              <div class="field-row">
                <label class="field">WEIGHT (KG)
                  <input type="number" name="parcel_weight" min="0.01" max="50" step="0.01" value="<?= e($ep['parcel']['weight'] ?? 0.5) ?>">
                </label>
                <label class="field">LENGTH (CM)
                  <input type="number" name="parcel_length" min="1" max="200" value="<?= e($ep['parcel']['length'] ?? 30) ?>">
                </label>
                <label class="field">WIDTH (CM)
                  <input type="number" name="parcel_width" min="1" max="200" value="<?= e($ep['parcel']['width'] ?? 25) ?>">
                </label>
                <label class="field">HEIGHT (CM)
                  <input type="number" name="parcel_height" min="1" max="200" value="<?= e($ep['parcel']['height'] ?? 10) ?>">
                </label>
              </div>
              <label class="field">COLLECTION DATE OFFSET (DAYS FROM TODAY)
                <input type="number" name="collect_date_offset" min="0" max="14" value="<?= e($ep['collect_date_offset'] ?? 1) ?>">
              </label>
              <button type="submit" class="btn-accent save-btn">SAVE EASYPARCEL SETTINGS &#8599;</button>
              <div class="form-msg" id="easyparcel-msg"></div>
            </div>
          </div>
        </form>
      </section>

      <!-- ---------- TAB 5: ORDERS / PAYMENT PROOFS ---------- -->
      <section class="tab-panel" data-panel="orders">
        <div class="panel-grid">
          <div class="panel-card span-2">
            <h2>ORDERS / PAYMENT PROOFS</h2>
            <p class="hint">Every checkout is saved here and pushed to EasyParcel Quicksend → Orders for admin review - no AWB is printed at checkout. Open the proof, verify payment, review the order in EasyParcel, then book/pay/print there. Update the payment status below.</p>
            <div class="btn-row order-toolbar">
              <a class="btn-accent" href="https://app.easyparcel.com/quickform/orders" target="_blank" rel="noopener noreferrer">OPEN QUICKSEND ORDERS &#8599;</a>
              <span class="order-count" id="order-count"><?= count($orders) ?> ORDER<?= count($orders) === 1 ? '' : 'S' ?> IN QUEUE</span>
            </div>
            <div class="order-filters">
              <label class="field order-search-field">SEARCH ORDERS
                <input type="search" id="order-search" placeholder="REFERENCE / NAME / EMAIL / AWB / ITEM…" autocomplete="off">
              </label>
              <label class="field order-view-field">ORDER VIEW
                <select id="order-view">
                  <option value="active" selected>ACTIVE</option>
                  <option value="archived">ARCHIVED</option>
                  <option value="all">ALL</option>
                </select>
              </label>
            </div>

            <?php if (empty($orders)): ?>
              <div class="order-empty">
                <strong>NO ORDERS YET.</strong>
                <span>New checkouts will appear here with their payment receipt attached.</span>
              </div>
            <?php else: ?>
              <div class="order-list">
                <?php foreach ($orders as $order): ?>
                  <?php
                    $reference = (string)($order['reference'] ?? '');
                    $statusKey = (string)($order['status'] ?? 'AWAITING_PAYMENT_REVIEW');
                    $statusLabel = ep_order_statuses()[$statusKey] ?? $statusKey;
                    $statusClass = strtolower(str_replace('_', '-', $statusKey));
                    $receiver = is_array($order['receiver'] ?? null) ? $order['receiver'] : [];
                    $address = implode(', ', array_filter([
                        trim((string)($receiver['address_1'] ?? '')),
                        trim((string)($receiver['address_2'] ?? '')),
                        trim((string)($receiver['city'] ?? '')),
                        trim((string)($receiver['state'] ?? '')),
                        trim((string)($receiver['postcode'] ?? '')),
                        trim((string)($order['country_name'] ?? ($receiver['country_code'] ?? ''))),
                    ], static fn($v) => $v !== ''));
                    $items = is_array($order['items'] ?? null) ? $order['items'] : [];
                    $units = 0;
                    $itemNames = [];
                    foreach ($items as $item) {
                        $units += (int)($item['qty'] ?? 0);
                        $itemNames[] = (string)($item['name'] ?? 'ITEM') . ' ×' . (int)($item['qty'] ?? 1);
                    }
                    $proof = (string)($order['proof'] ?? '');
                    $total = (float)($order['total'] ?? ((float)($order['subtotal'] ?? 0) + (float)($order['price'] ?? 0)));
                    $created = (string)($order['created_at'] ?? '');
                    try {
                        if ($created !== '') $created = (new DateTimeImmutable($created))->format('d M Y · H:i');
                    } catch (Throwable $e) {
                        // Keep raw date.
                    }
                    $awbStatus = (string)($order['awb_status'] ?? '');
                    $awbLabel = ['BOOKED' => 'AWB BOOKED', 'FAILED' => 'AWB FAILED', 'MANUAL' => 'BOOK MANUALLY', 'PENDING_REVIEW' => 'PENDING REVIEW'][$awbStatus] ?? 'AWB PENDING';
                    $awbClass = strtolower($awbStatus !== '' ? $awbStatus : 'pending');
                    $orderNumber = trim((string)($order['order_number'] ?? ''));
                    $parcelNumber = trim((string)($order['parcel_number'] ?? ''));
                    $awbError = trim((string)($order['awb_error'] ?? ''));
                    $epPrice = (float)($order['easyparcel_price'] ?? 0);
                    $trackingUrl = trim((string)($order['tracking_url'] ?? ''));
                    if ($trackingUrl === '' && $parcelNumber !== '') {
                        $trackingUrl = 'https://www.easyparcel.my/?ac=EPCheckParcel&parcel=' . rawurlencode($parcelNumber);
                    }
                    $awbUrl = trim((string)($order['awb_url'] ?? ''));
                    $archived = !empty($order['archived']);
                  ?>
                  <article class="order-card<?= $archived ? ' is-archived' : '' ?>" data-order="<?= e($reference) ?>" data-archived="<?= $archived ? '1' : '0' ?>">
                    <header class="order-card-head">
                      <div class="order-ref">
                        <span>ORDER REFERENCE</span>
                        <strong><?= e($reference) ?></strong>
                        <small><?= e($created) ?></small>
                      </div>
                      <span class="order-badges">
                        <span class="order-status status-<?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
                        <span class="order-awb awb-<?= e($awbClass) ?>"><?= e($awbLabel) ?></span>
                      </span>
                    </header>

                    <div class="order-card-body">
                      <div class="order-details">
                        <div class="order-detail"><span>CUSTOMER</span><strong><?= e($order['recipient'] ?? '—') ?></strong><small><?= e(($order['phone'] ?? '') . ' · ' . ($order['email'] ?? '')) ?></small></div>
                        <div class="order-detail"><span>DELIVER TO</span><strong><?= e($address !== '' ? $address : '—') ?></strong><small><?= e($order['shipping_label'] ?? '') ?> · <?= e($order['courier'] ?? 'J&T PICKUP') ?></small></div>
                        <div class="order-detail"><span>PAYMENT</span><strong>RM <?= e(number_format($total, 2)) ?></strong><small><?= e(strtoupper(str_replace('_', ' ', (string)($order['payment_method'] ?? '')))) ?> · <?= (int)$units ?> ITEM<?= $units === 1 ? '' : 'S' ?></small></div>
                        <div class="order-detail"><span>ITEMS</span><strong><?= e(mb_substr(implode(' / ', $itemNames), 0, 120) ?: '—') ?></strong><small>SHIPPING RM <?= e(number_format((float)($order['price'] ?? 0), 2)) ?></small></div>
                        <div class="order-detail">
                          <span>EASYPARCEL / AWB</span>
                          <strong><?= e($orderNumber !== '' ? $orderNumber : '—') ?> · <?= e($parcelNumber !== '' ? $parcelNumber : 'NOT BOOKED') ?></strong>
                          <small><?= $awbError !== '' ? 'ERROR: ' . e(mb_substr($awbError, 0, 130)) : ($epPrice > 0 ? 'EASYPARCEL COST RM ' . e(number_format($epPrice, 2)) : 'EASYPARCEL COST —') ?></small>
                        </div>
                      </div>
                      <div class="order-proof-box">
                        <span>PAYMENT PROOF</span>
                        <?php if ($proof !== ''): ?>
                          <a href="<?= e($proof) ?>" target="_blank" rel="noopener noreferrer" class="order-proof">
                            <img src="<?= e($proof) ?>" alt="Payment proof for <?= e($reference) ?>" loading="lazy">
                          </a>
                          <a class="order-proof-link" href="<?= e($proof) ?>" target="_blank" rel="noopener noreferrer">OPEN FULL IMAGE &#8599;</a>
                        <?php else: ?>
                          <div class="order-proof order-proof-empty">NO PROOF</div>
                        <?php endif; ?>
                      </div>
                    </div>

                    <footer class="order-card-actions">
                      <a class="ghost-btn" href="api.php?action=ep_receipt_pdf&amp;ref=<?= e(rawurlencode($reference)) ?>">RECEIPT PDF &#8595;</a>
                      <?php if ($awbStatus === '' || $awbStatus === 'FAILED'): ?>
                        <button type="button" class="btn-accent order-book" data-reference="<?= e($reference) ?>"><?= $awbStatus === 'FAILED' ? 'RETRY EASYPARCEL BOOKING' : 'BOOK IN EASYPARCEL' ?></button>
                      <?php endif; ?>
                      <?php if ($trackingUrl !== ''): ?>
                        <a class="ghost-btn" target="_blank" rel="noopener noreferrer" href="<?= e($trackingUrl) ?>">TRACK PARCEL &#8599;</a>
                      <?php endif; ?>
                      <?php if ($awbUrl !== ''): ?>
                        <a class="ghost-btn" target="_blank" rel="noopener noreferrer" href="<?= e($awbUrl) ?>">AWB PDF &#8599;</a>
                      <?php endif; ?>
                      <?php if ($statusKey !== 'PAYMENT_VERIFIED' && $statusKey !== 'DISPATCHED'): ?>
                        <button type="button" class="btn-accent order-action" data-reference="<?= e($reference) ?>" data-status="PAYMENT_VERIFIED">MARK PAYMENT VERIFIED</button>
                      <?php endif; ?>
                      <?php if ($statusKey === 'PAYMENT_VERIFIED'): ?>
                        <button type="button" class="btn-accent order-action" data-reference="<?= e($reference) ?>" data-status="DISPATCHED">MARK DISPATCHED</button>
                      <?php endif; ?>
                      <?php if ($statusKey !== 'AWAITING_PAYMENT_REVIEW'): ?>
                        <button type="button" class="ghost-btn order-action" data-reference="<?= e($reference) ?>" data-status="AWAITING_PAYMENT_REVIEW">REOPEN REVIEW</button>
                      <?php endif; ?>
                      <?php if ($statusKey !== 'CANCELLED'): ?>
                        <button type="button" class="ghost-btn order-action order-cancel" data-reference="<?= e($reference) ?>" data-status="CANCELLED">CANCEL</button>
                      <?php endif; ?>
                      <span class="order-action-separator" aria-hidden="true"></span>
                      <?php if ($archived): ?>
                        <button type="button" class="ghost-btn order-restore" data-reference="<?= e($reference) ?>">RESTORE ORDER</button>
                      <?php else: ?>
                        <button type="button" class="ghost-btn order-archive" data-reference="<?= e($reference) ?>">ARCHIVE ORDER</button>
                      <?php endif; ?>
                      <button type="button" class="danger-btn order-delete" data-reference="<?= e($reference) ?>">DELETE ORDER</button>
                    </footer>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <!-- ---------- TAB 6: BACKUP ---------- -->
      <section class="tab-panel" data-panel="backup">
        <div class="panel-grid">
          <div class="panel-card">
            <h2>DROP ALERT SUBSCRIBERS</h2>
            <p class="hint">Emails and phone numbers collected from the storefront signup form.</p>
            <div class="subscriber-list" id="subscriber-list"></div>
          </div>
          <div class="panel-card">
            <h2>BACKUP &amp; RESTORE</h2>
            <p class="hint">Download a full copy of store.json or restore from a previous backup.</p>
            <div class="btn-row">
              <a class="btn-accent" href="api.php?action=backup_export">DOWNLOAD BACKUP &#8599;</a>
            </div>
            <form id="restore-form" enctype="multipart/form-data" style="margin-top:22px">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="backup_import">
              <label class="field">RESTORE FROM FILE<input type="file" name="backup_file" accept=".json,application/json" required></label>
              <button type="submit" class="ghost-btn">UPLOAD &amp; RESTORE</button>
            </form>
            <div class="form-msg" id="backup-msg"></div>
          </div>
          <div class="panel-card danger-card span-2">
            <h2>FACTORY RESET</h2>
            <p class="hint">Deletes all products, slides, settings and subscribers and restores the original NINETYNINERACING defaults. This cannot be undone — take a backup first.</p>
            <button type="button" class="danger-btn" id="reset-btn">RESET STORE TO FACTORY DEFAULTS</button>
          </div>
        </div>
      </section>
    </main>
  </div>

  <script>
    <?php
      $productViews = array_map(function ($p) { $p['artHtml'] = product_art($p); return $p; }, $store['products']);
      $slideViews = array_map(function ($s) { $s['artHtml'] = lookbook_art($s); return $s; }, $store['lookbook']);
    ?>
    window.NINE9R_ADMIN = {
      csrf: <?= json_encode($csrf) ?>,
      products: <?= json_encode($productViews, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      lookbook: <?= json_encode($slideViews, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      hero: <?= json_encode($store['hero'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
      subscribers: <?= json_encode($store['subscribers'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
    };
  </script>
<?php endif; ?>
<script src="<?= asset_url('assets/js/admin.js') ?>"></script>
<script src="<?= asset_url('assets/js/cursor.js') ?>"></script>
</body>
</html>
