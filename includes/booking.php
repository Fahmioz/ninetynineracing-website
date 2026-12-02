<?php
/**
 * NINETYNINERACING — EasyParcel auto-booking for fixed-zone checkout.
 *
 * The customer still pays the fixed zone rate, but every order is also sent
 * to EasyParcel at checkout so an AWB exists for crosschecking. The cheapest
 * J&T service for the destination is chosen automatically. If booking fails
 * the order is still saved locally with an AWB failure flag for the admin.
 */

require_once __DIR__ . '/easyparcel.php';

/** Build the Open API `item` array from an order/cart line list. */
function ep_order_items(array $items, array $settings): array
{
    $parcel = $settings['parcel'];
    $units = 0;
    foreach ($items as $item) {
        $units += (int)($item['qty'] ?? 0);
    }
    $units = max(1, $units);
    $weight = round(max(0.01, (float)($parcel['weight'] ?? 0.5)) / $units, 3);

    $out = [];
    foreach ($items as $item) {
        $content = trim((string)($item['sku'] ?? '') . ' ' . (string)($item['name'] ?? 'NNR APPAREL'));
        $out[] = [
            'content' => mb_substr($content, 0, 80),
            'weight' => $weight,
            'height' => (float)($parcel['height'] ?? 10),
            'length' => (float)($parcel['length'] ?? 30),
            'width' => (float)($parcel['width'] ?? 25),
            'currency_code' => 'MYR',
            'value' => round((float)($item['price'] ?? 0), 2),
            'quantity' => (int)($item['qty'] ?? 1),
        ];
    }
    return $out;
}

/** Build Imported Orders `items[]` for EasyParcel's order review queue. */
function ep_imported_order_items(array $items, array $settings): array
{
    $parcel = $settings['parcel'] ?? [];
    $units = 0;
    foreach ($items as $item) {
        $units += (int)($item['qty'] ?? $item['quantity'] ?? 0);
    }
    $units = max(1, $units);
    $weight = round(max(0.01, (float)($parcel['weight'] ?? 0.5)) / $units, 3);

    $out = [];
    foreach ($items as $item) {
        $qty = max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1));
        $price = round((float)($item['price'] ?? $item['unit_price'] ?? 0), 2);
        $name = (string)($item['name'] ?? 'NNR APPAREL');
        $size = trim((string)($item['size'] ?? ''));
        $out[] = [
            'item_id' => (string)($item['key'] ?? $item['id'] ?? ''),
            'product_id' => (string)($item['id'] ?? ''),
            'sku' => (string)($item['sku'] ?? ''),
            'name' => $name,
            'variation' => $size,
            'quantity' => $qty,
            'unit_price' => $price,
            'unit_price_before_discount' => $price,
            'unit_tax' => 0,
            'unit_tax_before_discount' => 0,
            'weight_kg' => $weight,
            'length_cm' => (float)($parcel['length'] ?? 30),
            'width_cm' => (float)($parcel['width'] ?? 25),
            'height_cm' => (float)($parcel['height'] ?? 10),
        ];
    }
    return $out;
}

/**
 * Create a Quicksend order in EasyParcel for admin review.
 * POST /public/quickform/{uuid}/order. Never submits a shipment, prints an
 * AWB, or pays a booking; the merchant books it in Quicksend → Orders.
 */
