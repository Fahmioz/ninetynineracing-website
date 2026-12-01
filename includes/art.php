<?php
/**
 * NINETYNINERACING — Editorial SVG artwork fallbacks for products & lookbook slides.
 * Rendered inline so the store looks intentional even before any media is uploaded.
 */

/** Return a technical garment SVG for a product. */
function product_art(array $product, bool $flash = false): string
{
    $art = $product['art'] ?? 'reflective';
    $sku = e($product['sku'] ?? 'NNR-000');
    $material = e($product['material'] ?? 'TECHNICAL FABRIC');
    $name = e(strtoupper($product['name'] ?? 'NINETYNINERACING'));

    // Garment silhouette path library (viewBox 0 0 600 750).
    $shapes = [
        'reflective' => '<path d="M210 150 L170 172 L110 250 L160 305 L190 265 L190 620 L410 620 L410 265 L440 305 L490 250 L430 172 L390 150 Q300 215 210 150 Z"/>',
        'phantom'    => '<path d="M210 150 L170 172 L110 250 L160 305 L190 265 L190 620 L410 620 L410 265 L440 305 L490 250 L430 172 L390 150 Q300 215 210 150 Z"/><line x1="300" y1="175" x2="300" y2="620"/>',
        'track'      => '<path d="M215 145 L165 170 L105 245 L155 300 L185 262 L185 615 L415 615 L415 262 L445 300 L495 245 L435 170 L385 145 L300 195 Z"/><line x1="300" y1="195" x2="300" y2="615"/>',
        'utility'    => '<path d="M215 150 L170 172 L120 230 L170 280 L195 245 L195 620 L405 620 L405 245 L430 280 L480 230 L430 172 L385 150 L300 200 Z"/><line x1="300" y1="200" x2="300" y2="620"/><rect x="215" y="360" width="170" height="70"/><rect x="215" y="455" width="170" height="70"/>',
        'telemetry'  => '<path d="M220 150 L170 175 L125 240 L170 285 L195 250 L195 610 L405 610 L405 250 L430 285 L475 240 L430 175 L380 150 Q300 205 220 150 Z"/>',
        'schematic'  => '<path d="M220 150 L170 175 L110 255 L160 305 L192 265 L192 620 L408 620 L408 265 L440 305 L490 255 L430 175 L380 150 Q300 210 220 150 Z"/><path d="M192 340 L408 340 M192 470 L408 470 M260 265 L260 620 M340 265 L340 620"/>',
        'balaclava'  => '<path d="M300 120 Q400 120 420 230 L430 400 Q430 540 300 560 Q170 540 170 400 L180 230 Q200 120 300 120 Z"/><ellipse cx="300" cy="300" rx="82" ry="60"/>',
        'carabiner'  => '<path d="M300 150 Q380 150 380 250 L380 470 Q380 570 300 570 Q220 570 220 470 L220 250 Q220 150 300 150 Z M300 210 Q268 210 268 260 L268 470 Q268 520 300 520 Q332 520 332 470 L332 260 Q332 210 300 210 Z" fill-rule="evenodd"/><line x1="268" y1="330" x2="332" y2="360"/>',
    ];
    $shape = $shapes[$art] ?? $shapes['reflective'];

    $flashClass = $flash ? ' is-flash' : '';

    return <<<SVG
<svg class="product-art{$flashClass}" viewBox="0 0 600 750" role="img" aria-label="{$name} technical illustration" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <pattern id="grid-{$sku}" width="30" height="30" patternUnits="userSpaceOnUse">
      <path d="M30 0 H0 V30" fill="none" stroke="#232323" stroke-width="1"/>
    </pattern>
    <linearGradient id="fade-{$sku}" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#1a1a1a"/>
      <stop offset="100%" stop-color="#0b0b0b"/>
    </linearGradient>
  </defs>
  <rect width="600" height="750" fill="url(#fade-{$sku})"/>
  <rect width="600" height="750" fill="url(#grid-{$sku})"/>
  <circle cx="300" cy="355" r="215" fill="none" stroke="#2c2c2c" stroke-width="1" stroke-dasharray="4 8"/>
  <g fill="#141414" stroke="#444" stroke-width="2">{$shape}</g>
  <g class="reflect-lines" fill="none" stroke="var(--accent-color)" stroke-width="4" stroke-linecap="square">
    <path d="M170 250 L190 265 M410 265 L430 250"/>
    <path d="M210 620 L410 620"/>
    <path d="M270 150 Q300 178 330 150"/>
  </g>
  <g font-family="monospace" font-size="15" fill="#A1A1AA" letter-spacing="2">
    <text x="34" y="48">NINETYNINERACING // SPEC</text>
    <text x="34" y="72" fill="var(--accent-color)">{$sku}</text>
    <text x="34" y="720">{$material}</text>
    <text x="566" y="720" text-anchor="end">{$name}</text>
  </g>
  <g stroke="var(--accent-color)" stroke-width="2" fill="none">
    <path d="M34 92 H94 M34 92 V152 M566 658 H506 M566 658 V598"/>
  </g>
</svg>
SVG;
}

