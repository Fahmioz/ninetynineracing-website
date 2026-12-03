<?php
/**
 * NINETYNINERACING — JSON datastore with file locking + auto-seeding.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/currency.php';

/** Compute contrasting readable text color for a given hex accent. */
function compute_contrast(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
        return '#FFFFFF';
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    // Perceived luminance (sRGB).
    $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    return $luminance > 0.58 ? '#080808' : '#FFFFFF';
}

/** Default product seed data. */
function default_products(): array
{
    $sizesAll = ['S', 'M', 'L', 'XL', 'XXL'];
    return [
        [
            'id' => 'p-nightshift-hoodie', 'name' => 'Night Shift Reflective Hoodie',
            'sku' => 'NNR-NSH-001', 'category' => 'HOODIES', 'price' => 138,
            'badge' => 'BEST SELLER', 'material' => '520GSM HEAVYWEIGHT FLEECE',
            'fit' => 'DROP SHOULDER / BOXY', 'art' => 'reflective',
            'description' => 'Our signature pullover. 520GSM brushed-back fleece, 3M reflective piping across the shoulders and a oversized hood built for the night ride.',
            'sizes' => $sizesAll, 'sold_out' => ['XXL'], 'image' => '', 'image_type' => 'image', 'sort_order' => 0,
        ],
        [
            'id' => 'p-apex-jacket', 'name' => 'Apex Moto Track Jacket',
            'sku' => 'NNR-APX-002', 'category' => 'OUTERWEAR', 'price' => 210,
            'badge' => 'NEW DROP', 'material' => '420GSM TECH TWILL',
            'fit' => 'RIDING CUT / TRUE TO SIZE', 'art' => 'track',
            'description' => 'A technical track jacket with reinforced panels, matte hardware and reflective 99 piping. Built for speed on and off the bike.',
            'sizes' => $sizesAll, 'sold_out' => [], 'image' => '', 'image_type' => 'image', 'sort_order' => 1,
        ],
        [
            'id' => 'p-telemetry-tee', 'name' => 'Telemetry Heavy Box Tee',
            'sku' => 'NNR-TLM-003', 'category' => 'TEES', 'price' => 62,
            'badge' => 'CORE', 'material' => '280GSM COMBED COTTON',
            'fit' => 'BOXY / CROPPED LENGTH', 'art' => 'telemetry',
            'description' => 'Heavyweight box tee with a screen-printed data schematic on the chest. Garment washed for a broken-in feel from day one.',
            'sizes' => $sizesAll, 'sold_out' => ['S'], 'image' => '', 'image_type' => 'image', 'sort_order' => 2,
        ],
        [
            'id' => 'p-pitcrew-vest', 'name' => '99 Pit-Crew Utility Vest',
            'sku' => 'NNR-PCV-004', 'category' => 'ACCESSORIES', 'price' => 118,
            'badge' => 'LIMITED', 'material' => '300GSM CANVAS RIPSTOP',
            'fit' => 'RELAXED / LAYERING', 'art' => 'utility',
            'description' => 'Utility vest with six pockets, webbing loops and a reflective back hit. Engineered for the pit lane and the street.',
            'sizes' => ['M', 'L', 'XL', 'XXL'], 'sold_out' => ['XXL'], 'image' => '', 'image_type' => 'image', 'sort_order' => 3,
        ],
        [
            'id' => 'p-schematic-longsleeve', 'name' => 'Circuit Schematic Longsleeve',
            'sku' => 'NNR-CSL-005', 'category' => 'TEES', 'price' => 78,
            'badge' => '', 'material' => '240GSM RINGSPUN COTTON',
            'fit' => 'REGULAR / TRUE TO SIZE', 'art' => 'schematic',
            'description' => 'Longsleeve tee covered in a technical circuit schematic. Ribbed cuffs and a reflective starter graphic at the sleeve.',
            'sizes' => $sizesAll, 'sold_out' => [], 'image' => '', 'image_type' => 'image', 'sort_order' => 4,
        ],
        [
            'id' => 'p-balaclava', 'name' => 'Thermal Riding Balaclava',
            'sku' => 'NNR-THB-006', 'category' => 'ACCESSORIES', 'price' => 48,
            'badge' => 'CORE', 'material' => '180GSM THERMAL FLEECE',
            'fit' => 'ONE SIZE', 'art' => 'balaclava',
            'description' => 'Full-coverage thermal balaclava with flatlock seams and a reflective forehead band. Fits under any helmet.',
            'sizes' => ['ONE SIZE'], 'sold_out' => [], 'image' => '', 'image_type' => 'image', 'sort_order' => 5,
        ],
        [
            'id' => 'p-carabiner', 'name' => 'NNR Metal Carabiner Keytag',
            'sku' => 'NNR-MCK-007', 'category' => 'ACCESSORIES', 'price' => 24,
            'badge' => '', 'material' => 'ANODIZED ALUMINUM',
            'fit' => 'ONE SIZE', 'art' => 'carabiner',
            'description' => 'Die-cast metal carabiner keytag with a matte black finish and laser-etched 99 logo. A tiny piece of the track.',
            'sizes' => ['ONE SIZE'], 'sold_out' => [], 'image' => '', 'image_type' => 'image', 'sort_order' => 6,
        ],
        [
            'id' => 'p-phantom-zip', 'name' => 'Phantom Zip Hoodie',
            'sku' => 'NNR-PZH-008', 'category' => 'HOODIES', 'price' => 148,
            'badge' => 'LOW STOCK', 'material' => '500GSM HEAVYWEIGHT FLEECE',
            'fit' => 'RELAXED / TRUE TO SIZE', 'art' => 'phantom',
            'description' => 'Full-zip heavyweight hoodie with a matte silicone NNR plaque and reflective tape down the sleeves. The quiet one.',
            'sizes' => $sizesAll, 'sold_out' => [], 'image' => '', 'image_type' => 'image', 'sort_order' => 7,
        ],
    ];
}

