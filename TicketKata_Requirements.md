# TicketKata.com — Complete Build Specification

> **For Claude Code.** This document is the single source of truth for building TicketKata.com: an online ticketing platform for Bangladesh with a built-in anti-fraud ticket system (unique signed QR per ticket, one-time gate check-in, seller activation, public verification page).
> Build everything described here **without asking questions**. Where something is not specified, choose the simplest secure option that fits the constraints in §2–§4, write the decision in `docs/DECISIONS.md`, and continue.
> Work in the phase order of §24. A phase is done only when its acceptance criteria and tests pass.

---

## 0. How to work on this project

1. Read the whole document first. §2 (locked decisions), §3 (hosting constraints) and §4 (dependency policy) override any habit or default you have.
2. Two repositories in one monorepo:
   - `/api` — Laravel 12 (PHP 8.3), REST API + jobs + PDF/QR generation.
   - `/web` — Nuxt 4 (Vue 3, TypeScript, Tailwind CSS v4): public site (SSR), customer area, organizer panel, admin panel, gate/seller PWA.
   - `/mobile` — Flutter scanner app (**Phase 2 only**, see §19).
   - `/docs` — `DECISIONS.md`, `API.md` (generated from routes), `DEPLOY.md`, `SECURITY.md`.
3. Every security-critical rule in §8, §11, §12 and §20 must have an automated test (Pest for API, Vitest for web logic, Playwright for the main E2E flows).
4. Never weaken a security rule to make a test pass or to simplify code.
5. Use English for code, comments and docs. All user-facing text goes through i18n with **Bangla (bn) and English (en)**. Bangla is the default locale for the public site.

---

## 1. Product overview

TicketKata.com sells tickets for events in Bangladesh (concerts first, then sports, marathons, conferences, festivals, competitions, parties, expos, theme parks, workshops/comedy/theatre). Its main differentiator is **complete fraud protection for organizers**:

- Every ticket (online or printed) carries **one unique, cryptographically signed QR code** and a visible **serial number** (e.g. `0001/2000`). Nobody can create a valid ticket without the server's private key.
- A ticket can be **checked in only once**. A photocopy or screenshot is rejected as **ALREADY USED** after the first entry.
- Printed (offline) tickets can be kept **inactive until a seller activates them at the moment of sale**. Stolen or leaked unsold tickets cannot enter.
- Anyone can scan the ticket QR with a normal phone camera and see a **public verification page**: event, serial, status (active/used/inactive/void), who sold it (seller name + phone) and the buyer's phone **masked as first 3 + last 4 digits** (e.g. `017****5678`) if a phone was recorded.
- Gate staff created by the organizer scan tickets with a phone (PWA now, Flutter app in Phase 2), see a popup, press **Approve**, and the guest enters. Gate staff cannot undo an approval.

### Glossary
| Term | Meaning |
|---|---|
| Platform admin | TicketKata staff (super admin, support, finance). |
| Organizer | A company/person that runs events. Has an **organization** with members. |
| Organizer owner | The organization's top role. Only this role can override a check-in. |
| Seller | A salesperson of an organizer who sells printed tickets and activates them. |
| Gate staff | A person who scans tickets at a gate. |
| Buyer / guest | Person who buys or holds a ticket. Account optional. |
| Channel | `online` (sold on TicketKata.com) or `offline` (printed, sold by organizer/sellers). |
| Allocation | How many tickets of a ticket type belong to each channel. |
| Activation | Moving an offline ticket from `inactive` to `active` (sold). |
| Check-in | Marking an active ticket `used` at the gate. |

---

## 2. Locked decisions (do not change)

| Area | Decision |
|---|---|
| Backend | Laravel 12, PHP 8.3, REST API under `/api/v1`. |
| Frontend | Nuxt 4 with SSR for all public pages; organizer, admin and gate areas are client-side (`ssr: false`) route groups in the same Nuxt app. |
| Styling | Tailwind CSS v4. No UI component library. Build a small internal component set. |
| Database | MySQL 8 (InnoDB, utf8mb4_unicode_ci). |
| Cache/queue/session/locks | **Database drivers** (no Redis on the host). All drivers must be env-switchable so Redis can be enabled later with zero code changes. |
| Gate scanner | Phase 1: PWA at `https://ticketkata.com/gate` (plus redirect `gate.ticketkata.com` → `/gate`). Phase 2: Flutter app using the same API. |
| Scanning mode | **Online only** in v1. Keep code structured so an offline mode can be added later (§25). |
| Ticket QR | Ed25519-signed token (PHP `ext-sodium`, built in). One QR per ticket. |
| Printed tickets | Plain A4 printing by the organizer. No scratch-off, hologram or special paper. |
| Seats | General admission with ticket types/zones only (no seat map in v1). |
| Payments | SSLCommerz (cards + MFS) **and** bKash Tokenized Checkout (direct). Both behind one `PaymentGateway` interface. |
| Fees | Configurable per organizer and per event: percentage or flat; payer = buyer, organizer, or split (§13). |
| Check-in override | Only **organizer owner** (and platform admin) can revert a `used` ticket, with a mandatory reason, fully audited. Gate staff never can. |
| Offline activation | Per-event setting, default ON. Organizer can bulk activate/deactivate; platform admin can too. |
| Hosting | Namecheap Business shared hosting (cPanel, PHP + "Setup Node.js App"). See §3. |
| Dependencies | Minimal and cheap. See §4. |

---

## 3. Hosting constraints (Namecheap Business shared hosting)

The code must run on cPanel shared hosting **and** move to a VPS later with only `.env` changes.

### 3.1 Layout
- `ticketkata.com` → Nuxt Node app (cPanel "Setup Node.js App", Passenger). Upload the built `.output/` only. **Never build on the server** (memory limits).
- `api.ticketkata.com` → Laravel. Subdomain document root = `/api/public`. Everything else outside the web root.
- `gate.ticketkata.com` → 301 redirect to `https://ticketkata.com/gate` (cPanel redirect, no second Node app).
- `cdn` not used in v1. Put Cloudflare (free plan) in front of both domains for DNS, TLS, WAF rules, caching of static assets and Turnstile.

