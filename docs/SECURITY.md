# Security: threat model and controls

## What we protect

1. **Ticket validity** — nobody but TicketKatun can create a ticket that enters; each ticket enters once.
2. **Money** — no ticket is issued without a payment confirmed by the gateway's own API for the exact amount.
3. **Personal data** — buyer phones/e-mails, organizer bank details.
4. **Organizer isolation** — one organization can never read or change another's data.

## Threats and controls

| Threat | Control | Where / test |
|---|---|---|
| Forged ticket (someone prints their own QR) | Ed25519 signature over every token; secret key only in `.env`/0600 file; key id byte supports rotation without invalidating issued tickets. | `App\Support\TicketToken`, `KeyRing`; `tests/Unit/TicketTokenTest.php` (any byte flipped, other key, rotated key, malformed, oversize). |
| Photocopy / screenshot of a real ticket | One-time check-in by conditional `UPDATE … WHERE status='active'`; copies show **ALREADY USED** with time and gate. | `CheckinService`, `TicketStateMachine::checkIn`; `GateCheckinTest`, `ConcurrencyTest` (20 parallel approves → 1 winner; 2000 tickets + 2000 copies → exactly 2000 admitted). |
| Stolen / leaked unsold printed tickets | Offline tickets start **inactive**; only an assigned seller (inside their serial range) can activate at sale. Gate shows **NOT ACTIVATED**. | `ActivationService`, `StaffAccess::mayActivate`; `SellerActivationTest`. |
| Lost ticket, suspected leak | Reissue increments `token_version` → old QR and manual code are dead (`stale_token`). | `TicketOperations::reissue`; `OrganizerOperationsTest`. |
| Using the public verify QR at the gate (dual mode) | TV1 tokens use a different signed format byte; gate parsing requires format `0x01`. | `TicketTokenTest`, `VerifyPageTest`. |
| Guessing serials at the gate | Manual entry needs serial **and** 40-bit HMAC code; rate-limited (20/min/device) and logged. | `GateCheckinTest`. |
| Staff phone stolen | Device-bound bearer tokens; organizer revokes instantly (401 `DEVICE_REVOKED`); tokens expire 24 h after the event; staff accounts disable 48 h after. | `DeviceToken` middleware, `tk:staff-expiry`. |
| Gate staff undoing entries | No undo endpoint for staff; only owner/super admin can revert, with password re-entry, reason ≥ 10 chars, daily limit, audit and owner alerts. | `GateCheckinTest`, `OrganizerOperationsTest`. |
| Fake payment callbacks | bKash only: the browser never reports a payment. Our server calls bKash Execute (falls back to Query Payment) for the paymentID it created itself; every bKash page/call is a temporary signed URL for one payment attempt; amount, currency and `tran_id` must match exactly; risk level 1 → manual review; idempotency key per gateway reference. bKash: Execute + Query Payment must say `Completed` with the exact amount. | `PaymentService`; `CheckoutPaymentTest`. |
| Amount tampering at checkout | Totals are always recomputed server-side from ticket types, fee rules and promo codes. | `QuoteService`; `CheckoutPaymentTest`. |
| Reservation exhaustion by bots | `FOR UPDATE SKIP LOCKED`, 10-minute holds, 10 reserves/min/IP, 20/hour/phone, 10 tickets per phone per event, Turnstile, optional virtual queue. | `ReservationService`; `ConcurrencyTest` (500 buyers → exactly 100 sold). |
| IDOR between organizations | Global organization scope on org-owned models, resolved before route binding; policies on every action. | `IdorSweepTest` iterates **every** organizer route with another org's ids (all 403/404). |
| Privilege escalation | Platform roles + org roles checked by policies; admin requires 2FA; mass assignment guarded (`$fillable`, status guarded). | `AuthTest`, `GateCheckinTest`. |
| Account takeover | Argon2id, min 10 chars, 5 failures/15 min per account and IP, Turnstile after 2 failures, TOTP 2FA (mandatory for admins and owners), token sessions with idle + absolute expiry, "sign out other devices", password change revokes other sessions. One-time codes: hashed, 10 min, 5 tries then burned, 60 s resend, 10/h per IP. | `AuthTest`, `AccountSecurityTest`. |
| Token theft via XSS | Browser never holds the API token: the Nuxt BFF keeps it in an HttpOnly cookie (`tk_session`) and adds the Bearer header server-side. | `web/server/routes/api/v1/[...path].ts`; E2E checks `document.cookie`. |
| Admin impersonation abuse | Super admin/support only, fresh password + reason, never other admins, 60 min, no credential changes, admin password for sensitive actions, `impersonator_id` on every audit row. | `AccountSecurityTest`. |
| Claiming someone else's orders | Orders join an account only by `user_id` or a verified phone/e-mail. | `AccountSecurityTest`. |
| Integration secret leak | Encrypted at rest, write-only in the API, super admin only, audit stores key names only. | `AccountSecurityTest`. |
| XSS | Rich text sanitized server-side by an allowlist `DOMDocument` sanitizer; only those fields use `v-html`; nonce-based CSP. | `SupportTest`, `OrganizerOperationsTest`. |
| SQL injection | Query builder bindings only; `LIKE` input escaped. | `OrganizerOperationsTest`. |
| CSRF | API is bearer-only (no cookies). The BFF cookie is SameSite=Lax and every write needs `X-Requested-With: TicketKatun` from the same origin. | BFF route. |
| CSV injection | Cells beginning with `= + - @` are prefixed with `'`. | `SupportTest`. |
| Malicious uploads | Images only (≤ 5 MB), re-encoded by GD to WebP (metadata and payloads stripped), random names; trade licences on the private disk, downloaded via signed URLs. | `ImageService`. |
| PDF leak | Batch ZIPs on the private disk; 15-minute signed URLs bound to the user; permission re-checked at download; downloads counted and audited; files deleted 30 days after the event. | `FileController`; `OrganizerOperationsTest`. |
| Data exposure | Phones/e-mails/bank fields encrypted at rest (Laravel `encrypted` cast) + HMAC hash columns for lookup; verify page shows only `017*****678` (first 3 + last 3 digits); audit log scrubs secrets/phones/tokens; log processor redacts phones, e-mails and tokens. | `Audit`, `LogRedactor`; `SupportTest`, `VerifyPageTest`. |

