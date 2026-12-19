<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\PersonalAccessToken;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Auth\TokenIssuer;
use App\Services\ImageService;
use App\Services\Notifier;
use App\Services\Payments\GatewayVerification;
use App\Services\Payments\PaymentService;
use App\Services\ReservationService;
use App\Services\Sms\BulkSmsBdGateway;
use App\Services\Sms\SmsGateway;
use App\Services\TicketOperations;
use App\Services\TicketPresenter;
use App\Services\TicketStateMachine;
use App\Support\Audit;
use App\Support\EventView;
use App\Support\Integrations;
use App\Support\Mask;
use App\Support\Money;
use App\Support\Pepper;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin "do everything" endpoints: users, organizers, manual bookings, order/ticket edits,
 * integrations, branding and "log in as". Everything organizer-level (events, ticket types,
 * staff, promos, batches…) is done through the organizer API with X-Organization-Id, which
 * ResolveOrganization accepts for super admins and support staff.
 */
class AdminManageController extends Controller
{
    // ---- Accounts (three tables: customer, user = organizer side, admin) ---------

    private const ACCOUNT_TYPES = ['customer' => Customer::class, 'user' => User::class, 'admin' => Admin::class];

    /** @return class-string<Account> */
    private function accountModel(string $type): string
    {
        return self::ACCOUNT_TYPES[$type] ?? throw ApiException::notFound();
    }

    private function findAccount(string $type, string $id): Account
    {
        return $this->accountModel($type)::query()->findOrFail($id);
    }

    /** Admin accounts are managed by super admins only; managers never touch them. */
    private function assertMayManage(Request $request, Account $account): void
    {
        if ($account instanceof Admin && ! $this->admin($request)->isSuperAdmin()) {
            throw ApiException::forbidden('Only a super admin can manage admin accounts.');
        }
    }

