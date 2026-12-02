<?php
/**
 * NINETYNINERACING — EasyParcel Open API (OAuth 2.0) client.
 *
 * Everything here runs server-side. Client secret, access token and refresh
 * token are stored in data/store.json and are never rendered into HTML/JS.
 *
 * API base : https://api.easyparcel.com/open_api/2026-09/
 * OAuth    : https://api.easyparcel.com/oauth/login | /oauth/token
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

/** API version used by every request. */
define('EP_API_VERSION', '2026-09');
define('EP_API_BASE', 'https://api.easyparcel.com/open_api/' . EP_API_VERSION . '/');
define('EP_OAUTH_LOGIN', 'https://api.easyparcel.com/oauth/login');
define('EP_OAUTH_TOKEN', 'https://api.easyparcel.com/oauth/token');
define('EP_PUBLIC_HOST', 'https://app.easyparcel.com');
/** Bundled CA roots so Windows/XAMPP works without php.ini changes. */
define('EP_CA_BUNDLE', __DIR__ . DIRECTORY_SEPARATOR . 'cacert.pem');

/** Return EasyParcel settings with every nested key guaranteed to exist. */
function ep_settings(?array $store = null): array
{
    $store = $store ?? read_store();
    $defaults = default_easyparcel();
    $configured = $store['easyparcel'] ?? [];
    if (!is_array($configured)) $configured = [];

    $settings = $defaults;
    foreach ($defaults as $key => $fallback) {
        if (!array_key_exists($key, $configured)) continue;
        $value = $configured[$key];
        $settings[$key] = (is_array($fallback) && is_array($value))
            ? array_merge($fallback, $value)
            : $value;
    }
    return $settings;
}

/** Malaysian state name -> ISO 3166-2 subdivision code. */
function ep_state_code(string $state): string
{
    $map = [
        'Johor' => 'MY-01', 'Kedah' => 'MY-02', 'Kelantan' => 'MY-03',
        'Melaka' => 'MY-04', 'Negeri Sembilan' => 'MY-05', 'Pahang' => 'MY-06',
        'Penang' => 'MY-07', 'Perak' => 'MY-08', 'Perlis' => 'MY-09',
        'Selangor' => 'MY-10', 'Terengganu' => 'MY-11', 'Sabah' => 'MY-12',
        'Sarawak' => 'MY-13', 'Kuala Lumpur' => 'MY-14', 'Labuan' => 'MY-15',
        'Putrajaya' => 'MY-16',
    ];
    return $map[$state] ?? '';
}

/** Normalize a province/state for EasyParcel (ISO 3166-2 where available). */
function ep_province_code(string $country, string $state): string
{
    $country = strtoupper($country);
    $state = trim($state);
    if ($state === '') return '';
    if ($country === 'MY') return ep_state_code($state);
    // Singapore has no province/state field.
    if ($country === 'SG') return '';
    if ($country === 'BN') return ep_bn_district_code($state);
    if ($country !== 'US') return $state;

    $code = strtoupper(preg_replace('/\s+/', ' ', $state));
    if (preg_match('/^US-[A-Z]{2}$/', $code)) return $code;
    if (preg_match('/^[A-Z]{2}$/', $code)) return 'US-' . $code;

    $map = [
        'ALABAMA'=>'AL','ALASKA'=>'AK','ARIZONA'=>'AZ','ARKANSAS'=>'AR','CALIFORNIA'=>'CA',
        'COLORADO'=>'CO','CONNECTICUT'=>'CT','DELAWARE'=>'DE','FLORIDA'=>'FL','GEORGIA'=>'GA',
        'HAWAII'=>'HI','IDAHO'=>'ID','ILLINOIS'=>'IL','INDIANA'=>'IN','IOWA'=>'IA','KANSAS'=>'KS',
        'KENTUCKY'=>'KY','LOUISIANA'=>'LA','MAINE'=>'ME','MARYLAND'=>'MD','MASSACHUSETTS'=>'MA',
        'MICHIGAN'=>'MI','MINNESOTA'=>'MN','MISSISSIPPI'=>'MS','MISSOURI'=>'MO','MONTANA'=>'MT',
        'NEBRASKA'=>'NE','NEVADA'=>'NV','NEW HAMPSHIRE'=>'NH','NEW JERSEY'=>'NJ','NEW MEXICO'=>'NM',
        'NEW YORK'=>'NY','NEW YORK STATE'=>'NY','NORTH CAROLINA'=>'NC','NORTH DAKOTA'=>'ND','OHIO'=>'OH',
        'OKLAHOMA'=>'OK','OREGON'=>'OR','PENNSYLVANIA'=>'PA','RHODE ISLAND'=>'RI','SOUTH CAROLINA'=>'SC',
        'SOUTH DAKOTA'=>'SD','TENNESSEE'=>'TN','TEXAS'=>'TX','UTAH'=>'UT','VERMONT'=>'VT','VIRGINIA'=>'VA',
        'WASHINGTON'=>'WA','WEST VIRGINIA'=>'WV','WISCONSIN'=>'WI','WYOMING'=>'WY',
        'DISTRICT OF COLUMBIA'=>'DC','WASHINGTON DC'=>'DC','WASHINGTON D.C.'=>'DC',
        'PUERTO RICO'=>'PR','GUAM'=>'GU','U.S. VIRGIN ISLANDS'=>'VI','AMERICAN SAMOA'=>'AS',
        'NORTHERN MARIANA ISLANDS'=>'MP',
    ];
    return isset($map[$code]) ? 'US-' . $map[$code] : $state;
}