/** Default lookbook slides (editorial SVG fallback artwork). */
function default_lookbook(): array
{
    return [
        ['id' => 'lb-01', 'title' => 'NIGHT SHIFT', 'caption' => '01 // Reflective testing, 02:14am, industrial district.', 'media_type' => 'image', 'media_path' => '', 'art' => 'look-1', 'sort_order' => 0],
        ['id' => 'lb-02', 'title' => 'APEX LINE', 'caption' => '02 // Pre-dawn warm up laps. Track jacket in technical twill.', 'media_type' => 'image', 'media_path' => '', 'art' => 'look-2', 'sort_order' => 1],
        ['id' => 'lb-03', 'title' => 'PIT CREW', 'caption' => '03 // Utility vest loaded and ready for the window.', 'media_type' => 'image', 'media_path' => '', 'art' => 'look-3', 'sort_order' => 2],
        ['id' => 'lb-04', 'title' => 'TELEMETRY', 'caption' => '04 // Data never lies. Heavy box tee, full-send fit.', 'media_type' => 'image', 'media_path' => '', 'art' => 'look-4', 'sort_order' => 3],
    ];
}

/** Malaysian states accepted by the on-site EasyParcel checkout. */
function ep_malaysian_states(): array
{
    return [
        'Johor', 'Kedah', 'Kelantan', 'Kuala Lumpur', 'Labuan', 'Melaka',
        'Negeri Sembilan', 'Pahang', 'Penang', 'Perak', 'Perlis', 'Putrajaya',
        'Sabah', 'Sarawak', 'Selangor', 'Terengganu',
    ];
}

/**
 * Every country in the world (ISO 3166-1 alpha-2) + OTHER / NOT LISTED.
 * Offline dataset; no runtime external API dependency.
 */
