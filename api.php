<?php
/**
 * NINETYNINERACING — REST-style JSON + multipart endpoint.
 */
require_once __DIR__ . '/includes/config.php'; // session_start() runs here, before any output.
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/easyparcel.php';
require_once __DIR__ . '/includes/booking.php';
require_once __DIR__ . '/includes/pdf.php';
require_once __DIR__ . '/includes/receipt.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

/* ---------------- EasyParcel on-site checkout helpers ---------------- */
function ep_cart_subtotal(): float
{
    $sum = 0.0;
    foreach (($_SESSION['cart'] ?? []) as $item) {
        $sum += (float)($item['price'] ?? 0) * (int)($item['qty'] ?? 0);
    }
    return round($sum, 2);
}

/** Build the Open API `item` array from the PHP session cart (server-side prices). */
function ep_cart_items(array $settings): array
{
    return ep_order_items(array_values($_SESSION['cart'] ?? []), $settings);
}

/**
 * Validate + sanitise the receiver form. Never trust posted values directly.
 * @return array{0:?array,1:string} [fields, error]
 */
function ep_validate_delivery(array $src): array
{
    $name = trim(mb_substr((string)($src['receiver_name'] ?? ''), 0, 100));
    if (mb_strlen($name) < 2) return [null, 'INVALID_NAME'];

    $phone = preg_replace('/[^0-9]/', '', (string)($src['receiver_phone'] ?? ''));
    if (strlen($phone) < 7 || strlen($phone) > 14) return [null, 'INVALID_PHONE'];

    $email = trim(mb_substr((string)($src['receiver_email'] ?? ''), 0, 150));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [null, 'INVALID_EMAIL'];

    $addr1 = trim(mb_substr((string)($src['receiver_addr1'] ?? ''), 0, 150));
    if (mb_strlen($addr1) < 3) return [null, 'INVALID_ADDRESS'];
    $addr2 = trim(mb_substr((string)($src['receiver_addr2'] ?? ''), 0, 150));

    $city = trim(mb_substr((string)($src['receiver_city'] ?? ''), 0, 80));
    if (mb_strlen($city) < 2) return [null, 'INVALID_CITY'];

    $stateInput = trim(mb_substr((string)($src['receiver_state'] ?? ''), 0, 60));
    $state = '';
    foreach (ep_malaysian_states() as $candidate) {
        if (strcasecmp($candidate, $stateInput) === 0) { $state = $candidate; break; }
    }
    if ($state === '') return [null, 'INVALID_STATE'];

    $code = trim((string)($src['receiver_postcode'] ?? ''));
    if (!preg_match('/^[0-9]{4,5}$/', $code)) return [null, 'INVALID_POSTCODE'];

    return [[
        'receiver' => [
            'name' => $name,
            'company' => trim(mb_substr((string)($src['receiver_company'] ?? ''), 0, 60)),
            'phone_number_country_code' => 'MY',
            'phone_number' => $phone,
            'email' => $email,
            'address_1' => $addr1,
            'address_2' => $addr2,
            'postcode' => $code,
            'city' => $city,
            'subdivision_code' => ep_state_code($state),
            'country_code' => 'MY',
        ],
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
        'state' => $state,
        'postcode' => $code,
    ], ''];
}

/**
 * Validate the checkout address for the no-AWB order queue. Malaysian
 * addresses keep the strict postcode format; SG / Brunei / overseas accept
 * their local formats because the admin books the shipment manually.
 *
 * @return array{0:?array,1:string} [fields, error]
 */
function ep_validate_order_delivery(array $src): array
{
    $name = trim(mb_substr((string)($src['receiver_name'] ?? ''), 0, 100));
    if (mb_strlen($name) < 2) return [null, 'INVALID_NAME'];

    $phone = preg_replace('/[^0-9]/', '', (string)($src['receiver_phone'] ?? ''));
    if (strlen($phone) < 7 || strlen($phone) > 14) return [null, 'INVALID_PHONE'];

    $email = trim(mb_substr((string)($src['receiver_email'] ?? ''), 0, 150));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [null, 'INVALID_EMAIL'];

    $addr1 = trim(mb_substr((string)($src['receiver_addr1'] ?? ''), 0, 150));
    if (mb_strlen($addr1) < 3) return [null, 'INVALID_ADDRESS'];
    $addr2 = trim(mb_substr((string)($src['receiver_addr2'] ?? ''), 0, 150));

    $city = trim(mb_substr((string)($src['receiver_city'] ?? ''), 0, 80));
    if (mb_strlen($city) < 2) return [null, 'INVALID_CITY'];

    $state = trim(mb_substr((string)($src['receiver_state'] ?? ''), 0, 60));
    if ($state === 'OTHER') {
        $otherState = trim(mb_substr((string)($src['receiver_state_other'] ?? ''), 0, 60));
        if (mb_strlen($otherState) < 2) return [null, 'INVALID_STATE'];
        $state = $otherState;
    }
    if (mb_strlen($state) < 2) return [null, 'INVALID_STATE'];

    $country = strtoupper(trim((string)($src['receiver_country'] ?? 'MY')));
    $countries = ep_countries();
    if (!isset($countries[$country])) return [null, 'INVALID_COUNTRY'];

    if ($country === 'OTHER') {
        $otherCountry = trim(mb_substr((string)($src['receiver_country_other'] ?? ''), 0, 80));
        if (mb_strlen($otherCountry) < 2) return [null, 'INVALID_COUNTRY_NAME'];
        $countryName = $otherCountry;
    } else {
        $countryName = $countries[$country];
    }

    $code = trim(mb_substr((string)($src['receiver_postcode'] ?? ''), 0, 12));
    if ($country === 'MY') {
        if (!preg_match('/^[0-9]{4,5}$/', $code)) return [null, 'INVALID_POSTCODE'];
    } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{2,15}$/', $code)) {
        return [null, 'INVALID_POSTCODE'];
    }

    $company = trim(mb_substr((string)($src['receiver_company'] ?? ''), 0, 60));

    // Malayisan states must match the Open API subdivision codes for booking.
    $stateCanonical = $state;
    if ($country === 'MY') {
        foreach (ep_malaysian_states() as $candidate) {
            if (strcasecmp($candidate, $state) === 0) { $stateCanonical = $candidate; break; }
        }
    }
    $subdivision = ep_province_code($country, $country === 'MY' ? $stateCanonical : $state);
    $phoneCountry = strtoupper(trim((string)($src['receiver_phone_country_code'] ?? '')));
    if ($phoneCountry === '') $phoneCountry = $country === 'OTHER' ? 'MY' : $country;
    $phoneCountries = [];
    foreach (ep_phone_country_codes() as $phoneRow) $phoneCountries[strtoupper((string)($phoneRow['code'] ?? ''))] = true;
    if (!isset($phoneCountries[$phoneCountry])) $phoneCountry = $country === 'OTHER' ? 'MY' : $country;

    return [[
        'name' => $name,
        'company' => $company,
        'phone' => $phone,
        'email' => $email,
        'address_1' => $addr1,
        'address_2' => $addr2,
        'city' => $city,
        'state' => $stateCanonical,
        'postcode' => $code,
        'country' => $country,
        'country_name' => $countryName,
        'receiver' => [
            'name' => $name,
            'company' => $company,
            'phone_number_country_code' => $phoneCountry,
            'phone_number' => $phone,
            'email' => $email,
            'address_1' => $addr1,
            'address_2' => $addr2,
            'postcode' => $code,
            'city' => $city,
            'state' => $stateCanonical,
            'subdivision_code' => $subdivision,
            'country_code' => $country === 'OTHER' ? '' : $country,
        ],
    ], ''];
}