### 3.2 No root, no Redis, no supervisor
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`.
- One cron entry every minute: `php /home/USER/api/artisan schedule:run >> /dev/null 2>&1`.
- The scheduler runs `queue:work --stop-when-empty --max-time=55 --tries=3` every minute with `withoutOverlapping()` and `runInBackground()`.
- Long jobs (PDF batches) must be chunked so each job finishes in < 50 s and < 256 MB memory.
- Atomic locks use the database cache store (`Cache::lock`). Inventory and check-in correctness relies on **MySQL row locks / conditional updates**, not on cache locks.

### 3.3 Performance on shared hosting
- Public event pages: Nuxt route rules with SWR caching (`swr: 60` for event pages, `swr: 300` for listings) + Cloudflare caching of static assets. API responses for public data send `Cache-Control: public, max-age=60, stale-while-revalidate=300`.
- Checkout, verify and scan endpoints are never cached.
- Keep queries indexed (§7). No N+1 (enable `Model::preventLazyLoading()` outside production).
- Write `docs/DEPLOY.md` with exact cPanel steps, env vars, cron, Node app config, and a GitHub Actions workflow that builds Nuxt and deploys `/web/.output` and `/api` over SSH/rsync (Business plans include SSH; fall back to FTP-deploy action if SSH is disabled).
- Document in `DEPLOY.md` the signs that it is time to move to a VPS (HTTP 508 / entry-process limits, CPU throttling during on-sales) and the env changes for Redis + supervisor there.

### 3.4 Required PHP extensions
`sodium, gd, mbstring, intl, bcmath, zip, pdo_mysql, openssl, fileinfo, curl`. Add a health-check command `php artisan tk:doctor` that verifies all of them plus writable storage, cron heartbeat (last scheduler run < 2 min), queue backlog, and that the Ed25519 key is loaded.

---

## 4. Dependency policy

Fewer dependencies = cheaper, safer, easier to host. Use only these unless a need is impossible without another (then justify it in `DECISIONS.md`).

### Backend (composer)
| Package | Why |
|---|---|
| `laravel/framework` | Core. |
| `laravel/sanctum` | SPA cookie auth + device tokens. |
| `chillerlan/php-qrcode` | QR generation (pure PHP, GD/SVG). |
| `mpdf/mpdf` | PDF generation **with correct Bangla shaping** (use OTL + Noto Sans Bengali/Hind Siliguri). Do **not** use DomPDF (breaks Bangla conjuncts) or Chromium-based tools (not available on shared hosting). |
| `pragmarx/google2fa` | TOTP 2FA (tiny). |
| Dev only: `pestphp/pest`, `laravel/pint`, `larastan/larastan` | Tests, style, static analysis. |

Everything else is written in-house: RBAC (simple tables, §6), payment gateway clients (Laravel HTTP client), SMS driver, image resizing (GD → WebP), audit log, slug handling, sitemap generation.

### Frontend (npm)
| Package | Why |
|---|---|
| `nuxt`, `vue`, `typescript` | Core. |
| `tailwindcss`, `@tailwindcss/vite` | Styling. |
| `@nuxtjs/i18n` | bn/en routing + hreflang. |
| `qr-scanner` (nimiq) | Fast camera QR scanning in the gate PWA (uses native `BarcodeDetector` when available, small worker fallback). |
| Dev: `vitest`, `@playwright/test`, `eslint`, `prettier` | Tests and quality. |

No Pinia (use `useState`/composables), no Axios (use `$fetch`), no UI kit, no icon font (inline SVG components), no analytics SDK in v1 (server-side events table instead), no PWA plugin (hand-written `manifest.webmanifest` + minimal service worker that caches the app shell only).

---

## 5. Roles and permissions

Implement RBAC in-house:
- `users` has a `platform_role` nullable enum: `super_admin`, `admin_support`, `admin_finance`.
- `organization_members` links users to organizations with `role` enum: `owner`, `manager`, `seller`, `gate_staff`.
- Gate staff and sellers can additionally be restricted to specific events (`event_staff` pivot) and, for gate staff, specific gates.
- All authorization through Laravel Policies. Every query for organizer data is scoped by `organization_id` (global scope + policy check). Never trust an `organization_id` coming from the client.

### Permission matrix
| Action | Super admin | Support | Finance | Owner | Manager | Seller | Gate staff | Buyer |
|---|---|---|---|---|---|---|---|---|
| Approve organizers / events | ✓ | ✓ | – | – | – | – | – | – |
| Commission rules | ✓ | – | ✓ | view | – | – | – | – |
| Create/edit events, ticket types | ✓ | ✓ | – | ✓ | ✓ | – | – | – |
| Generate tickets / allocations | ✓ | – | – | ✓ | ✓ | – | – | – |
| Download printable PDFs | ✓ | – | – | ✓ | ✓ (if allowed by owner) | – | – | – |
| Bulk activate / deactivate offline tickets | ✓ | ✓ | – | ✓ | ✓ | – | – | – |
| Assign serial ranges to sellers | ✓ | – | – | ✓ | ✓ | – | – | – |
| Activate (sell) a ticket by scan | – | – | – | ✓ | ✓ | ✓ (own range / event) | – | – |
| Create sellers and gate staff | ✓ | – | – | ✓ | ✓ | – | – | – |
| Register / revoke scanner devices | ✓ | ✓ | – | ✓ | ✓ | – | – | – |
| Scan & approve check-in | – | – | – | ✓ | ✓ | – | ✓ (assigned event/gate) | – |
| Override (revert) a check-in | ✓ | – | – | ✓ | – | – | – | – |
| Refunds | ✓ | ✓ (request) | ✓ (execute) | request | – | – | – | request |
| Payout records | ✓ | – | ✓ | view | – | – | – | – |
| Reports / exports | ✓ | ✓ | ✓ | ✓ | ✓ | own sales | – | – |
| Buy tickets / view own tickets | – | – | – | – | – | – | – | ✓ |

---

## 6. Ticket lifecycle (state machine)

`tickets.status` values and the **only** allowed transitions (enforce in a single `TicketStateMachine` service; any other transition throws and is logged):

```
                 (offline channel, activation required)
 generated ──► inactive ──activate──► active ──check-in──► used
                  ▲  │                   │  ▲                │
       deactivate │  │ void              │  │ override(owner)│
                  └──┘                   │  └────────────────┘
                                         ├──void/refund──► void
 (online channel, on paid order) ──────► active
 (offline channel, activation not required) ─► active
 reserved: online ticket held during checkout (expires after 10 min → back to available pool)