function ep_geo_data(): array
{
    static $geo = null;
    if ($geo === null) {
        $loaded = require __DIR__ . '/geo_data.php';
        $geo = is_array($loaded) ? $loaded : ['countries' => [], 'states' => [], 'phone_codes' => []];
    }
    return $geo;
}

function ep_countries(): array
{
    static $countries = null;
    if ($countries !== null) return $countries;
    $countries = ['MY' => 'MALAYSIA', 'SG' => 'SINGAPORE', 'BN' => 'BRUNEI']; // preferred fixed-zone countries
    foreach (ep_geo_data()['countries'] ?? [] as $row) {
        $code = strtoupper((string)($row['code'] ?? ''));
        if ($code === '' || isset($countries[$code])) continue;
        $countries[$code] = (string)($row['name'] ?? $code);
    }
    // Fixed-zone names first, then alphabetical world list.
    $preferred = ['MY' => 'MALAYSIA', 'SG' => 'SINGAPORE', 'BN' => 'BRUNEI'];
    $rest = $countries;
    unset($rest['MY'], $rest['SG'], $rest['BN']);
    asort($rest, SORT_NATURAL | SORT_FLAG_CASE);
    $countries = $preferred + $rest + ['OTHER' => 'OTHER / NOT LISTED'];
    return $countries;
}

/** States/provinces/regions for one ISO country code. */
function ep_country_states(string $countryCode): array
{
    $countryCode = strtoupper($countryCode);
    if ($countryCode === 'MY') {
        return array_map(static fn($name) => ['name' => $name, 'code' => ep_state_code($name)], ep_malaysian_states());
    }
    $states = ep_geo_data()['states'][$countryCode] ?? [];
    return is_array($states) ? $states : [];
}

/** Phone dial-code options: ISO code + name + +dial. */
function ep_phone_country_codes(): array
{
    $codes = ep_geo_data()['phone_codes'] ?? [];
    return is_array($codes) ? $codes : [];
}

/**
 * Fixed J&T pickup shipping zones. Customers choose a destination zone only;
 * the courier is always J&T pickup and no live courier quote is requested.
 */
function ep_shipping_zones(?array $settings = null): array
{
    $rates = [];
    if (is_array($settings) && is_array($settings['shipping_rates'] ?? null)) {
        $rates = $settings['shipping_rates'];
    }
    $defaults = [
        'peninsular' => [
            'id' => 'peninsular',
            'label' => 'PENINSULAR MALAYSIA',
            'short' => 'SEMENANJUNG',
            'price' => 10.00,
            'price_max' => 0,
            'courier' => 'J&T PICKUP',
            'note' => 'JOHOR · KEDAH · KELANTAN · KL · MELAKA · NEGERI SEMBILAN · PAHANG · PENANG · PERAK · PERLIS · PUTRAJAYA · SELANGOR · TERENGGANU',
        ],
        'east_malaysia' => [
            'id' => 'east_malaysia',
            'label' => 'SABAH & SARAWAK',
            'short' => 'SABAH / SARAWAK',
            'price' => 26.00,
            'price_max' => 0,
            'courier' => 'J&T PICKUP',
            'note' => 'INCLUDES LABUAN',
        ],
        'singapore_brunei' => [
            'id' => 'singapore_brunei',
            'label' => 'SINGAPORE & BRUNEI',
            'short' => 'SG / BRUNEI',
            'price' => 35.00,
            'price_max' => 0,
            'courier' => 'J&T PICKUP',
            'note' => 'CROSS-BORDER DELIVERY',
        ],
        'overseas' => [
            'id' => 'overseas',
            'label' => 'OVERSEAS',
            'short' => 'OVERSEAS',
            'price' => 120.00,
            'price_max' => 300.00,
            'courier' => 'J&T PICKUP',
            'note' => 'BASE RATE RM120 — FINAL RATE RM120-300 CONFIRMED BEFORE DISPATCH',
        ],
    ];

    foreach ($defaults as $id => &$zone) {
        if (array_key_exists($id, $rates)) {
            $zone['price'] = max(0, min(100000, (float)$rates[$id]));
        }
    }
    unset($zone);
    return $defaults;
}

