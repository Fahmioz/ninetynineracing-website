<?php
/**
 * NINETYNINERACING — Shared <head>, infinite announcement marquee & sticky header.
 * Expects $store to be available in scope.
 */
require_once __DIR__ . '/storage.php';

no_store_headers();

if (!isset($store)) {
    $store = read_store();
}
nnr_currency_boot($store);
$accent = $store['theme']['accent_color'] ?? '#E10600';
$contrast = compute_contrast($accent);
$announcement = $store['theme']['announcement'] ?? 'NINETYNINERACING // DROP 01 AVAILABLE NOW';
$intensity = $store['theme']['scroll_intensity'] ?? 'full';
$lerp = (float)($store['theme']['scroll_lerp'] ?? 0.1);
$csrf = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#080808">
  <meta name="description" content="NINETYNINERACING — technical motorcycle streetwear. Reflective by design. Built for the night shift.">
  <title>NINETYNINERACING // Night Shift Drop 01</title>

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
      --scroll-progress: 0;
      --font-display: 'Barlow Condensed', 'Arial Narrow', sans-serif;
      --font-body: 'Barlow', sans-serif;
      --font-mono: 'IBM Plex Mono', monospace;
    }
  </style>
  <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('assets/css/redesign.css') ?>">
</head>
<body data-scroll-intensity="<?= e($intensity) ?>" data-scroll-lerp="<?= e($lerp) ?>">

<!-- ===== Page / action loading indicators ===== -->
<div class="page-loader" id="page-loader" aria-hidden="true">
  <div class="loader-inner">
    <div class="loader-lockup"><span>NINETYNINE</span><i>racing</i></div>
    <div class="loader-bar"><span></span></div>
    <p>LOADING DROP 01</p>
  </div>
</div>
<div class="action-overlay" id="action-overlay" hidden>
  <div class="action-card"><span class="spinner"></span><span id="action-text">PROCESSING…</span></div>
</div>

<!-- ===== Infinite left-to-right announcement marquee ===== -->
<div class="announcement-bar" aria-label="Announcements">
  <div class="marquee-wrapper">
    <?php for ($i = 0; $i < 2; $i++): ?>
      <div class="marquee-track" aria-hidden="<?= $i === 1 ? 'true' : 'false' ?>">
        <?php for ($j = 0; $j < 12; $j++): ?>
          <span class="marquee-item">
            <span class="marquee-separator" aria-hidden="true">&#9670;</span>
            <span class="marquee-text"><?= e($announcement) ?></span>
          </span>
        <?php endfor; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>

<!-- ===== Sticky header + scroll progress ===== -->
<header class="site-header" id="site-header">
  <nav class="nav-shell" aria-label="Primary">
    <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="mobile-menu">
      <span aria-hidden="true"></span>
      <span aria-hidden="true"></span>
      <span aria-hidden="true"></span>
    </button>
    <div class="nav-left">
      <a href="#catalog" class="nav-link">SHOP</a>
      <a href="#lookbook" class="nav-link">LOOKBOOK</a>
      <a href="#tech-spec" class="nav-link">TECH SPEC</a>
    </div>

    <a href="#top" class="wordmark" aria-label="NINETYNINERACING home">
      <span class="wordmark-top">NINETYNINE</span>
      <span class="wordmark-bottom">racing</span>
    </a>

    <div class="nav-right">
      <span class="scroll-hud" id="scroll-hud" aria-live="off">DEPTH // 00% · HERO</span>
      <?= nnr_currency_select_html('nav-currency', $store) ?>
      <a href="admin.php" class="admin-nav-btn" aria-label="<?= admin_logged_in() ? 'Open admin dashboard' : 'Admin login' ?>"><?= admin_logged_in() ? 'ADMIN' : 'LOGIN' ?></a>
      <button class="bag-btn" id="bag-btn" type="button" aria-label="Open bag">BAG <span id="bag-count">[0]</span></button>
    </div>
  </nav>
  <div class="scroll-progress" aria-hidden="true"></div>
</header>
<nav class="mobile-menu" id="mobile-menu" aria-label="Mobile navigation" hidden>
  <a class="mobile-menu-link" href="#catalog"><span class="mobile-menu-index">01</span><span>SHOP THE DROP</span><span class="mobile-menu-arrow" aria-hidden="true">&#8599;</span></a>
  <a class="mobile-menu-link" href="#lookbook"><span class="mobile-menu-index">02</span><span>LOOKBOOK</span><span class="mobile-menu-arrow" aria-hidden="true">&#8599;</span></a>
  <a class="mobile-menu-link" href="#tech-spec"><span class="mobile-menu-index">03</span><span>TECH SPEC</span><span class="mobile-menu-arrow" aria-hidden="true">&#8599;</span></a>
  <a class="mobile-menu-link mobile-menu-account" href="admin.php">
    <span class="mobile-menu-index">04</span>
    <span><?= admin_logged_in() ? 'ADMIN DASHBOARD' : 'ADMIN LOGIN' ?></span>
    <span class="mobile-menu-arrow" aria-hidden="true">&#8599;</span>
  </a>
  <div class="mobile-menu-note"><span>RIDE AFTER DARK</span><span>NNR // EST. 2024</span></div>
</nav>
<script src="<?= asset_url('assets/js/currency.js') ?>"></script>