/** Save the uploaded payment receipt (base64 data URL) and return its path. */
function ep_payment_proof(array $src): array
{
    $data = trim((string)($src['payment_proof_base64'] ?? ''));
    if ($data === '') return ['', 'NO_PROOF'];
    if (!preg_match('~^data:image/(png|jpeg|webp);base64,(.+)$~s', $data, $m)) {
        return ['', 'INVALID_PROOF'];
    }
    $binary = base64_decode($m[2], true);
    if ($binary === false || strlen($binary) < 100 || strlen($binary) > 4 * 1024 * 1024) {
        return ['', 'PROOF_TOO_LARGE'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($binary);
    $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) return ['', 'INVALID_PROOF'];

    $dir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'proofs';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return ['', 'PROOF_DIR_ERROR'];
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    if (file_put_contents($path, $binary) === false) return ['', 'PROOF_SAVE_FAILED'];
    @chmod($path, 0644);
    return ['uploads/proofs/' . $filename, ''];
}

/* ---------------- Public: live EasyParcel courier rates ---------------- */
if ($action === 'ep_rates') {
    require_post();
    if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);
    if (empty($_SESSION['cart'])) json_response(['ok' => false, 'error' => 'EMPTY_CART'], 400);

    $settings = ep_settings();
    if (!ep_configured($settings)) json_response(['ok' => false, 'error' => 'NOT_CONFIGURED'], 403);

    [$delivery, $error] = ep_validate_delivery($_POST);
    if ($error !== '') json_response(['ok' => false, 'error' => $error], 400);

    $sender = ep_sender($settings);
    if ($sender['postcode'] === '') json_response(['ok' => false, 'error' => 'SENDER_NOT_CONFIGURED'], 400);

    $token = ep_access_token($settings);
    if (!$token['ok']) json_response(['ok' => false, 'error' => $token['error']], 401);

    $parcel = $settings['parcel'];
    $payload = [
        'api_rate_on' => true,
        'shipment' => [[
            'sender' => [
                'postcode' => $sender['postcode'],
                'subdivision_code' => $sender['subdivision_code'],
                'country' => 'MY',
            ],
            'receiver' => [
                'postcode' => $delivery['receiver']['postcode'],
                'subdivision_code' => $delivery['receiver']['subdivision_code'],
                'country' => 'MY',
            ],
            'parcel_value' => ep_cart_subtotal(),
            'weight' => max(0.01, min(50, (float)($parcel['weight'] ?? 0.5))),
            'width' => max(1, min(200, (float)($parcel['width'] ?? 25))),
            'length' => max(1, min(200, (float)($parcel['length'] ?? 30))),
            'height' => max(1, min(200, (float)($parcel['height'] ?? 10))),
        ]],
    ];

    $response = ep_api('shipment/quotations', $payload, $token['token']);
    if (!$response['ok']) {
        json_response(['ok' => false, 'error' => 'EASYPARCEL_ERROR', 'detail' => $response['error']], 502);
    }
    json_response([
        'ok' => true,
        'rates' => ep_normalize_rates($response['data']),
        'currency' => 'MYR',
    ]);
}

