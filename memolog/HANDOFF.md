# MEMOLOG: Railway deployment + handoff notes

## What was added to this repo
- **Logo + intro animation:** `app/views/partials/intro.php` (timing + `SPEED` knob in its script), `partials/logo_mark.php` (the M tile). Used in the sidebar, sign-in pages, favicon and loader.
- **Confirmation loader:** the M tile spins, then turns into a drawn check (`#pageLoader` in `layout/header.php`; CSS block "confirmation loader" at the bottom of `style.css`).
- **Header banner image:** `header.page-hero` + `public/assets/images/banner_rider.jpg`, `banner_customer.jpg`, `banner_admin.jpg`. Replace those files (about 1400x330) to change the picture.
- **Deploy files:** `Dockerfile`, `docker/entrypoint.sh` (creates schema + seed + all migrations on the first boot), `.dockerignore`, `.gitignore`.
- **Hosted config:** `app/core/Database.php` reads `DATABASE_URL`; `app/core/Mailer.php` sends mail through Resend when `RESEND_API_KEY` is set.
- **Security:** `config/mail.php` no longer contains the Gmail password. ROTATE that Gmail app password (it was in git history).

## Deploy on Railway
1. Push this folder's contents to GitHub (Dockerfile must be at the repo root).
2. railway.com -> New Project -> Database -> PostgreSQL.
3. + New -> GitHub Repo -> pick the repo. Settings -> builder must be Dockerfile.
4. Variables (Raw Editor):
   ```
   DATABASE_URL=${{Postgres.DATABASE_URL}}
   APP_ENV=production
   ADMIN_2FA_EMAIL=<email that receives admin codes>
   ADMIN_INITIAL_PASSWORD=<strong password>
   APP_URL=https://<your-app>.up.railway.app
   RESEND_API_KEY=<from resend.com>
   MAIL_FROM_EMAIL=onboarding@resend.dev
   ```
5. Settings -> Networking -> Generate Domain, then Deploy.
6. Logs should show: "Empty database: creating schema, seed data and migrations...".
7. Sign in: `admin@memolog.local` + ADMIN_INITIAL_PASSWORD.

## Optional variables
- `SEED_ESTABLISHMENTS=0` skips the sample stores. `RUN_MIGRATIONS=1` re-runs the idempotent migrations on boot after you add new ones.
- `MAP_OVERPASS_ENABLED=false` if store discovery should not call the Overpass API.

## Known notes
- Railway blocks SMTP, so Gmail SMTP will not work there; use Resend. The Resend test sender only delivers to the Resend account email, so set ADMIN_2FA_EMAIL to that address.
- Demo accounts (`marco@`, `elena@`, `customer@memolog.local`) keep the password `Password123!`. Change them before a public demo.
- `storage/` and PHP sessions reset on each redeploy (users get signed out).
- The optional Node WebSocket relay (`realtime/ws_server.mjs`) is not deployed; the app falls back to SSE automatically.
- Not run end to end here (no PHP in the build sandbox): test the live site after the first deploy.


## UI refresh, Phase 1 (done)
- Sign Out moved into the sidebar (`layout/header.php` `.foot`); removed from the profile menu (`layout/preferences_card.php`).
- Calm warm light theme is now the default (cream background, orange accent). Users who saved dark keep dark.
- New public Home page: `HomeController.php`, `app/views/home_view.php`, route `home` (default page when logged out). Photos hotlink Unsplash and fall back to `public/assets/images/hub_*.jpg`.
- Customer order form simplified: 4 steps; "Choose a rider" is optional and collapsed; extra fields (spending limit, substitutions, budget) are behind "More options". All inputs still submit.

## Phase 2 (NOT done yet): continue in a new chat
Upload this repo zip and say: "continue MEMOLOG UI Phase 2 from HANDOFF.md".
1. Simplify the **rider** screens: `workspace_view.php`, `customer_order_detail_view.php` (rider part), `store_discovery_view.php`. Goal: fewer buttons per screen, one clear next action.
2. Simplify the **admin** screens: `admin_orders_view.php`, `admin_order_detail_view.php`, `dashboard_view.php`.
3. Optional: restyle the customer portal (`customer_orders_view.php`) with category-style cards like the food app reference (cream background, big rounded cards, pill bottom nav).
4. Check every page on mobile (device mode "mobile") and in dark theme.
- Intro now plays on every load of the Home and Sign In pages (and with ?intro=1 on any page). It is skipped only when clicking around inside the app.


## v5: photo-first ordering + admin Stores & Menus (done)
- **Run `database/migration_v5_store_catalog.sql`** (adds `media_assets`, `establishments.image_url/tagline`, `establishment_products.image_url/is_active`). New Railway deploys apply it automatically; on an existing database set `RUN_MIGRATIONS=1` once (or run the file in psql). Rollback: `rollback_v5_store_catalog.sql`.
- **Customer New Order** (`customer_order_create_view.php`, `order_catalog.js`, `order_wizard.js`): search, type pills (Food / Grocery / Pharmacy / Errands), category tiles, store cards with photos, tap a store for its menu with photos + a +/- control, sticky basket bar. Data comes from `portal&action=catalog` (JSON). If the admin has not added any store in the active city, three built-in starter menus (Jollibee, McDonald's, Chowking) are shown instead. The basket still feeds the same `item_name[]`/`item_qty[]`/... fields, so order submission is unchanged; items now also carry `item_source` (`merchant_catalog`, `manual_entry`, `custom_errand`).
- **Admin Stores** (`stores_admin_view.php`, `store_manage_view.php`, `admin_stores.js`, `StoreController` admin actions): stat tiles, search, category/status filters, store cards with Visible/Hidden switch, store editor (photo, tagline, address, notes, delete) and a menu manager (add/edit/hide/delete items with photos and prices). The old map + GPS + route guide is still available to admins at `index.php?page=stores&view=map`; riders are unchanged.
- **Photos** are resized to max 900px JPEG and stored in PostgreSQL (`media_assets`, served by `MediaController` at `index.php?page=media&id=N`) so they survive Railway redeploys. A pasted https link also works. Stores/items without a photo show an illustrated category icon (`public/assets/images/cat/*.svg`).
- Stores are shown to customers only when they match the active service area (same rule as before): give each store the right **City / municipality** (e.g. "Cadiz City"). The Manila/Quezon City sample stores from `seed_establishments.sql` therefore do not appear in Cadiz.
- Not changed: rider screens, admin orders/dashboard (Phase 2 items 1-2 above are still open).

## v6: admin Store Map (done)
- `?page=stores&view=map` (admin): map of the store list. Tap an empty spot to add a store (address auto-filled by reverse geocode), drag a pin to fix its location, place stores that have no coordinates ("Not on map" tab), and "Find nearby" imports shops from OpenStreetMap.
- Store form has a "Map location" block: paste a Google Maps link (incl. maps.app.goo.gl short links) or "lat, lng" and the coordinates fill in.
- Code: `StoreController` (adminMap, saveStoreLocation, parseMapLink, importPlace, reverseGeocodeJson), `MapLinkParser`, `admin_stores_map.js`, `stores_map_admin_view.php`.
- No new migration beyond v5. Riders still use the old route-guide tool at `?page=stores`.
- Needs internet at runtime: Leaflet CDN, map tiles, Nominatim, Overpass, Google short-link resolution.
