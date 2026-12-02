<?php
/**
 * NINETYNINERACING — order receipt renderer.
 *
 * The visual shell comes from assets/images/receipt-template.jpg (the
 * IMG_0655 design: black brand band, horned mark, red rules, red total
 * banner, ORDER MESSAGE and THANK YOU footer). Values are printed into the
 * blank fields on that template with Helvetica.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/pdf.php';

/**
 * Build the receipt PDF bytes for one order.
 */
function nnr_receipt_pdf(array $order, array $form = []): string
{
    $pdf = new NnrPdf();
    $pdf->addPage();

    $templatePath = ROOT_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR
        . 'images' . DIRECTORY_SEPARATOR . 'receipt-template.jpg';
    $imageWidth = 1060.0;
    $imageHeight = 1484.0;
    $scale = 595.28 / $imageWidth;
    $pageOffsetY = (841.89 - $imageHeight * $scale) / 2;
    $pdf->imageJpeg($templatePath, 0, $pageOffsetY, 595.28, $imageHeight * $scale);

    $white = [1, 1, 1];
    $sourceX = static fn(float $x): float => $x * $scale;
    $sourceY = static fn(float $y): float => $pageOffsetY + $y * $scale;
    $erase = static function (float $x, float $y, float $width, float $height) use ($pdf, $scale, $pageOffsetY, $white): void {
        $pdf->rect($x * $scale, $pageOffsetY + $y * $scale, $width * $scale, $height * $scale, $white);
    };
    $write = static function (float $x, float $y, string $value, float $size = 12.4, bool $bold = false, array $color = [0.08, 0.08, 0.08], bool $italic = false) use ($pdf, $sourceX, $sourceY): void {
        $pdf->text($sourceX($x), $sourceY($y), $value, $size, $bold, $color, $italic);
    };
    $writeRight = static function (float $right, float $y, string $value, float $size = 12.4, bool $bold = false, array $color = [0.08, 0.08, 0.08], bool $italic = false) use ($pdf, $sourceX, $sourceY): void {
        $estimatedWidth = strlen($value) * $size * ($bold ? 0.56 : 0.52);
        $pdf->text($sourceX($right) - $estimatedWidth, $sourceY($y), $value, $size, $bold, $color, $italic);
    };

    $reference = (string)($order['reference'] ?? '-');
    $createdAt = (string)($order['created_at'] ?? '');
    try {
        if ($createdAt !== '') {
            $createdAt = (new DateTimeImmutable($createdAt))->format('d M Y - H:i');
        }
    } catch (Throwable $e) {
        // Keep the raw value if it is not a parseable date.
    }

    $awbStatus = (string)($order['awb_status'] ?? '');
    $bookingRows = [
        ['order_number', 'PENDING', 298, 280, 24],
        ['reference', '-', 335, 317, 24],
        ['shipment_number', 'NOT BOOKED', 375, 355, 26],
        ['parcel_number', 'PENDING', 410, 392, 24],
        ['courier', 'J&T PICKUP', 448, 426, 29],
        ['created_at', '-', 481, 463, 24],
    ];
    foreach ($bookingRows as [$key, $fallback, $baseline, $top, $height]) {
        $erase(365, $top, 700, $height);
        $value = trim((string)($order[$key] ?? ''));
        if ($key === 'created_at') $value = $createdAt;
        if ($key === 'courier') {
            $courierName = $value !== '' ? $value : 'J&T PICKUP';
            if ($awbStatus !== 'BOOKED') $courierName .= ' (AWB PENDING)';
            $write(375, $baseline, mb_substr($courierName, 0, 58));
            continue;
        }
        $write(375, $baseline, $value !== '' ? $value : $fallback);
    }

    $paymentLabel = strtoupper(str_replace('_', ' ', (string)($order['payment_method'] ?? '-')));
    $shipTo = trim((string)($order['recipient'] ?? '-'));

    $erase(365, 498, 700, 25);
    $write(375, 517, $paymentLabel !== '' ? $paymentLabel : '-');
    $erase(365, 592, 700, 25);
    $write(377, 613, $shipTo);

    $items = array_values(is_array($order['items'] ?? null) ? $order['items'] : []);
    $firstItem = $items[0] ?? [];
    $subtotal = (float)($order['subtotal'] ?? 0);
    $shipping = (float)($order['price'] ?? 0);
    $total = $subtotal + $shipping;
    $erase(54, 751, 400, 55);
    $erase(665, 751, 65, 36);
    $erase(838, 751, 145, 36);
    if ($firstItem !== []) {
        $qty = 0;
        $amount = 0.0;
        foreach ($items as $item) {
            $itemQty = (int)($item['qty'] ?? 1);
            $qty += $itemQty;
            $amount += (float)($item['price'] ?? 0) * $itemQty;
        }
        $itemName = (string)($firstItem['name'] ?? 'ITEM');
        if (count($items) > 1) $itemName .= ' (+' . (count($items) - 1) . ' more items)';
        $write(58, 778, mb_substr($itemName, 0, 54));
        $write(58, 800, (string)($firstItem['sku'] ?? '') . ' / SIZE ' . (string)($firstItem['size'] ?? '-'), 10.2, false, [0.35, 0.35, 0.38]);
        $write(681, 778, (string)$qty);
        $writeRight(953, 778, 'RM ' . number_format($amount, 2));
    }

    $erase(870, 890, 140, 34);
    $erase(885, 929, 125, 34);
    $writeRight(987, 918, 'RM ' . number_format($subtotal, 2));
    $writeRight(987, 955, 'RM ' . number_format($shipping, 2));

    $writeRight(985, 1022, 'RM ' . number_format($total, 2), 20.5, true, $white, true);

    $erase(54, 1128, 950, 100);
    $messageLines = NnrPdf::wrap((string)($form['success_message'] ?? ''), 82);
    foreach (array_slice($messageLines, 0, 3) as $i => $line) {
        $write(58, 1157 + $i * 32, $line);
    }

    return $pdf->output();
}