/* ---------------- Public: book in EasyParcel + save for payment review ---------------- */
if ($action === 'ep_place_order') {
    require_post();
    if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);

    // If a previous request saved + cleared the cart but its response was lost,
    // allow a retry to collect the already-created order instead of EMPTY_CART.
    if (empty($_SESSION['cart'])) {
        $retryReference = (string)($_SESSION['ep_checkout_ref'] ?? '');
        $existingOrder = $retryReference !== '' ? find_order($retryReference) : null;
        if (is_array($existingOrder)) {
            $_SESSION['ep_last_order'] = $existingOrder;
            unset($_SESSION['ep_checkout_ref'], $_SESSION['ep_booking_key'], $_SESSION['ep_checkout_hash']);
            json_response(['ok' => true, 'order' => $existingOrder, 'duplicate' => true]);
        }
        json_response(['ok' => false, 'error' => 'EMPTY_CART'], 400);
    }

    // A retry after a lost response must not create a second order or AWB.
    // The reference/booking key are stable for this cart until success.
    $cartHash = hash('sha256', json_encode(array_values($_SESSION['cart'])));
    if (($_SESSION['ep_checkout_hash'] ?? '') !== $cartHash) {
        unset($_SESSION['ep_checkout_ref'], $_SESSION['ep_booking_key']);
        $_SESSION['ep_checkout_hash'] = $cartHash;
    }
    if (empty($_SESSION['ep_checkout_ref'])) {
        $_SESSION['ep_checkout_ref'] = 'NNR-' . strtoupper(bin2hex(random_bytes(3)));
    }
    $reference = (string)$_SESSION['ep_checkout_ref'];

    $existingOrder = find_order($reference);
    if (is_array($existingOrder)) {
        $_SESSION['ep_last_order'] = $existingOrder;
        unset($_SESSION['cart'], $_SESSION['ep_checkout_ref'], $_SESSION['ep_booking_key'], $_SESSION['ep_checkout_hash']);
        json_response(['ok' => true, 'order' => $existingOrder, 'duplicate' => true]);
    }
    if (empty($_SESSION['ep_booking_key'])) {
        $_SESSION['ep_booking_key'] = ep_booking_key();
    }
    $bookingKey = (string)$_SESSION['ep_booking_key'];

    $settings = ep_settings();
    if (empty($settings['enabled'])) json_response(['ok' => false, 'error' => 'CHECKOUT_DISABLED'], 403);

    [$delivery, $error] = ep_validate_order_delivery($_POST);
    if ($error !== '') json_response(['ok' => false, 'error' => $error], 400);

    $zones = ep_shipping_zones($settings);
    $zoneId = (string)($_POST['shipping_zone'] ?? '');
    if (!isset($zones[$zoneId])) json_response(['ok' => false, 'error' => 'INVALID_SHIPPING_ZONE'], 400);
    $zone = $zones[$zoneId];

    $paymentMethod = (string)($_POST['payment_method'] ?? '');
    if (!in_array($paymentMethod, ['tng_qr', 'duitnow_qr'], true)) {
        json_response(['ok' => false, 'error' => 'INVALID_PAYMENT_METHOD'], 400);
    }
    [$proofPath, $proofError] = ep_payment_proof($_POST);
    if ($proofError !== '') json_response(['ok' => false, 'error' => $proofError], 400);

    $subtotal = ep_cart_subtotal();
    $shipping = round((float)$zone['price'], 2);

    $order = [
        'reference' => $reference,
        'status' => 'AWAITING_PAYMENT_REVIEW',
        'awb_status' => 'PENDING_REVIEW',
        'awb_error' => '',
        'easyparcel_imported' => false,
        'easyparcel_status' => 'not_imported',
        'easyparcel_error' => '',
        'booking_key' => $bookingKey,
        'order_number' => '',
        'shipment_number' => '',
        'parcel_number' => '',
        'tracking_url' => '',
        'awb_url' => '',
        'courier' => (string)$zone['courier'],
        'shipping_zone' => $zoneId,
        'shipping_label' => (string)$zone['label'],
        'shipping_note' => (string)$zone['note'],
        'price' => $shipping,
        'subtotal' => $subtotal,
        'total' => round($subtotal + $shipping, 2),
        'items' => array_values($_SESSION['cart']),
        'recipient' => $delivery['name'],
        'phone' => $delivery['phone'],
        'email' => $delivery['email'],
        'country' => $delivery['country'],
        'country_name' => $delivery['country_name'],
        'receiver' => $delivery['receiver'],
        'payment_method' => $paymentMethod,
        'proof' => $proofPath,
        'recaptcha_token' => trim((string)($_POST['recaptcha_token'] ?? '')),
        'created_at' => date('c'),
    ];

    // Crosscheck flow: save locally first, then push to EasyParcel QUICKSEND
    // ORDERS for admin review. We deliberately do NOT call submit_orders, so
    // no AWB is printed and nothing is booked/paid until EasyParcel admin checks.
    $orderForStorage = $order;
    unset($orderForStorage['recaptcha_token']); // short-lived verification only; never persist it
    if (!append_order($orderForStorage)) {
        json_response(['ok' => false, 'error' => 'ORDER_SAVE_FAILED'], 500);
    }

    try {
        $importResult = ep_import_order($order, $settings);
    } catch (Throwable $e) {
        $importResult = [
            'ok' => false,
            'error' => 'IMPORT_EXCEPTION',
            'detail' => mb_substr($e->getMessage(), 0, 200),
        ];
    }
    $order = ep_apply_import_result($order, $importResult);
    unset($order['recaptcha_token']); // never persist or echo short-lived verification
    update_order_fields($reference, [
        'awb_status' => $order['awb_status'],
        'awb_error' => $order['awb_error'],
        'easyparcel_imported' => $order['easyparcel_imported'],
        'easyparcel_status' => $order['easyparcel_status'],
        'easyparcel_error' => $order['easyparcel_error'],
        'easyparcel_imported_at' => $order['easyparcel_imported_at'] ?? '',
        'easyparcel_store_url' => $order['easyparcel_store_url'] ?? '',
        'easyparcel_quickform_url' => $order['easyparcel_quickform_url'] ?? '',
        'easyparcel_quickform_order_number' => $order['easyparcel_quickform_order_number'] ?? '',
        'easyparcel_quickform_order_id' => $order['easyparcel_quickform_order_id'] ?? '',
        'order_number' => $order['order_number'] ?? '',
    ]);

    $_SESSION['ep_last_order'] = $order;
    unset($_SESSION['ep_idempotency_key'], $_SESSION['cart']);
    // Keep ep_checkout_ref until retry/duplicate handling so a lost JSON
    // response cannot turn a saved order into a retry EMPTY_CART.
    json_response(['ok' => true, 'order' => $order]);
}

/* ---------------- Public: dismiss confirmation after a new order ---------------- */
if ($action === 'ep_clear_confirmation') {
    unset($_SESSION['ep_last_order'], $_SESSION['ep_checkout_ref'], $_SESSION['ep_booking_key'], $_SESSION['ep_checkout_hash'], $_SESSION['ep_idempotency_key']);
    json_response(['ok' => true]);
}

/* ---------------- Public: download the order receipt as PDF ---------------- */
if ($action === 'ep_receipt_pdf') {
    $order = null;
    $ref = trim((string)($_GET['ref'] ?? ''));

    if ($ref !== '') {
        // Admin order desk can download any stored receipt; customers only
        // ever get the order currently held in their session.
        if (!admin_logged_in()) json_response(['ok' => false, 'error' => 'UNAUTHORIZED'], 401);
        $order = find_order($ref);
    } else {
        $order = $_SESSION['ep_last_order'] ?? null;
    }

    if (!is_array($order)) json_response(['ok' => false, 'error' => 'NO_RECEIPT'], 404);

    $store = read_store();
    $settings = ep_settings($store);
    $form = ep_quickform_config($settings);
    $pdfBytes = nnr_receipt_pdf($order, $form);

    $filename = 'NNR-Receipt-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)($order['reference'] ?? 'order')) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo $pdfBytes;
    exit;
}

/* ---------------- Public: subscribe ---------------- */
if ($action === 'subscribe') {
    require_post();
    if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);
    $contact = trim((string)($_POST['contact'] ?? ''));
    if ($contact === '' || strlen($contact) > 200) json_response(['ok' => false, 'error' => 'INVALID_CONTACT'], 400);
    $store = read_store();
    if (!isset($store['subscribers']) || !is_array($store['subscribers'])) $store['subscribers'] = [];
    foreach ($store['subscribers'] as $s) {
        if (($s['contact'] ?? '') === $contact) json_response(['ok' => true, 'message' => 'ALREADY_SUBSCRIBED']);
    }
    $store['subscribers'][] = ['contact' => $contact, 'created_at' => date('c')];
    save_store_or_fail($store);
}