    public function users(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'in:customer,user,admin'], 'role' => ['nullable', 'in:owner,manager,seller,gate_staff']]);
        $type = $request->input('type', 'customer');
        if ($type === 'admin' && ! $this->admin($request)->isSuperAdmin()) {
            throw ApiException::forbidden('Only a super admin can see admin accounts.');
        }
        $model = $this->accountModel($type);
        $q = $model::query();
        if ($type === 'user') {
            $q->withCount(['memberships' => fn ($m) => $m->withoutGlobalScopes()->where('is_active', true)])
                ->when($request->input('role'), fn ($w, $r) => $w->whereHas('memberships', fn ($m) => $m->withoutGlobalScopes()->where('role', $r)));
        }
        if ($s = trim((string) $request->input('q'))) {
            $phone = Phone::e164($s);
            $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes(mb_strtolower($s), '%_\\').'%')
                ->when($phone, fn ($x) => $x->orWhere('phone', $phone)));
        }
        $page = $q->latest()->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (Account $u) => $this->presentUser($u)),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function user(Request $request, string $type, string $id): JsonResponse
    {
        $account = $this->findAccount($type, $id);
        $this->assertMayManage($request, $account);
        $extra = ['phone' => Phone::local($account->phone), 'memberships' => [], 'orders' => []];
        if ($account instanceof User) {
            $extra['memberships'] = $account->memberships()->withoutGlobalScopes()->with('organization:id,name,slug')->get()
                ->map(fn ($m) => ['id' => $m->id, 'organization_id' => $m->organization_id, 'organization' => $m->organization?->name, 'role' => $m->role->value, 'is_active' => $m->is_active]);
        }
        if ($account instanceof Customer) {
            $extra['orders'] = AccountController::ownedOrders($account)->with('event:id,title_en')->latest()->limit(20)->get()
                ->map(fn (Order $o) => ['id' => $o->id, 'code' => $o->code, 'status' => $o->status->value, 'event' => $o->event?->title_en, 'total' => Money::present($o->total_paisa), 'created_at' => $o->created_at?->toIso8601String()]);
        }
        $extra['sessions'] = $account->tokens()->whereIn('kind', ['customer', 'panel', 'device'])->where('expires_at', '>', now())->count();

        return response()->json(['data' => $this->presentUser($account) + $extra]);
    }

    private function presentUser(Account $u): array
    {
        return [
            'id' => $u->id, 'type' => $u->accountType(), 'name' => $u->name, 'email' => $u->email, 'phone_masked' => Phone::mask($u->phone),
            'platform_role' => $u instanceof Admin ? $u->role->value : null, 'is_active' => $u->is_active, 'two_factor_enabled' => $u->hasTwoFactorEnabled(),
            'memberships_count' => (int) ($u->memberships_count ?? 0), 'has_password' => $u->password !== null,
            'email_verified' => $u instanceof Customer ? $u->email_verified_at !== null : null,
            'phone_verified' => $u instanceof Customer ? $u->phone_verified_at !== null : null,
            'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    public function storeUser(Request $request, string $type): JsonResponse
    {
        $model = $this->accountModel($type);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:191'], 'phone' => ['nullable', 'string', 'max:20'],
            'password' => [$type === 'admin' ? 'required' : 'nullable', 'string', 'min:10', 'max:191'],
            'platform_role' => [$type === 'admin' ? 'required' : 'prohibited', 'in:super_admin,manager'],
            'locale' => ['nullable', 'in:en,bn'],
        ]);
        $account = new $model;
        $this->assertMayManage($request, $account);
        if ($account instanceof Admin && empty($data['email'])) {
            throw new ApiException('EMAIL_REQUIRED', 'Admin accounts need an e-mail address.', 422);
        }
        $this->fillUser($account, $data);
        if ($account instanceof Admin) {
            $account->forceFill(['created_by' => $request->user()->id]);
        }
        $account->save();
        Audit::record('admin.account_created', $account, null, ['type' => $type, 'name' => $account->name, 'role' => $data['platform_role'] ?? null]);

        return response()->json(['data' => $this->presentUser($account)], 201);
    }

    public function updateUser(Request $request, string $type, string $id): JsonResponse
    {
        $account = $this->findAccount($type, $id);
        $this->assertMayManage($request, $account);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'], 'email' => ['sometimes', 'nullable', 'email', 'max:191'], 'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'platform_role' => [$type === 'admin' ? 'sometimes' : 'prohibited', 'in:super_admin,manager'], 'is_active' => ['sometimes', 'boolean'],
            'locale' => ['sometimes', 'in:en,bn'],
        ]);
        if ($account instanceof Admin) {
            if ($account->id === $request->user()->id && (array_key_exists('platform_role', $data) || ($data['is_active'] ?? true) === false)) {
                throw new ApiException('SELF_CHANGE', 'You cannot change your own role or disable yourself.', 422);
            }
            $demotes = ($data['platform_role'] ?? 'super_admin') !== 'super_admin' || ($data['is_active'] ?? true) === false;
            if ($account->isSuperAdmin() && $demotes && Admin::query()->where('role', 'super_admin')->where('is_active', true)->count() <= 1) {
                throw new ApiException('LAST_SUPER_ADMIN', 'Keep at least one active super admin.', 422);
            }
        }
        $before = $this->presentUser($account);
        $this->fillUser($account, $data);
        $account->save();
        if (($data['is_active'] ?? true) === false) {
            $account->tokens()->delete();
        }
        Audit::record('admin.account_updated', $account, $before, $this->presentUser($account));

        return response()->json(['data' => $this->presentUser($account)]);
    }

    private function fillUser(Account $account, array $data): void
    {
        $model = $account::class;
        if (array_key_exists('email', $data)) {
            $email = $data['email'] ? mb_strtolower($data['email']) : null;
            if ($email && $model::query()->where('email', $email)->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->exists()) {
                throw new ApiException('EMAIL_TAKEN', 'This e-mail is already used by another account.', 422);
            }
            if ($email !== $account->email) {
                $account->forceFill(['email' => $email] + ($account instanceof Customer ? ['email_verified_at' => null] : []));
            }
        }
        if (array_key_exists('phone', $data)) {
            $phone = $data['phone'] ? (Phone::e164($data['phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422)) : null;
            if ($phone && $model::query()->where('phone', $phone)->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->exists()) {
                throw new ApiException('PHONE_TAKEN', 'This phone number is already registered.', 422);
            }
            if ($phone !== $account->phone) {
                $account->forceFill(['phone' => $phone] + ($account instanceof Customer ? ['phone_verified_at' => null] : []));
            }
        }
        if (! $account->exists && ! $account->email && ! $account->phone) {
            throw new ApiException('CONTACT_REQUIRED', 'Give an e-mail or a phone number.', 422);
        }
        foreach (['name', 'locale', 'is_active'] as $k) {
            if (array_key_exists($k, $data)) {
                $account->forceFill([$k => $data[$k]]);
            }
        }
        if ($account instanceof Admin && array_key_exists('platform_role', $data)) {
            $account->forceFill(['role' => $data['platform_role']]);
        }
        if (! empty($data['password'])) {
            $account->forceFill(['password' => $data['password']]);
        }
    }

    /** Reset someone's password: e-mail them a reset link, or set one (shown only to the admin). */
    public function resetPassword(Request $request, string $type, string $id): JsonResponse
    {
        $account = $this->findAccount($type, $id);
        $this->assertMayManage($request, $account);
        $data = $request->validate(['mode' => ['required', 'in:link,set'], 'password' => ['required_if:mode,set', 'nullable', 'string', 'min:10', 'max:191']]);
        if ($data['mode'] === 'link') {
            if (! $account->email) {
                throw new ApiException('NO_EMAIL', 'This account has no e-mail. Set a password instead.', 422);
            }
            Password::broker(['customer' => 'customers', 'user' => 'users', 'admin' => 'admins'][$type])->sendResetLink(['email' => $account->email]);
        } else {
            $account->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            $account->tokens()->whereIn('kind', ['customer', 'panel', 'impersonation', 'device'])->delete();
        }
        Audit::record('admin.password_reset', $account, null, ['mode' => $data['mode']]);

        return response()->json(['ok' => true]);
    }

    public function revokeSessions(Request $request, string $type, string $id): JsonResponse
    {
        $account = $this->findAccount($type, $id);
        $this->assertMayManage($request, $account);
        $n = $account->tokens()->delete();
        Audit::record('admin.sessions_revoked', $account, null, ['count' => $n]);

        return response()->json(['ok' => true, 'revoked' => $n]);
    }

    public function disableTwoFactor(Request $request, string $type, string $id): JsonResponse
    {
        $account = $this->findAccount($type, $id);
        $this->assertMayManage($request, $account);
        if ($account->id === $request->user()->id) {
            throw new ApiException('SELF_CHANGE', 'Use your own security page to change your two-factor setup.', 422);
        }
        $account->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $account->tokens()->delete();
        Audit::record('admin.2fa_reset', $account);

        return response()->json(['ok' => true]);
    }

    /**
     * "Log in as": a 60-minute token for a customer or organizer-side account that records which admin
     * is behind it. Never for admin accounts or disabled accounts; needs a fresh password and a reason.
     */
    public function impersonate(Request $request, string $type, string $id, TokenIssuer $issuer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        if ($type === 'admin') {
            throw ApiException::forbidden('Platform admins cannot be impersonated.');
        }
        $account = $this->findAccount($type, $id);
        $admin = $this->admin($request);
        $current = $admin->currentAccessToken();
        if ($current instanceof PersonalAccessToken && $current->isImpersonation()) {
            throw ApiException::forbidden('Stop acting as the current user first.');
        }
        if (! $account->isUsable()) {
            throw new ApiException('ACCOUNT_DISABLED', 'This account is disabled.', 422);
        }
        $auth = $issuer->issue($account, $request, 'impersonation', $admin);
        Audit::record('admin.impersonation_started', $account, null, ['admin_id' => $admin->id, 'admin' => $admin->name, 'reason' => $data['reason']]);

        return response()->json(['auth' => $auth + ['impersonating' => true], 'user' => ['id' => $account->id, 'type' => $account->accountType(), 'name' => $account->name]]);
    }

    // ---- Organizers -------------------------------------------------------------

    public function organization(Organization $organization): JsonResponse
    {
        $members = OrganizationMember::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->with('user:id,name,email,phone')->get();

        return response()->json(['data' => $organization->only(['id', 'name', 'slug', 'legal_name', 'trade_license_no', 'owner_nid_last4', 'phone', 'email', 'address', 'city_id', 'about', 'website', 'facebook_url', 'status', 'is_trusted', 'created_at', 'approved_at'])
            + [
                'logo' => EventView::image($organization->logo_path),
                'events_count' => Event::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
                'members' => $members->map(fn ($m) => [
                    'id' => $m->id, 'role' => $m->role->value, 'is_active' => $m->is_active,
                    'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email, 'phone_masked' => Phone::mask($m->user->phone)] : null,
                ]),
            ]]);
    }

    /** Onboard an organizer: the organization plus its owner (existing account or a new one). */
    public function storeOrganization(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:255'], 'city_id' => ['nullable', 'integer', 'exists:cities,id'], 'status' => ['nullable', 'in:pending,approved'],
            'owner.name' => ['required', 'string', 'max:120'], 'owner.email' => ['nullable', 'email', 'max:191'], 'owner.phone' => ['required', 'string', 'max:20'],
            'owner.password' => ['nullable', 'string', 'min:10', 'max:191'],
        ]);
        $orgPhone = Phone::e164($data['phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        $ownerPhone = Phone::e164($data['owner']['phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid owner mobile number.', 422);

        $org = DB::transaction(function () use ($data, $orgPhone, $ownerPhone, $request) {
            $owner = User::query()->where('phone', $ownerPhone)->first()
                ?? (! empty($data['owner']['email']) ? User::query()->where('email', mb_strtolower($data['owner']['email']))->first() : null);
            if (! $owner) {
                $owner = new User;
                $owner->forceFill([
                    'name' => $data['owner']['name'], 'phone' => $ownerPhone, 'locale' => 'en',
                    'email' => ! empty($data['owner']['email']) ? mb_strtolower($data['owner']['email']) : null,
                    'password' => $data['owner']['password'] ?? null,
                ])->save();
            }
            $org = new Organization(['name' => $data['name'], 'phone' => $orgPhone, 'email' => $data['email'] ?? $owner->email, 'address' => $data['address'] ?? null, 'city_id' => $data['city_id'] ?? null]);
            $org->slug = Organization::uniqueSlug($data['name']);
            $org->status = $data['status'] ?? 'approved';
            if ($org->status === 'approved') {
                $org->approved_at = now();
                $org->approved_by = $request->user()->id;
            }
            $org->save();
            OrganizationMember::query()->withoutGlobalScopes()->create([
                'organization_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'is_active' => true, 'display_phone' => $ownerPhone,
            ]);

            return $org;
        });
        Audit::record('admin.organization_created', $org, null, ['name' => $org->name], $org->id);

        return $this->organization($org)->setStatusCode(201);
    }

    public function updateOrganization(Request $request, Organization $organization): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'], 'slug' => ['sometimes', 'string', 'max:120', 'alpha_dash'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:191'], 'trade_license_no' => ['sometimes', 'nullable', 'string', 'max:80'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'], 'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'], 'city_id' => ['sometimes', 'nullable', 'integer', 'exists:cities,id'],
            'about' => ['sometimes', 'nullable', 'string', 'max:5000'], 'website' => ['sometimes', 'nullable', 'url', 'max:191'],
            'facebook_url' => ['sometimes', 'nullable', 'url', 'max:191'], 'status' => ['sometimes', 'in:pending,approved,suspended'],
            'is_trusted' => ['sometimes', 'boolean'],
        ]);
        $before = $organization->only(array_keys($data));
        if (isset($data['phone'])) {
            $data['phone'] = Phone::e164($data['phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        }
        if (isset($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
            if (Organization::query()->where('slug', $data['slug'])->whereKeyNot($organization->id)->exists()) {
                throw new ApiException('SLUG_TAKEN', 'This web address is taken.', 422);
            }
        }
        if (($data['status'] ?? null) === 'approved' && ! $organization->approved_at) {
            $organization->approved_at = now();
            $organization->approved_by = $request->user()->id;
        }
        $organization->forceFill($data)->save();
        Audit::record('admin.organization_updated', $organization, $before, $organization->only(array_keys($data)), $organization->id);

        return $this->organization($organization);
    }

    public function organizationLogo(Request $request, Organization $organization, ImageService $images): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.config('ticketkatun.uploads.max_kb'), 'mimes:jpg,jpeg,png,webp']]);
        $organization->logo_path = $images->storePublicImage($request->file('file'), 'logos', 600);
        $organization->save();
        Audit::record('admin.organization_logo', $organization, null, null, $organization->id);

        return response()->json(['logo' => EventView::image($organization->logo_path)]);
    }

    // ---- Orders -----------------------------------------------------------------

    /** Book tickets for someone: complimentary (free) or paid outside the site (cash / bank). */
    public function manualBooking(Request $request, ReservationService $reservations, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'event_id' => ['required', 'string', 'size:26'], 'mode' => ['required', 'in:complimentary,manual'],
            'items' => ['required', 'array', 'min:1', 'max:10'], 'items.*.ticket_type_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'buyer.name' => ['required', 'string', 'max:120'], 'buyer.phone' => ['required', 'string', 'max:20'], 'buyer.email' => ['nullable', 'email', 'max:191'],
            'note' => ['nullable', 'string', 'max:500'], 'notify' => ['nullable', 'boolean'],
        ]);
        $event = Event::query()->withoutGlobalScopes()->findOrFail($data['event_id']);
        $buyerUser = Customer::query()->where('phone', Phone::e164($data['buyer']['phone']) ?? '-')->first();
        $order = $reservations->reserve($event, $data['items'], $data['buyer'], null, 'bkash', [
            'admin_override' => true, 'ip' => $request->ip(), 'user_agent' => 'admin:'.$request->user()->id, 'locale' => 'en', 'customer_id' => $buyerUser?->id,
        ]);
        $free = $data['mode'] === 'complimentary';
        $order->forceFill([
            'gateway' => $data['mode'], 'admin_note' => trim(($free ? '[Complimentary] ' : '[Paid offline] ').($data['note'] ?? '')),
        ] + ($free ? ['discount_paisa' => $order->subtotal_paisa, 'buyer_fee_paisa' => 0, 'platform_fee_paisa' => 0, 'total_paisa' => 0] : []))->save();
        if ($free) {
            $order->items()->update(['unit_price_paisa' => 0]);
        }
        $payment = Payment::create([
            'order_id' => $order->id, 'gateway' => $data['mode'], 'tran_id' => 'ADM-'.Str::upper(Str::random(12)),
            'amount_paisa' => $order->total_paisa, 'status' => 'initiated',
        ]);
        $order = $payments->issue($order, $payment, new GatewayVerification(true, $payment->tran_id, (int) $order->total_paisa, 'BDT', gatewayFeePaisa: 0));
        $payment->forceFill(['status' => 'validated', 'validated_at' => now()])->save();
        Audit::record('admin.manual_booking', $order, null, ['mode' => $data['mode'], 'code' => $order->code, 'tickets' => array_sum(array_column($data['items'], 'quantity'))], $event->organization_id);

        return response()->json(['data' => ['id' => $order->id, 'code' => $order->code, 'status' => $order->status->value]], 201);
    }

    public function updateOrder(Request $request, string $id): JsonResponse
    {
        $order = Order::query()->findOrFail($id);
        $data = $request->validate([
            'buyer_name' => ['sometimes', 'string', 'max:120'], 'buyer_phone' => ['sometimes', 'string', 'max:20'],
            'buyer_email' => ['sometimes', 'nullable', 'email', 'max:191'], 'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $before = $order->only(['buyer_name', 'buyer_phone_masked', 'admin_note']);
        DB::transaction(function () use ($order, $data) {
            if (isset($data['buyer_name'])) {
                $order->buyer_name = $data['buyer_name'];
            }
            if (isset($data['buyer_phone'])) {
                $local = Phone::local($data['buyer_phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
                $order->forceFill(['buyer_phone' => $local, 'buyer_phone_hash' => Phone::hash($local), 'buyer_phone_masked' => Phone::mask($local)]);
            }
            if (array_key_exists('buyer_email', $data)) {
                $email = $data['buyer_email'] ? mb_strtolower($data['buyer_email']) : null;
                $order->forceFill(['buyer_email' => $email, 'buyer_email_hash' => $email ? Pepper::hash('email:'.$email) : null]);
            }
            if (array_key_exists('admin_note', $data)) {
                $order->admin_note = $data['admin_note'];
            }
            $order->save();
            // Issued tickets carry the holder's details too (verify page / gate).
            if (isset($data['buyer_name']) || isset($data['buyer_phone']) || array_key_exists('buyer_email', $data)) {
                DB::table('tickets')->where('order_id', $order->id)->whereIn('status', ['active', 'used'])->update([
                    'holder_name' => $order->buyer_name, 'holder_phone' => encrypt($order->buyer_phone, false),
                    'holder_phone_hash' => $order->buyer_phone_hash, 'holder_phone_masked' => $order->buyer_phone_masked,
                    'holder_email_masked' => Mask::email($order->buyer_email), 'updated_at' => now(),
                ]);
            }
        });
        Audit::record('admin.order_updated', $order, $before, $order->only(['buyer_name', 'buyer_phone_masked', 'admin_note']));

        return response()->json(['ok' => true]);
    }

    /** Money received outside the gateway (bank / cash) for a pending, expired or failed order. */
    public function markPaid(Request $request, string $id, PaymentService $payments): JsonResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']]);
        $order = Order::query()->findOrFail($id);
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired, OrderStatus::Failed, OrderStatus::Cancelled, OrderStatus::NeedsReview], true)) {
            throw new ApiException('ORDER_STATE', 'Only unpaid orders can be marked as paid.', 422);
        }
        $payment = Payment::create([
            'order_id' => $order->id, 'gateway' => 'manual', 'tran_id' => 'MAN-'.Str::upper(Str::random(12)), 'gateway_txn_id' => $data['reference'],
            'amount_paisa' => $order->total_paisa, 'status' => 'initiated',
        ]);
        $order->forceFill(['admin_note' => trim(($order->admin_note ? $order->admin_note."\n" : '').'Marked paid: '.$data['reference'].' '.($data['note'] ?? ''))])->save();
        $order = $payments->issue($order, $payment, new GatewayVerification(true, $payment->tran_id, (int) $order->total_paisa, 'BDT', gatewayFeePaisa: 0));
        if ($order->status !== OrderStatus::Paid) {
            $payment->forceFill(['status' => 'failed'])->save();
            throw new ApiException('TICKETS_GONE', 'The tickets for this order are no longer available.', 409);
        }
        $payment->forceFill(['status' => 'validated', 'validated_at' => now()])->save();
        Audit::record('admin.order_marked_paid', $order, null, ['reference' => $data['reference']]);

        return response()->json(['ok' => true, 'status' => $order->status->value]);
    }

    public function cancelOrder(string $id, ReservationService $reservations): JsonResponse
    {
        $order = Order::query()->findOrFail($id);
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::NeedsReview], true)) {
            throw new ApiException('ORDER_STATE', 'Only unpaid orders can be cancelled. Use a refund for paid orders.', 422);
        }
        $reservations->cancel($order);
        Audit::record('admin.order_cancelled', $order);

        return response()->json(['ok' => true]);
    }

    public function resendOrder(string $id, Notifier $notifier): JsonResponse
    {
        $order = Order::query()->findOrFail($id);
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
            throw new ApiException('ORDER_STATE', 'Only paid orders have tickets to send.', 422);
        }
        $notifier->orderConfirmed($order);
        Audit::record('admin.order_resent', $order);

        return response()->json(['ok' => true]);
    }

    // ---- Tickets ----------------------------------------------------------------

    /** Single-ticket actions: block (deactivate), unblock, void, reissue (new QR), resend. */
    public function ticketAction(Request $request, string $id, TicketStateMachine $machine, TicketOperations $ops, TicketPresenter $presenter): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:suspend,unsuspend,void,reissue'], 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        $ticket = Ticket::query()->withoutGlobalScopes()->findOrFail($id);
        $event = Event::query()->withoutGlobalScopes()->findOrFail($ticket->event_id);
        $by = $request->user();
        match ($data['action']) {
            // Suspend replaces the old "block" (which made a sold ticket look unsold): reversible and shown at the gate.
            'suspend' => $ops->suspend($ticket, $by, $data['reason']),
            'unsuspend' => $ops->unsuspend($ticket),
            'void' => $ops->voidTickets($event, [$ticket->id], $data['reason'], $by),
            'reissue' => $ops->reissue($ticket, $by, $data['reason']),
            default => throw new ApiException('INVALID_ACTION', 'Unknown action.', 422),
        };
        Audit::record('admin.ticket_'.$data['action'], $ticket, null, ['serial' => $ticket->serial, 'reason' => $data['reason']], $event->organization_id);

        return response()->json(['data' => $presenter->forStaff($ticket->fresh())]);
    }

    // ---- Integrations & branding -------------------------------------------------

    public function integrations(): JsonResponse
    {
        return response()->json(['data' => Integrations::forAdmin(), 'payment_fake' => PaymentService::fakeEnabled()]);
    }

    public function saveIntegrations(Request $request): JsonResponse
    {
        $data = $request->validate(Integrations::rules() + ['clear' => ['sometimes', 'array'], 'clear.*' => ['string', 'max:60']]);
        $changed = Integrations::save(collect($data)->except('clear')->all(), $data['clear'] ?? []);
        // Never log values; only which keys changed.
        Audit::record('settings.integrations', 'Setting:integrations', null, ['changed' => $changed]);

        return response()->json(['data' => Integrations::forAdmin(), 'changed' => $changed]);
    }

    public function testIntegration(Request $request): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', 'in:email,sms'], 'to' => ['required', 'string', 'max:191']]);
        try {
            if ($data['channel'] === 'email') {
                if (! filter_var($data['to'], FILTER_VALIDATE_EMAIL)) {
                    throw new ApiException('INVALID_EMAIL', 'Enter a valid e-mail address.', 422);
                }
                Mail::raw(__('notifications.test_message.email', [], 'en'), fn ($m) => $m->to($data['to'])->subject(__('notifications.test_message.subject', [], 'en')));
                $info = 'Sent with mailer "'.config('mail.default').'".';
            } else {
                $to = Phone::e164($data['to']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
                $sms = app(SmsGateway::class);
                $sms->send($to, __('notifications.test_message.sms', [], 'en'));
                $info = 'Sent with driver "'.config('ticketkatun.sms.driver').'".'.($sms instanceof BulkSmsBdGateway ? ' Balance: '.($sms->balance() ?? 'unknown') : '');
            }
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ApiException('TEST_FAILED', 'Test failed: '.mb_substr($e->getMessage(), 0, 200), 422);
        }

        return response()->json(['ok' => true, 'info' => $info]);
    }

    public function uploadLogo(Request $request, ImageService $images): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.config('ticketkatun.uploads.max_kb'), 'mimes:jpg,jpeg,png,webp']]);
        $path = $images->storePublicImage($request->file('file'), 'brand', 800);
        Setting::put('logo_path', $path);
        Audit::record('settings.logo', 'Setting:logo_path', null, ['path' => $path]);

        return response()->json(['logo_path' => $path, 'logo' => EventView::image($path)]);
    }
}