```

Fields that express the full state (see §7.6): `channel`, `status` (`available`, `reserved`, `inactive`, `active`, `used`, `void`), `sold_at`, `sold_by_user_id`, `order_id`, `activated_at`, `used_at`, `used_gate_id`, `used_by_user_id`, `void_reason`, `token_version`.

Rules:
- `available` applies only to online tickets not yet sold. `inactive` applies to offline tickets not yet activated.
- Deactivating a ticket that is `used` is forbidden.
- Void is terminal except for platform admin "restore" (audited).
- **Reissue** (lost/damaged ticket, suspected leak): increments `token_version`, which instantly invalidates every old printout/PDF of that ticket; a new PDF is produced. Audited.

---

## 7. Data model (MySQL)

Use ULIDs (`CHAR(26)`) as primary keys for all externally visible entities (users, organizations, events, orders, tickets, devices). Internal-only tables may use `BIGINT` auto-increment. All tables have `created_at`, `updated_at`; soft deletes only where stated. Money is stored as **integer paisa** (`BIGINT`) with currency `BDT`.

### 7.1 Identity
- `users`: id, name, email (unique, nullable), phone (E.164, unique, nullable), password (argon2id), platform_role (nullable), locale, two_factor_secret (encrypted), two_factor_confirmed_at, is_active, last_login_at, last_login_ip.
- `organizations`: id, name, slug (unique), legal_name, trade_license_no, owner_nid_last4 (only last 4 stored), phone, email, address, city_id, logo_path, about, website, facebook_url, status (`pending`,`approved`,`suspended`), approved_by, approved_at, settlement_bank_name, settlement_account_name, settlement_account_no (encrypted), settlement_bkash_no (encrypted), settings JSON.
- `organization_members`: id, organization_id, user_id, role, display_phone (the seller's business phone shown on verify page), is_active, created_by. Unique (organization_id, user_id).
- `event_staff`: id, event_id, organization_member_id, role (`seller`,`gate_staff`), gate_id nullable.
- `scanner_devices`: id, organization_member_id, device_name, device_fingerprint_hash, platform (`pwa`,`android`,`ios`), registered_at, last_seen_at, last_ip, revoked_at, revoked_by.
- `personal_access_tokens` (Sanctum) with `device_id` column and abilities.

### 7.2 Catalog
- `categories`: id, slug, name_bn, name_en, icon, sort, is_active. Seed: Concert, Sports, Marathon & Run, Conference & Summit, Festival & Carnival, Competition, Party & Night, Expo & Fair, Theme Park, Workshop, Comedy & Theatre.
- `cities`: id, slug, name_bn, name_en. Seed the 8 divisional cities + Cox's Bazar, Gazipur, Narayanganj, Cumilla.
- `venues`: id, slug, name, address, city_id, lat, lng, capacity, map_url, about, images.
- `events`: id, organization_id, category_id, venue_id, city_id, slug (unique), title_bn, title_en, summary_bn/en, description_bn/en (sanitized HTML), starts_at, ends_at, doors_open_at, timezone (default `Asia/Dhaka`), capacity, status (`draft`,`pending_review`,`published`,`sales_paused`,`completed`,`cancelled`,`postponed`), visibility (`public`,`unlisted`), cover_image, gallery JSON, age_limit, terms_bn/en, faq JSON, seo_title, seo_description, og_image, settings JSON (see §7.3), published_at, cancelled_reason. Soft deletes.
- `ticket_types`: id, event_id, name_bn/en, description, price_paisa, quantity, min_per_order, max_per_order, sales_start_at, sales_end_at, sort, is_hidden, color.
- `allocations`: id, ticket_type_id, channel (`online`,`offline`), quantity. Sum of allocations per ticket type = ticket_type.quantity. Sum of all ticket type quantities ≤ event.capacity (DB-checked in service + test).
- `seller_ranges`: id, event_id, organization_member_id, ticket_type_id, serial_from, serial_to. Optional; if any range exists for a ticket, only that seller (or owner/manager) can activate it.

### 7.3 Event settings (JSON, validated by a DTO)
| Key | Default | Meaning |
|---|---|---|
| `offline_activation_required` | `true` | Offline tickets start `inactive`. |
| `require_approve_tap` | `true` | Gate shows popup and needs Approve tap. If `false`, valid scans auto-approve. |
| `show_buyer_phone_on_verify` | `true` | Show masked buyer phone on verify page if recorded. |
| `show_seller_phone_on_verify` | `true` | Show seller name + full business phone. |
| `print_layout` | `2_per_a4` | `1_per_a4`, `2_per_a4`, `3_per_a4`, `4_per_a4`. |
| `allow_manager_pdf_download` | `true` | Owner can restrict PDF download to owner only. |
| `refund_policy` | `organizer_default` | Text key; shown at checkout and on ticket. |
| `qr_mode` | `single` | `single` = one QR that opens verify page and is scanned at gate. `dual` = separate public verify QR + entry QR (§8.6). |

### 7.4 Orders & payments
- `orders`: id, code (human, e.g. `TK-7Q4M2X`, unique), event_id, buyer_name, buyer_phone (encrypted), buyer_phone_hash (HMAC-SHA256 with app pepper, indexed), buyer_email (encrypted), buyer_email_hash, user_id nullable, status (`pending`,`paid`,`failed`,`expired`,`cancelled`,`refunded`,`partially_refunded`), subtotal_paisa, buyer_fee_paisa, discount_paisa, total_paisa, platform_fee_paisa, gateway_fee_paisa, organizer_net_paisa, promo_code_id, gateway (`sslcommerz`,`bkash`), reserved_until, paid_at, ip, user_agent, locale.
- `order_items`: id, order_id, ticket_type_id, quantity, unit_price_paisa.
- `payments`: id, order_id, gateway, gateway_txn_id, val_id/payment_id, amount_paisa, currency, status (`initiated`,`validated`,`failed`,`refunded`), raw_response JSON (secrets stripped), validated_at.
- `payment_events`: id, gateway, event_type, payload JSON, signature_valid bool, processed_at, idempotency_key (unique).
- `refunds`: id, order_id, ticket_ids JSON, amount_paisa, reason, status, requested_by, approved_by, gateway_refund_ref, processed_at.
- `promo_codes`: id, event_id, code, type (`percent`,`flat`), value, max_uses, used_count, starts_at, ends_at, is_active.

### 7.5 Fees & settlement
- `commission_rules`: id, scope (`global`,`organization`,`event`), scope_id, applies_to (`online`,`offline`,`all`), type (`percent`,`flat_per_ticket`,`flat_per_event`), value (basis points for percent, paisa for flat), payer (`buyer`,`organizer`,`split`), split_buyer_percent, min_fee_paisa, max_fee_paisa, valid_from, valid_to, created_by. Most specific active rule wins: event > organization > global.
- `settlements`: id, event_id, organization_id, period_from, period_to, gross_online_paisa, platform_fee_paisa, gateway_fee_paisa, refunds_paisa, offline_fee_invoiced_paisa, net_payable_paisa, status (`draft`,`approved`,`paid`), paid_at, payout_reference, approved_by.
- `invoices` (platform → organizer for offline/flat fees): id, organization_id, event_id, amount_paisa, lines JSON, status, due_at, paid_at.

### 7.6 Tickets & gate
- `tickets`: id (ULID), event_id, ticket_type_id, serial (INT, 1..N per event), channel, status, token_version (SMALLINT, default 1), order_id nullable, sold_at, sold_by_user_id, sale_method (`online`,`cash`,`bkash`,`nagad`,`card`,`other`), sale_amount_paisa, holder_name nullable, holder_phone (encrypted) nullable, holder_phone_hash, holder_phone_masked (e.g. `017****5678`, stored for fast display), activated_at, activated_by, used_at, used_gate_id, used_by_user_id, used_device_id, void_reason, voided_at, voided_by, batch_id nullable, reserved_until nullable.
  - Unique (event_id, serial). Indexes: (event_id, status), (event_id, channel, status), (order_id), (batch_id), (holder_phone_hash).
- `ticket_batches`: id, event_id, ticket_type_id, channel, serial_from, serial_to, count, layout, status (`queued`,`generating`,`ready`,`failed`), files JSON (list of PDF chunk paths), zip_path, created_by, downloaded_count, last_downloaded_at.
- `gates`: id, event_id, name (e.g. "Gate 1 – VIP"), allowed_ticket_type_ids JSON nullable, is_active.
- `scan_logs` (append-only, never updated/deleted by the app): id (BIGINT), event_id, ticket_id nullable, gate_id, user_id, device_id, scanned_payload_hash, result (`valid_pending`,`approved`,`already_used`,`inactive`,`void`,`wrong_event`,`wrong_gate`,`invalid_signature`,`stale_token`,`not_found`,`malformed`,`rate_limited`), ip, created_at. Index (event_id, created_at), (ticket_id).
- `scan_sessions`: id (ULID), ticket_id, user_id, device_id, gate_id, expires_at (now + 60 s), consumed_at. Used for the two-step approve (§12).
- `checkin_overrides`: id, ticket_id, from_status, to_status, reason (min 10 chars), performed_by, created_at.
- `verify_views`: id (BIGINT), ticket_id, ip_hash, user_agent_hash, created_at (for fraud monitoring; retain 90 days).

### 7.7 Platform
- `audit_logs` (append-only): id, actor_user_id, actor_role, organization_id, action (dot notation e.g. `ticket.activate`, `event.publish`, `checkin.override`), subject_type, subject_id, before JSON, after JSON, ip, user_agent, created_at. Write through a single `Audit::record()` helper. Never store secrets, full phone numbers or tokens in it.
- `pages` (CMS: about, terms, privacy, refund policy, contact, how-to-buy, organizer-guide), `posts` (blog: title_bn/en, slug, body, cover, seo fields, published_at, category, tags JSON), `faqs` (global FAQ), `settings` (key/value, cached), `notifications_outbox` (SMS/email queue with status and retries), `events_analytics` (server-side page/event metrics: event_id, date, views, checkout_starts, orders).

---

## 8. Ticket token and QR specification (security core)

### 8.1 Keys
- Generate one Ed25519 keypair per environment with `php artisan tk:keys:generate`. Store the **secret key only in `.env`** (`TICKET_SIGNING_SECRET`, base64) or in a file outside the web root with `0600` permissions. Public key in config.
- Support key rotation: 1-byte `key_id` in every token; config holds the active key id and a map of old public keys for verification. Rotation never invalidates already issued tickets.
- The secret key never appears in logs, error pages, API responses, backups shipped off-host, or the frontend.

### 8.2 Token format (`TK1`)
Binary payload (big-endian), 28 bytes:
| Field | Bytes |
|---|---|
| format version (`0x01`) | 1 |
| key_id | 1 |
| ticket_id (ULID as 16 raw bytes) | 16 |
| event short id (first 8 bytes of SHA-256 of event ULID) | 8 |
| token_version | 2 |

Signature: `sodium_crypto_sign_detached(payload, secret)` → 64 bytes.
Token string: `base64url(payload || signature)` without padding (≈ 123 chars).

### 8.3 QR content
- `qr_mode = single` (default): the QR encodes the URL `https://ticketkata.com/t/{token}`.
  - A normal phone camera opens the **public verify page** (§11).
  - The gate app/PWA extracts the token from the URL and calls the scan API (§12).