/* ---------------- Public: cart mutations ---------------- */
if (in_array($action, ['cart_add', 'cart_update', 'cart_remove', 'checkout'], true)) {
    require_post();
    if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) $_SESSION['cart'] = [];

    if ($action === 'cart_add') {
        // A new shopping session starts a fresh checkout, not the old receipt.
        unset($_SESSION['ep_last_order'], $_SESSION['ep_checkout_ref'], $_SESSION['ep_booking_key'], $_SESSION['ep_checkout_hash'], $_SESSION['ep_idempotency_key']);
        $store = read_store();
        $id = (string)($_POST['id'] ?? '');
        $size = (string)($_POST['size'] ?? '');
        $qty = max(1, min(20, (int)($_POST['qty'] ?? 1)));
        $product = find_product($store, $id);
        if (!$product) json_response(['ok' => false, 'error' => 'PRODUCT_NOT_FOUND'], 404);
        if ($size === '' || !in_array($size, $product['sizes'] ?? [], true)) json_response(['ok' => false, 'error' => 'INVALID_SIZE'], 400);
        if (in_array($size, $product['sold_out'] ?? [], true)) json_response(['ok' => false, 'error' => 'SIZE_SOLD_OUT'], 400);
        $key = $id . '|' . $size;
        if (isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key]['qty'] = min(20, $_SESSION['cart'][$key]['qty'] + $qty);
        } else {
            $_SESSION['cart'][$key] = [
                'key' => $key, 'id' => $id, 'size' => $size, 'qty' => $qty,
                'name' => $product['name'], 'sku' => $product['sku'],
                'price' => $product['price'], 'image' => $product['image'] ?? '',
            ];
        }
        json_response(['ok' => true, 'cart' => array_values($_SESSION['cart'])]);
    }

    if ($action === 'cart_update') {
        $key = (string)($_POST['key'] ?? '');
        $act = (string)($_POST['act'] ?? '');
        if (!isset($_SESSION['cart'][$key])) json_response(['ok' => false, 'error' => 'NOT_IN_CART'], 404);
        if ($act === 'inc') $_SESSION['cart'][$key]['qty'] = min(20, $_SESSION['cart'][$key]['qty'] + 1);
        elseif ($act === 'dec') {
            $_SESSION['cart'][$key]['qty']--;
            if ($_SESSION['cart'][$key]['qty'] < 1) unset($_SESSION['cart'][$key]);
        }
        json_response(['ok' => true, 'cart' => array_values($_SESSION['cart'])]);
    }

    if ($action === 'cart_remove') {
        unset($_SESSION['cart'][(string)($_POST['key'] ?? '')]);
        json_response(['ok' => true, 'cart' => array_values($_SESSION['cart'])]);
    }

    if ($action === 'checkout') {
        if (empty($_SESSION['cart'])) json_response(['ok' => false, 'error' => 'EMPTY_CART'], 400);
        $order = 'NNR-' . strtoupper(bin2hex(random_bytes(2)));
        $_SESSION['cart'] = [];
        json_response(['ok' => true, 'order' => 'ORDER #' . $order . ' CONFIRMED']);
    }
}

/* ---------------- Admin auth ---------------- */
if ($action === 'login') {
    require_post();
    if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);
    $pin = trim((string)($_POST['pin'] ?? ''));
    if ($pin === '') json_response(['ok' => false, 'error' => 'EMPTY_PIN'], 400);
    if (!verify_pin($pin)) json_response(['ok' => false, 'error' => 'INVALID_PIN'], 401);
    $_SESSION['admin_logged_in'] = true;
    json_response(['ok' => true, 'redirect' => 'admin.php']);
}
if ($action === 'logout') {
    $_SESSION['admin_logged_in'] = false;
    json_response(['ok' => true]);
}

/* ---------------- Everything below requires admin ---------------- */
require_admin();
require_post();
if (!csrf_valid()) json_response(['ok' => false, 'error' => 'INVALID_CSRF'], 403);

/**
 * Validate and store an uploaded file. Returns [relativePath|null, error|null].
 */
function handle_upload(string $field, string $dir): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    return store_uploaded_file($_FILES[$field], $dir);
}

/** Validate and store one already-normalized uploaded file. */
function store_uploaded_file(array $file, string $dir): array
{
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) return [null, 'UPLOAD_ERROR'];
    if (!is_uploaded_file((string)($file['tmp_name'] ?? ''))) return [null, 'INVALID_UPLOAD'];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$file['tmp_name']);
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));

    $allowed = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'webp' => 'image/webp',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];
    if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
        return [null, 'UNSUPPORTED_FILE_TYPE'];
    }
    if ((int)($file['size'] ?? 0) > 40 * 1024 * 1024) return [null, 'FILE_TOO_LARGE'];

    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!@mkdir($dir, 0775, true) && !is_dir($dir)) return [null, 'UPLOAD_DIR_ERROR'];
    if (!move_uploaded_file((string)$file['tmp_name'], $dest)) return [null, 'MOVE_FAILED'];
    @chmod($dest, 0644);
    $relative = relative_upload($dest);
    clearstatcache(true, $dest);
    if (!is_file($dest) || filesize($dest) === 0) {
        @unlink($dest);
        return [null, 'UPLOAD_VERIFY_FAILED'];
    }
    return [$relative, null];
}