/** Default fixed shipping rates (admin-editable). */
function default_shipping_rates(): array
{
    $rates = [];
    foreach (ep_shipping_zones() as $id => $zone) {
        $rates[$id] = (float)$zone['price'];
    }
    return $rates;
}

/** Human-readable order statuses used by the admin order desk. */
function ep_order_statuses(): array
{
    return [
        'AWAITING_PAYMENT_REVIEW' => 'AWAITING PAYMENT REVIEW',
        'PAYMENT_VERIFIED' => 'PAYMENT VERIFIED',
        'DISPATCHED' => 'DISPATCHED',
        'CANCELLED' => 'CANCELLED',
    ];
}

/** Default EasyParcel Open API (OAuth) settings (admin-editable). */
function default_easyparcel(): array
{
    return [
        'enabled' => true,
        'client_id' => '',
        'client_secret' => '',
        // Blank = auto-detected https://<your-domain>/ep-callback.php
        'redirect_uri' => '',
        // Blank = auto-detected store URL used for EasyParcel Imported Orders.
        'store_url' => '',
        'access_token' => '',
        'refresh_token' => '',
        'token_expires_at' => 0,
        'refresh_token_expires_at' => 0,
        // The correct NINETYNINERACING form: go.easyparcel.com/MOZFrR
        // (the Ghostreaper link is deliberately not used anywhere).
        'quickform_uuid' => '156a97b3-9e9b-47f2-ae5f-7c266dec9065',
        'quickform_url' => 'https://go.easyparcel.com/MOZFrR',
        // Live values copied from the Ninetynine Racing form. Override in admin.
        'form' => [
            'name' => 'Ninetynine Racing',
            'logo' => 'https://oss-live.easyparcel.com/quickform/store/logo/2026-10/77b1b451-0110-41fa-891c-452041b4c9f4.jpg',
            'tng_qr' => 'https://oss-live.easyparcel.com/quickform/qr-payment-option/2026-11/156a97b3-9e9b-47f2-ae5f-7c266dec9065/tng_qr.jpg',
            'duitnow_qr' => 'https://oss-live.easyparcel.com/quickform/qr-payment-option/2026-11/156a97b3-9e9b-47f2-ae5f-7c266dec9065/duitnow_qr.jpg',
            'success_message' => "Thank you for shopping with us!\n\nYour order has been placed successfully. Please check your email for your receipt and next steps. For any assistance, our support team is always available to help through our standard contact methods.",
        ],
        // Local development only: turn OFF SSL verification on broken XAMPP installs.
        'ssl_verify' => true,
        'sender' => [
            'name' => 'NINETYNINERACING',
            'company' => 'NINETYNINERACING',
            'phone_number' => '',
            'email' => '',
            'address_1' => '',
            'address_2' => '',
            'city' => 'Kuala Lumpur',
            'state' => 'Selangor',
            'postcode' => '47830',
            'country_code' => 'MY',
        ],
        'parcel' => [
            'weight' => 0.5,
            'length' => 30,
            'width' => 25,
            'height' => 10,
        ],
        'collect_date_offset' => 1,
        // Fixed J&T pickup zones. Override the amounts in the admin panel.
        'shipping_rates' => default_shipping_rates(),
    ];
}

/** Read one editable storefront string with a built-in fallback. */
function storefront_text(string $key, string $default = ''): string
{
    static $defaults = null;
    if ($defaults === null) $defaults = default_storefront();
    $store = read_store();
    $storefront = is_array($store['storefront'] ?? null) ? $store['storefront'] : [];
    $value = array_key_exists($key, $storefront) ? (string)$storefront[$key] : null;
    return $value ?? $defaults[$key] ?? $default;
}