- QR settings: error correction level **M**, quiet zone 4 modules, minimum printed size **30 mm × 30 mm** on A4; render as SVG in PDFs (sharp at any print size).

### 8.4 Human-readable fallback (damaged/unreadable QR)
Printed under the QR:
- Serial `No. 0001 / 2000` and ticket type.
- **Manual code**: 8 characters Crockford base32 = first 40 bits of `HMAC-SHA256(server_pepper, ticket_id || token_version)`, formatted `7KQ4-M2XD`.
- Gate PWA has "Enter manually": serial + manual code → same validation path as a scan (rate-limited, logged as manual).

### 8.5 Verification algorithm (server)
1. Parse and size-check (reject > 300 chars or bad base64url → `malformed`).
2. Look up public key by `key_id`; verify signature with `sodium_crypto_sign_verify_detached` → else `invalid_signature`.
3. Load ticket by id → else `not_found`.
4. Compare event short id with the ticket's event → else `invalid_signature` (treat as forged).
5. Compare `token_version` with ticket's current version → older = `stale_token` (old printout after reissue).
6. Continue with status/event/gate checks (§12).
Never reveal which step failed to the public verify page beyond "Invalid ticket"; the gate result may show the specific reason to authenticated staff.

### 8.6 Optional `dual` QR mode
Per event setting. Each printed ticket shows two QRs:
- **Verify QR** → `https://ticketkata.com/v/{verify_token}` where `verify_token` is a separate signed token (format `TV1`, same structure, different domain-separation byte) that **cannot be used at the gate**.
- **Entry QR** → raw `TK1` token (no URL), so a normal camera shows only text and cannot open a page.
Default remains `single` because, without a scratch-off cover, both QRs are visible anyway; `dual` is for organizers who want the public verify link separated from the entry code.

### 8.7 What the QR must never contain
Buyer name, phone, email, price, or any sequential/guessable id.

---

## 9. Ticket generation, allocation and printable PDFs

### 9.1 Generation
- When an organizer finishes ticket types + allocations and clicks **Generate tickets**, a queued job creates **all tickets up front** (e.g. 2000), assigning serials `1..N` per event in ticket-type order, then channel order (online first by default; organizer may choose "offline first"). Bulk insert in chunks of 500 in a transaction per chunk.
- Online tickets start `available`. Offline tickets start `inactive` (or `active` if `offline_activation_required = false`).
- Generation is idempotent and locked per event (`Cache::lock("event:{id}:generate")` + DB check). It cannot run twice for the same allocation.
- Adding capacity later creates only the new serials (N+1..M). Total tickets can never exceed `events.capacity`; enforce in service + DB test.

### 9.2 Reallocation between channels
- **Online → offline**: allowed for `available` online tickets. They become `inactive` offline tickets and are added to a new printable batch.
- **Offline → online**: only for offline tickets that are `inactive` **and** belong to a batch that was **never downloaded**. If the batch was downloaded (paper may exist), the organizer must **void** those printed serials and the system issues the same count of **new** online tickets (new serials, capped by capacity). Show this rule clearly in the UI.
- Every reallocation is audited and recalculates allocation counts.

### 9.3 Printable PDF (offline)
- Engine: mPDF with OTL enabled, fonts: Noto Sans Bengali (or Hind Siliguri) + Inter/Noto Sans (bundle the .ttf files in `/api/resources/fonts`).
- Layouts: 1/2/3/4 tickets per A4 portrait with dashed cut lines and 5 mm safe margins.
- Each ticket shows: TicketKata logo, organizer logo, event title (bn + en), date/time, venue, ticket type + price, serial `No. 0001 / 2000`, QR (SVG), manual code, short rules ("One entry per ticket. A copied ticket will be rejected after first use. Check status at ticketkata.com/t/… before buying."), organizer helpline, small footer "Batch #12 • Generated 14 Dec 2026 for <Organizer>".
- Organizer can upload a background/banner image and pick an accent colour (template preview before generating).
- Generate in chunks of **100 tickets per PDF file** (memory safe), then a ZIP of all chunks plus `serials.csv` (serial, ticket type, manual code — **no token**).
- Files stored on the private disk (`storage/app/private/batches/...`), downloaded only via signed, expiring (15 min) URLs issued to authorized users; every download is audited and counted. Files auto-delete 30 days after the event.
- Re-downloading a batch returns the same tickets (same tokens). Only **Reissue** changes tokens.

### 9.4 Online ticket PDF (buyer)
- One ticket per A4 page (mobile-friendly A5-ish design centred on A4), same data + order code, buyer name, masked phone. Available from the order confirmation page, the email/SMS link (signed URL valid 7 days, renewable from "My tickets") and the buyer account.
- Also an HTML ticket page `/my-tickets/{order_code}` (requires order code + phone last 4 digits, or logged-in owner) that shows the QR large for scanning from the phone screen. Add "Add to Home Screen" hint.

---

## 10. Offline sales: seller activation

### 10.1 Seller tools (in the gate/seller PWA, "Sell" tab)
1. Seller logs in (phone + password or PIN, device registered — §12.1).
2. Scans a printed ticket QR (or enters serial + manual code).
3. Screen shows event, ticket type, serial, current status, and whether the seller is allowed (range check).
4. Form: buyer phone (optional, BD format validation `01[3-9]XXXXXXXX`), buyer name (optional), sale method (cash/bKash/Nagad/card/other), amount (pre-filled with ticket price, editable within ±0 unless organizer allows discounts).
5. **Confirm** → API activates atomically: `UPDATE tickets SET status='active', activated_at=…, sold_by_user_id=…, … WHERE id=? AND status='inactive'`. If 0 rows → show the current state (already sold by X / void / used).
6. Success screen: "Activated ✓ — No. 0451". If buyer phone given and SMS enabled, send SMS: "Your TicketKata ticket No. 0451 for <event> is active. Verify: ticketkata.com/t/…" (link uses the same token; SMS is optional per event because it costs money).
- Sellers see "My sales" (count, amount by method) for reconciliation. Organizer sees per-seller totals.