/** Normalize a Brunei district to ISO 3166-2 (BN-BE/BN-BM/BN-TE/BN-TU). */
function ep_bn_district_code(string $state): string
{
    $code = strtoupper(trim(preg_replace('/\s+/', ' ', $state)));
    $map = [
        'BN'=>'BN-BM',
        'BN-BM'=>'BN-BM','BN-BE'=>'BN-BE','BN-TE'=>'BN-TE','BN-TU'=>'BN-TU',
        'BRUNEI'=>'BN-BM','BRUNEI DARUSSALAM'=>'BN-BM',
        'BRUNEI MUARA'=>'BN-BM','BRUNEI-MUARA'=>'BN-BM',
        'BANDAR SERI BEGAWAN'=>'BN-BM','BANDAR SERI BEGAWAN CITY'=>'BN-BM','BSB'=>'BN-BM',
        'BELAIT'=>'BN-BE','KUALA BELAIT'=>'BN-BE','SERIA'=>'BN-BE','KUALA BALAI'=>'BN-BE',
        'TEMBURONG'=>'BN-TE','BANGAR'=>'BN-TE',
        'TUTONG'=>'BN-TU','TUTONG TOWN'=>'BN-TU','KUALA TUTONG'=>'BN-TU','LAMUNIN'=>'BN-TU',
    ];
    if (isset($map[$code])) return $map[$code];
    if (preg_match('/^BN-(BE|BM|TE|TU)$/', $code)) return $code;
    // Bandar Seri Begawan is in Brunei-Muara; unknown districts should be
    // corrected by the merchant in EasyParcel rather than silently invented.
    return $state;
}

/** Collection date used for new bookings. */
function ep_collection_date(array $settings): string
{
    $offset = max(0, min(14, (int)($settings['collect_date_offset'] ?? 1)));
    return date('Y-m-d', strtotime('+' . $offset . ' day'));
}

/** Sender object shared by rate quotes and order submission. */
function ep_sender(array $settings): array
{
    $sender = $settings['sender'];
    // Self-heal: if pickup phone/address was never filled in, use the
    // connected EasyParcel account's default pickup address.
    if (trim((string)($sender['phone_number'] ?? '')) === '' || trim((string)($sender['address_1'] ?? '')) === '') {
        $pickup = ep_account_pickup($settings);
        if (!empty($pickup)) $sender = array_merge($sender, $pickup);
    }
    return [
        'name' => (string)($sender['name'] ?? 'NINETYNINERACING'),
        'company' => (string)($sender['company'] ?? 'NINETYNINERACING'),
        'phone_number_country_code' => 'MY',
        'phone_number' => preg_replace('/[^0-9]/', '', (string)($sender['phone_number'] ?? '')),
        'email' => (string)($sender['email'] ?? ''),
        'address_1' => (string)($sender['address_1'] ?? ''),
        'address_2' => (string)($sender['address_2'] ?? ''),
        'postcode' => (string)($sender['postcode'] ?? ''),
        'city' => (string)($sender['city'] ?? ''),
        'subdivision_code' => ep_state_code((string)($sender['state'] ?? '')),
        'country_code' => 'MY',
    ];
}