/** Store multiple uploads; `name="image_file[]"`. */
function handle_upload_many(string $field, string $dir): array
{
    if (!isset($_FILES[$field])) return [[], null];
    $bucket = $_FILES[$field];
    if (!is_array($bucket['name'] ?? null)) {
        if (($bucket['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [[], null];
        [$one, $err] = store_uploaded_file($bucket, $dir);
        return $one ? [[$one], null] : [[], $err];
    }
    $count = count((array)$bucket['name']);
    $uploaded = [];
    for ($i = 0; $i < $count; $i++) {
        $error = (int)((array)($bucket['error'] ?? []))[$i] ?? UPLOAD_ERR_OK;
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        $file = [
            'name' => ((array)$bucket['name'])[$i] ?? '',
            'tmp_name' => ((array)($bucket['tmp_name'] ?? []))[$i] ?? '',
            'error' => $error,
            'size' => ((array)($bucket['size'] ?? []))[$i] ?? 0,
            'type' => ((array)($bucket['type'] ?? []))[$i] ?? '',
        ];
        [$one, $err] = store_uploaded_file($file, $dir);
        if ($err) {
            foreach ($uploaded as $path) delete_upload($path);
            return [[], $err];
        }
        if ($one) $uploaded[] = $one;
    }
    return [$uploaded, null];
}

/** True when a stored relative path points at an actual uploaded file. */
function media_file_exists(string $path): bool
{
    if ($path === '' || preg_match('~^https?://~i', $path)) return true; // external URLs are valid media
    if (strpos($path, '..') !== false || strpos($path, 'uploads/') !== 0) return false;
    $full = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    return is_file($full) && filesize($full) > 0;
}

/** Detect video media from a path or URL extension. */
function is_video_path(string $path): bool
{
    return (bool)preg_match('~\.(mp4|webm)(\?|$)~i', $path);
}

/** Delete an uploaded file if it lives inside our uploads directory. */
function delete_upload(string $path): void
{
    if ($path === '' || strpos($path, 'uploads/') !== 0) return;
    if (strpos($path, '..') !== false) return;
    $full = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($full)) @unlink($full);
}

/** Normalize a sanitized string field. */
function field(string $key, int $max = 500): string
{
    return trim(mb_substr((string)($_POST[$key] ?? ''), 0, $max));
}

/** Persist the store and only report success after disk verification. */
function save_store_or_fail(array $store, array $extra = []): void
{
    if (!write_store($store)) {
        json_response(['ok' => false, 'error' => 'SAVE_FAILED', 'detail' => store_last_error()], 500);
    }
    json_response(array_merge(['ok' => true], $extra));
}

/** Remove a just-uploaded file when the accompanying store write failed. */
function rollback_upload(?string $path): void
{
    if ($path) delete_upload($path);
}

/* ---------------- Theme & settings ---------------- */
if ($action === 'theme_save') {
    $store = read_store();
    $accent = field('accent_color', 20);
    if (!preg_match('/^#[0-9a-f]{6}$/i', $accent)) $accent = '#E10600';
    $intensity = field('scroll_intensity', 20);
    if (!in_array($intensity, ['full', 'subtle', 'minimal'], true)) $intensity = 'full';
    $lerp = (float)($_POST['scroll_lerp'] ?? 0.1);
    $lerp = max(0.05, min(0.25, $lerp));

    $store['theme'] = [
        'accent_color' => $accent,
        'accent_contrast' => compute_contrast($accent),
        'scroll_intensity' => $intensity,
        'scroll_lerp' => $lerp,
        'announcement' => field('announcement', 300) ?: 'NINETYNINERACING // DROP 01 AVAILABLE NOW',
    ];
    $hero = $store['hero'];
    $hero['headline'] = field('hero_headline', 300);
    $hero['subheadline'] = field('hero_subheadline', 500);
    $hero['cta_text'] = field('hero_cta_text', 100);
    $store['hero'] = $hero;

    // Editable public storefront copy.
    if (!is_array($store['storefront'] ?? null)) $store['storefront'] = [];
    foreach (default_storefront() as $sfKey => $sfDefault) {
        $store['storefront'][$sfKey] = field('storefront_' . $sfKey, 300);
    }

    // Display-currency switcher; orders are still priced in MYR.
    $currencies = nnr_currency_definitions();
    $defaultCurrency = strtoupper(field('currency_default', 8));
    if (!isset($currencies[$defaultCurrency])) $defaultCurrency = 'MYR';
    $existingRates = is_array($store['currency']['rates'] ?? null) ? $store['currency']['rates'] : [];
    $rates = [];
    foreach ($currencies as $code => $meta) {
        if ($code === 'MYR') { $rates['MYR'] = 1.0; continue; }
        $raw = $_POST['currency_rate_' . $code] ?? null;
        if ($raw === null || $raw === '') {
            $rate = (float)($existingRates[$code] ?? $meta['rate']);
        } else {
            $rate = (float)$raw;
        }
        $rates[$code] = max(0.0001, min(1000, $rate));
    }
    $store['currency'] = ['default' => $defaultCurrency, 'rates' => $rates];

    save_store_or_fail($store, [
        'contrast' => $store['theme']['accent_contrast'],
        'accent_color' => $store['theme']['accent_color'],
        'scroll_intensity' => $store['theme']['scroll_intensity'],
        'scroll_lerp' => $store['theme']['scroll_lerp'],
    ]);
}

/* ---------------- EasyParcel OAuth (admin) ---------------- */
if ($action === 'ep_oauth_start') {
    $settings = ep_settings();
    $_SESSION['ep_oauth_state'] = bin2hex(random_bytes(16));
    json_response(['ok' => true, 'url' => ep_authorization_url($settings, $_SESSION['ep_oauth_state'])]);
}

if ($action === 'ep_oauth_disconnect') {
    $store = read_store();
    $ep = ep_settings($store);
    $ep['access_token'] = '';
    $ep['refresh_token'] = '';
    $ep['token_expires_at'] = 0;
    $ep['refresh_token_expires_at'] = 0;
    $store['easyparcel'] = $ep;
    save_store_or_fail($store);
}

/* ---------------- EasyParcel settings (admin) ---------------- */
if ($action === 'easyparcel_save') {
    $store = read_store();
    $previous = ep_settings($store);
    $ep = $previous;

    $ep['enabled'] = !empty($_POST['enabled']) ? true : false;
    $ep['client_id'] = field('client_id', 120);

    $secret = trim((string)($_POST['client_secret'] ?? ''));
    if ($secret !== '' && $secret !== '__KEEP__') {
        $ep['client_secret'] = mb_substr($secret, 0, 200);
    }

    $redirect = trim((string)($_POST['redirect_uri'] ?? ''));
    if ($redirect !== '' && !filter_var($redirect, FILTER_VALIDATE_URL)) {
        json_response(['ok' => false, 'error' => 'INVALID_REDIRECT_URI'], 400);
    }
    $ep['redirect_uri'] = $redirect;

    $uuid = trim((string)($_POST['quickform_uuid'] ?? ''));
    if ($uuid !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
        json_response(['ok' => false, 'error' => 'INVALID_QUICKFORM_UUID'], 400);
    }
    $ep['quickform_uuid'] = $uuid;

    $quickform = trim((string)($_POST['quickform_url'] ?? ''));
    if ($quickform !== '') {
        $validUrl = filter_var($quickform, FILTER_VALIDATE_URL);
        $host = (string)parse_url($validUrl ? $validUrl : '', PHP_URL_HOST);
        if (!$validUrl || !preg_match('~(^|\.)easyparcel\.(my|sg|com)$~i', $host)) {
            json_response(['ok' => false, 'error' => 'INVALID_QUICKFORM_URL'], 400);
        }
    }
    $ep['quickform_url'] = $quickform;
    unset($_SESSION['ep_quickform_config']);

    // Form copy / QR overrides. Blank image fields intentionally clear the image.
    if (!is_array($ep['form'] ?? null)) $ep['form'] = [];
    foreach (['name', 'logo', 'tng_qr', 'duitnow_qr', 'success_message'] as $formKey) {
        $postKey = 'form_' . $formKey;
        if (!array_key_exists($postKey, $_POST)) continue;
        $value = trim((string)$_POST[$postKey]);
        if (in_array($formKey, ['logo', 'tng_qr', 'duitnow_qr'], true)) {
            $ep['form'][$formKey] = $value === '' ? '' : ep_safe_image($value);
        } else {
            $ep['form'][$formKey] = mb_substr($value, 0, 1000);
        }
    }
    $ep['ssl_verify'] = (($_POST['ssl_verify'] ?? '1') === '1');

    $stateInput = field('sender_state', 60);
    $state = (string)($previous['sender']['state'] ?? 'Selangor');
    foreach (ep_malaysian_states() as $candidate) {
        if (strcasecmp($candidate, $stateInput) === 0) { $state = $candidate; break; }
    }

    $ep['sender'] = [
        'name' => field('sender_name', 100),
        'company' => field('sender_company', 100),
        'phone_number' => field('sender_phone', 20),
        'email' => field('sender_email', 150),
        'address_1' => field('sender_addr1', 150),
        'address_2' => field('sender_addr2', 150),
        'city' => field('sender_city', 80),
        'state' => $state,
        'postcode' => field('sender_postcode', 10),
        'country_code' => 'MY',
    ];
    $ep['parcel'] = [
        'weight' => max(0.01, min(50, (float)($_POST['parcel_weight'] ?? 0.5))),
        'length' => max(1, min(200, (float)($_POST['parcel_length'] ?? 30))),
        'width' => max(1, min(200, (float)($_POST['parcel_width'] ?? 25))),
        'height' => max(1, min(200, (float)($_POST['parcel_height'] ?? 10))),
    ];
    $ep['collect_date_offset'] = max(0, min(14, (int)($_POST['collect_date_offset'] ?? 1)));

    // Fixed customer-facing shipping zones (J&T pickup).
    $shippingRates = [];
    foreach (ep_shipping_zones($ep) as $zoneId => $zone) {
        $postKey = 'zone_price_' . $zoneId;
        $shippingRates[$zoneId] = array_key_exists($postKey, $_POST)
            ? max(0, min(100000, round((float)$_POST[$postKey], 2)))
            : (float)$zone['price'];
    }
    $ep['shipping_rates'] = $shippingRates;

    // Changing credentials invalidates any token issued to the old app.
    if ($ep['client_id'] !== $previous['client_id'] || $ep['client_secret'] !== $previous['client_secret']) {
        $ep['access_token'] = '';
        $ep['refresh_token'] = '';
        $ep['token_expires_at'] = 0;
        $ep['refresh_token_expires_at'] = 0;
        unset($_SESSION['ep_idempotency_key']);
    }

    $store['easyparcel'] = $ep;
    save_store_or_fail($store, [
        'client_id_set' => trim($ep['client_id']) !== '',
        'client_secret_set' => trim($ep['client_secret']) !== '',
        'connected' => ep_configured($ep),
        'redirect_uri' => (string)($ep['redirect_uri'] !== '' ? $ep['redirect_uri'] : ep_default_redirect_uri()),
    ]);
}

/* ---------------- Order review queue (admin) ---------------- */
if ($action === 'order_status') {
    $reference = trim((string)($_POST['reference'] ?? ''));
    $status = trim((string)($_POST['status'] ?? ''));
    if ($reference === '' || find_order($reference) === null) {
        json_response(['ok' => false, 'error' => 'ORDER_NOT_FOUND'], 404);
    }
    $statuses = ep_order_statuses();
    if (!isset($statuses[$status])) json_response(['ok' => false, 'error' => 'INVALID_STATUS'], 400);
    if (!update_order_status($reference, $status)) {
        json_response(['ok' => false, 'error' => 'STATUS_SAVE_FAILED'], 500);
    }
    json_response(['ok' => true, 'status' => $status, 'label' => $statuses[$status]]);
}

/* ---------------- Archive / restore one local order (admin) ---------------- */
if ($action === 'order_archive') {
    $reference = trim((string)($_POST['reference'] ?? ''));
    if ($reference === '' || find_order($reference) === null) {
        json_response(['ok' => false, 'error' => 'ORDER_NOT_FOUND'], 404);
    }
    $archived = ($_POST['archived'] ?? '1') === '1' || ($_POST['archived'] ?? '1') === 'true';
    if (!archive_order($reference, $archived)) {
        json_response(['ok' => false, 'error' => 'ORDER_SAVE_FAILED'], 500);
    }
    json_response(['ok' => true, 'archived' => $archived]);
}

/** Whether any remaining order references this uploaded proof. */
function order_proof_in_use(string $path): bool
{
    foreach (read_orders() as $order) {
        if ((string)($order['proof'] ?? '') === $path) return true;
    }
    return false;
}

/* ---------------- Permanently delete one local order (admin) ---------------- */
if ($action === 'order_delete') {
    $reference = trim((string)($_POST['reference'] ?? ''));
    $order = $reference !== '' ? find_order($reference) : null;
    if (!is_array($order)) {
        json_response(['ok' => false, 'error' => 'ORDER_NOT_FOUND'], 404);
    }
    $proofPath = (string)($order['proof'] ?? '');
    if (!delete_order($reference)) {
        json_response(['ok' => false, 'error' => 'ORDER_DELETE_FAILED'], 500);
    }
    // Only remove proof files under uploads/; never shared/store assets.
    if ($proofPath !== '' && !order_proof_in_use($proofPath)) {
        delete_upload($proofPath);
    }
    json_response(['ok' => true, 'proof_deleted' => $proofPath !== '']);
}

/* ---------------- Retry an EasyParcel booking (admin) ---------------- */
if ($action === 'order_book_awb') {
    $reference = trim((string)($_POST['reference'] ?? ''));
    $order = $reference !== '' ? find_order($reference) : null;
    if (!is_array($order)) json_response(['ok' => false, 'error' => 'ORDER_NOT_FOUND'], 404);

    if (($order['awb_status'] ?? '') === 'BOOKED') {
        json_response(['ok' => true, 'already_booked' => true, 'awb_status' => 'BOOKED']);
    }

    $settings = ep_settings();
    if (empty($order['booking_key'])) {
        $order['booking_key'] = ep_booking_key();
        update_order_fields($reference, ['booking_key' => $order['booking_key']]);
    }

    try {
        $result = ep_book_order($order, $settings);
    } catch (Throwable $e) {
        $result = [
            'ok' => false,
            'error' => 'BOOKING_EXCEPTION',
            'detail' => mb_substr($e->getMessage(), 0, 200),
            'booking_key' => $order['booking_key'],
        ];
    }

    $order = ep_apply_booking_result($order, $result);
    $patch = [];
    foreach (['awb_status', 'awb_error', 'booking_key', 'booking_attempted_at', 'booked_at',
              'order_number', 'shipment_number', 'parcel_number', 'tracking_url',
              'awb_url', 'courier', 'easyparcel_price', 'service_id', 'service_name'] as $key) {
        if (array_key_exists($key, $order)) $patch[$key] = $order[$key];
    }
    if (!update_order_fields($reference, $patch)) {
        json_response(['ok' => false, 'error' => 'ORDER_SAVE_FAILED'], 500);
    }

    json_response([
        'ok' => true,
        'awb_status' => (string)($order['awb_status'] ?? ''),
        'awb_error' => (string)($order['awb_error'] ?? ''),
        'parcel_number' => (string)($order['parcel_number'] ?? ''),
        'tracking_url' => (string)($order['tracking_url'] ?? ''),
    ]);
}

/* ---------------- Product CRUD ---------------- */
if ($action === 'product_save') {
    $store = read_store();
    $id = field('id', 80);
    $isNew = ($id === '');
    $product = $isNew ? ['id' => uid('p'), 'sort_order' => count($store['products'])] : find_product($store, $id);
    if (!$product) json_response(['ok' => false, 'error' => 'PRODUCT_NOT_FOUND'], 404);

    $product['name'] = field('name', 150) ?: 'UNTITLED PRODUCT';
    $product['sku'] = field('sku', 60) ?: 'NNR-' . strtoupper(bin2hex(random_bytes(2)));
    $product['category'] = field('category', 40) ?: 'ACCESSORIES';
    $product['price'] = max(0, min(100000, (float)($_POST['price'] ?? 0)));
    $product['badge'] = field('badge', 60);
    $product['material'] = field('material', 150);
    $product['fit'] = field('fit', 150);
    $product['description'] = field('description', 1000);
    $product['art'] = field('art', 40) ?: 'reflective';
    $sizesRaw = $_POST['sizes'] ?? [];
    $product['sizes'] = array_values(array_filter(array_map('strtoupper', (array)$sizesRaw), fn($s) => $s !== ''));
    if (empty($product['sizes'])) $product['sizes'] = ['ONE SIZE'];
    $soldRaw = $_POST['sold_out'] ?? [];
    $product['sold_out'] = array_values((array)$soldRaw);
    $requestedType = (string)($_POST['image_type'] ?? 'image');
    $product['image_type'] = in_array($requestedType, ['image', 'video'], true) ? $requestedType : 'image';

    $clear = !empty($_POST['clear_image']);
    $oldImages = product_image_entries($product);
    $existingImages = $clear ? [] : $oldImages;
    [$uploadedPaths, $err] = handle_upload_many('image_file', UPLOAD_PRODUCTS);
    if ($err) json_response(['ok' => false, 'error' => $err], 400);
    $uploadedImages = [];
    foreach ($uploadedPaths as $uploadedPath) {
        if (!media_file_exists($uploadedPath)) {
            foreach ($uploadedPaths as $cleanup) rollback_upload($cleanup);
            json_response(['ok' => false, 'error' => 'UPLOAD_VERIFY_FAILED'], 500);
        }
        $uploadedImages[] = [
            'path' => $uploadedPath,
            'type' => is_video_path($uploadedPath) ? 'video' : 'image',
        ];
    }

    if ($uploadedImages !== []) {
        // Newly selected files replace the current media set. Use clear_image
        // or edit again to manage existing files; compatibility stays `image`.
        $images = $uploadedImages;
    } elseif (!empty($_POST['image_url'])) {
        $url = filter_var(trim((string)$_POST['image_url']), FILTER_VALIDATE_URL);
        $images = $url ? [['path' => $url, 'type' => is_video_path($url) ? 'video' : 'image']] : $existingImages;
    } elseif ($clear) {
        $images = [];
    } else {
        $images = $existingImages;
    }

    // Optional display order from the admin media thumbnails. Reorder the
    // current set by path; unknown/omitted paths keep their relative order.
    $orderRaw = trim((string)($_POST['media_order'] ?? ''));
    if ($orderRaw !== '' && $uploadedImages === [] && $images !== []) {
        $decoded = json_decode($orderRaw, true);
        if (is_array($decoded)) {
            $byPath = [];
            foreach ($images as $media) {
                $byPath[(string)$media['path']] = $media;
            }
            $ordered = [];
            foreach ($decoded as $path) {
                if (is_string($path) && isset($byPath[$path])) {
                    $ordered[] = $byPath[$path];
                    unset($byPath[$path]);
                }
            }
            foreach ($byPath as $media) {
                $ordered[] = $media;
            }
            if ($ordered !== []) $images = $ordered;
        }
    }

    $product['images'] = array_values($images);
    $product['image'] = $images[0]['path'] ?? '';
    $product['image_type'] = $images[0]['type'] ?? $requestedType;

    // Remove replaced uploaded files after validation; keep external URLs.
    if ($uploadedImages !== [] || $clear) {
        $keep = array_map(static fn($m) => $m['path'], $images);
        foreach ($oldImages as $oldMedia) {
            $path = (string)$oldMedia['path'];
            if (!in_array($path, $keep, true)) delete_upload($path);
        }
    }

    if ($isNew) {
        $store['products'][] = $product;
    } else {
        foreach ($store['products'] as $i => $p) {
            if ($p['id'] === $product['id']) { $store['products'][$i] = $product; break; }
        }
    }
    if (!write_store($store)) {
        foreach ($uploadedPaths as $uploadedPath) rollback_upload($uploadedPath);
        json_response(['ok' => false, 'error' => 'SAVE_FAILED', 'detail' => store_last_error()], 500);
    }
    json_response(['ok' => true, 'id' => $product['id'], 'image' => $product['image'], 'image_type' => $product['image_type'], 'images' => $product['images']]);
}

if ($action === 'product_delete') {
    $store = read_store();
    $id = field('id', 80);
    foreach ($store['products'] as $i => $p) {
        if ($p['id'] === $id) {
            foreach (product_image_entries($p) as $media) {
                if (strpos((string)$media['path'], 'uploads/') === 0) delete_upload((string)$media['path']);
            }
            array_splice($store['products'], $i, 1);
            $store['products'] = reindex_order($store['products']);
            save_store_or_fail($store);
        }
    }
    json_response(['ok' => false, 'error' => 'NOT_FOUND'], 404);
}

if ($action === 'product_move') {
    $store = read_store();
    $store['products'] = move_item($store['products'], field('id', 80), field('direction', 10));
    save_store_or_fail($store);
}

if ($action === 'product_reorder') {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids)) json_response(['ok' => false, 'error' => 'INVALID_ORDER'], 400);
    $store = read_store();
    $map = [];
    foreach ($store['products'] as $p) $map[$p['id']] = $p;
    $ordered = [];
    foreach ($ids as $id) if (isset($map[$id])) { $ordered[] = $map[$id]; unset($map[$id]); }
    foreach ($map as $p) $ordered[] = $p;
    $store['products'] = reindex_order($ordered);
    save_store_or_fail($store);
}

