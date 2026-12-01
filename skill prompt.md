Here is the updated specification prompt with an explicit, seamless **infinite left-to-right announcement marquee ticker** added to the header spec (including exact CSS `@keyframes` translation math, duplicated track loops so there is never an empty gap, and pause-on-hover behavior):

```markdown
# Project Specification: 99RACING Dynamic-Scroll PHP E-Commerce & Editorial Storefront

Build a complete, production-ready, responsive e-commerce storefront AND server-backed **Admin Control Panel** for the motorcycle streetwear and apparel brand **99RACING** (`@ninetynineracing`), built using **PHP 8+, semantic HTML5, modern CSS3, and vanilla JavaScript (ES6+)**—zero external PHP/JS frameworks or build tools required.

**Core Vision:**
- **Visual & Structural Base:** Stark **Black (`#080808`)** and **Crisp White (`#F5F5F5`)** palette punctuated by a signature **Racing Red (`#E10600`)** accent, following a clean, minimal underground moto-streetwear layout structure inspired by `https://444racingco.com/`.
- **Primary Focus — Dynamic Scrolling Engine:** Engineer custom, 60fps GPU-composited dynamic scrolling mechanics (`transform` and `opacity`) as the centerpiece of the user experience—featuring an infinite left-to-right announcement marquee, lerp-smoothed scroll physics, a scrubbed horizontal scroll lookbook runway, multi-layer hero parallax, scroll-linked garment spec spotlights, and live scroll telemetry.
- **Full Server-Side PHP Admin CMS & Media Uploader:** A session-authenticated Admin Dashboard (`/admin.php`) backed by PHP file/JSON storage and real `multipart/form-data` media uploads (`/uploads/`), allowing the user to change the accent color live, edit the announcement ticker text, add/edit/delete/reorder products, and upload/manage photos and videos for the Hero and Lookbook sections.

---

## 1. Multi-File Project Architecture
Organize the application into a clean, modular PHP directory structure ready to run immediately on any PHP 8+ server (e.g., `php -S localhost:8000`, XAMPP, Laragon, or cPanel):

```text
99racing/
├── index.php                  # Main storefront entry point (renders dynamic theme, ticker, hero, lookbook, tech-spec, catalog, cart, footer)
├── admin.php                  # Protected Admin CMS dashboard (Theme & Scroll controls, Product CRUD + Reorder, Media Uploader)
├── api.php                    # Clean REST-style PHP JSON & multipart upload endpoint (handles AJAX saves, file uploads, reordering, cart/order checkout)
├── includes/
│   ├── config.php             # Session init, default admin PIN/password config, path constants, security helpers (CSRF token, sanitization)
│   ├── storage.php            # Server-side JSON database read/write with file locking (flock) and auto-seeding of default 99RACING data
│   └── header.php             # Shared <head> (dynamic CSS :root accent injection), infinite L-to-R announcement ticker, sticky header + scroll progress bar
├── data/
│   └── store.json             # Auto-generated JSON datastore (theme settings, scroll config, products array, hero & lookbook media)
├── uploads/
│   ├── products/              # Uploaded product images/videos
│   └── media/                 # Uploaded hero & lookbook photos/videos
└── assets/
    ├── css/
    │   ├── style.css          # Core black/white/red design system, infinite marquee, dynamic scroll stages, horizontal runway, responsive grid
    │   └── admin.css          # Clean dark industrial styling for admin.php
    └── js/
        ├── scroll-engine.js   # Dedicated 60fps lerp-smoothed dynamic scrolling controller (parallax, horizontal runway, tech-spec observer)
        ├── app.js             # Storefront catalog filtering/sorting, Quick-View modal, Flash/Reflective toggle, persistent PHP session cart
        └── admin.js           # Admin live color previewer, drag-and-drop / button reordering, AJAX product & media upload handlers

```

---

## 2. Design System & Server-Injected Theme Tokens (`includes/header.php` & `assets/css/style.css`)