/** Base URL used to identify this store in EasyParcel Imported Orders. */
function ep_store_url(array $settings): string
{
    $configured = trim((string)($settings['store_url'] ?? ''));
    if ($configured !== '') return rtrim($configured, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https://' : 'http://') . $host;
}

/** True when credentials and a usable access token have been stored. */
function ep_configured(array $settings): bool
{
    return !empty($settings['enabled'])
        && trim((string)($settings['client_id'] ?? '')) !== ''
        && trim((string)($settings['client_secret'] ?? '')) !== ''
        && trim((string)($settings['access_token'] ?? '')) !== '';
}

/** Default redirect URI derived from the current host (override in admin). */
function ep_default_redirect_uri(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https://' : 'http://') . $host . '/ep-callback.php';
}

/** Build the OAuth authorization URL the admin uses to connect an account. */
function ep_authorization_url(array $settings, string $state): string
{
    $redirect = trim((string)($settings['redirect_uri'] ?? ''));
    if ($redirect === '') $redirect = ep_default_redirect_uri();
    $params = [
        'client_id' => (string)($settings['client_id'] ?? ''),
        'redirect_uri' => $redirect,
        'state' => $state,
    ];
    return EP_OAUTH_LOGIN . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/** Persist OAuth tokens back into store.json. */
function ep_save_tokens(array $tokens): bool
{
    $store = read_store();
    $ep = ep_settings($store);
    foreach (['access_token', 'refresh_token', 'token_expires_at', 'refresh_token_expires_at'] as $key) {
        if (array_key_exists($key, $tokens)) $ep[$key] = $tokens[$key];
    }
    $store['easyparcel'] = $ep;
    return write_store($store);
}

/** Raw HTTP JSON request helper shared by OAuth and Open API calls. */
function ep_http(string $url, string $method, array $headers, string $body): array
{
    $out = ['ok' => false, 'status' => 0, 'data' => null, 'error' => '', 'raw' => ''];
    $raw = false;
    $responseHeaders = [];
    $verifySsl = ep_settings()['ssl_verify'] !== false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($method !== 'GET') $options[CURLOPT_POSTFIELDS] = $body;
        if ($verifySsl && is_file(EP_CA_BUNDLE)) $options[CURLOPT_CAINFO] = EP_CA_BUNDLE;
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $out['status'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            $out['error'] = 'NETWORK_ERROR: ' . mb_substr($err, 0, 120);
            return $out;
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => ($verifySsl && is_file(EP_CA_BUNDLE))
                ? ['cafile' => EP_CA_BUNDLE, 'verify_peer' => true, 'verify_peer_name' => true]
                : ['verify_peer' => $verifySsl, 'verify_peer_name' => $verifySsl],
        ]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            $out['error'] = 'NETWORK_ERROR';
            return $out;
        }
    }

    $raw = (string)$raw;
    $out['raw'] = mb_substr($raw, 0, 600);
    if ($out['status'] >= 400) {
        $out['error'] = 'HTTP_' . $out['status'];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $out['error'] = $out['error'] ?: 'INVALID_EASYPARCEL_RESPONSE';
        return $out;
    }
    $out['data'] = $data;
    $out['ok'] = true;
    return $out;
}

