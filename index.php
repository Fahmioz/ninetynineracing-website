<?php
/**
 * NINETYNINERACING — Storefront entry point.
 */
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/art.php';

$store = read_store();
nnr_currency_boot($store);

/** Render uploaded media or a fallback. */
function media_html(string $path, string $type, string $fallback, string $class = ''): string
{
    if ($path === '') {
        return $fallback;
    }
    $p = e($path);
    // Trust either the stored type or the file extension so every media slot
    // renders a <video> for uploaded video regardless of how it was saved.
    if ($type === 'video' || preg_match('~\.(mp4|webm)(\?|$)~i', $path)) {
        return '<video class="' . e($class) . '" src="' . $p . '" autoplay muted loop playsinline preload="metadata"></video>';
    }
    return '<img class="' . e($class) . '" src="' . $p . '" alt="" loading="lazy">';
}

/** Render a swipeable product media track; preserves original colors. */
function render_product_media_track(array $media, string $fallback, string $class = 'media-el'): string
{
    if ($media === []) return $fallback;
    $html = '<div class="product-media-track" tabindex="0" aria-label="Product images; swipe horizontally">';
    foreach ($media as $entry) {
        $path = (string)($entry['path'] ?? '');
        $type = (string)($entry['type'] ?? 'image');
        $html .= '<div class="product-media-slide">' . media_html($path, $type, $fallback, $class) . '</div>';
    }
    return $html . '</div>';
}

/** Render the hero background media. */
function hero_media(array $hero): string
{
    $type = $hero['media_type'] ?? 'grid';
    $path = $hero['media_path'] ?? '';
    if (($type === 'video' || preg_match('~\.(mp4|webm)(\?|$)~i', $path)) && $path !== '') {
        return '<video class="hero-media-el" src="' . e($path) . '" autoplay muted loop playsinline preload="auto"></video>';
    }
    if ($type === 'image' && $path !== '') {
        return '<img class="hero-media-el" src="' . e($path) . '" alt="">';
    }
    // Default animated technical grid.
    return <<<'SVG'
<svg class="hero-media-el hero-grid" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <radialGradient id="hero-glow" cx="50%" cy="55%" r="65%">
      <stop offset="0%" stop-color="#1d1d1d"/><stop offset="100%" stop-color="#080808"/>
    </radialGradient>
    <pattern id="hero-grid-p" width="60" height="60" patternUnits="userSpaceOnUse">
      <path d="M60 0 H0 V60" fill="none" stroke="#ffffff" stroke-opacity="0.05" stroke-width="1"/>
    </pattern>
  </defs>
  <rect width="1600" height="900" fill="url(#hero-glow)"/>
  <rect width="1600" height="900" fill="url(#hero-grid-p)"/>
  <g fill="none" stroke="var(--accent-color)" stroke-opacity="0.5" stroke-width="1">
    <circle cx="1180" cy="430" r="260" stroke-dasharray="5 14"/>
    <circle cx="1180" cy="430" r="180"/>
    <path d="M1180 120 V740 M870 430 H1490"/>
  </g>
  <g fill="#262626">
    <circle cx="1180" cy="170" r="4"/><circle cx="1180" cy="690" r="4"/>
    <circle cx="920" cy="430" r="4"/><circle cx="1440" cy="430" r="4"/>
  </g>
  <g font-family="monospace" font-size="14" fill="#52525B" letter-spacing="2">
    <text x="40" y="60">FIG 01 — REFLECTIVE ARRAY / NNR</text>
    <text x="1560" y="860" text-anchor="end">SYS.ONLINE // TRACK MODE</text>
  </g>
</svg>
SVG;
}

$hero = $store['hero'];
$headline = str_replace('\n', '<br>', e($hero['headline'] ?? 'BUILT FOR THE\nNIGHT SHIFT'));
$slides = $store['lookbook'];
usort($slides, fn($a, $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));
$products = $store['products'];
usort($products, fn($a, $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));
$slideCount = max(count($slides), 1);
$csrf = csrf_token();