function ep_import_order(array $order, array $settings, bool $dryRun = false): array
{
    $fail = static function (string $error, string $detail = '', array $payload = []): array {
        return ['ok' => false, 'error' => $error, 'detail' => $detail, 'payload' => $payload];
    };

    $uuid = trim((string)($settings['quickform_uuid'] ?? ''));
    if ($uuid === '') return $fail('QUICKFORM_NOT_CONFIGURED', 'No EasyParcel Quicksend form UUID is configured.');

    $receiver = is_array($order['receiver'] ?? null) ? $order['receiver'] : [];
    $country = strtoupper((string)($order['country'] ?? ($receiver['country_code'] ?? 'MY'))) ?: 'MY';
    $countryCode = trim((string)($receiver['country_code'] ?? $country));
    if ($countryCode === '') $countryCode = $country;
    if ($countryCode === 'OTHER') {
        return $fail('MANUAL_INTERNATIONAL', 'Unlisted overseas country — create this order manually in EasyParcel.');
    }
    if (strlen($countryCode) !== 2) {
        return $fail('MANUAL_INTERNATIONAL', 'Country code is unknown — create this order manually in EasyParcel.');
    }

    $state = (string)($receiver['state'] ?? $receiver['subdivision_code'] ?? '');
    $subdivision = ep_province_code(strtoupper($countryCode), (string)($receiver['subdivision_code'] ?? $state));
    $phone = preg_replace('/[^0-9]/', '', (string)($receiver['phone_number'] ?? $order['phone'] ?? ''));
    $name = (string)($receiver['name'] ?? $order['recipient'] ?? '');
    $addr1 = (string)($receiver['address_1'] ?? '');
    $addr2 = (string)($receiver['address_2'] ?? '');
    $city = (string)($receiver['city'] ?? '');
    $postcode = (string)($receiver['postcode'] ?? '');
    $phoneCountry = strtoupper((string)($receiver['phone_number_country_code'] ?? $countryCode));

    $products = [];
    foreach (is_array($order['items'] ?? null) ? $order['items'] : [] as $item) {
        $products[] = [
            'id' => (string)($item['id'] ?? $item['key'] ?? ''),
            'name' => (string)($item['name'] ?? 'NNR APPAREL'),
            'unit_price' => round((float)($item['price'] ?? $item['unit_price'] ?? 0), 2),
            'currency' => 'MYR',
            'image_url' => (string)($item['image'] ?? $item['image_url'] ?? ''),
            'quantity' => max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1)),
            'weight' => (float)($item['weight'] ?? ($settings['parcel']['weight'] ?? 0.5)),
            'length' => (float)($item['length'] ?? ($settings['parcel']['length'] ?? 30)),
            'width' => (float)($item['width'] ?? ($settings['parcel']['width'] ?? 25)),
            'height' => (float)($item['height'] ?? ($settings['parcel']['height'] ?? 10)),
            'hs_code' => (string)($item['hs_code'] ?? ''),
        ];
    }
    if ($products === []) return $fail('NO_ITEMS', 'Order has no items to import.');

    $reference = (string)($order['reference'] ?? '');
    $paymentMethod = in_array((string)($order['payment_method'] ?? ''), ['tng_qr', 'duitnow_qr'], true)
        ? (string)$order['payment_method']
        : 'tng_qr';
    $itemPurchase = implode(' | ', array_map(static fn($p) => $p['name'] . ' (' . $p['quantity'] . 'x) - MYR ' . number_format($p['unit_price'] * $p['quantity'], 2), $products));

    $payload = [
        'quickform_uuid' => $uuid,
        'receiver_name' => $name,
        'receiver_email' => (string)($receiver['email'] ?? $order['email'] ?? ''),
        'receiver_phone_number_country_code' => $phoneCountry,
        'receiver_phone_number' => $phone,
        'receiver_alternate_phone_number' => '',
        'receiver_alternate_phone_number_country_code' => '',
        'receiver_company_name' => (string)($receiver['company'] ?? ''),
        'receiver_address' => trim($addr1 . ' ' . $addr2),
        'receiver_address1' => $addr1,
        'receiver_address2' => $addr2,
        'receiver_city' => $city,
        'receiver_postcode' => $postcode,
        'receiver_country_code' => strtoupper($countryCode),
        'receiver_province_code' => $subdivision,
        'receiver_tax_id' => '',
        'products' => $products,
        'payment_proof_base64' => ep_proof_base64((string)($order['proof'] ?? '')),
        'payment_method' => $paymentMethod,
        'note' => 'Order ' . $reference . '. Customer uploaded payment proof; verify payment before booking.',
        'visitor_id' => 'nnr-' . preg_replace('/[^A-Za-z0-9-]/', '', $reference),
        'recaptcha_token' => (string)($order['recaptcha_token'] ?? ''),
        'item_purchase' => $itemPurchase,
    ];

    if ($dryRun) return ['ok' => true, 'error' => '', 'detail' => 'DRY_RUN', 'payload' => $payload];

    $response = ep_http(
        EP_PUBLIC_HOST . '/public/quickform/' . rawurlencode($uuid) . '/order',
        'POST',
        ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: NNR-Checkout/1.0'],
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );

    $data = is_array($response['data'] ?? null) ? $response['data'] : [];
    $status = (int)($data['status_code'] ?? 0);
    if (!$response['ok'] || $status < 200 || $status >= 300) {
        return $fail('IMPORT_FAILED', (string)($data['message'] ?? $response['error'] ?? 'EasyParcel Quicksend order creation failed.'), $payload);
    }

    $body = is_array($data['data'] ?? null) ? $data['data'] : [];
    return [
        'ok' => true,
        'error' => '',
        'detail' => '',
        'payload' => $payload,
        'order_number' => (string)($body['order_number'] ?? ''),
        'order_id' => (string)($body['id'] ?? ''),
        'quickform_url' => EP_PUBLIC_HOST . '/quickform/orders',
    ];
}