### 10.2 Organizer / admin bulk controls
- Activate or deactivate: all offline tickets of an event, a ticket type, a batch, or a serial range (`0001-0500`). Preview count first, then confirm with password re-entry. Deactivation skips `used` tickets and reports them.
- Toggle `offline_activation_required` per event at any time (turning it off activates all `inactive` offline tickets after confirmation).
- Platform admin has the same controls for every event.
- All bulk actions are queued for > 1000 tickets, audited with counts.

---

## 11. Public verify page (`/t/{token}`)

SSR page, `noindex, nofollow`, `Cache-Control: no-store`, rate-limited (30/min per IP, 300/day per ticket).

Shows (bn/en):
- Event title, date/time, venue, ticket type, serial `No. 0451 / 2000`.
- **Status badge**:
  - 🟢 **Active — valid for entry** (not used yet).
  - 🔴 **Already used** on 14 Dec 2026, 7:42 PM at Gate 2 (no staff name).
  - 🟠 **Not activated** — "This ticket has not been sold/activated yet. Do not buy it unless the seller activates it in front of you."
  - ⚫ **Void / refunded / invalid**.
- **Sold via**: "Online (TicketKata.com)" or "Seller: Karim Uddin — 01711-223344" (seller's business phone, if setting on).
- **Buyer phone (masked)**: `017****5678` if recorded and setting on. Masking = first 3 digits + last 4 digits of the 11-digit local number.
- Instructions box:
  - "If you are buying this ticket from someone, call the seller number above and confirm serial No. 0451 was sold to you."
  - "Anyone who sees or photographs this QR can copy it. The first person to enter with it will use it. Keep your ticket private; do not post it online."
  - "After you enter the event, this page will show 'Already used'."
- Organizer helpline and link to the event page.
- Never show: buyer name, full buyer phone, email, order amount, token, staff names, device info.
- Invalid/forged token → generic "This ticket is not valid" page (HTTP 404) + log.
- Each view writes `verify_views`; spikes (> 20 views/hour on one ticket) raise a fraud flag for the organizer dashboard.

---

## 12. Gate check-in system

### 12.1 Accounts and devices
- Organizer owner/manager creates gate staff (name, phone, 6-digit PIN or password) and assigns them to events and optionally gates.
- First login on a device registers it: the PWA generates a random device secret stored in IndexedDB (+ `navigator.storage.persist()`); server stores its hash and returns a Sanctum token with abilities `scan:check`, `scan:approve` (or `sell:activate` for sellers) bound to that device.
- Organizer sees all devices (name, last seen, IP city) and can revoke instantly. Revoked token → 401 → app shows "Device revoked".
- Gate/seller tokens expire 24 h after the event ends; staff accounts auto-disable 48 h after the event unless reassigned.
- Login rate limits: 5 failed attempts per 15 min per phone and per IP; lockout notifies the organizer.

### 12.2 Scan flow (two-step, race-safe)
1. **Check** — `POST /api/v1/gate/scan` `{ token | serial+manual_code, gate_id }`.
   - Server runs §8.5, then:
     - wrong event (staff not assigned) → `wrong_event`
     - ticket type not allowed at this gate → `wrong_gate` (shows the right gate)
     - `inactive` → `inactive` ("Not activated — send to organizer desk")
     - `void` → `void`
     - `used` → `already_used` with time, gate, and masked phone
     - `active` → `valid_pending`, creates `scan_sessions` row (60 s), returns `scan_session_id`.
   - Response includes: ticket type, serial, holder masked phone, sold via (online/seller name), colour code, and sound key.
   - Every call writes `scan_logs`.
2. **Approve** — `POST /api/v1/gate/approve` `{ scan_session_id }`.
   - In one transaction: lock session row, ensure not consumed/expired and same device/user, then
     `UPDATE tickets SET status='used', used_at=NOW(3), used_gate_id=?, used_by_user_id=?, used_device_id=? WHERE id=? AND status='active'`.
   - 1 row → `approved` (green). 0 rows → re-read ticket → `already_used` (red) with details. Two gates approving copies of the same ticket at the same moment: exactly one wins (covered by a concurrency test).
   - Consume the session. There is **no undo endpoint** for gate staff.
3. If `require_approve_tap = false`, step 1 performs step 2 immediately for `active` tickets.

### 12.3 Gate UI (PWA)
- Full-screen camera, big result card, colour + icon + sound + vibration:
  - Green "VALID — Approve" button (huge), then green "ENTERED ✓".
  - Red "ALREADY USED — 7:42 PM, Gate 2" (persistent until tapped).
  - Orange "NOT ACTIVATED".
  - Red "INVALID / FAKE".
  - Yellow "WRONG GATE → Gate 3".
- Top bar: event name, gate name, live counters (entered / total for this event), network status dot. If offline: full-screen "No internet — scanning paused" (v1 is online-only) with a retry button.
- Optional tip on valid screen: "Suspicious? Ask the guest for the last 4 digits of their phone" (compares against the masked value).
- Manual entry button, torch toggle, front/back camera switch, Bangla/English toggle.
- Target: result shown < 800 ms on 4G; QR decode < 300 ms on a mid-range Android.

### 12.4 Owner override
- Organizer owner (and platform admin) can revert `used → active` from the attendee screen: requires password re-entry + reason (min 10 chars). Writes `checkin_overrides`, `audit_logs`, and notifies all owners of the organization by email/SMS.
- Daily limit (default 20 overrides per event) — exceeding it needs platform admin.

### 12.5 Live dashboard
- Entered count, by gate, by ticket type, per-minute chart, last 50 scans, top problem results (already used / inactive / invalid) with ticket serials, suspicious patterns (same ticket scanned > 3 times, scans of invalid tokens > 20/min from one device).
- Polling every 5 s (no websockets needed on shared hosting).

---

## 13. Fees, commission and settlement

- Fee calculation in one pure service `FeeCalculator` (unit-tested with tables of cases):
  - Inputs: rule (§7.5), ticket price, quantity, channel.
  - Percent fees in basis points, rounded **half-up to whole taka** for buyer-facing amounts.
  - `payer = buyer` → added to checkout total as "Service fee". `organizer` → deducted from organizer net. `split` → by `split_buyer_percent`.
  - Clamp by min/max fee.
- Gateway fee is recorded from gateway response where available, else from configured rate per gateway, and deducted from organizer net unless the rule says the platform absorbs it.
- Offline tickets: if a rule applies to `offline` (e.g. flat ৳X per generated ticket or per activated ticket — choose `basis: generated|activated` in the rule), the system creates an **invoice** to the organizer.
- Settlement report per event (after event end + configurable hold days, default 3): gross online, fees, refunds, net payable. Finance marks paid with reference. Organizer sees statements and downloads CSV/PDF.

---

## 14. Customer website (public, SSR, bn default)

### 14.1 Pages and URLs
| Page | URL (bn default, en under `/en`) |
|---|---|
| Home | `/` |
| All events (filters) | `/events` |
| Category | `/category/{slug}` e.g. `/category/concert` |
| City | `/city/{slug}` e.g. `/city/dhaka` |
| City + category | `/city/{city}/{category}` e.g. `/city/dhaka/concert` |
| Event | `/events/{slug}` (slug includes title + city + year, e.g. `artcell-live-dhaka-2026`) |
| Venue | `/venues/{slug}` |
| Organizer public profile | `/organizers/{slug}` |
| Blog / guides | `/blog`, `/blog/{slug}` |
| Static | `/about`, `/how-to-buy`, `/refund-policy`, `/terms`, `/privacy`, `/contact`, `/sell-tickets` (organizer landing), `/faq` |
| Verify ticket | `/t/{token}` (noindex) |
| My tickets | `/my-tickets` (noindex) |
| Checkout | `/checkout/{event}` (noindex) |

### 14.2 Home
Hero search (event/artist/venue), upcoming this week, by category chips, by city, featured events (admin-curated), "Sell tickets with TicketKata" CTA, trust strip (verified tickets, bKash/Nagad/card, refund guarantee text from settings), latest guides.

### 14.3 Event page
Title, cover (responsive WebP), date/time with "Add to calendar" (.ics), venue + map link, ticket types with price and availability ("Few left" under 10%), organizer card, description, lineup, rules, FAQ, refund policy, share buttons (WhatsApp, Facebook, copy link), related events. Sticky "Buy ticket" bar on mobile. Past events stay online with "This event has ended" and links to upcoming events (never 404).

### 14.4 Checkout (max 3 steps, guest allowed)
1. Select ticket types/quantities (limits enforced).
2. Buyer details: name, phone (required, BD validation), email (optional but recommended for PDF), promo code. Cloudflare Turnstile.
3. Pay: bKash (shown first), SSLCommerz (card/Nagad/Rocket/net banking). Show total with fee breakdown, refund policy, terms checkbox.
- On "Continue to payment": server reserves tickets (§15), creates order `pending` with `reserved_until = now + 10 min`, shows countdown.
- Success page: order code, tickets with QR, PDF download, "Send to WhatsApp" share text (verify link only), SMS + email sent.
- Fail/cancel page: reservation released, retry button.

### 14.5 My tickets
- Lookup by order code + phone last 4 digits (rate-limited), or by logged-in account (optional email/password or magic link). Lists tickets, statuses, PDF downloads.
- Buyer account (optional): profile, orders, saved phone/email, followed organizers (notify on new events — email only v1).

### 14.6 UX rules
- Mobile-first, works on 360 px wide screens and slow 3G (images lazy, JS < 170 KB gzipped on public pages).
- Bangla typography: Hind Siliguri / Noto Sans Bengali via self-hosted `woff2` with `font-display: swap`; Bangla numerals optional toggle (default English numerals for prices and dates).
- WCAG 2.1 AA: contrast, focus states, labels, keyboard navigation, alt text.
- Clear errors in Bangla; never show raw server errors.

---

## 15. Inventory, concurrency and payment correctness

### 15.1 Reservation
```
BEGIN;
SELECT id FROM tickets
 WHERE event_id=? AND ticket_type_id=? AND channel='online' AND status='available'
 ORDER BY serial LIMIT :qty
 FOR UPDATE SKIP LOCKED;
-- if fewer than :qty rows → rollback, "sold out / only X left"
UPDATE tickets SET status='reserved', order_id=?, reserved_until=? WHERE id IN (...);
COMMIT;
```
- Scheduler every minute: expire orders past `reserved_until` with status `pending` → tickets back to `available`, order `expired`.
- Late payment success for an expired order: if the same tickets are still `available`, re-reserve and issue; otherwise auto-refund through the gateway and notify buyer + admin. Covered by tests.
- Per-buyer limits: max per order (ticket type) and max 10 tickets per phone hash per event (configurable).

### 15.2 SSLCommerz
- Initiate session server-side (store `tran_id = order.code + attempt`).
- **Never trust** success/fail redirects or IPN bodies alone. For every IPN and success redirect: call the **Order Validation API** with `val_id`, then check `status ∈ {VALID, VALIDATED}`, `tran_id` matches, `amount` and `currency` match the order exactly, `risk_level` handling (risk 1 → hold order for admin review, do not issue).
- Process idempotently (`payment_events.idempotency_key = gateway + val_id`).
- IPN endpoint: allow only POST, verify the hash (`verify_sign`/`verify_key`) as documented, then validate via API anyway.

### 15.3 bKash Tokenized Checkout
- Grant token (cache it until expiry in DB cache), create payment, redirect, on callback call **Execute Payment**, then **Query Payment** to confirm `transactionStatus = Completed` and amount match before issuing tickets. Handle `paymentID` replay idempotently. Refund via bKash refund API from admin.

### 15.4 Issuing
- On validated payment: one transaction → order `paid`, tickets `reserved → active`, set `sold_at`, `sale_method='online'`, holder fields from order, record fees, write audit; after commit dispatch jobs: PDF, SMS, email.
- Any mismatch (amount, currency, unknown order) → do not issue, flag order `needs_review`, alert admin.

### 15.5 Refunds and cancellations
- Event cancelled: organizer requests, admin approves → all online orders refunded (gateway refund API or manual with reference), all tickets `void`, buyers notified (SMS + email), event page shows "Cancelled — refunds in progress" with status.
- Partial refund by ticket. Refunded tickets become `void` immediately (cannot enter).

---

## 16. Organizer panel (`/organizer`, client-side)

- **Onboarding**: sign up → organization details → documents (trade license image/PDF, owner NID last 4 only, bank/bKash for settlement) → status `pending` until admin approval. Accept terms + commission rule shown.
- **Dashboard**: upcoming events, sales today, revenue, check-ins, alerts (fraud flags, low stock, pending settlement).
- **Event wizard**: basics → venue → ticket types → allocations (online vs offline per type, with capacity bar) → settings (§7.3) → SEO (title, description, OG image preview) → submit for review. Admin approval required for the first 3 events of a new organizer; trusted organizers can auto-publish (admin flag).
- **Tickets**: generate, batches list (status, download, re-download count), reallocation, bulk activate/deactivate, reissue, void, search by serial/phone last 4/order code.
- **Sellers**: create, assign events and serial ranges, view sales per seller, deactivate.
- **Gates & staff**: create gates (allowed ticket types), staff, device management.
- **Live check-in** dashboard (§12.5) and attendee list (with override for owner).
- **Orders & attendees**: filter, export CSV (masked phones unless owner exports with password re-entry; audited).
- **Promo codes**, **reports** (sales by day/channel/type/seller, check-in report, verify-page views), **settlements & invoices**.
- **Team & roles**, **organization profile** (public page fields), **2FA** (mandatory for owner before first event goes live).

## 17. Admin panel (`/admin`, client-side)

- Organizer approvals, suspension, trust flag; event review queue with diff of changes after publish.
- Commission rules (global/org/event) with preview calculator.
- Global ticket search (serial, order code, phone hash lookup by entering a phone), ticket timeline (generation → activation → scans → overrides) from logs.
- Orders, payments (raw validated responses), needs-review queue, refunds, settlements, invoices.
- Bulk activation controls for any event, check-in override, ticket restore.
- Fraud monitor: invalid-signature scans, repeated already-used scans, verify-page spikes, login lockouts, overrides.
- CMS: pages, blog posts, FAQs, categories, cities, venues, featured events, homepage blocks, site settings (support phone, refund guarantee text, SMS on/off, maintenance mode).
- Audit log viewer with filters. Admin access requires 2FA; optional IP allowlist (env).

---

## 18. API (REST, `/api/v1`)

Conventions: JSON:API-like plain JSON, ULIDs, ISO-8601 with timezone, money in paisa + formatted string, cursor pagination for large lists, consistent error shape `{ "error": { "code": "TICKET_ALREADY_USED", "message": "...", "details": {} } }`, `X-Request-Id` on every response. Generate `docs/API.md` from route definitions + form requests.

Auth:
- Web panels: Sanctum SPA cookie auth (`SESSION_DOMAIN=.ticketkata.com`, `SANCTUM_STATEFUL_DOMAINS=ticketkata.com`), CSRF cookie, `SameSite=Lax`, `Secure`, `HttpOnly`.
- Gate/seller PWA and Flutter: device-bound bearer tokens with abilities.

Endpoint groups (implement all):
- `public/*`: events list/search/filter, event detail, categories, cities, venues, organizers, posts, pages, sitemap data, `verify/{token}` (data for §11).
- `checkout/*`: quote (fees), reserve, pay/sslcommerz/init, pay/bkash/create, pay/bkash/execute (callback), order status polling, my-tickets lookup, ticket PDF signed URL.
- `webhooks/sslcommerz/ipn`, `webhooks/bkash/*` (excluded from CSRF, IP/hash checks + validation API).
- `auth/*`: login, logout, register (buyer/organizer), password reset, 2FA setup/verify, device register (staff).
- `organizer/*`: organization, members, events CRUD, ticket types, allocations, generate, batches, bulk status, reissue, void, sellers, ranges, gates, devices, orders, attendees, reports, promo codes, settlements, overrides.
- `gate/*`: me (assigned events/gates), scan, approve, manual, stats.
- `seller/*`: scan, activate, my-sales.
- `admin/*`: everything in §17.

Rate limits (named limiters, database store):
| Limiter | Limit |
|---|---|
| public-read | 120/min per IP |
| verify | 30/min per IP, 300/day per ticket |
| checkout-reserve | 10/min per IP, 20/hour per phone hash |
| auth-login | 5 failures/15 min per account + per IP |
| gate-scan | 120/min per device (a busy gate is ~30/min) |
| seller-activate | 60/min per device |
| webhooks | 300/min per IP |

---

## 19. Flutter scanner app (Phase 2)

- Flutter stable, packages: `mobile_scanner`, `http`, `flutter_secure_storage`, `audioplayers` (or platform channel beep), `vibration`. Nothing else unless justified.
- Same flows and API as the PWA: login → device registration → choose event/gate → Scan / Sell tabs → result cards (§12.3) → stats.
- Token and device secret in secure storage. Certificate pinning to `api.ticketkata.com` (pin the Cloudflare edge + origin public keys, with backup pin).
- Android first (APK via Play Store internal testing → production), iOS later.
- Code structured with a `ScanRepository` interface so an offline implementation (§25) can be added later without touching UI.

---

## 20. Security requirements (OWASP ASVS L2 baseline)

### 20.1 Ticket forgery & duplication
- Tokens signed with Ed25519; secret only on server; tests prove a modified token (any byte flipped), a token signed by another key, an old `token_version`, and a token from another event are all rejected.
- One-time check-in via conditional update; concurrency test with 20 parallel approve calls → exactly one success.
- No endpoint can create tickets except the generation job (owner/manager, capacity-capped) and online issuing after validated payment. Test that no API path sets `status='active'` outside the state machine.
- Serial numbers and manual codes never act as a credential alone (manual entry needs serial **and** manual code, rate-limited, logged).

### 20.2 Payments
- Server-side validation for every payment (§15). Amount/currency/order matching. Idempotency. No ticket issue on redirect alone. Webhook endpoints log raw payload with secrets stripped.

### 20.3 AuthN/AuthZ
- Argon2id passwords, min 10 chars, breached-password check (k-anonymity API optional; skip if no outbound allowed), 2FA (TOTP) mandatory for platform admins and organizer owners, optional for others.
- Session regeneration on login, idle timeout 2 h for panels, absolute 12 h.
- Policies on every model; global organization scope; tests for IDOR on every organizer/admin endpoint (user of org A cannot read/modify org B — automated test that iterates all organizer routes).
- Sensitive actions (bulk deactivate, override, export with full phones, payout settings change, PDF download) require password re-confirmation within the last 10 minutes.

### 20.4 Input/output
- Form Requests for every input; strict types; enums validated.
- Rich text (event description, posts) sanitized server-side with an allowlist (write a small sanitizer using `DOMDocument` with allowed tags/attributes; no external purifier needed) and rendered with `v-html` only for that sanitized field.
- File uploads: images only (jpg/png/webp) ≤ 5 MB, re-encoded with GD to WebP (strips metadata and payloads), random names, private storage for documents (trade license), public disk only for event images. Documents downloaded via signed URLs.
- CSV export injection protection (prefix `=,+,-,@` cells with `'`).

### 20.5 Transport & headers
- HTTPS only, HSTS (preload-ready), `Content-Security-Policy` (nonce-based scripts on Nuxt; frame-ancestors 'none' except payment pages as required), `X-Content-Type-Options`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera only on `/gate`), CORS allowlist = `https://ticketkata.com` only.