/* ---------------- Hero media ---------------- */
if ($action === 'hero_media') {
    $store = read_store();
    $type = $_POST['media_type'] ?? 'grid';
    $hero = $store['hero'];

    if (!in_array($type, ['grid', 'image', 'video'], true)) json_response(['ok' => false, 'error' => 'INVALID_TYPE'], 400);
    [$uploaded, $err] = handle_upload('media_file', UPLOAD_MEDIA);
    if ($err) json_response(['ok' => false, 'error' => $err], 400);

    if ($uploaded) {
        if (!media_file_exists($uploaded)) {
            rollback_upload($uploaded);
            json_response(['ok' => false, 'error' => 'UPLOAD_VERIFY_FAILED'], 500);
        }
        if (!empty($hero['media_path'])) delete_upload($hero['media_path']);
        $hero['media_path'] = $uploaded;
        $hero['media_type'] = is_video_path($uploaded) ? 'video' : 'image';
    } elseif (!empty($_POST['media_url'])) {
        $url = filter_var(trim((string)$_POST['media_url']), FILTER_VALIDATE_URL);
        if ($url) { $hero['media_path'] = $url; $hero['media_type'] = $type; }
    } elseif ($type === 'grid') {
        if (!empty($hero['media_path'])) delete_upload($hero['media_path']);
        $hero['media_path'] = '';
    } else {
        $hero['media_type'] = $type;
    }

    $store['hero'] = $hero;
    if (!write_store($store)) {
        rollback_upload($uploaded);
        json_response(['ok' => false, 'error' => 'SAVE_FAILED', 'detail' => store_last_error()], 500);
    }
    json_response(['ok' => true, 'media_type' => $hero['media_type'], 'media_path' => $hero['media_path']]);
}

