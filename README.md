# NINETYNINERACING Storefront + Admin CMS

Production-ready PHP 8+ storefront and server-backed admin panel for the motorcycle
streetwear brand **NINETYNINERACING**. No frameworks, no build step.

## Run it

```bash
cd 99racing
php -S localhost:8000
```

Then open:

- **Storefront:** http://localhost:8000/
- **Admin CMS:** http://localhost:8000/admin.php
- **Admin PIN:** `9999` (change `ADMIN_PIN` in `includes/config.php`)

Works on XAMPP / Laragon / cPanel too — just point the web root at this folder.
PHP needs the `fileinfo` extension enabled (used for upload MIME validation).

## What's included

- Editorial monochrome storefront redesign (`assets/css/redesign.css`): full-bleed
  moto hero, condensed italic display type, solid-red ticker, 3-column product
  grid and spec strip. All original interactions remain intact.
- Infinite left-to-right announcement marquee (seamless duplicated tracks, pause on hover)
- Lerp-smoothed scroll engine: hero parallax, scrubbed horizontal lookbook runway,
  scroll-linked tech-spec hotspots, staggered reveals, live scroll telemetry
- 8 seeded products with original SVG editorial artwork until you upload photos
- Filter/sort catalog, reflective flash previews, quick-view modal, size selector
- PHP-session cart with free-shipping progress and on-site EasyParcel checkout
- Drop-alert signup saved to `data/store.json`
- Admin: theme/live color preview, scroll settings, product CRUD + drag reorder,
  real multipart media uploads, hero & lookbook management, backups/restore/reset

## EasyParcel on-site checkout (hosted-form flow)

`checkout.php` reproduces the **Ninetynine Racing** EasyParcel form on our own
theme: store logo, sender + receiver details, parcel lines from the cart, live
courier rates, **TNG QR / DuitNow QR payment**, payment-receipt upload, and the
store's own success message. Booking is done server-to-server through the
EasyParcel **Open API 2026-09** with OAuth 2.0.

One-time setup:

1. Register an app at the [EasyParcel Developer Hub](https://developer.easyparcel.com)
   and copy its **Client ID** and **Client Secret**.
2. In `admin.php` → **EasyParcel**, paste both, keep the auto-detected
   **Redirect URI** (`<your-domain>/ep-callback.php`), and add that exact URL to
   the app's *Allowed Redirect URIs*. Save settings first.
3. Click **CONNECT WITH EASYPARCEL** and authorize with either a Sandbox or Live
   EasyParcel account. The token follows the account you choose — no separate
   demo/live switch is needed.
4. Fill in the sender/pickup address (postcode 47830 is pre-filled) and parcel
   size/weight. The Ninetynine form UUID and link (`go.easyparcel.com/MOZFrR`)
   are pre-filled; the Ghostreaper link is not used anywhere.

Checkout flow: `ADD TO BAG` → bag drawer → `CHECKOUT` → `checkout.php` →
recipient details → live courier rates → scan TNG/DuitNow QR → upload payment
receipt → `PLACE ORDER` → themed confirmation with order number, AWB, tracking
link and the payment receipt. The confirmation screen offers a **DOWNLOAD
RECEIPT (PDF)** button; `CONTINUE SHOPPING` clears the receipt so it cannot
reappear on later visits.

Notes:

- The QR images, store logo and success message are read live from the
  Ninetynine quickform config (`/portal/v2/quickform/{uuid}`) and cached for an
  hour. If they are missing there, add them in your EasyParcel form settings.
- Client secret and OAuth tokens live in `data/store.json` and are **never**
  rendered into HTML or JavaScript. Browser requests only carry the CSRF token
  and form fields.
- Prices are in **MYR**. The cart subtotal is recomputed from the PHP session;
  client-supplied prices are ignored. An idempotency key prevents duplicate
  bookings on retries.
- Payment receipts are validated as real images and stored in
  `uploads/proofs/`; the merchant can open them from the confirmation screen.
  EasyParcel does not verify the payment itself — verify the receipt manually.
- A CA bundle is shipped at `includes/cacert.pem` and used automatically, so
  Windows/XAMPP works without `php.ini` changes. Verification stays on by
  default. The admin panel has an **SSL CERTIFICATE CHECK → OFF (LOCAL TESTING
  ONLY)** option if your machine still has a broken trust store; never leave it
  off in production.

## Data & uploads

- All content lives in `data/store.json` (created automatically on first load,
  written with `LOCK_EX` for concurrency safety).
- Uploaded files go to `uploads/products/` and `uploads/media/`.
- Flash/reflective mode and reduced-motion preferences are respected.

## Security notes

Before deploying publicly:

1. Change `ADMIN_PIN` in `includes/config.php`.
2. Serve over HTTPS.
3. Ensure `data/` and `uploads/` are not web-writable by untrusted processes beyond
   what PHP needs, and deny direct PHP execution inside `uploads/` at the web-server level.