### 20.6 Secrets & data protection
- `.env` outside web root, `APP_DEBUG=false` in production, custom error pages, no stack traces.
- Phone/email/bank fields encrypted at rest (Laravel encrypted casts) + HMAC hash columns for lookup. Masked values for display.
- Backups: daily MySQL dump (cron) encrypted with a separate key, kept 14 days on host + weekly copy off-host (document in DEPLOY.md).
- Logs: never log tokens, OTP, passwords, full phones/emails, payment secrets. Add a log processor that redacts patterns (BD phone, emails, `TK1` tokens).

### 20.7 Abuse & bots
- Cloudflare Turnstile on checkout, registration, login (after 2 failures), my-tickets lookup.
- Cloudflare WAF rules (document them): block non-BD-friendly abusive ASNs only if needed, rate limit `/api/v1/checkout/*`, challenge suspicious user agents, protect `/admin`.
- Optional virtual queue for big on-sales: event flag `queue_enabled` → simple DB-based waiting room (token issued in arrival order, admitted N per minute) to protect shared hosting.

### 20.8 Audit & monitoring
- Audit every state change of tickets, events, allocations, fees, roles, devices, settings, overrides, exports, downloads.
- Alerts (email to admin + owner): > 20 invalid-signature scans/minute for an event, override limit reached, payment mismatches, scheduler not running for 5 minutes, queue backlog > 500.
- `tk:doctor` scheduled hourly; failures emailed.

