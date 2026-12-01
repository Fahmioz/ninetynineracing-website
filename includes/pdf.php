<?php
/**
 * NINETYNINERACING — tiny dependency-free PDF writer for order receipts.
 * Uses A4 pages and the standard Helvetica core fonts (no embedding needed).
 */
class NnrPdf
{
    private float $width = 595.28;
    private float $height = 841.89;
    private array $pages = [];
    private array $current = [];
    private ?array $jpegImage = null;

    public function addPage(): void
    {
        if (!empty($this->current)) $this->pages[] = $this->current;
        $this->current = [];
    }

    /** Convert #RRGGBB into PDF colour components. */
    public static function hexColor(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) return [0, 0, 0];
        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    private function safe(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
            if ($converted !== false) $text = $converted;
        }
        $text = preg_replace('/[^\x20-\x7E\xA0-\xFF]/', '?', $text) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /** Draw text at top-left coordinates (x, y from the top of the page). */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $color = [0.1, 0.1, 0.1], bool $italic = false): void
    {
        $py = $this->height - $y;
        $font = $italic && $bold ? '/F4' : ($italic ? '/F3' : ($bold ? '/F2' : '/F1'));
        $c = implode(' ', array_map(fn($v) => number_format((float)$v, 3, '.', ''), $color));
        $this->current[] = sprintf(
            "BT %s %s Tf %s rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET",
            $font, number_format($size, 2, '.', ''), $c, $x, $py, $this->safe($text)
        );
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [0.85, 0.85, 0.85], float $width = 1): void
    {
        $c = implode(' ', array_map(fn($v) => number_format((float)$v, 3, '.', ''), $color));
        $this->current[] = sprintf(
            "%s RG %.2f w %.2f %.2f m %.2f %.2f l S",
            $c, $width, $x1, $this->height - $y1, $x2, $this->height - $y2
        );
    }

    public function rect(float $x, float $y, float $w, float $h, array $color): void
    {
        $c = implode(' ', array_map(fn($v) => number_format((float)$v, 3, '.', ''), $color));
        $this->current[] = sprintf(
            "%s rg %.2f %.2f %.2f %.2f re f",
            $c, $x, $this->height - $y - $h, $w, $h
        );
    }

    /** Draw a filled polygon from an array of [x, y] points. */
    public function polygon(array $points, array $color): void
    {
        if (count($points) < 3) return;
        $c = implode(' ', array_map(fn($v) => number_format((float)$v, 3, '.', ''), $color));
        $commands = ["{$c} rg"];
        foreach ($points as $i => $point) {
            $x = (float)$point[0];
            $y = $this->height - (float)$point[1];
            $commands[] = sprintf($i === 0 ? '%.2f %.2f m' : '%.2f %.2f l', $x, $y);
        }
        $commands[] = 'h f';
        $this->current[] = implode("\n", $commands);
    }

    public function imageJpeg(string $path, float $x, float $y, float $width, float $height): void
    {
        $imageInfo = @getimagesize($path);
        $data = @file_get_contents($path);
        if ($imageInfo === false || $imageInfo[2] !== IMAGETYPE_JPEG || $data === false) {
            throw new RuntimeException('Unable to load receipt template JPEG.');
        }

        $this->jpegImage = [
            'data' => $data,
            'width' => (int)$imageInfo[0],
            'height' => (int)$imageInfo[1],
        ];
        $this->current[] = sprintf(
            "q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q",
            $width,
            $height,
            $x,
            $this->height - $y - $height
        );
    }

    /** Word-wrap plain text to a maximum character width. */
    public static function wrap(string $text, int $max): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '') return [''];
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            if (strlen($line . ' ' . $word) > $max && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $line === '' ? $word : $line . ' ' . $word;
            }
        }
        if ($line !== '') $lines[] = $line;
        return $lines;
    }

    public function output(): string
    {
        if (!empty($this->current)) $this->pages[] = $this->current;
        if (empty($this->pages)) $this->addPage();

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-BoldOblique /Encoding /WinAnsiEncoding >>',
        ];
        if ($this->jpegImage !== null) {
            $image = $this->jpegImage;
            $objects[7] = "<< /Type /XObject /Subtype /Image /Width {$image['width']} /Height {$image['height']} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($image['data'])
                . " >>\nstream\n" . $image['data'] . "\nendstream";
        }
        $kids = [];
        $pageObjectId = $this->jpegImage !== null ? 8 : 7;
        foreach ($this->pages as $i => $content) {
            $pid = $pageObjectId + $i * 2;
            $cid = $pid + 1;
            $stream = implode("\n", $content);
            $xObjectResource = $this->jpegImage !== null ? ' /XObject << /Im1 7 0 R >>' : '';
            $objects[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->width} {$this->height}] "
                . "/Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >>{$xObjectResource} >> /Contents {$cid} 0 R >>";
            $objects[$cid] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
            $kids[] = "$pid 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
