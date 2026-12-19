# Deploying TicketKatun

> **Quick path (cPanel launch):** run `.\deploy\build-release.ps1 -Launch` on the dev machine and follow
> [`docs/CPANEL-GUIDE-BN.md`](CPANEL-GUIDE-BN.md) (step-by-step, Bangla). The script builds `release/` with
> `cpanel-api.zip`, `cpanel-website.zip`, `cpanel-database.sql` (launch data, no demo logins),
> `website-env.txt`, `server-check.php` and `FIRST-LOGIN.txt` (keep private). This file is the longer
> technical reference.

Target: **cPanel shared hosting** (PHP 8.3, MySQL 8, cron, ideally "Setup Node.js App" + Terminal/SSH) behind **Cloudflare**. Everything moves to a VPS later by changing `.env` only.

## 0. What goes where

The project has two parts:

| Part | What it is | Where it can run |
|---|---|---|
| **API** (`api/`) | Laravel: database, payments, tickets, PDFs, SMS/e-mail, cron | **cPanel** (needs PHP + MySQL + cron). Cloudflare cannot run PHP or MySQL. |
| **Website** (`web/`) | Nuxt: public site, customer account, **organizer, admin, gate and sales panels**, and the BFF that keeps login tokens in HttpOnly cookies | **A)** cPanel "Setup Node.js App" (default) **or B)** Cloudflare Workers |

All panels are pages of the website, so with option B every panel is served by Cloudflare while the data stays on cPanel.

**Build the upload packages** (on your PC, from the project folder):

```powershell
.\deploy\build-release.ps1
```

It writes `release/ticketkatun-api.zip` (production dependencies only, ~24 MB, no `.env`, tests or demo files), `release/ticketkatun-web-node.zip` (option A), `release/ticketkatun-web-cloudflare.zip` (option B) and two `.env` templates.

## 1. Layout on the server

```
/home/USER/
├── api/                  # Laravel (whole folder, outside the web root)
│   └── public/           # ← document root of api.ticketkatun.com
├── web/                  # Nuxt build output only (.output/)
│   └── .output/server/index.mjs
└── backups/
```

| Domain | Points to |
|---|---|
| `ticketkatun.com` | cPanel → Setup Node.js App → application root `web`, startup file `.output/server/index.mjs`, Node 20+ |
| `api.ticketkatun.com` | Subdomain, document root `/home/USER/api/public` |
| `gate.ticketkatun.com` | cPanel → Redirects → 301 to `https://ticketkatun.com/gate` (and `sales.` → `/sales`) |

Never run `npm run build` on the server (memory limits). CI builds; the server only receives `.output/`.

## 2. PHP

cPanel → Select PHP Version → **8.3**, enable: `sodium, gd, mbstring, intl, bcmath, zip, pdo_mysql, openssl, fileinfo, curl`. Options: `memory_limit=256M`, `max_execution_time=60`, `upload_max_filesize=6M`, `post_max_size=8M`.

## 3. Database

cPanel → MySQL Databases: create DB + user (ALL PRIVILEGES). Charset `utf8mb4_unicode_ci`.

## 4. API `.env` (production)

```dotenv
APP_NAME=TicketKatun
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.ticketkatun.com
APP_KEY=base64:...            # php artisan key:generate --show (store a copy offline)
APP_LOCALE=bn
FRONTEND_URL=https://ticketkatun.com
TICKET_PUBLIC_BASE_URL=https://ticketkatun.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=USER_ticketkatun
DB_USERNAME=USER_tk
DB_PASSWORD=...

CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=array            # the API is token-only (no sessions)
CORS_ALLOWED_ORIGINS=https://ticketkatun.com
MAIL_FROM_ADDRESS=no-reply@ticketkatun.com
# SMTP, SSLCommerz, bKash, BulkSMSBD and Google sign-in can be set here OR in
# Admin → Site settings → Integrations (the admin values win; secrets are encrypted with APP_KEY).
HASH_DRIVER=argon2id
# Cloudflare IPv4/IPv6 ranges (https://www.cloudflare.com/ips/) + 127.0.0.1 for the Nuxt SSR calls
TRUSTED_PROXIES=127.0.0.1,173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22,2400:cb00::/32,2606:4700::/32,2803:f800::/32,2405:b500::/32,2405:8100::/32,2a06:98c0::/29,2c0f:f248::/32

TICKET_SIGNING_KEY_ID=1
TICKET_SIGNING_SECRET=        # or TICKET_SIGNING_SECRET_FILE=/home/USER/keys/ticket.key (chmod 600)
TICKET_PUBLIC_KEYS=           # "1:base64;2:base64" after rotation
TK_PEPPER=                    # 32+ random bytes, base64. Permanent.

SSLCZ_SANDBOX=false
SSLCZ_STORE_ID=...
SSLCZ_STORE_PASSWORD=...
BKASH_SANDBOX=false
BKASH_BASE_URL=https://tokenized.pay.bka.sh/v1.2.0-beta
BKASH_APP_KEY=...
BKASH_APP_SECRET=...
BKASH_USERNAME=...
BKASH_PASSWORD=...
PAYMENT_FAKE=false
E2E_HELPERS=false

SMS_DRIVER=http
SMS_BASE_URL=https://provider.example/api/send
SMS_API_KEY=...
SMS_SENDER_ID=...
# map parameter names if the provider differs: SMS_PARAM_TO, SMS_PARAM_MESSAGE, SMS_PARAM_API_KEY, SMS_PARAM_SENDER, SMS_PARAM_TYPE, SMS_UNICODE_TYPE

MAIL_MAILER=smtp
MAIL_HOST=mail.ticketkatun.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@ticketkatun.com
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@ticketkatun.com

TURNSTILE_ENABLED=true
TURNSTILE_SECRET=...
TK_ALERT_EMAIL=ops@ticketkatun.com
ADMIN_IP_ALLOWLIST=           # optional comma list
LOG_CHANNEL=daily
```