* **Server-Side Dynamic CSS Variable Injection:** In `includes/header.php`, output an inline `<style>` block reading `$store['theme']['accent_color']` and `$store['theme']['accent_contrast']` directly from `data/store.json` so there is zero flash of unstyled/wrong accent color on page load:
```css
:root {
  --bg-primary: #080808;
  --bg-elevated: #111111;
  --bg-surface-hover: #1A1A1A;
  --border-subtle: #222222;
  --border-strong: #383838;
  --text-primary: #F5F5F5;
  --text-secondary: #A1A1AA;
  --text-muted: #52525B;
  --accent-color: <?= htmlspecialchars($accentColor) ?>; /* Default: #E10600 */
  --accent-contrast: <?= htmlspecialchars($accentContrast) ?>; /* Auto-calculated #FFFFFF or #080808 */
  --scroll-progress: 0;
}

```


* **Typography (Google Fonts):**
* `--font-display: 'Syne', 'Space Grotesk', sans-serif;` (Uppercase, tight `-0.03em` tracking, weights `700–800`)
* `--font-body: 'Space Grotesk', sans-serif;`
* `--font-mono: 'JetBrains Mono', monospace;` (Uppercase `+0.08em` tracking for announcement bar, SKUs, prices, GSM specs, and scroll telemetry)


* **Geometry:** Sharp industrial `0px` border radius, `1px solid var(--border-subtle)` structural grid lines, and stark monochrome contrast.

---

## 3. Infinite Left-to-Right Announcement Marquee & Header (`includes/header.php` + `assets/css/style.css`)

1. **Seamless Infinite Left-to-Right Moving Announcement Bar:**
* Top full-width bar (`height: 34px`, `overflow: hidden`, `background: var(--bg-elevated)`, `border-bottom: 1px solid var(--border-subtle)`) displaying the Admin-editable announcement string (default: **`99RACING // DROP 01 AVAILABLE NOW — WORLDWIDE TRACKED SHIPPING`**) separated by `var(--accent-color)` bullet dividers.
* **Seamless Loop Mechanics:** Render two identical flex tracks (`.marquee-track`, each `display: flex; flex-shrink: 0; min-width: 100%; justify-content: space-around; gap: 3rem;`) inside `.marquee-wrapper` (`display: flex; width: max-content;`).
* Animate **continuously from left to right** using GPU-accelerated CSS keyframes with zero seam or jump:
```css
@keyframes marquee-left-to-right {
  0% { transform: translate3d(-50%, 0, 0); }
  100% { transform: translate3d(0%, 0, 0); }
}
.marquee-wrapper {
  display: flex;
  width: max-content;
  animation: marquee-left-to-right 28s linear infinite;
  will-change: transform;
}
.announcement-bar:hover .marquee-wrapper {
  animation-play-state: paused;
}

```




2. **Adaptive Sticky Header + Scroll Progress Bar:**
* Sticky top navigation (`height: 64px`) positioned directly below the announcement bar (`position: sticky; top: 0; z-index: 100; backdrop-filter: blur(12px);`), shifting to `rgba(8, 8, 8, 0.92)` on scroll.
* Features a `2px` bottom scroll-progress bar styled in `var(--accent-color)` (`transform: scaleX(var(--scroll-progress)); transform-origin: left;`) synced to `window.scrollY`.
* Layout: Left navigation links (`SHOP`, `LOOKBOOK`, `TECH SPEC`), centered bold **`99RACING`** wordmark (with `99` accented in `var(--accent-color)`), and right controls (live monospace scroll depth readout + `BAG [0]`).



---

## 4. Deep-Dive Dynamic Scrolling Engine (`assets/js/scroll-engine.js`)

Build `SCROLL_ENGINE` as a dedicated, high-precision controller using `requestAnimationFrame` with **linear interpolation (`lerp`) smoothing** (`current += (target - current) * ease`) and `IntersectionObserver`, configurable via `data-scroll-intensity` (`full`, `subtle`, `minimal`) set from Admin settings and respecting `prefers-reduced-motion`:

1. **Global Scroll Progress & Telemetry:**
* Track normalized scroll progress `0.00` to `1.00` across the document and update `--scroll-progress` on `:root` plus the live monospace scroll depth HUD (e.g., `DEPTH // 42% · LOOKBOOK`).


2. **Multi-Layer Hero Parallax & Scroll Compression:**
* Full-viewport (`calc(100svh - 98px)`) hero rendering the PHP-configured Hero Media (looping muted `<video>`, uploaded photo, or default dark SVG technical grid).
* Apply differential scroll translation (`translate3d(0, y * 0.25, 0)` on background media, `translate3d(0, y * 0.45, 0)` on oversized `99RACING` watermark typography, and smooth opacity/scale fade on foreground copy as the user scrolls past the fold).


3. **Scrubbed Horizontal Scroll Lookbook Runway (`#lookbook`):**
* Outer vertical scroll runway (`height: 360vh` on desktop `>= 900px`) containing a `position: sticky; top: 64px; height: calc(100vh - 64px); overflow: hidden;` stage.
* Map vertical scroll progress `p` (`0` to `1`) across the runway to horizontal X-axis translation (`translate3d(-p * maxTranslateX, 0, 0)`) on the lookbook track—dynamically sizing itself based on however many photo/video slides are stored in `data/store.json`.
* Apply subtle internal media parallax within each slide card, update a live frame readout (`FRAME 01 / 04`) and accent progress scrubber, and provide clickable frame jump markers that smoothly scroll the window to that slide's exact vertical offset. Degrade cleanly to native horizontal touch-scroll snapping (`scroll-snap-type: x mandatory`) on mobile (`< 900px`).


4. **Scroll-Linked Garment Tech & Reflective Spec Breakdown (`#tech-spec`):**
* Sticky 2-column split section (`45%` sticky inline SVG technical garment blueprint on left, `55%` scrollable spec blocks on right).
* As the user scrolls through 4 technical callout blocks (*520GSM Heavyweight Fleece*, *3M™ Reflective Piping & Logos*, *Drop-Shoulder Riding Cut*, *Custom Matte Hardware*), `IntersectionObserver` highlights the active block in `var(--accent-color)` and illuminates the matching numbered hotspot ring on the sticky garment diagram. Includes a **"Flash / Reflective Mode"** toggle button.


5. **Staggered Entrance Reveals:**
* Product cards, lookbook frames, and drop policy blocks smoothly fade and translate upward (`opacity: 0 -> 1`, `translateY(28px) -> 0`) with staggered `--stagger` delays as they enter the viewport.



---

## 5. Storefront E-Commerce Features (`index.php` & `assets/js/app.js`)

1. **Filterable & Sortable Product Grid (`#catalog`):**
* Category tabs (`ALL`, `HOODIES`, `OUTERWEAR`, `TEES`, `ACCESSORIES`) and sort dropdown (`Featured / Custom Order`, `Price: Low–High`, `Price: High–Low`).
* Pre-seeded in `includes/storage.php` with **8 original 99RACING products** (`Night Shift Reflective Hoodie`, `Apex Moto Track Jacket`, `Telemetry Heavy Box Tee`, `99 Pit-Crew Utility Vest`, `Circuit Schematic Longsleeve`, `Thermal Riding Balaclava`, `99R Metal Carabiner Keytag`, `Phantom Zip Hoodie`) with custom SVG/CSS editorial artwork fallbacks whenever a product has no uploaded photo.
* Each product card features an interactive **"Reflective Flash Preview"** toggle, SKU code, badge, price, `QUICK INSPECT` modal trigger, and `+ QUICK ADD`.


2. **Accessible Quick-View Product Modal:**
* Displays enlarged studio/reflective toggleable preview (or uploaded product photo/video), SKU, material/fit specs, interactive size selector pills (`S`, `M`, `L`, `XL`, `XXL` / `ONE SIZE` with out-of-stock states), quantity stepper, and `ADD TO BAG`.