/** Re-read a saved payment proof as a base64 data URL for Quicksend. */
function ep_proof_base64(string $proofPath): string
{
    $proofPath = trim($proofPath);
    if ($proofPath === '') return '';
    if (preg_match('~^data:image/(png|jpeg|webp);base64,~s', $proofPath)) return $proofPath;
    $root = realpath(__DIR__ . '/..');
    $path = realpath(($root !== false ? $root . DIRECTORY_SEPARATOR : '') . ltrim($proofPath, '/\\'));
    if ($root === false || $path === false || strpos($path, $root) !== 0 || !is_file($path)) return '';
    $binary = @file_get_contents($path);
    if ($binary === false) return '';
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->buffer($binary);
    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) return '';
    return 'data:' . $mime . ';base64,' . base64_encode($binary);
}

/** Pick the cheapest J&T pick-up rate from a normalized quotation list. */
function ep_pick_jt_rate(array $rates): ?array
{
    $matches = [];
    foreach ($rates as $rate) {
        $name = (string)($rate['courier'] ?? '') . ' ' . (string)($rate['service'] ?? '');
        if (preg_match('/j\s*&\s*t|jnt/i', $name)) {
            $matches[] = $rate;
        }
    }
    if ($matches === []) return null;

    foreach ($matches as $rate) {
        if (stripos((string)($rate['detail'] ?? ''), 'PICK UP') !== false) {
            return $rate;
        }
    }
    return $matches[0];
}

/** Random idempotency key reused by retries so one order can never book twice. */
function ep_booking_key(): string
{
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        random_int(0, 0xffff), random_int(0, 0xffff),
        random_int(0, 0xffff),
        random_int(0, 0x0fff) | 0x4000,
        random_int(0, 0x3fff) | 0x8000,
        random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
    );
}

/**
 * Quote and book one order through EasyParcel.
 *
 * @param array $order   Stored order (receiver, items, subtotal, reference…).
 * @param array $settings EasyParcel settings.
 * @param bool  $dryRun  Stop after choosing the service; never submits.
 *
 * @return array{ok:bool,error:string,detail:string,service:?array,booking:?array,payload:array}
 */