First install over SSH:

```bash
cd ~/api
php artisan key:generate          # only once, ever
php artisan tk:keys:generate --file=/home/USER/keys/ticket.key   # only once; back the file up offline
php artisan migrate --force
php artisan db:seed --class=CatalogSeeder --force
php artisan db:seed --class=ContentSeeder --force
php artisan storage:link
php artisan config:cache && php artisan route:cache
php artisan tk:doctor
```

Create the first super admin (asks for the password, so it never lands in shell history), then log in at
`https://ticketkatun.com/admin/login` and set up the authenticator on the first page — the admin panel stays
locked until 2FA is on:

```bash
php artisan tk:admin:create you@ticketkatun.com --name="Your Name" --role=super_admin
```

**No SSH/Terminal?** Upload `ticketkatun-api.zip` with File Manager and extract it (vendor is included, so no
`composer install` is needed). Migrations, `storage:link` and `tk:admin:create` still need one command line:
use cPanel → Terminal, or ask the host to enable SSH for an hour.

## 5. Cron (the only scheduler on shared hosting)

cPanel → Cron Jobs → every minute:

```
* * * * * /usr/local/bin/php /home/USER/api/artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs `queue:work --stop-when-empty --max-time=55` every minute (`withoutOverlapping`, background), expires reservations, runs fraud/health monitors, `tk:doctor --alert` hourly, staff expiry, reminders and nightly cleanup. PDF batches render 100 tickets per job (each well under 50 s / 256 MB).

## 6. Web (Nuxt)

cPanel → Setup Node.js App: Node 20, mode Production, root `web`, startup `.output/server/index.mjs`. Environment variables:

```
NUXT_PUBLIC_API_BASE=https://api.ticketkatun.com   # used for image/PDF links only
NUXT_PUBLIC_SITE_URL=https://ticketkatun.com
NUXT_PUBLIC_TURNSTILE_SITE_KEY=...
NUXT_API_INTERNAL=https://api.ticketkatun.com       # where the BFF reaches Laravel (internal address if possible)
NUXT_TRUST_IP_HEADER=cf-connecting-ip               # behind Cloudflare: the real visitor IP
```

The browser only talks to `ticketkatun.com`: `/api/v1/*` there is the Nuxt BFF, which keeps the login token in an
HttpOnly cookie and forwards to Laravel with `Authorization: Bearer`. Laravel must trust the Nuxt server as a proxy
(`TRUSTED_PROXIES`) so rate limits see the visitor's IP from `X-Forwarded-For`.

After the first deploy run `php artisan storage:link` (public images: covers, logos). Page and API caches live in
the Node process memory, so restarting the app after a deploy also clears them.

Restart the app after every deploy (`touch web/tmp/restart.txt` or the cPanel button).

## 6b. Website on Cloudflare Workers (option B)

Use this when the host has no "Setup Node.js App", or to take website traffic off the shared server.

1. `release/ticketkatun-web-cloudflare.zip` contains `.output-cloudflare/` and `wrangler.toml`. Edit the `[vars]`
   in `wrangler.toml` if your domains differ.
2. Generate a shared secret and put it on both sides (it lets the API trust the visitor IP that the Worker forwards,
   so rate limits and lockouts see real visitors):
   `php -r "echo bin2hex(random_bytes(24));"` → API `.env` `TK_BFF_SECRET=…` and `npx wrangler secret put NUXT_BFF_SECRET`.
3. `npx wrangler login` then `npx wrangler deploy` (from the extracted folder).
4. Cloudflare → Workers → ticketkatun-web → Settings → Domains & Routes → add `ticketkatun.com` and `www.ticketkatun.com`.
   `api.ticketkatun.com` stays a normal proxied DNS record pointing at cPanel.
5. Plan: use **Workers Paid** (about $5/month). The free plan allows only 10 ms CPU per request, which server-rendered
   pages can exceed at busy moments (error 1102). Static files (JS, CSS, images, fonts) are free either way.

Checked locally with `wrangler dev`: home, event pages, login, the API proxy and HttpOnly login cookies all work on the
Workers runtime. Page and API caches live per Worker isolate (short-lived); the API stays the source of truth.

## 7. Cloudflare

- DNS: `ticketkatun.com`, `api`, `gate` proxied (orange cloud). SSL/TLS **Full (strict)** with a cPanel AutoSSL or Cloudflare Origin certificate.
- Cache rules: cache `/_nuxt/*`, `/fonts/*`, `/storage/*` (1 year). Respect origin headers for HTML (Nuxt sends SWR headers; checkout/verify/scan are `no-store`).
- WAF custom rules:
  1. Rate limit `api.ticketkatun.com/api/v1/checkout/*` — 30 req/10 s per IP → managed challenge.
  2. `/admin*` on ticketkatun.com — managed challenge (or block outside BD + your office IPs).
  3. Challenge requests with empty or obviously scripted user agents to `/api/v1/checkout/reserve` and `/api/v1/auth/*`.
  4. Block known abusive ASNs only if attacks appear (keep BD mobile ASNs allowed).
- Turnstile: create a widget for `ticketkatun.com`; put the site key in Nuxt env and the secret in the API env.

## 8. CI/CD (GitHub Actions)

`.github/workflows/ci.yml` runs Pint, Larastan, Pest (MySQL service), Vitest, Nuxt build, Playwright and Lighthouse CI. `.github/workflows/deploy.yml` (manual or on tag) builds Nuxt and rsyncs `web/.output` and `api/` (without `vendor`, `.env`, `storage`) over SSH, then runs `composer install --no-dev`, migrations and cache commands remotely. Secrets: `SSH_HOST`, `SSH_USER`, `SSH_KEY`, `SSH_PORT`. If the host disables SSH, switch the deploy job to `SamKirkland/FTP-Deploy-Action` (commented in the workflow).

## 9. Backups

Daily at 02:30 (cron):

```
30 2 * * * mysqldump --single-transaction -u USER_tk -p'PASS' USER_ticketkatun | gzip | openssl enc -aes-256-cbc -pbkdf2 -pass file:/home/USER/keys/backup.pass > /home/USER/backups/db-$(date +\%F).sql.gz.enc && find /home/USER/backups -name 'db-*' -mtime +14 -delete
```

Weekly: copy the newest file off-host (e.g. `rclone copy` to Backblaze B2 / Google Drive). The backup key lives only on the server and in your password manager — never next to the dumps. Back up `APP_KEY`, `TK_PEPPER` and the ticket signing key separately.

## 10. When to move to a VPS

Move when you see any of: HTTP **508 / "Resource Limit Reached"**, entry-process limits hit during on-sales, CPU throttling in cPanel's Resource Usage, queue backlog > 500 for more than a few minutes, or the 1-minute cron no longer keeps up.

On a VPS change only `.env`:

```dotenv
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
```

…and run `php artisan queue:work --tries=3` under **supervisor** (remove the `queue:work` line from the scheduler by setting `TK_QUEUE_VIA_SCHEDULER=false` or simply let supervisor own it), Nuxt under **pm2** or systemd behind Nginx.

## Local development

```bash
# API
cd api && composer install && cp .env.example .env && php artisan key:generate
php artisan tk:keys:generate            # paste into .env
php artisan migrate:fresh --seed        # demo data incl. a 2000-ticket event
php artisan serve --port=8000           # PHP_CLI_SERVER_WORKERS=4 helps SSR
php artisan queue:work                  # renders the PDF batches
# Web
cd web && npm ci && npm run dev -- --port 3001
```

Demo logins (password `Demo@12345!`, 2FA secret `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP`): admins `admin@ticketkatun.test` / `manager@ticketkatun.test` at `/admin/login`, organizer `owner@dhakalive.test` at `/organizer/login`, customer `customer@ticketkatun.test` at `/login`; sales people `01710000001..3` at `/sales`, gate staff `01720000001..3` at `/gate`. `PAYMENT_FAKE=true` gives a demo payment page.
