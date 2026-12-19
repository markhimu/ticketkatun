# TicketKatun.com

Online ticketing for events in Bangladesh with built-in anti-fraud: every ticket carries an Ed25519-signed QR and a serial, enters once, printed tickets stay inactive until a seller activates them, and anyone can check a ticket on a public verify page.

| Folder | What |
|---|---|
| `api/` | Laravel 12 (PHP 8.3) REST API `/api/v1`, jobs, PDF/QR generation, Pest tests |
| `web/` | Nuxt 4 (Vue 3, TypeScript, Tailwind v4): public SSR site (English default, Bangla under `/bn`), checkout, customer dashboard (`/account`), organizer panel, admin panel, gate app (`/gate`) and sales app (`/sales`), and the BFF proxy `/api/v1` that keeps login tokens in HttpOnly cookies |
| `docs/` | `DECISIONS.md`, `SECURITY.md`, `DEPLOY.md`, `API.md` (generated: `php artisan tk:api-docs`) |
| `mobile/` | Flutter scanner app — **Phase 7, not started** (uses the same API) |

## Run locally

See [docs/DEPLOY.md → Local development](docs/DEPLOY.md#local-development). Short version:

```bash
cd api && composer install && cp .env.example .env && php artisan key:generate
php artisan tk:keys:generate          # copy TICKET_SIGNING_SECRET into .env, set TK_PEPPER
php artisan migrate:fresh --seed      # demo org, 9 events with photos, a 2000-ticket event, a buyer with orders
php artisan storage:link
php artisan serve --port=8000 & php artisan queue:work
cd ../web && npm ci && NUXT_API_INTERNAL=http://127.0.0.1:8000 npm run dev -- --port 3001
```

Demo logins — password `Demo@12345!`, 2FA secret `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP` (add it to any authenticator app):

Each kind of account has its own table and its own login page:

| Who | Login page | Login |
|---|---|---|
| Customer | `/login` | `customer@ticketkatun.test` (password tab) or phone `01912000001` with a one-time code (local: codes go to `api/storage/logs/dev-sms.log`) |
| Super admin | `/admin/login` | `admin@ticketkatun.test` + authenticator code |
| Manager (admin, no settings / admin accounts) | `/admin/login` | `manager@ticketkatun.test` + authenticator code |
| Organizer owner / manager | `/organizer/login` | `owner@dhakalive.test` (+ authenticator code), `manager@dhakalive.test` |
| Sales people | `/sales` | `01710000001`, `01710000002` (serial ranges), `01710000003` |
| Gate staff | `/gate` | `01720000001` (Gate 1), `01720000002` (Gate 2 VIP), `01720000003` (any gate) |

With `PAYMENT_FAKE=true` checkout opens a demo payment page instead of bKash/SSLCommerz.

## Tests

```bash
cd api
vendor/bin/pest --testsuite=Unit,Feature     # tokens, state machine, fees, gate, checkout, payments, IDOR sweep…
vendor/bin/pest --testsuite=Concurrency      # real MySQL + parallel processes: oversell, double approve, 2000-ticket entry
vendor/bin/phpstan analyse                   # Larastan level 6
vendor/bin/pint --test
cd ../web
npx vitest run                               # fee display, masking, scanner result mapping
npx playwright test                          # buyer purchase, seller → gate → copy → fake → override, PDF download, SEO/JSON-LD
```

Tests expect MySQL on `127.0.0.1:3307` with an empty `ticketkatun_test` database (see `api/phpunit.xml`); CI uses a MySQL 8.4 service.