### 20.9 Security tests to include
Forged/modified tokens, replay of scan_session from another device, approve after expiry, concurrent approves, IDOR sweep, privilege escalation (seller calling gate approve, gate staff calling override), mass assignment, SQL injection on search/filter params, XSS in event description, CSRF on panel actions, webhook spoofing (fake IPN without validation), amount tampering at checkout, reservation exhaustion (bot reserving all tickets → limits), PDF URL expiry and authorization, rate limits.

---

## 21. SEO and AI-search requirements

### 21.1 Technical
- All public pages server-rendered with complete HTML (title, meta description, H1, content, links) — no content that requires JS to appear.
- `@nuxtjs/i18n` with prefix strategy `prefix_except_default` (bn default at `/`, English at `/en/...`), `hreflang` (bn-BD, en, x-default), self-canonical per locale.
- Clean, stable URLs (§14.1); slugs lowercase-hyphen; 301 on slug change (store old slugs).
- XML sitemaps generated by the API and served by Nuxt: `/sitemap.xml` index → events (upcoming + past 12 months), categories, cities, city-category combos with ≥ 1 event, venues, organizers, posts, pages. `lastmod` accurate.
- `robots.txt`: allow public, disallow `/checkout`, `/my-tickets`, `/t/`, `/organizer`, `/admin`, `/gate`, `/api`.
- Structured data (JSON-LD) on:
  - Event pages: `Event` (name, startDate, endDate, eventStatus incl. `EventCancelled`/`EventPostponed`/`EventScheduled`, eventAttendanceMode, location `Place` with `PostalAddress`, image, description, organizer `Organization`, performer when provided, `offers` per ticket type with price, priceCurrency `BDT`, availability `InStock`/`SoldOut`/`PreOrder`, validFrom, url).
  - `BreadcrumbList` on all deep pages, `Organization` + `WebSite` (with `SearchAction`) on home, `FAQPage` where FAQs exist, `Article` on posts, `Place` on venue pages.