/** Editable storefront copy (admin). */
function default_storefront(): array
{
    return [
        'hero_eyebrow' => 'LIMITED DROP / NUMBERED PIECES / NEVER RESTOCKED',
        'lookbook_kicker' => '[ 02 ] THE LOOKBOOK',
        'lookbook_title' => 'THE RUNWAY',
        'lookbook_swipe_hint' => 'SWIPE / DRAG TO EXPLORE',
        'tech_kicker' => '[ 03 ] GARMENT ANATOMY',
        'tech_title' => 'TECH BREAKDOWN',
        'catalog_kicker' => '[ 04 ] THE DROP',
        'catalog_title' => 'DROP 01 / CATALOG',
        'drop_alert_title' => 'LIMITED DROP',
    ];
}

/** Build and return the complete default store. */
function default_store(): array
{
    return [
        'theme' => [
            'accent_color' => '#E10600',
            'accent_contrast' => '#FFFFFF',
            'scroll_intensity' => 'full',
            'scroll_lerp' => 0.1,
            'announcement' => 'LIMITED DROP | NUMBERED PIECES | NEVER RESTOCKED | #NORULESJUSTCULTURE',
        ],
        'hero' => [
            'headline' => 'NOCTURNAL SERIES\nDROP 01',
            'subheadline' => 'LIMITED DROP | NUMBERED PIECES | NEVER RESTOCKED | #NORULESJUSTCULTURE',
            'cta_text' => 'SHOP ALL',
            'media_type' => 'grid',
            'media_path' => '',
        ],
        'shipping_threshold' => 150,
        'currency' => default_currency_settings(),
        'storefront' => default_storefront(),
        'easyparcel' => default_easyparcel(),
        'products' => default_products(),
        'lookbook' => default_lookbook(),
        'subscribers' => [],
        'updated_at' => date('c'),
    ];
}

/** Last persistence error, surfaced to api.php for a clean client response. */
$GLOBALS['store_last_error'] = '';
function store_last_error(): string
{
    return (string)($GLOBALS['store_last_error'] ?? '');
}

/** Ensure directories exist with permissions that let PHP write the store and uploads. */
function ensure_storage_dirs(): bool
{
    foreach ([DATA_PATH, UPLOAD_PATH, UPLOAD_PRODUCTS, UPLOAD_MEDIA] as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $GLOBALS['store_last_error'] = 'CANNOT_CREATE_DIRECTORY: ' . $dir;
            return false;
        }
        @chmod($dir, 0775); // no-op on Windows, honoured on Linux/cPanel
        if (!is_writable($dir)) {
            $GLOBALS['store_last_error'] = 'DIRECTORY_NOT_WRITABLE: ' . $dir;
            return false;
        }
    }
    return true;
}

/** Read the store from disk, seeding defaults on first run. */
function read_store(): array
{
    ensure_storage_dirs();
    if (!file_exists(STORE_FILE)) {
        $store = default_store();
        if (!write_store($store)) {
            // Keep the site usable even if the disk is read-only; admin saves will report the error.
            $GLOBALS['store_last_error'] = $GLOBALS['store_last_error'] ?: 'CANNOT_SEED_STORE';
        }
        return $store;
    }
    $fp = @fopen(STORE_FILE, 'rb');
    if (!$fp) {
        $GLOBALS['store_last_error'] = 'CANNOT_READ_STORE';
        return default_store();
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return default_store();
    }
    // Merge missing top-level defaults (forward compatibility).
    $defaults = default_store();
    foreach ($defaults as $key => $value) {
        if (!array_key_exists($key, $data)) {
            $data[$key] = $value;
        }
    }
    return $data;
}

/**
 * Write the store with an exclusive lock, then verify what actually landed on disk.
 * Returns false + store_last_error() on ANY failure so callers can report it.
 */