/* ---------------- Lookbook slides ---------------- */
if ($action === 'lookbook_save') {
    $store = read_store();
    $id = field('id', 80);
    $isNew = ($id === '');
    $slide = $isNew ? ['id' => uid('lb'), 'sort_order' => count($store['lookbook'])] : find_slide($store, $id);
    if (!$slide) json_response(['ok' => false, 'error' => 'NOT_FOUND'], 404);

    $slide['title'] = field('title', 100) ?: 'UNTITLED';
    $slide['caption'] = field('caption', 300);
    $slide['art'] = field('art', 40) ?: 'look-1';
    $mediaType = in_array($_POST['media_type'] ?? 'image', ['image', 'video'], true) ? $_POST['media_type'] : 'image';
    [$uploaded, $err] = handle_upload('media_file', UPLOAD_MEDIA);
    if ($err) json_response(['ok' => false, 'error' => $err], 400);

    if ($uploaded) {
        if (!media_file_exists($uploaded)) {
            rollback_upload($uploaded);
            json_response(['ok' => false, 'error' => 'UPLOAD_VERIFY_FAILED'], 500);
        }
        if (!empty($slide['media_path'])) delete_upload($slide['media_path']);
        $slide['media_path'] = $uploaded;
        $slide['media_type'] = is_video_path($uploaded) ? 'video' : 'image';
    } elseif (!empty($_POST['media_url'])) {
        $url = filter_var(trim((string)$_POST['media_url']), FILTER_VALIDATE_URL);
        if ($url) { $slide['media_path'] = $url; $slide['media_type'] = $mediaType; }
    } elseif (!empty($_POST['clear_media'])) {
        if (!empty($slide['media_path'])) delete_upload($slide['media_path']);
        $slide['media_path'] = '';
    } else {
        $slide['media_type'] = $mediaType;
    }

    if ($isNew) $store['lookbook'][] = $slide;
    else foreach ($store['lookbook'] as $i => $s) if ($s['id'] === $slide['id']) { $store['lookbook'][$i] = $slide; break; }

    if (!write_store($store)) {
        rollback_upload($uploaded);
        json_response(['ok' => false, 'error' => 'SAVE_FAILED', 'detail' => store_last_error()], 500);
    }
    json_response(['ok' => true, 'id' => $slide['id'], 'media_path' => $slide['media_path'], 'media_type' => $slide['media_type']]);
}