- Open Graph + Twitter cards with per-event OG image (auto-generated 1200×630 WebP from cover + title using GD if no custom image).
- Core Web Vitals targets on mid-range Android 4G: LCP < 2.5 s, INP < 200 ms, CLS < 0.1. Responsive images (`srcset`, WebP, width/height set), preload hero image, self-hosted fonts subset, no render-blocking third-party scripts.
- Pagination with `rel` links and crawlable `<a href>` filters for category/city combos; faceted filters beyond those use `noindex,follow`.
- 404 page with search + upcoming events; 410 for deleted spam; past events keep 200.

### 21.2 Content for search & AI answers
- Every category and city page has an intro paragraph (bn + en, admin-editable) and an FAQ block (e.g. "How to buy concert tickets in Dhaka with bKash?").
- Event pages include a short factual summary block (what, when, where, price range, how to buy, refund policy) in plain sentences — the format AI assistants quote.
- `/llms.txt` (and `/llms-full.txt`) describing the site, main sections, how to buy, verification, refund policy, and links to category/city pages.
- Public read-only JSON feed `/api/v1/public/events?upcoming=1` (cached) and per-event `.ics` files.
- `/how-to-buy`, `/refund-policy`, `/verify-ticket-guide`, `/sell-tickets` pages written for both users and AI crawlers (clear headings, Q&A format).
- Blog supports guides: "BPL ticket price and how to buy", "Upcoming concerts in Dhaka", etc. (admin writes content; build the system).
- Do not block reputable AI crawlers in robots.txt (GPTBot, ClaudeBot, PerplexityBot, Google-Extended) unless admin toggles it in settings.

---

## 22. Notifications

- Interface `SmsGateway` with an HTTP driver configurable for a BD SMS provider (base URL, API key, sender ID, param mapping in config) + `log` driver for local/testing. Unicode (Bangla) SMS supported.
- Email via SMTP (host mail or external), queued, bn/en templates.
- Messages: order confirmation (SMS + email with ticket links), ticket activated by seller (optional SMS), event reminder (24 h before), event cancelled/postponed, refund processed, organizer approvals, override alerts, settlement paid.
- All sends go through `notifications_outbox` with retries (3) and status; admin can see failures.

---

## 23. Testing & quality gates

- Pest feature tests for every endpoint group; unit tests for `TicketToken`, `TicketStateMachine`, `FeeCalculator`, masking, manual code, reservation, payment validators (with recorded gateway fixtures).
- Concurrency tests using parallel processes against a real MySQL test DB: reservation oversell (500 concurrent buyers for 100 tickets → exactly 100 sold), double approve, simultaneous activate by two sellers.
- Security tests list in §20.9.
- Vitest for composables (fee display, masking, scanner result mapping).
- Playwright E2E: buyer purchase with mocked gateways → ticket page → verify page; organizer creates event → generates tickets → downloads PDF; seller activates; gate scans valid/used/inactive/fake; owner override.
- Lighthouse CI on home, category, event pages: Performance ≥ 90 (mobile), SEO = 100, Accessibility ≥ 95.
- Static analysis: Larastan level 6+, ESLint, Pint. CI (GitHub Actions) must pass before deploy.
- Seeders: demo organization, 6 demo events across categories/cities, 2000-ticket demo event with 500 online/1500 offline, demo sellers/gate staff, so the whole flow can be demonstrated locally.

---

## 24. Build phases and acceptance criteria

### Phase 1 — Foundation
Monorepo, Laravel + Nuxt skeletons, i18n, Tailwind design tokens (brand: TicketKata; primary colour decided in DECISIONS.md), auth (buyer, organizer, admin, 2FA), RBAC, audit log, settings, CMS pages, `tk:doctor`, deploy docs + CI.
**Done when** login/2FA/roles work, IDOR sweep test passes, deploy to Namecheap documented and dry-run tested.

### Phase 2 — Catalog & public site (SEO)
Categories, cities, venues, organizers, events (wizard without tickets), public pages, sitemap, robots, JSON-LD, llms.txt, blog.
**Done when** Lighthouse targets met and structured data validates (schema.org validator in CI via JSON-LD tests).

### Phase 3 — Tickets core
Ticket types, allocations, generation job, token/QR, state machine, printable PDF batches (Bangla correct), reallocation, reissue, void, verify page.
**Done when** 2000 tickets generate in < 60 s on shared-hosting-like limits, PDFs render Bangla correctly, all §8 tests pass.

### Phase 4 — Online sales
Checkout, reservation, SSLCommerz + bKash (sandbox), issuing, buyer PDFs, my-tickets, SMS/email, fees, promo codes, refunds.
**Done when** oversell test passes, all payment validation tests pass, end-to-end sandbox purchase works for both gateways.

### Phase 5 — Offline sales & gate (PWA)
Sellers, ranges, activation, bulk activate/deactivate, gates, staff, device registration, scan/approve, manual entry, live dashboard, overrides, fraud monitor.
**Done when** gate E2E passes, concurrency approve test passes, a 2000-ticket simulated entry (scripted scans) completes with zero duplicates.

### Phase 6 — Organizer & admin completeness
Reports, settlements, invoices, exports, admin moderation, notifications polish.
**Done when** an organizer can run a full event without support, and finance can settle it.

### Phase 7 — Flutter scanner app (separate milestone)
§19. **Done when** Android build passes the same gate E2E scenarios against staging.

---

## 25. Future (design for, do not build now)
- Offline scanning: devices download the event's ticket list (ticket id + token_version + status) and the **public** key, verify signatures locally, queue check-ins, sync on reconnect; gates restricted by ticket type/serial range to reduce double-entry risk; optional venue LAN hub.
- Seat maps and reserved seating.
- Rotating "live" QR in the app for high-value events.
- Official resale/transfer (re-issue token to new holder).
- Organizer white-label pages and custom domains.
- Moving to VPS + Redis + websockets for real-time dashboards.

---

## 26. Definition of done (whole project)
- All phases' acceptance criteria met; CI green; `tk:doctor` green on production.
- No dependency outside §4 without a justification entry.
- `docs/DEPLOY.md`, `docs/SECURITY.md` (threat model + controls), `docs/API.md`, `docs/DECISIONS.md` complete.
- A 2000-ticket event (500 online / 1500 offline) can be run end-to-end: publish → sell online → print offline PDFs → sellers activate → public verify shows correct statuses and masked phones → gates admit each ticket exactly once → copies rejected as ALREADY USED → owner override audited → settlement produced.
