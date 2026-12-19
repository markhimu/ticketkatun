# Revision 3 – working plan (2026-12-16)

Source: user's 9-point revision message. Decisions follow "best practice, no backdoor".

## R1 Separate account tables (point 7) – foundation
- `admins` (App\Models\Admin): role `super_admin` | `manager`. 2FA mandatory. Login portal `/admin/login`.
- `customers` (App\Models\Customer): password / OTP / Google. Portal `/login`.
- `users` (App\Models\User) = partner accounts: organizer owner/manager, seller, gate staff. Portal `/organizer/login`, devices `/gate`, `/sales`.
- Shared abstract `App\Models\Account` (auth, 2FA, active/disabled, tokens).
- Morph map for tokens/audit: admin, customer, user. `account:<type>` middleware on every route group.
- Mixed-actor columns (created_by, voided_by, activated_by, …) lose their FK (ULIDs are unique across tables); `Actor::name()` resolves.
- orders.user_id -> orders.customer_id.
- Password reset keyed per portal.
- Old roles admin_support/admin_finance -> manager. Manager = everything except admins management, settings, integrations.

## R2 Masking (point 2)
- Phone mask 3+3: `019*****001`. Email mask: `ta***@gmail.com` style (3 stars in the middle of local part).
- PDF: drop the "That page shows the owner's number…" line (en+bn). Holder name and phone on separate lines, masked email line if present.

## R3 Gate (point 3)
- Suspicious check: staff types the 5 hidden middle digits; verified server-side (rate-limited, logged), never sent to the device.
- Seller phone above Approve when sold by a seller.
- Manual code input auto-formats: uppercase, dash after 4 (printed format is XXXX-XXXX; not shortened: entropy).
- Suspended / watched tickets get their own result.

## R4 Wording: buyer -> customer in all user-facing text (point 4). Internal identifiers unchanged.

## R5/R6 Ticket board (points 1, 5, 6) – one component for organizer + admin/manager
- Tabs Online / Offline, 200 per page, search by ticket no. / order code / phone digits, status filter.
- Row: number, type, status, customer name, masked phone/email, order, seller.
- Actions: issue (offline: payment status + note required, customer name optional, customer phone and/or seller phone – at least one), set holder before print, activate, suspend / unsuspend (new status `suspended`), watch (note shown at gate), reissue, PDF.
- Serials start at 1001 per event.
- Admin Tickets menu: organizer -> event picker -> same board, plus global search.
- Live check-in 500 fixed (ambiguous event_id).

## R7 Sales (point 8)
- `/sales` route (seller UI), `/gate` gate only.
- Customer phone mandatory on sale (seller may enter own number). Offline only.
- Offline (inactive) PDF warning: verify with seller present; don't accept unless activated; scan shows 3+3 digits.

## R8 Money & inventory reconciliation check (point 9).
## R9 Final security review + report; explain admin Events row actions.
