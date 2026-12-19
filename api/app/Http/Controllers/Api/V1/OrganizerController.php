<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MemberRequest;
use App\Models\Event;
use App\Models\FraudFlag;
use App\Models\Order;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ImageService;
use App\Services\SettlementService;
use App\Support\Audit;
use App\Support\EventView;
use App\Support\Money;
use App\Support\OrgContext;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrganizerController extends Controller
{
    public function __construct(private readonly OrgContext $ctx) {}

    private function org(): Organization
    {
        return Organization::query()->findOrFail($this->ctx->id());
    }

    private function presentOrg(Organization $o, bool $withFinance): array
    {
        return $o->only(['id', 'name', 'slug', 'legal_name', 'trade_license_no', 'owner_nid_last4', 'phone', 'email', 'address', 'city_id', 'about', 'website', 'facebook_url', 'status', 'is_trusted', 'settlement_bank_name', 'settlement_account_name'])
            + [
                'logo' => EventView::image($o->logo_path),
                'has_trade_license' => (bool) $o->trade_license_path,
                'settlement_account_no_masked' => $withFinance && $o->settlement_account_no ? '****'.substr($o->settlement_account_no, -4) : null,
                'settlement_bkash_no_masked' => $withFinance && $o->settlement_bkash_no ? Phone::mask($o->settlement_bkash_no) : null,
            ];
    }

    public function show(Request $request): JsonResponse
    {
        $org = $this->org();

        return response()->json(['data' => $this->presentOrg($org, Gate::allows('viewFinance', $org)), 'role' => $request->attributes->get('membership')->role->value]);
    }

    public function update(Request $request): JsonResponse
    {
        $org = $this->org();
        Gate::authorize('update', $org);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'], 'legal_name' => ['nullable', 'string', 'max:191'],
            'trade_license_no' => ['nullable', 'string', 'max:80'], 'owner_nid_last4' => ['nullable', 'digits:4'],
            'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:191'], 'address' => ['nullable', 'string', 'max:255'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'], 'about' => ['nullable', 'string', 'max:5000'],
            'website' => ['nullable', 'url:https', 'max:191'], 'facebook_url' => ['nullable', 'url:https', 'max:191'],
        ]);
        $before = $org->only(array_keys($data));
        $org->fill($data)->save();
        Audit::record('organization.update', $org, $before, $org->only(array_keys($data)), $org->id);

        return response()->json(['data' => $this->presentOrg($org, true)]);
    }

    /** Payout settings: owner + password re-entry (route middleware). */
    public function updatePayout(Request $request): JsonResponse
    {
        $org = $this->org();
        Gate::authorize('viewFinance', $org);
        $data = $request->validate([
            'settlement_bank_name' => ['nullable', 'string', 'max:120'], 'settlement_account_name' => ['nullable', 'string', 'max:120'],
            'settlement_account_no' => ['nullable', 'string', 'max:40'], 'settlement_bkash_no' => ['nullable', 'string', 'max:20'],
        ]);
        if (! empty($data['settlement_bkash_no']) && ! Phone::isValid($data['settlement_bkash_no'])) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid bKash number.', 422);
        }
        $org->fill($data)->save();
        Audit::record('organization.payout_update', $org, null, ['fields' => array_keys($data)], $org->id);

        return response()->json(['data' => $this->presentOrg($org, true)]);
    }

    public function uploadLogo(Request $request, ImageService $images): JsonResponse
    {
        $org = $this->org();
        Gate::authorize('update', $org);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp']]);
        $org->logo_path = $images->storePublicImage($request->file('file'), 'logos', 600);
        $org->save();

        return response()->json(['logo' => EventView::image($org->logo_path)]);
    }

    public function uploadTradeLicense(Request $request, ImageService $images): JsonResponse
    {
        $org = $this->org();
        Gate::authorize('update', $org);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf']]);
        $org->trade_license_path = $images->storePrivateDocument($request->file('file'), 'documents/'.$org->id);
        $org->save();
        Audit::record('organization.document_upload', $org, null, ['type' => 'trade_license'], $org->id);

        return response()->json(['ok' => true]);
    }

    public function dashboard(): JsonResponse
    {
        $orgId = $this->ctx->id();
        $eventIds = Event::query()->pluck('id');
        $today = now('Asia/Dhaka')->startOfDay()->utc();

        return response()->json([
            'upcoming' => Event::query()->where('starts_at', '>=', now()->subHours(6))->orderBy('starts_at')->limit(5)
                ->get(['id', 'slug', 'title_bn', 'title_en', 'starts_at', 'status', 'capacity']),
            'sales_today' => [
                'orders' => Order::query()->where('status', 'paid')->where('paid_at', '>=', $today)->count(),
                'online_tickets' => Ticket::query()->where('channel', 'online')->where('sold_at', '>=', $today)->count(),
                'offline_tickets' => Ticket::query()->where('channel', 'offline')->where('sold_at', '>=', $today)->count(),
                'revenue' => Money::present((int) Order::query()->where('status', 'paid')->where('paid_at', '>=', $today)->sum(DB::raw('subtotal_paisa - discount_paisa'))),
            ],
            'totals' => [
                'revenue_online' => Money::present((int) Order::query()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->sum('organizer_net_paisa')
                    - (int) $eventIds->sum(fn ($id) => SettlementService::organizerRefunds($id))),
                'revenue_offline' => Money::present((int) $eventIds->sum(fn ($id) => SettlementService::offlineMoney($id)['collected'])),
                'offline_due' => Money::present((int) $eventIds->sum(fn ($id) => SettlementService::offlineMoney($id)['due'])),
                'checked_in' => Ticket::query()->where('status', 'used')->count(),
            ],
            'alerts' => FraudFlag::query()->whereIn('event_id', $eventIds)->whereNull('resolved_at')->latest()->limit(20)->get(['id', 'event_id', 'ticket_id', 'type', 'message', 'created_at']),
            'organization_status' => Organization::query()->whereKey($orgId)->value('status'),
        ]);
    }

    public function resolveFlag(int $id): JsonResponse
    {
        $flag = FraudFlag::query()->whereIn('event_id', Event::query()->select('id'))->findOrFail($id);
        $flag->forceFill(['resolved_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    // ---- Team ---------------------------------------------------------------

    public function members(): JsonResponse
    {
        $members = OrganizationMember::query()->with('user:id,name,email,phone,two_factor_confirmed_at,last_login_at')->get();

        return response()->json(['data' => $members->map(fn ($m) => [
            'id' => $m->id, 'role' => $m->role->value, 'is_active' => $m->is_active,
            'name' => $m->user?->name, 'email' => $m->user?->email, 'phone' => Phone::display($m->user?->phone), 'display_phone' => Phone::display($m->display_phone),
            'two_factor' => (bool) $m->user?->two_factor_confirmed_at, 'last_login_at' => $m->user?->last_login_at?->toIso8601String(),
        ])]);
    }

    public function addMember(MemberRequest $request): JsonResponse
    {
        $org = $this->org();
        $role = $request->input('role');
        if (! Gate::allows('assignRole', [$org, $role])) {
            throw ApiException::forbidden('Only the owner can add owners or managers.');
        }
        $phone = Phone::e164($request->input('phone'));
        if (! $phone) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        }
        $member = DB::transaction(function () use ($request, $org, $role, $phone) {
            $user = User::query()->where('phone', $phone)->first();
            if (! $user) {
                $user = new User;
                $user->forceFill([
                    'name' => $request->input('name'), 'phone' => $phone,
                    'email' => $request->filled('email') ? mb_strtolower($request->input('email')) : null,
                    'password' => $request->input('password'), 'locale' => 'bn',
                ])->save();
            }
            $existing = OrganizationMember::query()->withoutGlobalScopes()->where('organization_id', $org->id)->where('user_id', $user->id)->first();
            if ($existing) {
                throw new ApiException('ALREADY_MEMBER', 'This person is already in your team.', 422);
            }
            $display = $request->filled('display_phone') ? Phone::e164($request->input('display_phone')) : $phone;

            return OrganizationMember::create([
                'organization_id' => $org->id, 'user_id' => $user->id, 'role' => $role,
                'display_phone' => $display, 'is_active' => true, 'created_by' => $request->user()->id,
            ]);
        });
        Audit::record('member.create', $member, null, ['role' => $role], $org->id);

        return response()->json(['data' => ['id' => $member->id]], 201);
    }

    public function updateMember(Request $request, int $id): JsonResponse
    {
        $org = $this->org();
        $member = OrganizationMember::query()->findOrFail($id);
        $data = $request->validate([
            'role' => ['sometimes', 'in:owner,manager,seller,gate_staff'], 'is_active' => ['sometimes', 'boolean'],
            'display_phone' => ['sometimes', 'nullable', 'string', 'max:20'], 'password' => ['sometimes', 'string', 'min:6', 'max:191'],
        ]);
        if (! Gate::allows('assignRole', [$org, $data['role'] ?? $member->role->value]) || ($member->role->isManagement() && ! Gate::allows('update', $org))) {
            throw ApiException::forbidden();
        }
        if ($member->user_id === $request->user()->id && (isset($data['role']) || isset($data['is_active']))) {
            throw new ApiException('SELF_CHANGE', 'You cannot change your own role or status.', 422);
        }
        $before = ['role' => $member->role->value, 'is_active' => $member->is_active];
        if (isset($data['role'])) {
            $member->role = $data['role'];
        }
        if (array_key_exists('is_active', $data)) {
            $member->is_active = $data['is_active'];
            if (! $data['is_active']) {
                // Deactivation revokes every device and token immediately.
                ScannerDevice::query()->where('organization_member_id', $member->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);
                DB::table('personal_access_tokens')->where('tokenable_id', $member->user_id)->delete();
            }
        }
        if (array_key_exists('display_phone', $data)) {
            $member->display_phone = $data['display_phone'] ? Phone::e164($data['display_phone']) : null;
        }
        $member->save();
        if (! empty($data['password']) && in_array($member->role->value, ['seller', 'gate_staff'], true)) {
            $member->user->forceFill(['password' => $data['password']])->save();
        }
        Audit::record('member.update', $member, $before, ['role' => $member->role->value, 'is_active' => $member->is_active, 'password_changed' => ! empty($data['password'])], $org->id);

        return response()->json(['ok' => true]);
    }

    // ---- Devices -------------------------------------------------------------

    public function devices(): JsonResponse
    {
        $memberIds = OrganizationMember::query()->pluck('id');
        $devices = ScannerDevice::query()->whereIn('organization_member_id', $memberIds)->with('member.user:id,name')->latest('last_seen_at')->get();

        return response()->json(['data' => $devices->map(fn ($d) => [
            'id' => $d->id, 'name' => $d->device_name, 'platform' => $d->platform, 'user' => $d->member?->user?->name, 'role' => $d->member?->role->value,
            'registered_at' => $d->registered_at?->toIso8601String(), 'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            'last_ip' => $d->last_ip, 'revoked_at' => $d->revoked_at?->toIso8601String(),
        ])]);
    }

    public function revokeDevice(Request $request, string $id): JsonResponse
    {
        $device = ScannerDevice::query()->whereIn('organization_member_id', OrganizationMember::query()->select('id'))->findOrFail($id);
        $device->forceFill(['revoked_at' => now(), 'revoked_by' => $request->user()->id])->save();
        DB::table('personal_access_tokens')->where('device_id', $device->id)->delete();
        Audit::record('device.revoke', $device, null, ['name' => $device->device_name], $this->ctx->id());

        return response()->json(['ok' => true]);
    }
}