function ep_book_order(array $order, array $settings, bool $dryRun = false): array
{
    $fail = static function (string $error, string $detail = '', ?array $service = null, array $payload = []): array {
        return [
            'ok' => false,
            'error' => $error,
            'detail' => $detail,
            'service' => $service,
            'booking' => null,
            'payload' => $payload,
        ];
    };

    if (!ep_configured($settings)) return $fail('NOT_CONFIGURED', 'EasyParcel is not connected.');
    $sender = ep_sender($settings);
    if (trim((string)($sender['postcode'] ?? '')) === '') {
        return $fail('SENDER_NOT_CONFIGURED', 'Add a pickup postcode in the EasyParcel settings.');
    }

    $receiver = is_array($order['receiver'] ?? null) ? $order['receiver'] : [];
    $country = strtoupper((string)($order['country'] ?? ($receiver['country_code'] ?? 'MY'))) ?: 'MY';
    if ($country !== 'MY') {
        return $fail('MANUAL_INTERNATIONAL', 'International destination — book the J&T pickup manually.');
    }

    // Only send fields the Open API expects (the stored order keeps extra UI keys).
    $receiverPayload = [
        'name' => (string)($receiver['name'] ?? ''),
        'company' => (string)($receiver['company'] ?? ''),
        'phone_number_country_code' => (string)($receiver['phone_number_country_code'] ?? $country),
        'phone_number' => (string)($receiver['phone_number'] ?? ''),
        'email' => (string)($receiver['email'] ?? ''),
        'address_1' => (string)($receiver['address_1'] ?? ''),
        'address_2' => (string)($receiver['address_2'] ?? ''),
        'postcode' => (string)($receiver['postcode'] ?? ''),
        'city' => (string)($receiver['city'] ?? ''),
        'subdivision_code' => (string)($receiver['subdivision_code'] ?? ''),
        'country_code' => (string)($receiver['country_code'] ?? ''),
    ];

    $token = ep_access_token($settings);
    if (!$token['ok']) return $fail('TOKEN_FAILED', (string)($token['error'] ?? 'Could not get an EasyParcel token.'));

    $parcel = $settings['parcel'];
    $weight = max(0.01, min(50, (float)($parcel['weight'] ?? 0.5)));
    $width = max(1, min(200, (float)($parcel['width'] ?? 25)));
    $length = max(1, min(200, (float)($parcel['length'] ?? 30)));
    $height = max(1, min(200, (float)($parcel['height'] ?? 10)));

    $quotePayload = [
        'api_rate_on' => true,
        'shipment' => [[
            'sender' => [
                'postcode' => (string)$sender['postcode'],
                'subdivision_code' => (string)($sender['subdivision_code'] ?? ''),
                'country' => (string)($sender['country_code'] ?? 'MY'),
            ],
            'receiver' => [
                'postcode' => $receiverPayload['postcode'],
                'subdivision_code' => $receiverPayload['subdivision_code'],
                'country' => $country,
            ],
            'parcel_value' => round((float)($order['subtotal'] ?? 0), 2),
            'weight' => $weight,
            'width' => $width,
            'length' => $length,
            'height' => $height,
        ]],
    ];

    $quotation = ep_api('shipment/quotations', $quotePayload, $token['token']);
    if (!$quotation['ok']) {
        return $fail('RATE_FAILED', (string)($quotation['error'] ?? 'EasyParcel quotations failed.'), null, $quotePayload);
    }

    $service = ep_pick_jt_rate(ep_normalize_rates($quotation['data']));
    if ($service === null) {
        return $fail('NO_JT_SERVICE', 'No J&T service was returned for this destination.', null, $quotePayload);
    }

    $bookingKey = trim((string)($order['booking_key'] ?? ''));
    if ($bookingKey === '') $bookingKey = ep_booking_key();

    $submitPayload = ['shipment' => [[
        'reference' => (string)($order['reference'] ?? ''),
        'customer_reference_no' => (string)($order['reference'] ?? '') . ' | '
            . strtoupper(str_replace('_', ' ', (string)($order['payment_method'] ?? 'PAID'))) . ' | PAID',
        'service_id' => (string)$service['service_id'],
        'collection_date' => ep_collection_date($settings),
        'weight' => $weight,
        'height' => $height,
        'length' => $length,
        'width' => $width,
        'item' => ep_order_items(is_array($order['items'] ?? null) ? $order['items'] : [], $settings),
        'sender' => $sender,
        'receiver' => $receiverPayload,
        'feature' => [
            'sms_tracking' => true,
            'email_tracking' => true,
            'whatsapp_tracking' => false,
        ],
    ]]];

    if ($dryRun) {
        return [
            'ok' => true,
            'error' => '',
            'detail' => 'DRY_RUN',
            'service' => $service,
            'booking' => null,
            'payload' => $submitPayload,
            'booking_key' => $bookingKey,
        ];
    }

    $response = ep_api('shipment/submit_orders', $submitPayload, $token['token'], $bookingKey);
    if (!$response['ok']) {
        return [
            'ok' => false,
            'error' => 'BOOKING_FAILED',
            'detail' => (string)($response['error'] ?? 'EasyParcel booking failed.'),
            'service' => $service,
            'booking' => null,
            'payload' => $submitPayload,
            'booking_key' => $bookingKey,
        ];
    }

    $booking = ep_normalize_order($response['data']);
    if (!$booking['success']) {
        return [
            'ok' => false,
            'error' => 'BOOKING_REJECTED',
            'detail' => $booking['remarks'] !== '' ? $booking['remarks'] : 'EasyParcel rejected the booking.',
            'service' => $service,
            'booking' => $booking,
            'payload' => $submitPayload,
            'booking_key' => $bookingKey,
        ];
    }

    return [
        'ok' => true,
        'error' => '',
        'detail' => '',
        'service' => $service,
        'booking' => $booking,
        'payload' => $submitPayload,
        'booking_key' => $bookingKey,
    ];
}

