<?php
/**
 * NINETYNINERACING — EasyParcel OAuth callback.
 * Register this URL in the EasyParcel Developer Hub app's Allowed Redirect URIs.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/easyparcel.php';

no_store_headers();

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));
$error = '';

if (!admin_logged_in()) {
    $error = 'ADMIN SESSION EXPIRED — LOG IN TO admin.php AND TRY AGAIN.';
} elseif ($state === '' || empty($_SESSION['ep_oauth_state']) || !hash_equals((string)$_SESSION['ep_oauth_state'], $state)) {
    $error = 'INVALID STATE — THE AUTHORIZATION REQUEST COULD NOT BE VERIFIED.';
} elseif ($code === '') {
    $error = trim((string)($_GET['error_description'] ?? $_GET['error'] ?? '')) ?: 'NO AUTHORIZATION CODE RECEIVED.';
} else {
    $result = ep_exchange_token(ep_settings(), 'authorization_code', $code);
    if (!$result['ok']) {
        $error = 'COULD NOT CONNECT: ' . $result['error'];
    }
}
// Keep the state on transient failures so the callback can be retried safely.
if ($error === '' || strpos($error, 'INVALID STATE') === 0 || strpos($error, 'ADMIN SESSION') === 0) {
    unset($_SESSION['ep_oauth_state']);
}

$store = read_store();
$accent = $store['theme']['accent_color'] ?? '#E10600';
$contrast = compute_contrast($accent);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>EASYPARCEL CONNECTION // NINETYNINERACING</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>
    :root { --accent: <?= e($accent) ?>; --contrast: <?= e($contrast) ?>; }
    body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:#080808; color:#F5F5F5; font-family:'IBM Plex Mono',monospace; }
    .box { width:min(520px,100%); border:1px solid #222; background:#111; padding:48px 36px; text-align:center; }
    .kicker { font-size:10px; letter-spacing:.2em; color:#A1A1AA; }
    h1 { font-family:'Barlow Condensed',sans-serif; font-size:44px; text-transform:uppercase; letter-spacing:-.03em; margin:14px 0; }
    h1 span { color:var(--accent); }
    p { color:#A1A1AA; line-height:1.7; font-size:13px; }
    .err { border:1px solid var(--accent); padding:14px; color:#F5F5F5; font-size:12px; }
    a { display:inline-block; margin-top:22px; background:var(--accent); color:var(--contrast); text-decoration:none; padding:14px 22px; font-size:11px; letter-spacing:.14em; }
  </style>
</head>
<body>
  <div class="box">
    <div class="kicker">// EASYPARCEL // OAUTH</div>
    <?php if ($error === ''): ?>
      <h1>ACCOUNT <span>CONNECTED.</span></h1>
      <p>Your EasyParcel account is now linked. The environment (Sandbox or Live) follows the account you authorized. You can close this window and return to the admin panel.</p>
    <?php else: ?>
      <h1>CONNECTION <span>FAILED.</span></h1>
      <p class="err"><?= e($error) ?></p>
    <?php endif; ?>
    <a href="admin.php">RETURN TO ADMIN PANEL &#8599;</a>
  </div>
  <script>
    if (window.opener && !window.opener.closed) {
      window.opener.location.href = 'admin.php';
      window.close();
    }
  </script>
</body>
</html>