function write_store(array $store): bool
{
    $GLOBALS['store_last_error'] = '';
    if (!ensure_storage_dirs()) return false;

    $store['updated_at'] = date('c');
    $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $GLOBALS['store_last_error'] = 'JSON_ENCODE_FAILED: ' . json_last_error_msg();
        return false;
    }

    if (file_exists(STORE_FILE) && !is_writable(STORE_FILE)) {
        $GLOBALS['store_last_error'] = 'STORE_FILE_NOT_WRITABLE';
        return false;
    }

    $fp = @fopen(STORE_FILE, 'c+');
    if (!$fp) {
        $GLOBALS['store_last_error'] = 'CANNOT_OPEN_STORE_FOR_WRITE';
        return false;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        $GLOBALS['store_last_error'] = 'CANNOT_LOCK_STORE';
        return false;
    }

    rewind($fp);
    $length = strlen($json);
    $written = 0;
    while ($written < $length) {
        $n = fwrite($fp, substr($json, $written));
        if ($n === false || $n === 0) {
            flock($fp, LOCK_UN);
            fclose($fp);
            $GLOBALS['store_last_error'] = 'STORE_WRITE_FAILED';
            return false;
        }
        $written += $n;
    }
    $truncated = ftruncate($fp, $length);
    $flushed = fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if (!$truncated || !$flushed) {
        $GLOBALS['store_last_error'] = 'STORE_FINALIZE_FAILED';
        return false;
    }

    // Read it back under a shared lock and confirm it is the data we just wrote.
    clearstatcache(true, STORE_FILE);
    if (!is_file(STORE_FILE) || filesize(STORE_FILE) !== $length) {
        $GLOBALS['store_last_error'] = 'STORE_SIZE_MISMATCH';
        return false;
    }
    $verify = @file_get_contents(STORE_FILE);
    if ($verify === false || json_decode($verify, true) === null) {
        $GLOBALS['store_last_error'] = 'STORE_VERIFY_FAILED';
        return false;
    }
    @chmod(STORE_FILE, 0664);
    return true;
}

/** Product media list: [['path'=>..., 'type'=>image|video], ...], first image stays `image`. */
function product_image_entries(array $product): array
{
    $entries = [];
    if (is_array($product['images'] ?? null)) {
        foreach ($product['images'] as $item) {
            if (is_string($item)) {
                $path = trim($item);
                $type = preg_match('~\.(mp4|webm)(\?|$)~i', $path) ? 'video' : 'image';
            } elseif (is_array($item)) {
                $path = trim((string)($item['path'] ?? $item['image'] ?? $item['url'] ?? $item['media_path'] ?? ''));
                $type = (string)($item['type'] ?? $item['image_type'] ?? $item['media_type'] ?? '');
                if (!in_array($type, ['image', 'video'], true)) {
                    $type = preg_match('~\.(mp4|webm)(\?|$)~i', $path) ? 'video' : 'image';
                }
            } else {
                continue;
            }
            if ($path === '') continue;
            $entries[] = ['path' => $path, 'type' => $type];
        }
    }
    if ($entries === []) {
        $path = trim((string)($product['image'] ?? ''));
        if ($path !== '') {
            $type = (string)($product['image_type'] ?? 'image');
            if (!in_array($type, ['image', 'video'], true)) {
                $type = preg_match('~\.(mp4|webm)(\?|$)~i', $path) ? 'video' : 'image';
            }
            $entries[] = ['path' => $path, 'type' => $type];
        }
    }
    // De-duplicate same path+type.
    $seen = [];
    $out = [];
    foreach ($entries as $entry) {
        $key = $entry['type'] . '|' . $entry['path'];
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $out[] = $entry;
    }
    return $out;
}

/** Find a product by id. */
function find_product(array $store, string $id): ?array
{
    foreach ($store['products'] as $p) {
        if ($p['id'] === $id) {
            return $p;
        }
    }
    return null;
}