/** Exchange an authorization code (or refresh token) for access tokens. */
function ep_exchange_token(array $settings, string $grant, string $value): array
{
    $clientId = trim((string)($settings['client_id'] ?? ''));
    $secret = trim((string)($settings['client_secret'] ?? ''));
    if ($clientId === '' || $secret === '') return ['ok' => false, 'error' => 'NO_CREDENTIALS'];

    $redirect = trim((string)($settings['redirect_uri'] ?? ''));
    if ($redirect === '') $redirect = ep_default_redirect_uri();
    $params = [
        'grant_type' => $grant,
        'redirect_uri' => $redirect,
    ];
    if ($grant === 'authorization_code') $params['code'] = $value;
    else $params['refresh_token'] = $value;

    $response = ep_http(
        EP_OAUTH_TOKEN,
        'POST',
        [
            'Authorization: Basic ' . base64_encode($clientId . ':' . $secret),
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
        http_build_query($params, '', '&', PHP_QUERY_RFC3986)
    );

    if (!$response['ok']) return ['ok' => false, 'error' => $response['error']];
    $data = $response['data'];
    if (empty($data['access_token'])) {
        $detail = (string)($data['message'] ?? $data['error'] ?? $response['error'] ?? 'TOKEN_ERROR');
        return ['ok' => false, 'error' => mb_substr($detail, 0, 200)];
    }

    $tokens = [
        'access_token' => (string)$data['access_token'],
        'refresh_token' => (string)($data['refresh_token'] ?? ''),
        'token_expires_at' => time() + max(60, (int)($data['expires_in'] ?? 36000) - 60),
        'refresh_token_expires_at' => !empty($data['refresh_token_expires_in'])
            ? time() + (int)$data['refresh_token_expires_in']
            : 0,
    ];
    if (!ep_save_tokens($tokens)) {
        return ['ok' => false, 'error' => 'TOKEN_SAVE_FAILED'];
    }
    return ['ok' => true, 'tokens' => $tokens];
}

/** Return a valid bearer token, refreshing it when needed. */
function ep_access_token(array $settings): array
{
    $token = trim((string)($settings['access_token'] ?? ''));
    $expires = (int)($settings['token_expires_at'] ?? 0);
    if ($token !== '' && $expires > time() + 30) {
        return ['ok' => true, 'token' => $token];
    }

    $refresh = trim((string)($settings['refresh_token'] ?? ''));
    if ($refresh === '') return ['ok' => false, 'error' => 'NOT_CONNECTED'];

    $result = ep_exchange_token($settings, 'refresh_token', $refresh);
    return $result['ok']
        ? ['ok' => true, 'token' => $result['tokens']['access_token']]
        : ['ok' => false, 'error' => 'TOKEN_EXPIRED: ' . $result['error']];
}

/** Call an Open API endpoint with JSON body and Bearer auth. */
function ep_api(string $endpoint, array $payload, string $token, string $idempotencyKey = ''): array
{
    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($idempotencyKey !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }
    $response = ep_http(
        EP_API_BASE . $endpoint,
        'POST',
        $headers,
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    if (!$response['ok']) {
        return ['ok' => false, 'error' => $response['error'], 'data' => $response['data']];
    }

    $data = $response['data'];
    $status = (int)($data['status_code'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $message = (string)($data['message'] ?? 'EASYPARCEL_ERROR');
        $detail = is_string($data['data'] ?? null) ? ' — ' . $data['data'] : '';
        return ['ok' => false, 'error' => mb_substr($message . $detail, 0, 200), 'data' => $data];
    }
    return ['ok' => true, 'data' => $data];
}

/**
 * Form copy used by the themed checkout: saved values first, then refreshed
 * from the live form when the server can reach EasyParcel.
 */
function ep_quickform_config(array $settings): array
{
    $saved = $settings['form'] ?? [];
    if (!is_array($saved)) $saved = [];
    $config = [
        'name' => (string)($saved['name'] ?? 'NINETYNINE RACING'),
        'logo' => ep_safe_image((string)($saved['logo'] ?? '')),
        'description' => (string)($saved['description'] ?? ''),
        'tng_qr' => ep_safe_image((string)($saved['tng_qr'] ?? '')),
        'duitnow_qr' => ep_safe_image((string)($saved['duitnow_qr'] ?? '')),
        'success_message' => (string)($saved['success_message'] ?? 'Thank you for shopping with us!'),
        'fixed_fee' => 0,
    ];
    $remote = ep_quickform_config_remote($settings);
    foreach (['name', 'logo', 'description', 'tng_qr', 'duitnow_qr', 'success_message'] as $key) {
        if (!empty($remote[$key])) $config[$key] = $remote[$key];
    }
    return $config;
}

/** Read the live Ninetynine Racing quickform config (logo, QR images, copy). */
function ep_quickform_config_remote(array $settings): array
{
    $uuid = trim((string)($settings['quickform_uuid'] ?? ''));
    $fallback = [
        'name' => 'NINETYNINE RACING',
        'logo' => '',
        'description' => '',
        'tng_qr' => '',
        'duitnow_qr' => '',
        'success_message' => '',
        'fixed_fee' => 0,
    ];
    if ($uuid === '') return $fallback;

    // Small session cache so every page render does not hit EasyParcel.
    $cached = $_SESSION['ep_quickform_config'] ?? null;
    if (is_array($cached) && ($cached['uuid'] ?? '') === $uuid && ($cached['at'] ?? 0) > time() - 3600) {
        return $cached['config'] + $fallback;
    }

    $response = ep_http(
        EP_PUBLIC_HOST . '/portal/v2/quickform/' . rawurlencode($uuid),
        'GET',
        ['Accept: application/json', 'User-Agent: NNR-Checkout/1.0'],
        ''
    );
    if (!$response['ok'] || !is_array($response['data']['data'] ?? null)) {
        return $fallback;
    }
    $row = $response['data']['data'][0] ?? [];
    if (!is_array($row)) return $fallback;

    $qr = $row['qr_payment_option'] ?? [];
    if (!is_array($qr)) $qr = [];
    $store = $row['quickform_store'] ?? [];
    if (!is_array($store)) $store = [];
    $fee = $row['delivery_fee_setting'] ?? [];
    if (!is_array($fee)) $fee = [];

    $config = [
        'name' => (string)($row['name'] ?? 'NINETYNINE RACING'),
        'logo' => (string)($store['logo'] ?? ''),
        'description' => (string)($row['description'] ?? ''),
        'tng_qr' => (string)($qr['tng_qr'] ?? ''),
        'duitnow_qr' => (string)($qr['duitnow_qr'] ?? ''),
        'success_message' => (string)($row['order_success_message'] ?? $fallback['success_message']),
        'fixed_fee' => (float)($fee['fixed_fee'] ?? 0),
    ];
    $_SESSION['ep_quickform_config'] = ['uuid' => $uuid, 'at' => time(), 'config' => $config];
    return $config + $fallback;
}

/** Fetch the connected account's default pickup address (cached 1 hour). */
function ep_account_pickup(array $settings): array
{
    if (empty($settings['access_token'])) return [];
    $cached = $_SESSION['ep_pickup_cache'] ?? null;
    if (is_array($cached) && ($cached['at'] ?? 0) > time() - 3600 && !empty($cached['data'])) {
        return $cached['data'];
    }
    $token = ep_access_token($settings);
    if (!$token['ok']) return [];

    $response = ep_http(
        EP_API_BASE . 'account/get_account_information',
        'GET',
        ['Authorization: Bearer ' . $token['token'], 'Accept: application/json'],
        ''
    );
    if (!$response['ok'] || (int)($response['data']['status_code'] ?? 0) !== 200) return [];
    $address = $response['data']['data']['address']['pickup_address'] ?? [];
    if (!is_array($address) || empty($address)) return [];

    $state = '';
    foreach (ep_malaysian_states() as $name) {
        if (ep_state_code($name) === (string)($address['province_code'] ?? '')) { $state = $name; break; }
    }
    $pickup = [
        'name' => (string)($address['name'] ?? ''),
        'company' => (string)($address['company_name'] ?? ''),
        'phone_number' => (string)($address['phone_number'] ?? ''),
        'email' => (string)($address['email'] ?? ''),
        'address_1' => (string)($address['address1'] ?? ''),
        'address_2' => (string)($address['address2'] ?? ''),
        'city' => (string)($address['city'] ?? ''),
        'state' => $state,
        'postcode' => (string)($address['postcode'] ?? ''),
    ];
    $_SESSION['ep_pickup_cache'] = ['at' => time(), 'data' => $pickup];
    return $pickup;
}

/** Only let EasyParcel-hosted image URLs reach the page. */
function ep_safe_image(string $url): string
{
    $url = filter_var($url, FILTER_VALIDATE_URL);
    if (!$url || !preg_match('~^https://(oss-live\.easyparcel\.com|static\.easyparcel\.com|s3-[a-z0-9\-]+\.amazonaws\.com|app\.easyparcel\.com)/~i', $url)) {
        return '';
    }
    return $url;
}

/** Flatten Open API quotation response into render-ready courier options. */
function ep_normalize_rates($data): array
{
    if (!is_array($data)) return [];
    $rows = $data['data'] ?? [];
    if (!is_array($rows)) return [];

    $rates = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $quotes = $row['quotations'] ?? [];
        if (!is_array($quotes)) continue;
        foreach ($quotes as $quote) {
            if (!is_array($quote)) continue;
            $courier = $quote['courier'] ?? [];
            $pricing = $quote['pricing'] ?? [];
            if (!is_array($courier) || !is_array($pricing)) continue;
            $serviceId = (string)($courier['service_id'] ?? '');
            if ($serviceId === '') continue;

            $detail = [];
            if (!empty($courier['is_pickup'])) $detail[] = 'PICK UP';
            if (!empty($courier['is_dropoff'])) $detail[] = 'DROP OFF';
            if (!empty($courier['is_deliver_to_point'])) $detail[] = 'TO POINT';

            $rates[] = [
                'service_id' => $serviceId,
                'courier' => (string)($courier['courier_name'] ?? ''),
                'service' => (string)($courier['service_name'] ?? ''),
                'detail' => implode(' / ', $detail),
                'price' => round((float)($pricing['total_amount'] ?? 0), 2),
                'currency' => (string)($pricing['currency'] ?? 'MYR'),
                'logo' => ep_safe_image((string)($courier['courier_logo'] ?? '')),
            ];
        }
    }

    usort($rates, function ($a, $b) {
        $byPrice = $a['price'] <=> $b['price'];
        return $byPrice !== 0 ? $byPrice : strcmp($a['courier'], $b['courier']);
    });
    return $rates;
}

/** Flatten Open API submit response into a confirmation payload. */
function ep_normalize_order($data): array
{
    $empty = [
        'success' => false, 'order_number' => '', 'shipment_number' => '',
        'parcel_number' => '', 'tracking_url' => '', 'awb_url' => '',
        'courier' => '', 'price' => 0, 'currency' => 'MYR', 'remarks' => '',
    ];
    if (!is_array($data)) return $empty;

    $row = $data['data'][0] ?? [];
    if (!is_array($row)) return $empty;
    $order = $row['order_details'] ?? [];
    $shipments = $row['shipments'] ?? [];
    if (!is_array($order)) $order = [];
    if (!is_array($shipments)) $shipments = [];
    $shipment = $shipments[0] ?? [];
    if (!is_array($shipment)) $shipment = [];

    $pricing = $shipment['pricing_breakdown'] ?? [];
    if (!is_array($pricing)) $pricing = [];

    return [
        'success' => strtolower((string)($shipment['status'] ?? '')) === 'success',
        'order_number' => (string)($order['order_number'] ?? ''),
        'shipment_number' => (string)($shipment['shipment_number'] ?? ''),
        'parcel_number' => (string)($shipment['awb_number'] ?? $shipment['shipment_number'] ?? ''),
        'tracking_url' => (string)($shipment['tracking_url'] ?? ''),
        'awb_url' => (string)($shipment['awb_url'] ?? ''),
        'courier' => (string)($shipment['courier'] ?? ''),
        'price' => round((float)($pricing['total_paid_amount'] ?? 0), 2),
        'currency' => (string)($pricing['currency_code'] ?? 'MYR'),
        'remarks' => ep_order_error_text($row, $shipment),
    ];
}

/** Combine EasyParcel validation errors into one readable message. */
function ep_order_error_text(array $row, array $shipment): string
{
    $parts = [];
    $errors = $shipment['errors'] ?? [];
    if (is_array($errors)) {
        foreach ($errors as $err) {
            if (is_string($err) && trim($err) !== '') $parts[] = trim($err);
        }
    }
    foreach (['remarks', 'message'] as $key) {
        $value = trim((string)($shipment[$key] ?? $row[$key] ?? ''));
        if ($value !== '') $parts[] = $value;
    }
    if (empty($parts)) {
        $status = trim((string)($shipment['status'] ?? ''));
        if ($status !== '' && strtolower($status) !== 'success') $parts[] = 'EASYPARCEL_STATUS_' . strtoupper($status);
    }
    return mb_substr(implode(' | ', array_unique($parts)), 0, 400);
}