/** Return an editorial lookbook slide SVG. */
function lookbook_art(array $slide): string
{
    $art = $slide['art'] ?? 'look-1';
    $title = e(strtoupper($slide['title'] ?? 'NINETYNINERACING'));
    $palette = [
        'look-1' => ['#141414', '#050505', 'NIGHT SHIFT // REFLECTIVE TEST'],
        'look-2' => ['#181818', '#080808', 'APEX LINE // WARM UP LAP'],
        'look-3' => ['#101010', '#040404', 'PIT CREW // DISPATCH'],
        'look-4' => ['#1c1c1c', '#060606', 'TELEMETRY // DATA NEVER LIES'],
    ];
    [$c1, $c2, $label] = $palette[$art] ?? $palette['look-1'];

    return <<<SVG
<svg class="lookbook-art" viewBox="0 0 900 1100" preserveAspectRatio="xMidYMid slice" role="img" aria-label="{$title} editorial" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <linearGradient id="lb-{$art}" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$c1}"/><stop offset="100%" stop-color="{$c2}"/>
    </linearGradient>
    <pattern id="lbg-{$art}" width="48" height="48" patternUnits="userSpaceOnUse">
      <path d="M48 0 H0 V48" fill="none" stroke="#ffffff" stroke-opacity="0.045" stroke-width="1"/>
    </pattern>
  </defs>
  <rect width="900" height="1100" fill="url(#lb-{$art})"/>
  <rect width="900" height="1100" fill="url(#lbg-{$art})"/>
  <circle cx="620" cy="430" r="300" fill="none" stroke="var(--accent-color)" stroke-opacity="0.35" stroke-width="1.5" stroke-dasharray="6 12"/>
  <circle cx="620" cy="430" r="220" fill="none" stroke="#ffffff" stroke-opacity="0.08" stroke-width="1"/>
  <g fill="#0a0a0a" stroke="#3a3a3a" stroke-width="3">
    <path d="M330 300 L270 330 L190 440 L260 510 L305 460 L305 860 L595 860 L595 460 L640 510 L710 440 L630 330 L570 300 Q450 400 330 300 Z"/>
  </g>
  <path d="M305 860 L595 860" stroke="var(--accent-color)" stroke-width="5"/>
  <g font-family="monospace" fill="#A1A1AA" font-size="20" letter-spacing="3">
    <text x="46" y="64">NINETYNINERACING // LOOKBOOK</text>
    <text x="46" y="1050">{$label}</text>
  </g>
  <text x="854" y="1050" text-anchor="end" font-family="Syne, sans-serif" font-weight="800" font-size="34" fill="#F5F5F5">{$title}</text>
</svg>
SVG;
}