## Accounts and roles (revision 3)

| Control | Where | Tests |
|---|---|---|
| Three separate account tables (`admins`, `users`, `customers`), one login portal each (`portal` on `/auth/login`); a customer's credentials can never open the organizer or admin panel, and an id from one table is never looked up in another. | `AuthController`, `Account`/`Admin`/`User`/`Customer` | `AuthTest` (portals kept apart, cross-table tokens refused) |
| Every authenticated route group declares its table(s) (`account:customer`, `account:user,admin`, `account:admin`); controllers re-check with typed helpers. | `EnsureAccountType`, `Controller::customer()/admin()` | `AuthTest` |
| Manager admins cannot read, create or change admin accounts, settings, branding or integrations; at least one active super admin always remains; no self role change. | `RequirePlatformRole`, `AdminManageController` | `AuthTest`, `AccountSecurityTest` |
| "Log in as" only for customers and organizer-side accounts (route exists only for those types), fresh password + reason, 60-minute token with `impersonator_id` (FK to `admins`). | `AdminManageController::impersonate` | `AccountSecurityTest` |
| Gate phone check: the device gets an encrypted 3-minute proof bound to staff, device and ticket; the server compares the 5 hidden digits; 5 tries per ticket+device per 10 minutes; audited. The full number never reaches the device. | `CheckinService::checkHiddenDigits` | `TicketBoardTest` |
| Ticket board actions authorize per event (`manageTickets`), run through the state machine, are audited; issue/suspend/PDF need a fresh password; the multi-ticket PDF link is signed, bound to the account and re-checked at download. | `TicketBoardController`, `FileController::ticketSet` | `TicketBoardTest` |

## Headers

API: `X-Content-Type-Options`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: DENY`, restrictive CSP, HSTS on HTTPS, CORS allow-list (`CORS_ALLOWED_ORIGINS`).
Web (Nitro plugin): nonce-based `Content-Security-Policy` with `frame-ancestors 'none'`, HSTS (preload-ready), `Permissions-Policy` allowing the camera only on `/gate`.

## Keys and secrets

- `TICKET_SIGNING_SECRET` (or `TICKET_SIGNING_SECRET_FILE` with chmod 600) — generated with `php artisan tk:keys:generate`. Never commit, never print in logs. Keep an offline copy; losing it means every printed ticket must be reissued.
- Rotation: generate a new key with `--key-id=2`, put the **old public key** in `TICKET_PUBLIC_KEYS="1:…"`, switch `TICKET_SIGNING_KEY_ID=2`. Old tickets keep verifying.
- `TK_PEPPER` — HMAC pepper for phone/e-mail hashes and manual codes. Changing it breaks lookups and manual codes; treat as permanent.
- `APP_KEY` — encrypts phones/e-mails/bank fields. Back it up with the database backups' key, separately from the dumps.

## Reporting

Security problems: security@ticketkatun.com. Please do not test against production payment flows.