/** Find a lookbook slide by id. */
function find_slide(array $store, string $id): ?array
{
    foreach ($store['lookbook'] as $s) {
        if ($s['id'] === $id) {
            return $s;
        }
    }
    return null;
}

/** Reindex sort_order on a list and return it. */
function reindex_order(array $items): array
{
    $i = 0;
    foreach ($items as &$item) {
        $item['sort_order'] = $i++;
    }
    return $items;
}

/** Move an item within an ordered list by id and direction. */
function move_item(array $items, string $id, string $direction): array
{
    $index = null;
    foreach ($items as $i => $item) {
        if ($item['id'] === $id) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        return $items;
    }
    $target = $direction === 'up' ? $index - 1 : $index + 1;
    if ($target < 0 || $target >= count($items)) {
        return $items;
    }
    [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
    return reindex_order($items);
}

/* ---------------- Stored checkout orders (payment review queue) ---------------- */

/** Read every saved order, newest first. */
function read_orders(): array
{
    ensure_storage_dirs();
    if (!is_file(ORDERS_FILE)) return [];
    $raw = @file_get_contents(ORDERS_FILE);
    if ($raw === false || trim($raw) === '') return [];
    $orders = json_decode($raw, true);
    if (!is_array($orders)) return [];
    usort($orders, static function ($a, $b) {
        return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
    });
    return $orders;
}

/** Persist the full order list atomically-ish with an exclusive lock. */
function write_orders(array $orders): bool
{
    ensure_storage_dirs();
    $json = json_encode(array_values($orders), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $fp = @fopen(ORDERS_FILE, 'c+');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    rewind($fp);
    ftruncate($fp, 0);
    $length = strlen($json);
    $written = 0;
    while ($written < $length) {
        $n = fwrite($fp, substr($json, $written));
        if ($n === false || $n === 0) { flock($fp, LOCK_UN); fclose($fp); return false; }
        $written += $n;
    }
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod(ORDERS_FILE, 0664);
    return true;
}

/** Append one order to the review queue. */
function append_order(array $order): bool
{
    $orders = read_orders();
    array_unshift($orders, $order);
    return write_orders($orders);
}

/** Find a stored order by its store reference. */
function find_order(string $reference): ?array
{
    foreach (read_orders() as $order) {
        if (($order['reference'] ?? '') === $reference) return $order;
    }
    return null;
}

/** Merge arbitrary fields into one stored order. */
function update_order_fields(string $reference, array $patch): bool
{
    $orders = read_orders();
    $changed = false;
    foreach ($orders as &$order) {
        if (($order['reference'] ?? '') !== $reference) continue;
        foreach ($patch as $key => $value) {
            $order[$key] = $value;
        }
        $order['updated_at'] = date('c');
        $changed = true;
        break;
    }
    unset($order);
    return $changed && write_orders($orders);
}

/** Archive or restore one stored order without deleting its data. */
function archive_order(string $reference, bool $archived): bool
{
    return update_order_fields($reference, [
        'archived' => $archived,
        'archived_at' => $archived ? date('c') : null,
    ]);
}

/** Permanently delete one stored order. */
function delete_order(string $reference): bool
{
    $orders = read_orders();
    $filtered = array_values(array_filter($orders, static fn($order) => (string)($order['reference'] ?? '') !== $reference));
    if (count($filtered) === count($orders)) return false;
    return write_orders($filtered);
}

/** Update the review status of one stored order. */
function update_order_status(string $reference, string $status): bool
{
    if (!array_key_exists($status, ep_order_statuses())) return false;
    $orders = read_orders();
    $changed = false;
    foreach ($orders as &$order) {
        if (($order['reference'] ?? '') !== $reference) continue;
        $order['status'] = $status;
        $order['status_updated_at'] = date('c');
        $changed = true;
        break;
    }
    unset($order);
    return $changed && write_orders($orders);
}