include __DIR__ . '/includes/header.php';
?>

<main id="top">

  <!-- ============ HERO ============ -->
  <section class="hero" id="hero" data-scroll-intensity="full">
    <div class="hero-media" data-hero-media><?= hero_media($hero) ?></div>
    <div class="hero-watermark" data-hero-watermark aria-hidden="true">99</div>
    <div class="hero-watermark-sub" aria-hidden="true">NINETYNINE RACING</div>
    <div class="hero-scrim" aria-hidden="true"></div>

    <div class="hero-copy" data-hero-copy>
      <div class="eyebrow"><span class="dot"></span> <?= e(storefront_text('hero_eyebrow')) ?></div>
      <h1 class="hero-title"><?= $headline ?></h1>
      <p class="hero-sub"><?= e($hero['subheadline'] ?? '') ?></p>
      <div class="hero-actions">
        <a href="#catalog" class="hero-shop-link"><?= e($hero['cta_text'] ?? 'SHOP ALL') ?> <span>&#8594;</span></a>
      </div>
    </div>

    <div class="hero-side" aria-hidden="true">
      <span>NNR // EST. 2024</span>
      <span>REFLECTIVE BY DESIGN</span>
    </div>
    <div class="hero-scroll-cue" aria-hidden="true"><span>SCROLL TO ENTER</span><i></i></div>
    <div class="hero-index" aria-hidden="true">01 / 04</div>
  </section>

  <!-- ============ LOOKBOOK RUNWAY ============ -->
  <section class="lookbook-runway" id="lookbook">
    <div class="lookbook-stage">
      <div class="lookbook-head">
        <div>
          <div class="section-kicker"><?= e(storefront_text('lookbook_kicker')) ?></div>
          <h2 class="section-title"><?= e(storefront_text('lookbook_title')) ?></h2>
        </div>
        <div class="frame-readout">
          <span><span id="frame-current">01</span> <i>/</i> <span id="frame-total"><?= str_pad((string)$slideCount, 2, '0', STR_PAD_LEFT) ?></span></span>
          <span class="lookbook-swipe-hint"><?= e(storefront_text('lookbook_swipe_hint')) ?></span>
        </div>
      </div>

      <div class="lookbook-viewport" id="lookbook-viewport" role="region" aria-label="Lookbook photo carousel" tabindex="0">
        <div class="lookbook-track" id="lookbook-track" data-lookbook-track>
          <?php foreach ($slides as $i => $slide): ?>
            <article class="lookbook-card" data-slide="<?= $i ?>" data-title="<?= e($slide['title'] ?? '') ?>">
              <div class="lookbook-media">
                <?= media_html($slide['media_path'] ?? '', $slide['media_type'] ?? 'image', lookbook_art($slide), 'lookbook-media-el') ?>
                <div class="lookbook-media-parallax" data-slide-parallax></div>
                <span class="lookbook-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
              </div>
              <div class="lookbook-card-meta">
                <h3><?= e($slide['title'] ?? 'UNTITLED') ?></h3>
                <p><?= e($slide['caption'] ?? '') ?></p>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="lookbook-controls">
        <div class="scrubber"><span class="scrubber-fill" id="scrubber-fill"></span></div>
        <div class="frame-markers" id="frame-markers">
          <?php foreach ($slides as $i => $slide): ?>
            <button class="frame-marker<?= $i === 0 ? ' active' : '' ?>" type="button" data-frame="<?= $i ?>" aria-label="Jump to frame <?= $i + 1 ?>"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></button>
          <?php endforeach; ?>
        </div>
        <div class="lookbook-nav" aria-label="Lookbook playback controls">
          <button class="lookbook-arrow" type="button" data-slide-step="-1" aria-label="Previous photo">&#8592;</button>
          <button class="lookbook-autoplay" id="lookbook-autoplay" type="button" aria-pressed="false">PAUSE AUTO</button>
          <button class="lookbook-arrow" type="button" data-slide-step="1" aria-label="Next photo">&#8594;</button>
        </div>
      </div>
    </div>
  </section>

  <!-- ============ TECH SPEC ============ -->
  <section class="tech-spec" id="tech-spec">
    <div class="tech-sticky">
      <div class="section-kicker"><?= e(storefront_text('tech_kicker')) ?></div>
      <h2 class="section-title"><?= e(storefront_text('tech_title')) ?></h2>
      <div class="tech-readout" aria-hidden="true">
        <span>COMPONENT <b id="tech-current">01</b> / 04</span>
        <span class="tech-readout-track"><i id="tech-progress"></i></span>
      </div>
      <div class="garment-diagram">
        <div class="tech-orbit" aria-hidden="true"><i></i><i></i><i></i></div>
        <div class="tech-scanner" aria-hidden="true"></div>
        <div class="garment-artwork">
          <img class="garment-svg" src="<?= e(asset_url('assets/images/tech-hoodie.png')) ?>" alt="Front view of a white hooded sweatshirt">
          <svg class="garment-hotspots" viewBox="0 0 350 350" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <g class="garment-detail" data-detail="1" fill="none" stroke="var(--accent-color)" stroke-width="2">
              <path d="M118 160 H232 M115 170 H235 M114 180 H236 M116 190 H234 M120 200 H230" stroke-opacity=".55"/>
            </g>
            <g class="garment-detail" data-detail="2" fill="none" stroke="var(--accent-color)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
              <path d="M119 88 C101 99 84 124 72 153 L57 196 M231 88 C251 102 274 132 289 163 L300 198"/>
            </g>
            <g class="garment-detail" data-detail="3" fill="none" stroke="var(--accent-color)" stroke-width="2.5" stroke-linecap="round">
              <path d="M111 130 C106 171 105 221 108 265 M239 130 C245 171 245 221 242 265 M116 258 Q175 273 234 258"/>
            </g>
            <g class="garment-detail" data-detail="4" fill="none" stroke="var(--accent-color)" stroke-width="3" stroke-linecap="round">
              <path d="M158 87 L164 139 M194 87 L188 139"/>
              <circle cx="158" cy="87" r="3" fill="var(--accent-color)" stroke="none"/>
              <circle cx="194" cy="87" r="3" fill="var(--accent-color)" stroke="none"/>
            </g>
            <g class="hotspot-ring" data-hotspot="1"><circle cx="175" cy="177" r="14"/><text x="175" y="181">1</text></g>
            <g class="hotspot-ring" data-hotspot="2"><circle cx="278" cy="157" r="14"/><text x="278" y="161">2</text></g>
            <g class="hotspot-ring" data-hotspot="3"><circle cx="91" cy="211" r="14"/><text x="91" y="215">3</text></g>
            <g class="hotspot-ring" data-hotspot="4"><circle cx="176" cy="111" r="14"/><text x="176" y="115">4</text></g>
          </svg>
        </div>
        <div class="tech-callout"><span>LIVE COMPONENT ANALYSIS</span><b id="tech-callout">FABRIC / 520 GSM</b></div>
        <button class="flash-mode-btn" id="flash-mode-btn" type="button" aria-pressed="false">&#9679; FLASH / REFLECTIVE MODE: OFF</button>
      </div>
    </div>

    <div class="tech-scroll">
      <div class="spec-block" data-spec="1" data-callout="FABRIC / 520 GSM">
        <span class="spec-num">01 / FABRIC</span>
        <h3>520GSM HEAVYWEIGHT FLEECE</h3>
        <p>Brushed-back cotton fleece at 520 grams per square metre. Dense, structured and built to hold its shape through winter rides and repeated washes.</p>
        <div class="spec-meta"><span>WEIGHT // 520 GSM</span><span>COMP // 80% COTTON 20% POLY</span></div>
      </div>
      <div class="spec-block" data-spec="2" data-callout="VISIBILITY / 3M REFLECTIVE">
        <span class="spec-num">02 / VISIBILITY</span>
        <h3>3M&trade; REFLECTIVE PIPING &amp; LOGOS</h3>
        <p>Certified reflective tape runs across the shoulder line and down the sleeves. Hit it with light and the entire garment ignites — exactly what the night shift needs.</p>
        <div class="spec-meta"><span>RETROREFLECTIVE // 3M&trade;</span><span>CANDELA // 450 cd/lx/m&sup2;</span></div>
      </div>
      <div class="spec-block" data-spec="3" data-callout="CUT / ARTICULATED FIT">
        <span class="spec-num">03 / CUT</span>
        <h3>DROP-SHOULDER RIDING CUT</h3>
        <p>An oversized drop-shoulder pattern with articulated sleeves for full lock-to-lock movement. Rides comfortably over a hoodie or stands alone as a layer.</p>
        <div class="spec-meta"><span>FIT // BOXY</span><span>MOVEMENT // ARTICULATED</span></div>
      </div>
      <div class="spec-block" data-spec="4" data-callout="HARDWARE / MATTE FINISH">
        <span class="spec-num">04 / HARDWARE</span>
        <h3>CUSTOM MATTE HARDWARE</h3>
        <p>Die-cast zips, matte silicone branding and laser-etched pulls. Every contact point is designed in-house and finished without a single shine.</p>
        <div class="spec-meta"><span>FINISH // MATTE</span><span>BRANDING // LASER ETCH</span></div>
      </div>
    </div>
  </section>

  <!-- ============ CATALOG ============ -->
  <section class="catalog" id="catalog">
    <div class="catalog-head">
      <div>
        <div class="section-kicker"><?= e(storefront_text('catalog_kicker')) ?></div>
        <h2 class="section-title"><?= e(storefront_text('catalog_title')) ?></h2>
      </div>
      <div class="catalog-tools">
        <div class="filter-tabs" id="filter-tabs" role="tablist">
          <button class="filter-tab active" data-filter="ALL" role="tab" aria-selected="true">ALL</button>
          <button class="filter-tab" data-filter="HOODIES" role="tab">HOODIES</button>
          <button class="filter-tab" data-filter="OUTERWEAR" role="tab">OUTERWEAR</button>
          <button class="filter-tab" data-filter="TEES" role="tab">TEES</button>
          <button class="filter-tab" data-filter="ACCESSORIES" role="tab">ACCESSORIES</button>
        </div>
        <label class="sort-wrap">SORT
          <select id="sort-select">
            <option value="featured">FEATURED / CUSTOM ORDER</option>
            <option value="price-asc">PRICE: LOW &ndash; HIGH</option>
            <option value="price-desc">PRICE: HIGH &ndash; LOW</option>
          </select>
        </label>
      </div>
    </div>
    <div class="catalog-count" id="catalog-count">SHOWING <?= count($products) ?> STYLES</div>

    <div class="product-grid" id="product-grid">
      <?php foreach ($products as $i => $p): ?>
        <?php
          $stagger = ($i % 4) * 0.08;
          $price = nnr_money((float)$p['price'], null, $store);
          $sizes = $p['sizes'] ?? [];
          $firstSize = '';
          foreach ($sizes as $s) {
              if (!in_array($s, $p['sold_out'] ?? [], true)) { $firstSize = $s; break; }
          }
          $dataProduct = e(json_encode([
              'id' => $p['id'], 'name' => $p['name'], 'sku' => $p['sku'],
              'category' => $p['category'], 'price' => $p['price'],
              'badge' => $p['badge'] ?? '', 'material' => $p['material'] ?? '',
              'fit' => $p['fit'] ?? '', 'description' => $p['description'] ?? '',
              'sizes' => $sizes, 'sold_out' => $p['sold_out'] ?? [],
              'image' => $p['image'] ?? '', 'image_type' => $p['image_type'] ?? 'image',
              'images' => product_image_entries($p),
              'art' => $p['art'] ?? 'reflective',
          ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        ?>
        <article class="product-card reveal" data-category="<?= e($p['category']) ?>" data-price="<?= e($p['price']) ?>" data-order="<?= $i ?>" data-product='<?= $dataProduct ?>' style="--stagger: <?= $stagger ?>s">
          <div class="card-media">
            <div class="media-layer media-normal"><?= render_product_media_track(product_image_entries($p), product_art($p, false), 'media-el') ?></div>
            <div class="media-layer media-flash"><?= render_product_media_track(product_image_entries($p), product_art($p, true), 'media-el') ?></div>
            <?php if (!empty($p['badge'])): ?><span class="card-badge"><?= e($p['badge']) ?></span><?php endif; ?>
            <button class="flash-toggle" type="button" aria-label="Toggle reflective flash preview">&#9679; FLASH</button>
          </div>
          <div class="card-info">
            <div class="card-sku-row"><span class="card-sku"><?= e($p['sku']) ?></span><span class="card-price"><?= $price ?></span></div>
            <h3 class="card-name"><?= e($p['name']) ?></h3>
            <div class="card-material"><?= e($p['material']) ?> <i>//</i> <?= e($p['fit']) ?></div>
            <button class="add-product" type="button">ADD PRODUCT <span>&#8599;</span></button>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <div class="empty-state" id="empty-state" hidden>NO STYLES MATCH THIS FILTER.</div>
  </section>

  <!-- ============ FEATURE STRIP ============ -->
  <section class="drop-policy" id="materials">
    <div class="policy-col">
      <span class="policy-num">01</span>
      <h3>REFLECTIVE MATERIAL</h3>
      <p>MADE TO BE VISIBLE</p>
    </div>
    <div class="policy-col">
      <span class="policy-num">02</span>
      <h3>COOLBREEZE TECH</h3>
      <p>MADE TO KEEP YOU COOL</p>
    </div>
    <div class="policy-col">
      <span class="policy-num">03</span>
      <h3><?= e(storefront_text('drop_alert_title')) ?></h3>
      <p>MADE IN LIMITED PIECES</p>
    </div>
  </section>

  <section class="signup">
    <div class="signup-inner">
      <div>
        <div class="section-kicker">[ 05 ] STAY IN THE LOOP</div>
        <h2 class="section-title">DROP ALERTS</h2>
        <p>Get notified when the next batch goes live. No noise, just drops.</p>
      </div>
      <form class="signup-form" id="signup-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="email" name="email" id="signup-email" placeholder="EMAIL OR PHONE NUMBER" autocomplete="email" required>
        <button type="submit" class="btn btn-accent">JOIN THE LIST <span>&#8599;</span></button>
        <div class="form-msg" id="signup-msg" role="status"></div>
      </form>
    </div>
  </section>
</main>

<footer class="site-footer">
  <div class="footer-top">
    <div class="footer-brand">
      <div class="footer-logo">
        <span class="wordmark-top">NINETYNINE</span>
        <span class="wordmark-bottom">racing</span>
      </div>
      <p>TECHNICAL MOTORCYCLE STREETWEAR.<br>REFLECTIVE BY DESIGN.</p>
    </div>
    <div class="footer-links">
      <div><h4>SHOP</h4><a href="#catalog">All Products</a><a href="#catalog">Hoodies</a><a href="#catalog">Outerwear</a><a href="#catalog">Accessories</a></div>
      <div><h4>INFO</h4><a href="#lookbook">Lookbook</a><a href="#tech-spec">Tech Spec</a><a href="#top">Drop Protocol</a><a href="mailto:hello@ninetynineracing.co">Contact</a></div>
      <div><h4>SOCIAL</h4><a href="https://instagram.com/ninetynineracing" target="_blank" rel="noopener">@NINETYNINERACING</a><a href="#top">TikTok</a><a href="#top">YouTube</a></div>
    </div>
  </div>
  <div class="footer-bottom">
    <span>&copy; <?= date('Y') ?> NINETYNINERACING. ALL RIGHTS RESERVED.</span>
    <span>BUILT FOR THE NIGHT SHIFT // NNR-2024</span>
    <a href="admin.php" class="admin-link">[ ADMIN CMS ]</a>
  </div>
  <div class="footer-wordmark" aria-hidden="true">
    <span class="footer-wordmark-top">NINETYNINE</span>
    <span class="footer-wordmark-bottom">racing</span>
  </div>
</footer>

<!-- ===== Cart drawer ===== -->
<div class="drawer-overlay" id="drawer-overlay" hidden></div>
<aside class="cart-drawer" id="cart-drawer" aria-label="Shopping bag" aria-hidden="true">
  <div class="drawer-head">
    <h2>YOUR BAG <span id="drawer-count">[0]</span></h2>
    <button class="drawer-close" id="drawer-close" type="button" aria-label="Close bag">&times;</button>
  </div>
  <div class="shipping-progress">
    <div class="shipping-copy"><span id="shipping-message">FIXED J&amp;T PICKUP SHIPPING</span><span id="shipping-remaining"><?= e(nnr_money(10, null, $store)) ?>+</span></div>
    <div class="shipping-bar"><span id="shipping-fill"></span></div>
  </div>
  <div class="cart-items" id="cart-items"></div>
  <div class="cart-empty" id="cart-empty">YOUR BAG IS EMPTY. <a href="#catalog" id="empty-shop-link">SHOP THE DROP &#8599;</a></div>
  <div class="cart-foot">
    <div class="cart-subtotal"><span>SUBTOTAL</span><strong id="cart-subtotal"><?= e(nnr_money(0, null, $store)) ?></strong></div>
    <p class="cart-note">Fixed J&amp;T pickup shipping from <?= e(nnr_money(10, null, $store)) ?>. Payment is settled in MYR (RM).</p>
    <button class="btn btn-accent checkout-btn" id="checkout-btn" type="button">CHECKOUT <span>&#8599;</span></button>
  </div>
</aside>

<!-- ===== Quick view modal ===== -->
<div class="modal" id="modal" hidden>
  <div class="modal-backdrop" data-modal-close></div>
  <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modal-name">
    <button class="modal-close" type="button" data-modal-close aria-label="Close">&times;</button>
    <div class="modal-media" id="modal-media">
      <div class="modal-media-stage" id="modal-media-stage"></div>
      <span class="media-count" id="modal-count"></span>
      <button class="media-nav media-prev" id="modal-prev" type="button" aria-label="Previous image">&#8592;</button>
      <button class="media-nav media-next" id="modal-next" type="button" aria-label="Next image">&#8594;</button>
      <div class="media-dots" id="modal-dots" aria-label="Choose image"></div>
    </div>
    <div class="modal-info">
      <span class="section-kicker" id="modal-sku">SKU</span>
      <h2 id="modal-name">PRODUCT</h2>
      <p class="modal-desc" id="modal-desc"></p>
      <div class="modal-specs" id="modal-specs"></div>
      <div class="modal-size-label">SELECT SIZE</div>
      <div class="size-pills" id="modal-sizes"></div>
      <div class="modal-purchase">
        <div class="qty-stepper">
          <button type="button" id="qty-minus" aria-label="Decrease">&minus;</button>
          <span id="qty-value">1</span>
          <button type="button" id="qty-plus" aria-label="Increase">+</button>
        </div>
        <button class="btn btn-accent modal-add" id="modal-add" type="button">ADD TO BAG <span>&#8599;</span></button>
      </div>
      <div class="modal-price" id="modal-price"><?= e(nnr_money(0, null, $store)) ?></div>
    </div>
  </div>
</div>

<script>
  window.NINE9R = {
    csrf: <?= json_encode($csrf) ?>,
    accent: <?= json_encode($store['theme']['accent_color'] ?? '#E10600') ?>,
    announcement: <?= json_encode($store['theme']['announcement'] ?? '') ?>,
    currency: <?= json_encode(nnr_currency_client_config($store), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    storeVersion: <?= json_encode(filemtime(STORE_FILE) ?: 0) ?>
  };
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js"></script>
<script src="<?= asset_url('assets/js/scroll-engine.js') ?>"></script>
<script src="<?= asset_url('assets/js/app.js') ?>"></script>
<script src="<?= asset_url('assets/js/cursor.js') ?>"></script>
</body>
</html>