/** Merge a Quicksend result without marking an AWB as printed. */
function ep_apply_import_result(array $order, array $result): array
{
    $order['easyparcel_imported_at'] = date('c');
    $order['easyparcel_quickform_url'] = (string)($result['quickform_url'] ?? $order['easyparcel_quickform_url'] ?? (EP_PUBLIC_HOST . '/quickform/orders'));
    $order['easyparcel_store_url'] = (string)($result['store_url'] ?? $order['easyparcel_store_url'] ?? $order['easyparcel_quickform_url'] ?? '');
    $order['easyparcel_quickform_order_number'] = (string)($order['easyparcel_quickform_order_number'] ?? '');
    $order['easyparcel_quickform_order_id'] = (string)($order['easyparcel_quickform_order_id'] ?? '');
    $order['order_number'] = (string)($order['order_number'] ?? '');
    if (!empty($result['ok'])) {
        $order['awb_status'] = 'PENDING_REVIEW';
        $order['awb_error'] = '';
        $order['easyparcel_imported'] = true;
        $order['easyparcel_status'] = 'pending_fulfillment';
        $order['easyparcel_error'] = '';
        $order['easyparcel_quickform_order_number'] = (string)($result['order_number'] ?? '');
        $order['easyparcel_quickform_order_id'] = (string)($result['order_id'] ?? '');
        if ((string)($result['order_number'] ?? '') !== '') $order['order_number'] = (string)$result['order_number'];
    } else {
        // Order is saved locally either way; EasyParcel admin can be used manually.
        $order['awb_status'] = $result['error'] === 'MANUAL_INTERNATIONAL' ? 'MANUAL' : 'FAILED';
        $order['awb_error'] = trim((string)($result['detail'] ?? $result['error'] ?? 'EasyParcel import failed'));
        $order['easyparcel_imported'] = false;
        $order['easyparcel_status'] = 'not_imported';
        $order['easyparcel_error'] = $order['awb_error'];
    }
    return $order;
}

/** Merge a booking result into a stored order (status flag + AWB fields). */
function ep_apply_booking_result(array $order, array $result): array
{
    $order['booking_key'] = (string)($result['booking_key'] ?? $order['booking_key'] ?? '');
    $order['booking_attempted_at'] = date('c');

    if (!empty($result['ok']) && is_array($result['booking'] ?? null)) {
        $booking = $result['booking'];
        $service = is_array($result['service'] ?? null) ? $result['service'] : [];
        $order['awb_status'] = 'BOOKED';
        $order['awb_error'] = '';
        $order['booked_at'] = date('c');
        $order['order_number'] = (string)($booking['order_number'] ?? '');
        $order['shipment_number'] = (string)($booking['shipment_number'] ?? '');
        $order['parcel_number'] = (string)($booking['parcel_number'] ?? '');
        $order['tracking_url'] = (string)($booking['tracking_url'] ?? '');
        $order['awb_url'] = (string)($booking['awb_url'] ?? '');
        $order['courier'] = (string)($booking['courier'] ?? ($service['courier'] ?? $order['courier'] ?? 'J&T PICKUP'));
        $order['easyparcel_price'] = (float)($booking['price'] ?? 0);
        $order['service_id'] = (string)($service['service_id'] ?? '');
        $order['service_name'] = trim((string)($service['courier'] ?? '') . ' ' . (string)($service['service'] ?? ''));
    } else {
        $order['awb_status'] = $result['error'] === 'MANUAL_INTERNATIONAL' ? 'MANUAL' : 'FAILED';
        $order['awb_error'] = trim((string)($result['detail'] ?? $result['error'] ?? 'Unknown booking error'));
        $order['courier'] = (string)($order['courier'] ?? 'J&T PICKUP');
    }

    return $order;
}