if ($action === 'lookbook_delete') {
    $store = read_store();
    $id = field('id', 80);
    foreach ($store['lookbook'] as $i => $s) {
        if ($s['id'] === $id) {
            if (!empty($s['media_path'])) delete_upload($s['media_path']);
            array_splice($store['lookbook'], $i, 1);
            $store['lookbook'] = reindex_order($store['lookbook']);
            save_store_or_fail($store);
        }
    }
    json_response(['ok' => false, 'error' => 'NOT_FOUND'], 404);
}

if ($action === 'lookbook_move') {
    $store = read_store();
    $store['lookbook'] = move_item($store['lookbook'], field('id', 80), field('direction', 10));
    save_store_or_fail($store);
}

if ($action === 'lookbook_reorder') {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids)) json_response(['ok' => false, 'error' => 'INVALID_ORDER'], 400);
    $store = read_store();
    $map = [];
    foreach ($store['lookbook'] as $s) $map[$s['id']] = $s;
    $ordered = [];
    foreach ($ids as $id) if (isset($map[$id])) { $ordered[] = $map[$id]; unset($map[$id]); }
    foreach ($map as $s) $ordered[] = $s;
    $store['lookbook'] = reindex_order($ordered);
    save_store_or_fail($store);
}

/* ---------------- Backup / reset ---------------- */
if ($action === 'backup_export') {
    $store = read_store();
    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="ninetynineracing-store-' . date('Ymd-His') . '.json"');
    header('Cache-Control: no-store');
    echo json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'backup_import') {
    if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'error' => 'NO_FILE'], 400);
    }
    $raw = file_get_contents($_FILES['backup_file']['tmp_name']);
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['theme'], $data['products'])) {
        json_response(['ok' => false, 'error' => 'INVALID_BACKUP'], 400);
    }
    save_store_or_fail($data);
}

if ($action === 'reset_store') {
    save_store_or_fail(default_store());
}

json_response(['ok' => false, 'error' => 'UNKNOWN_ACTION'], 400);