3. **PHP Session-Backed Slide-Over Cart Drawer:**
* Cart state stored in `$_SESSION['cart']` via `api.php` (survives page reloads and syncs across pages) with a dynamic **Free Shipping Progress Bar** in `var(--accent-color)`, item thumbnails, selected sizes, `- / +` quantity controls, remove action, subtotal, and simulated order checkout (`ORDER #99R-XXXX CONFIRMED`).


4. **Drop Protocol & Footer:**
* 3-column drop policy strip (`BATCH PRODUCTION`, `DISPATCH WINDOW`, `WASH & REFLECTIVE CARE`), functional **Drop Alert Email/SMS Signup** saved to `data/store.json` via `api.php`, oversized `99RACING` footer wordmark, and a discreet **`[ ADMIN CMS ]`** link to `admin.php`.



---

## 6. Server-Side PHP Admin Control Panel (`admin.php`, `api.php`, `assets/js/admin.js`)

Protect `admin.php` and write endpoints in `api.php` with PHP session authentication (default PIN/password `9999` configured in `includes/config.php`, with a clear login screen and CSRF token validation). Include 4 complete management tabs:

1. **Theme & Dynamic Scroll Settings:**
* Live `<input type="color">` + hex input (`#E10600` default) + one-click swatches (*Racing Red `#E10600*`, *Stark White `#FFFFFF*`, *Volt `#D4FF00*`, *Cobalt `#0066FF*`, *Amber `#FF6B00*`) with live preview and server save. Automatically calculates contrasting text color (`#FFFFFF` or `#080808`).
* **Dynamic Scroll Intensity** selector (`full`, `subtle`, `minimal`) and **Scroll Smoothness (`lerp`)** slider (`0.05` to `0.25`).
* Editable **Infinite Announcement Ticker Text**, **Hero Headline**, **Hero Subheadline**, **Hero CTA Text**, and **Free Shipping Threshold ($)**.


2. **Product Catalog Manager (Full CRUD + Reordering):**
* **Add / Edit Product Form:** Name, SKU, Category, Price, Badge, Material/GSM, Fit & Description, Available Sizes checkboxes, and **Real File Upload (`multipart/form-data`)** (`jpg`, `png`, `webp`, `mp4`) saved to `uploads/products/` (plus option to paste an external URL or clear image).
* **Organize & Reorder Products:** Interactive list with `↑ Move Up`, `↓ Move Down`, and drag-and-drop row sorting that saves the new `sort_order` directly to `data/store.json` via `api.php`, plus `Edit` and `Delete` (which also cleans up orphaned uploaded files).


3. **Main Page Media Manager (Hero & Lookbook Photos / Videos):**
* **Hero Media Manager:** Upload a hero background **Photo (`jpg/png/webp`)** or **Looping Video (`mp4/webm`)** directly to `uploads/media/`, paste a URL, or switch back to the default dark tech grid—with instant preview and delete controls.
* **Lookbook / Main Gallery Slides Manager:** Upload multiple photos or videos (`uploads/media/`), set slide `Title`, `Caption / Rider Note`, and `Media Type`, reorder slides up/down (automatically updating the horizontal scroll runway length and frame counter on `index.php`), edit captions, or delete slides.


4. **Backup, Subscribers & Reset:**
* View/export collected Drop Alert newsletter emails, download a full `store.json` backup, upload/restore a `store.json` backup, or reset the store to factory defaults.



---

## 7. Security & Reliability Requirements

* Validate uploaded file MIME types (`finfo_file`) and extensions strictly (`jpg`, `jpeg`, `png`, `webp`, `mp4`, `webm`) in `api.php` to prevent arbitrary script uploads.
* Escape all dynamic HTML output with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` and verify CSRF tokens on all POST requests.
* Use `LOCK_EX` when writing `data/store.json` so concurrent requests never corrupt data.

```

```