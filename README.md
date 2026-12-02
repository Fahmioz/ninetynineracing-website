# NINETYNINERACING Storefront + Admin CMS

Production-ready PHP 8+ storefront and server-backed admin panel for the motorcycle
streetwear brand **NINETYNINERACING**. No frameworks, no build step.

## Run it

```bash
cd "C:\Users\mohdf\OneDrive\Desktop\99racing\ninetynineracing-website"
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
- PHP-session cart with fixed J&T pickup shipping zones and an on-site checkout
- Drop-alert signup saved to `data/store.json`
- Admin: theme/live color preview, scroll settings, product CRUD + drag reorder,
  real multipart media uploads, hero & lookbook management, order/payment-proof
  review, backups/restore/reset

## Fixed-rate J&T pickup checkout + EasyParcel crosscheck

`checkout.php` reproduces the **Ninetynine Racing** form on our own theme:
sender + receiver details, **four fixed shipping zones**, **TNG QR / DuitNow QR
payment**, payment-receipt upload, and the store's own success message. At
checkout the order is pushed to EasyParcel **Quicksend → Orders**
(`/quickform/orders`) for admin review. **No AWB is printed, no shipment is
booked, and nothing is paid** until EasyParcel admin checks the order. The order + receipt are saved to
`data/orders.json` so the admin can crosscheck the payment proof before booking.
If the EasyParcel import fails, the order is still saved locally with a flag.

Fixed zones (editable in `admin.php` → **EasyParcel**):

| Zone | Rate |
| --- | --- |
| Peninsular Malaysia | RM 10 |
| Sabah & Sarawak (incl. Labuan) | RM 26 |
| Singapore & Brunei | RM 35 |
| Overseas | RM 120 base, RM 120–300 final (admin confirms) |

One-time setup:

1. Register an app at the [EasyParcel Developer Hub](https://developer.easyparcel.com)
   and copy its **Client ID** and **Client Secret**.
2. In `admin.php` → **EasyParcel**, paste both, keep the auto-detected
   **Redirect URI** (`<your-domain>/ep-callback.php`), and add that exact URL to
   the app's *Allowed Redirect URIs*. Save settings first.
3. Click **CONNECT WITH EASYPARCEL** and authorize with either a Sandbox or Live
   EasyParcel account. The token follows the account you choose — no separate
   demo/live switch is needed.
4. Fill in the sender/pickup address (postcode 47830 is pre-filled), parcel
   size/weight, and the four zone prices. The Ninetynine form UUID and link
   (`go.easyparcel.com/MOZFrR`) are pre-filled; the Ghostreaper link is not used.

Checkout flow: `ADD TO BAG` → bag drawer → `CHECKOUT` → `checkout.php` →
recipient details → choose shipping zone → scan TNG/DuitNow QR → upload payment
receipt → `PLACE ORDER` → local save + EasyParcel Imported Order (no AWB) →
themed confirmation with the order reference and total. `CONTINUE SHOPPING`
clears the confirmation. Country has a full list
+ **OTHER / NOT LISTED**; state / region stays **free-text** for overseas
addresses (e.g. `New York`, `California`); Malaysian states offer suggestions.

Admin flow: `admin.php` → **ORDERS** → open the payment proof and confirm the
amount → review the order in EasyParcel → book/pay/print in EasyParcel → mark
**PAYMENT VERIFIED** → **DISPATCHED**. Order view has **SEARCH**, **ORDER
VIEW** (active/archived/all), **ARCHIVE ORDER** / **RESTORE ORDER**, and
**DELETE ORDER**. Receipts and AWB PDFs are downloadable from each order card.

Notes:

- The QR images, store logo and success message are read from the Ninetynine
  quickform config (`/portal/v2/quickform/{uuid}`) and cached for an hour. If
  they are missing there, add them in your EasyParcel form settings.
- Client secret and OAuth tokens live in `data/store.json` and are **never**
  rendered into HTML or JavaScript. Browser requests only carry the CSRF token
  and form fields.
- Prices are priced in **MYR**; a **CURRENCY** switcher on the storefront and
  checkout shows converted indicative prices. **Payment is always collected in
  MYR (RM)**. The cart subtotal is recomputed from the PHP session;
  client-supplied prices are ignored. Shipping is taken from the server-side
  zone table, never from the browser. EasyParcel may charge its own live rate
  for the AWB; that figure is stored separately as `easyparcel_price` for the
  admin to compare against the fixed customer rate. Display FX rates are
  admin-editable in **THEME → CURRENCY DISPLAY** (`data/store.json → currency`)
  and are not a payment conversion.
- Quicksend order creation uses `POST /public/quickform/{uuid}/order` with the
  saved payment proof and order reference; it does not call `submit_orders`.
- The existing `order_book_awb` endpoint can still book an AWB when explicitly
  requested after review; it is not called at checkout.
- Payment receipts are validated as real images and stored in
  `uploads/proofs/`; the admin sees a thumbnail plus a full-size link. EasyParcel
  does not verify the payment itself — verify the receipt manually.
- A CA bundle is shipped at `includes/cacert.pem` and used automatically, so
  Windows/XAMPP works without `php.ini` changes. Verification stays on by
  default. The admin panel has an **SSL CERTIFICATE CHECK → OFF (LOCAL TESTING
  ONLY)** option if your machine still has a broken trust store; never leave it
  off in production.

## Data & uploads

- All content lives in `data/store.json` (created automatically on first load,
  written with `LOCK_EX` for concurrency safety).
- Checkout orders and payment-review status live in `data/orders.json` (created
  on first checkout, newest first).
- Uploaded files go to `uploads/products/`, `uploads/media/`, and
  `uploads/proofs/` for payment receipts.
- Flash/reflective mode and reduced-motion preferences are respected.

## Security notes

Before deploying publicly:

1. Change `ADMIN_PIN` in `includes/config.php`.
2. Serve over HTTPS.
3. Ensure `data/` and `uploads/` are not web-writable by untrusted processes beyond
   what PHP needs, and deny direct PHP execution inside `uploads/` at the web-server level.
