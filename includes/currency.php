<?php
/**
 * NINETYNINERACING — display-currency helpers.
 *
 * All orders are priced and paid in MYR. The selector only changes how prices
 * are displayed; the QR payment amount is always the MYR total.
 */

require_once __DIR__ . '/config.php';

/** Built-in currency display data. Rates are MYR -> currency. */
function nnr_currency_definitions(): array
{
    return [
        'MYR' => ['code' => 'MYR', 'label' => 'MYR · RM', 'prefix' => 'RM ', 'rate' => 1.0000, 'decimals' => 2],
        'SGD' => ['code' => 'SGD', 'label' => 'SGD · S$', 'prefix' => 'S$', 'rate' => 0.3000, 'decimals' => 2],
        'BND' => ['code' => 'BND', 'label' => 'BND · B$', 'prefix' => 'B$', 'rate' => 0.3000, 'decimals' => 2],
        'USD' => ['code' => 'USD', 'label' => 'USD · US$', 'prefix' => 'US$', 'rate' => 0.2250, 'decimals' => 2],
        'EUR' => ['code' => 'EUR', 'label' => 'EUR · €', 'prefix' => '€', 'rate' => 0.2000, 'decimals' => 2],
        'GBP' => ['code' => 'GBP', 'label' => 'GBP · £', 'prefix' => '£', 'rate' => 0.1700, 'decimals' => 2],
        'AUD' => ['code' => 'AUD', 'label' => 'AUD · A$', 'prefix' => 'A$', 'rate' => 0.3450, 'decimals' => 2],
        'CNY' => ['code' => 'CNY', 'label' => 'CNY · ¥', 'prefix' => '¥', 'rate' => 1.6200, 'decimals' => 2],
        'JPY' => ['code' => 'JPY', 'label' => 'JPY · ¥', 'prefix' => '¥', 'rate' => 34.0000, 'decimals' => 0],
    ];
}

/** Default store settings for the currency switcher. */
function default_currency_settings(): array
{
    $rates = [];
    foreach (nnr_currency_definitions() as $code => $meta) {
        $rates[$code] = (float)$meta['rate'];
    }
    return ['default' => 'MYR', 'rates' => $rates];
}

/** Currency definitions merged with admin-edited rates. */
function nnr_currencies(?array $store = null): array
{
    static $cache = null;
    if ($store === null && $cache === null && function_exists('read_store')) {
        $store = read_store();
    }
    if ($store !== null || $cache === null) {
        $definitions = nnr_currency_definitions();
        $settings = is_array($store['currency'] ?? null) ? $store['currency'] : [];
        $rates = is_array($settings['rates'] ?? null) ? $settings['rates'] : [];
        foreach ($definitions as $code => &$meta) {
            if ($code !== 'MYR' && array_key_exists($code, $rates)) {
                $rate = (float)$rates[$code];
                if ($rate > 0 && $rate < 1000) {
                    $meta['rate'] = $rate;
                }
            }
        }
        unset($meta);
        $cache = $definitions;
    }
    return $cache;
}

/** Persist a valid ?currency= choice so the next page keeps it. */
function nnr_currency_boot(?array $store = null): void
{
    if (headers_sent()) return;
    $requested = strtoupper(trim((string)($_GET['currency'] ?? '')));
    if ($requested === '') return;
    $currencies = nnr_currencies($store);
    if (!isset($currencies[$requested])) return;
    setcookie('nnr_currency', $requested, [
        'expires' => time() + 31536000,
        'path' => '/',
        'samesite' => 'Lax',
    ]);
    $_COOKIE['nnr_currency'] = $requested;
}

/** Selected display currency (cookie -> store default -> MYR). */
function nnr_currency_code(?array $store = null): string
{
    $currencies = nnr_currencies($store);
    $cookie = strtoupper(trim((string)($_COOKIE['nnr_currency'] ?? '')));
    if (isset($currencies[$cookie])) return $cookie;

    $settings = is_array($store['currency'] ?? null) ? $store['currency'] : [];
    $default = strtoupper(trim((string)($settings['default'] ?? 'MYR')));
    return isset($currencies[$default]) ? $default : 'MYR';
}

/** Metadata for one currency. */
function nnr_currency_meta(?string $code = null, ?array $store = null): array
{
    $currencies = nnr_currencies($store);
    $code = strtoupper((string)($code ?: nnr_currency_code($store)));
    return $currencies[$code] ?? $currencies['MYR'];
}

/** Convert an MYR amount into the selected (or given) currency. */
function nnr_convert(float $myr, ?string $code = null, ?array $store = null): float
{
    $meta = nnr_currency_meta($code, $store);
    return $myr * (float)$meta['rate'];
}

/** Format an MYR amount in a currency. */
function nnr_money(float $myr, ?string $code = null, ?array $store = null): string
{
    $meta = nnr_currency_meta($code, $store);
    return (string)$meta['prefix'] . number_format(nnr_convert($myr, $meta['code'], $store), (int)$meta['decimals']);
}

/** The real, payable MYR amount. */
function nnr_base_money(float $myr): string
{
    return 'RM ' . number_format($myr, 2);
}

/** Client-side copy of the selected currency so JS formats identically. */
function nnr_currency_client_config(?array $store = null): array
{
    $meta = nnr_currency_meta(null, $store);
    return [
        'code' => $meta['code'],
        'prefix' => $meta['prefix'],
        'rate' => (float)$meta['rate'],
        'decimals' => (int)$meta['decimals'],
    ];
}

/** Compact currency picker used by the storefront and checkout headers. */
function nnr_currency_select_html(string $class = '', ?array $store = null): string
{
    $current = nnr_currency_code($store);
    $currencies = nnr_currencies($store);
    $classes = 'currency-switch' . ($class !== '' ? ' ' . $class : '');
    $html = '<label class="' . e($classes) . '">';
    $html .= '<span class="currency-switch-label">CURRENCY</span>';
    $html .= '<select data-currency-select aria-label="Display currency">';
    foreach ($currencies as $code => $meta) {
        $html .= '<option value="' . e($code) . '"' . ($code === $current ? ' selected' : '') . '>'
            . e($meta['label']) . '</option>';
    }
    $html .= '</select></label>';
    return $html;
}
