<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceLoginRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterBuyerRequest;
use App\Http\Requests\RegisterOrganizerRequest;
use App\Http\Requests\TwoFactorChallengeRequest;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\PersonalAccessToken;
use App\Models\ScannerDevice;
use App\Models\User;
use App\Services\Auth\GoogleIdToken;
use App\Services\Auth\OtpService;
use App\Services\Auth\TokenIssuer;
use App\Services\LoginGuard;
use App\Services\StaffAccess;
use App\Support\Audit;
use App\Support\Integrations;
use App\Support\Phone;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Token-only authentication (no cookies on the API host).
 *
 * Browser logins return `auth: {token, expires_at}`; the Nuxt BFF stores it in an HttpOnly cookie and
 * strips it from what the browser sees. Gate/seller devices get device-bound tokens (/device/register).
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly LoginGuard $guard,
        private readonly TokenIssuer $issuer,
        private readonly OtpService $otp,
    ) {}

    private static ?string $dummy = null;

    private static function dummyHash(): string
    {
        return self::$dummy ??= Hash::make(Str::random(32));
    }

    /** Login portals: each one reads only its own account table. */
    private const PORTALS = ['customer' => Customer::class, 'organizer' => User::class, 'admin' => Admin::class];

    private const BROKERS = ['customer' => 'customers', 'organizer' => 'users', 'admin' => 'admins'];

    private const TYPES = ['customer' => Customer::class, 'user' => User::class, 'admin' => Admin::class];

    private function portal(Request $request): string
    {
        $p = (string) $request->input('portal', 'customer');
        if (! isset(self::PORTALS[$p])) {
            throw new ApiException('INVALID_PORTAL', 'Unknown login page.', 422);
        }

        return $p;
    }

    /** @param class-string<Account> $model */
    private function findAccount(string $model, string $login): ?Account
    {
        $login = trim($login);
        if (str_contains($login, '@')) {
            return $model::query()->where('email', mb_strtolower($login))->first();
        }
        $e164 = Phone::e164($login);

        return $e164 ? $model::query()->where('phone', $e164)->first() : null;
    }

    // ---- Password login (+ TOTP) -----------------------------------------------

    public function login(LoginRequest $request): JsonResponse
    {
        $ip = (string) $request->ip();
        $portal = $this->portal($request);
        $login = $request->string('login')->toString();
        $key = $portal.':'.$login;
        $this->guard->assertNotLocked($key, $ip, $request->input('turnstile_token'));

        $user = $this->findAccount(self::PORTALS[$portal], $login);
        // Constant-ish work whether or not the account exists.
        $ok = Hash::check($request->input('password'), $user->password ?? self::dummyHash());
        if (! $ok || ! $user) {
            $this->guard->failed($key, $ip, $user);
            throw new ApiException('INVALID_CREDENTIALS', 'Wrong phone/e-mail or password.', 422);
        }
        $this->guard->succeeded($key, $ip);

        return $this->completeLogin($request, $user, 'password');
    }

    /** Second step for accounts with 2FA: the challenge is an encrypted, 5-minute, single-purpose blob. */
    public function twoFactorChallenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        try {
            $c = json_decode(Crypt::decryptString((string) $request->input('challenge')), true, 3, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $c = null;
        }
        if (! is_array($c) || ($c['p'] ?? '') !== '2fa' || (int) ($c['exp'] ?? 0) < time()) {
            throw new ApiException('TWO_FACTOR_EXPIRED', 'Log in again.', 422);
        }
        $model = self::TYPES[(string) ($c['t'] ?? '')] ?? throw new ApiException('TWO_FACTOR_EXPIRED', 'Log in again.', 422);
        $user = $model::query()->findOrFail($c['uid']);
        $ip = (string) $request->ip();
        $this->guard->assertNotLocked('2fa:'.$user->id, $ip, null);
        if (! $this->verifyTotp($user, $request->input('code'))) {
            $this->guard->failed('2fa:'.$user->id, $ip, $user);
            throw new ApiException('INVALID_2FA_CODE', 'Wrong code.', 422);
        }

        return $this->issue($request, $user, (string) ($c['m'] ?? 'password').'+2fa');
    }

    private function completeLogin(Request $request, Account $user, string $method): JsonResponse
    {
        if (! $user->isUsable()) {
            throw new ApiException('ACCOUNT_DISABLED', 'This account is disabled.', 403);
        }
        if ($user->hasTwoFactorEnabled()) {
            $challenge = Crypt::encryptString(json_encode(['p' => '2fa', 't' => $user->accountType(), 'uid' => $user->id, 'm' => $method, 'exp' => time() + 300]));

            return response()->json(['two_factor_required' => true, 'challenge' => $challenge]);
        }

        return $this->issue($request, $user, $method);
    }

    private function issue(Request $request, Account $user, string $method, int $status = 200): JsonResponse
    {
        $auth = $this->issuer->issue($user, $request, $method);
        $user->withAccessToken(PersonalAccessToken::findToken($auth['token']));

        return response()->json(['user' => $this->present($user), 'auth' => $auth], $status);
    }

    // ---- One-time code login (e-mail or SMS) -----------------------------------

    /** @return array{0: string, 1: string} [channel, normalized identifier] */
    private function otpTarget(string $identifier): array
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            if (! filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                throw new ApiException('INVALID_EMAIL', 'Enter a valid e-mail address.', 422);
            }
            if (! Integrations::enabled('email_otp_enabled')) {
                throw new ApiException('OTP_DISABLED', 'E-mail codes are turned off. Use your phone or password.', 422);
            }

            return ['email', mb_strtolower($identifier)];
        }
        $e164 = Phone::e164($identifier);
        if (! $e164) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number (01XXXXXXXXX) or an e-mail.', 422);
        }
        if (! Integrations::enabled('sms_otp_enabled')) {
            throw new ApiException('OTP_DISABLED', 'SMS codes are turned off. Use e-mail or your password.', 422);
        }

        return ['sms', $e164];
    }

    public function otpRequest(Request $request): JsonResponse
    {
        $request->validate(['identifier' => ['required', 'string', 'max:191'], 'turnstile_token' => ['nullable', 'string', 'max:2048']]);
        Turnstile::assert($request->input('turnstile_token'), $request->ip());
        [$channel, $id] = $this->otpTarget($request->input('identifier'));
        $resend = $this->otp->send($channel, $id, (string) $request->ip(), (string) $request->input('locale', 'en'));

        // Same answer whether or not an account exists (a new one is created on verify).
        return response()->json([
            'sent' => true, 'channel' => $channel, 'resend_in' => $resend,
            'to' => $channel === 'sms' ? Phone::mask($id) : preg_replace('/(?<=.).(?=[^@]*@)/u', '•', $id),
        ]);
    }

    public function otpVerify(Request $request): JsonResponse
    {
        $request->validate([
            'identifier' => ['required', 'string', 'max:191'], 'code' => ['required', 'string', 'max:12'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);
        [$channel, $id] = $this->otpTarget($request->input('identifier'));
        $ip = (string) $request->ip();
        $this->guard->assertNotLocked('otp:'.$id, $ip, null);
        try {
            $this->otp->verify($channel, $id, (string) $request->input('code'));
        } catch (ApiException $e) {
            $this->guard->failed('otp:'.$id, $ip, null);
            throw $e;
        }
        $this->guard->succeeded('otp:'.$id, $ip);

        // One-time codes sign in customers only (staff and admins use their own portals with a password).
        $user = Customer::query()->where($channel === 'email' ? 'email' : 'phone', $id)->first();
        $created = false;
        if (! $user) {
            $user = new Customer;
            $user->forceFill([
                'name' => $request->input('name') ?: ($channel === 'email' ? Str::headline(Str::before($id, '@')) : 'TicketKatun user'),
                'email' => $channel === 'email' ? $id : null,
                'phone' => $channel === 'sms' ? $id : null,
                'locale' => $request->input('locale', 'en') === 'bn' ? 'bn' : 'en',
            ])->save();
            $created = true;
            Audit::record('auth.register', $user, null, ['method' => 'otp_'.$channel]);
        }
        $user->forceFill([$channel === 'email' ? 'email_verified_at' : 'phone_verified_at' => now()])->save();

        $res = $this->completeLogin($request, $user, 'otp_'.$channel);
        if ($created) {
            $res->setData($res->getData(true) + ['created' => true]);
        }

        return $res;
    }

    // ---- Google ------------------------------------------------------------------

    public function google(Request $request, GoogleIdToken $verifier): JsonResponse
    {
        $request->validate(['credential' => ['required', 'string', 'max:4096']]);
        $clientId = (string) config('ticketkatun.google.client_id');
        if (! Integrations::enabled('google_login_enabled') || $clientId === '') {
            throw new ApiException('GOOGLE_DISABLED', 'Google sign-in is not available.', 422);
        }
        $g = $verifier->verify($request->input('credential'), $clientId);

        $user = Customer::query()->where('google_id', $g['sub'])->first() ?? Customer::query()->where('email', $g['email'])->first();
        if (! $user) {
            $user = new Customer;
            $user->forceFill(['name' => $g['name'] ?: Str::headline(Str::before($g['email'], '@')), 'email' => $g['email'], 'locale' => 'en'])->save();
            Audit::record('auth.register', $user, null, ['method' => 'google']);
        }
        if ($user->google_id && $user->google_id !== $g['sub']) {
            throw new ApiException('GOOGLE_ACCOUNT_MISMATCH', 'This e-mail is linked to a different Google account.', 422);
        }
        $user->forceFill(['google_id' => $g['sub'], 'email_verified_at' => $user->email_verified_at ?? now(), 'avatar_url' => $user->avatar_url ?? $g['picture']])->save();

        return $this->completeLogin($request, $user, 'google');
    }

    // ---- Session -----------------------------------------------------------------

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['ok' => true, 'auth_clear' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->present($request->user())]);
    }

    public function present(Account $user): array
    {
        $token = $user->currentAccessToken();
        $impersonator = $token instanceof PersonalAccessToken && $token->impersonator_id ? Admin::query()->find($token->impersonator_id) : null;
        $memberships = $user instanceof User
            ? $user->memberships()->withoutGlobalScopes()->with('organization:id,name,slug,status,logo_path')->where('is_active', true)->get()
            : collect();

        return [
            'id' => $user->id,
            'type' => $user->accountType(),
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user instanceof Customer ? $user->email_verified_at !== null : null,
            'phone' => Phone::local($user->phone),
            'phone_masked' => Phone::mask($user->phone),
            'phone_verified' => $user instanceof Customer ? $user->phone_verified_at !== null : null,
            'avatar_url' => $user instanceof Customer ? $user->avatar_url : null,
            'has_password' => $user->password !== null,
            'google_linked' => $user instanceof Customer && $user->google_id !== null,
            'marketing_opt_in' => $user instanceof Customer && $user->marketing_opt_in,
            'locale' => $user->locale,
            'platform_role' => $user instanceof Admin ? $user->role->value : null,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'two_factor_required' => $user->requiresTwoFactor(),
            'session_kind' => $token instanceof PersonalAccessToken ? $token->kind : null,
            'impersonator' => $impersonator ? ['id' => $impersonator->id, 'name' => $impersonator->name] : null,
            'memberships' => $memberships->map(fn ($m) => [
                'organization_id' => $m->organization_id, 'organization' => $m->organization?->name,
                'organization_status' => $m->organization?->status, 'role' => $m->role->value,
            ])->values(),
        ];
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $tokens = PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->whereIn('kind', ['customer', 'panel'])->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('last_used_at')->limit(50)->get();

        return response()->json(['data' => $tokens->map(fn (PersonalAccessToken $t) => [
            'id' => $t->id, 'kind' => $t->kind, 'ip' => $t->ip, 'user_agent' => $t->user_agent,
            'created_at' => $t->created_at?->toIso8601String(), 'last_used_at' => $t->last_used_at?->toIso8601String(),
            'expires_at' => $t->expires_at?->toIso8601String(), 'current' => $current instanceof PersonalAccessToken && $current->id === $t->id,
        ])]);
    }

    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $deleted = PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->whereIn('kind', ['customer', 'panel'])->whereKey($id)->delete();
        if (! $deleted) {
            throw ApiException::notFound();
        }
        Audit::record('auth.session_revoked', $user, null, ['token_id' => $id]);

        return response()->json(['ok' => true]);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $n = PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->whereIn('kind', ['customer', 'panel'])->when($current instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($current->id))->delete();
        Audit::record('auth.sessions_revoked', $user, null, ['count' => $n]);

        return response()->json(['ok' => true, 'revoked' => $n]);
    }

    // ---- Profile -----------------------------------------------------------------

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'locale' => ['sometimes', 'in:en,bn'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ]);
        if (! $user instanceof Customer) {
            unset($data['marketing_opt_in']);
        }
        if (array_key_exists('email', $data)) {
            $email = $data['email'] ? mb_strtolower($data['email']) : null;
            if ($email !== $user->email) {
                $this->assertNotImpersonating($request);
                if ($email && $user::query()->where('email', $email)->whereKeyNot($user->id)->exists()) {
                    throw new ApiException('EMAIL_TAKEN', 'This e-mail is already used by another account.', 422);
                }
                if (! $email && ! $user->phone) {
                    throw new ApiException('CONTACT_REQUIRED', 'Keep at least an e-mail or a phone number on your account.', 422);
                }
                $user->forceFill(['email' => $email] + ($user instanceof Customer ? ['email_verified_at' => null] : []));
            }
            unset($data['email']);
        }
        $user->forceFill($data)->save();

        return response()->json(['user' => $this->present($user)]);
    }

    /** Change (or add) the phone number: proven by a code sent to the new number. */
    public function phoneRequest(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $e164 = Phone::e164($request->input('phone'));
        if (! $e164) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        }
        if ($request->user()::query()->where('phone', $e164)->whereKeyNot($request->user()->id)->exists()) {
            throw new ApiException('PHONE_TAKEN', 'This phone number is already registered.', 422);
        }
        $resend = $this->otp->send('sms', $e164, (string) $request->ip(), $request->user()->locale, 'phone');

        return response()->json(['sent' => true, 'to' => Phone::mask($e164), 'resend_in' => $resend]);
    }

    public function phoneVerify(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'string', 'max:12']]);
        $e164 = Phone::e164($request->input('phone')) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        $this->otp->verify('sms', $e164, $request->input('code'), 'phone');
        $user = $request->user();
        if ($user::query()->where('phone', $e164)->whereKeyNot($user->id)->exists()) {
            throw new ApiException('PHONE_TAKEN', 'This phone number is already registered.', 422);
        }
        $user->forceFill(['phone' => $e164] + ($user instanceof Customer ? ['phone_verified_at' => now()] : []))->save();
        Audit::record('auth.phone_changed', $user);

        return response()->json(['user' => $this->present($user)]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $user = $request->user();
        $request->validate([
            'current_password' => [$user->password ? 'required' : 'nullable', 'string', 'max:191'],
            'password' => ['required', 'string', 'min:10', 'max:191'],
        ]);
        if ($user->password && ! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw new ApiException('INVALID_PASSWORD', 'Your current password is wrong.', 422);
        }
        $user->forceFill(['password' => $request->input('password')])->save();
        // Sign out everywhere else.
        $current = $user->currentAccessToken();
        $user->tokens()->whereIn('kind', ['customer', 'panel'])->when($current instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($current->id))->delete();
        Audit::record('auth.password_changed', $user);

        return response()->json(['user' => $this->present($user)]);
    }

    private function assertNotImpersonating(Request $request): void
    {
        $t = $request->user()?->currentAccessToken();
        if ($t instanceof PersonalAccessToken && $t->isImpersonation()) {
            throw ApiException::forbidden('Sign-in details cannot be changed while acting as another user.');
        }
    }

    // ---- Registration ----------------------------------------------------------

    public function registerBuyer(RegisterBuyerRequest $request): JsonResponse
    {
        Turnstile::assert($request->input('turnstile_token'), $request->ip());
        $phone = $request->filled('phone') ? Phone::e164($request->input('phone')) : null;
        if ($request->filled('phone') && ! $phone) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        }
        if ($phone && Customer::query()->where('phone', $phone)->exists()) {
            throw new ApiException('PHONE_TAKEN', 'This phone number is already registered.', 422);
        }
        if ($request->filled('email') && Customer::query()->where('email', mb_strtolower($request->input('email')))->exists()) {
            throw new ApiException('EMAIL_TAKEN', 'This e-mail is already registered.', 422);
        }
        $user = new Customer;
        $user->forceFill([
            'name' => $request->input('name'),
            'email' => $request->filled('email') ? mb_strtolower($request->input('email')) : null,
            'phone' => $phone,
            'password' => $request->input('password'),
            'locale' => $request->input('locale', 'en') === 'bn' ? 'bn' : 'en',
        ])->save();
        Audit::record('auth.register', $user, null, ['method' => 'password']);

        return $this->issue($request, $user, 'register', 201);
    }

    public function registerOrganizer(RegisterOrganizerRequest $request): JsonResponse
    {
        Turnstile::assert($request->input('turnstile_token'), $request->ip());
        $phone = Phone::e164($request->input('phone'));
        if (! $phone) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number.', 422);
        }
        if (User::query()->where('phone', $phone)->exists()) {
            throw new ApiException('PHONE_TAKEN', 'This phone number is already registered.', 422);
        }
        if (User::query()->where('email', mb_strtolower($request->input('email')))->exists()) {
            throw new ApiException('EMAIL_TAKEN', 'This e-mail is already registered.', 422);
        }
        $user = new User;
        $user->forceFill([
            'name' => $request->input('name'), 'email' => mb_strtolower($request->input('email')),
            'phone' => $phone, 'password' => $request->input('password'), 'locale' => 'en',
        ])->save();
        $org = new Organization(['name' => $request->input('organization_name'), 'email' => $user->email, 'phone' => $phone]);
        $org->slug = Organization::uniqueSlug($request->input('organization_name'));
        $org->status = 'pending';
        $org->save();
        $member = new OrganizationMember(['organization_id' => $org->id, 'user_id' => $user->id, 'role' => 'owner', 'display_phone' => $phone, 'is_active' => true]);
        $member->save();
        Audit::record('organization.register', $org, null, ['name' => $org->name], $org->id);

        return $this->issue($request, $user, 'register', 201);
    }

    public function confirmPassword(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:191']]);
        $user = $request->user();
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            throw new ApiException('UNAUTHENTICATED', 'Please log in.', 401);
        }
        // While impersonating, the human behind the keyboard is the admin: confirm with their password.
        $who = $token->isImpersonation() ? Admin::query()->findOrFail($token->impersonator_id) : $user;
        $ip = (string) $request->ip();
        $this->guard->assertNotLocked('confirm:'.$who->id, $ip, null);
        if (! $who->password || ! Hash::check($request->input('password'), $who->password)) {
            $this->guard->failed('confirm:'.$who->id, $ip, $who);
            throw new ApiException('INVALID_PASSWORD', 'Wrong password.', 422);
        }
        $token->forceFill(['password_confirmed_at' => now()])->save();

        return response()->json(['confirmed_until' => now()->addSeconds(config('ticketkatun.password_confirm_seconds'))->toIso8601String()]);
    }

    /** Ends "log in as": the BFF restores the admin's own session. */
    public function stopImpersonating(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! $token->isImpersonation()) {
            throw new ApiException('NOT_IMPERSONATING', 'You are not acting as another user.', 422);
        }
        Audit::record('admin.impersonation_stopped', $request->user());
        $token->delete();

        return response()->json(['ok' => true, 'auth_restore' => true]);
    }

    // ---- 2FA --------------------------------------------------------------

    public function twoFactorSetup(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            throw new ApiException('TWO_FACTOR_ALREADY_ENABLED', 'Two-factor authentication is already on.', 422);
        }
        $g = new Google2FA;
        $secret = $g->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();
        $label = rawurlencode('TicketKatun:'.($user->email ?? $user->phone));

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => "otpauth://totp/{$label}?secret={$secret}&issuer=TicketKatun&digits=6&period=30",
        ]);
    }

    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();
        if (! $user->two_factor_secret || ! $this->verifyTotp($user, $request->input('code'))) {
            throw new ApiException('INVALID_2FA_CODE', 'Wrong code. Check the time on your phone.', 422);
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        Audit::record('auth.2fa_enabled', $user);

        return response()->json(['user' => $this->present($user)]);
    }

    public function twoFactorDisable(Request $request): JsonResponse
    {
        $this->assertNotImpersonating($request);
        $user = $request->user();
        if ($user->requiresTwoFactor()) {
            throw new ApiException('TWO_FACTOR_MANDATORY', 'Two-factor authentication is mandatory for your role.', 422);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        Audit::record('auth.2fa_disabled', $user);

        return response()->json(['ok' => true]);
    }

    private function verifyTotp(Account $user, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (! $user->two_factor_secret || strlen($code) !== 6) {
            return false;
        }

        return (bool) (new Google2FA)->verifyKey($user->two_factor_secret, $code, 1);
    }

    // ---- Password reset ---------------------------------------------------

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $broker = self::BROKERS[$this->portal($request)];
        try {
            Password::broker($broker)->sendResetLink(['email' => mb_strtolower($request->input('email'))]);
        } catch (Throwable) {
            // Mail outage: still the same answer (no account enumeration); logged by the mailer.
        }

        // Same answer whether or not the account exists.
        return response()->json(['ok' => true]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'string', 'min:10', 'max:191']]);
        $broker = self::BROKERS[$this->portal($request)];
        $status = Password::broker($broker)->reset($request->only('email', 'password', 'token') + ['password_confirmation' => $request->input('password')], function (Account $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->whereIn('kind', ['customer', 'panel', 'impersonation'])->delete();
            Audit::record('auth.password_reset', $user);
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException('RESET_FAILED', 'This reset link is invalid or expired.', 422);
        }

        return response()->json(['ok' => true]);
    }

    // ---- Staff devices (gate / seller PWA, Flutter) -----------------------

    public function deviceLogin(DeviceLoginRequest $request, StaffAccess $access): JsonResponse
    {
        $ip = (string) $request->ip();
        $phone = (string) $request->input('phone');
        $this->guard->assertNotLocked($phone, $ip, null);
        $e164 = Phone::e164($phone);
        $user = $e164 ? User::query()->where('phone', $e164)->first() : null;
        if (! $user || ! $user->password || ! Hash::check($request->input('password'), $user->password)) {
            $this->guard->failed($phone, $ip, $user);
            throw new ApiException('INVALID_CREDENTIALS', 'Wrong phone or PIN/password.', 422);
        }
        if (! $user->isUsable()) {
            throw new ApiException('ACCOUNT_DISABLED', 'This account is disabled.', 403);
        }
        $mode = $request->input('mode');
        $wanted = $mode === 'gate' ? ['owner', 'manager', 'gate_staff'] : ['owner', 'manager', 'seller'];
        $member = $user->memberships()->withoutGlobalScopes()->where('is_active', true)->whereIn('role', $wanted)->first();
        if (! $member) {
            throw ApiException::forbidden($mode === 'gate' ? 'This account is not gate staff.' : 'This account is not a seller.');
        }
        $this->guard->succeeded($phone, $ip);

        $fingerprint = hash('sha256', $request->input('device_secret'));
        $device = ScannerDevice::query()->where('organization_member_id', $member->id)->where('device_fingerprint_hash', $fingerprint)->first();
        if ($device && $device->isRevoked()) {
            throw new ApiException('DEVICE_REVOKED', 'Device revoked', 401);
        }
        if (! $device) {
            $device = ScannerDevice::create([
                'organization_member_id' => $member->id,
                'device_name' => $request->input('device_name'),
                'device_fingerprint_hash' => $fingerprint,
                'platform' => $request->input('platform', 'pwa'),
                'registered_at' => now(),
                'last_seen_at' => now(),
                'last_ip' => $ip,
            ]);
            Audit::record('device.register', $device, null, ['name' => $device->device_name, 'member_id' => $member->id], $member->organization_id);
        }

        $abilities = $mode === 'gate' ? ['scan:check', 'scan:approve'] : ['sell:activate'];
        // Token lifetime: 24 h after the last assigned event ends (fallback 3 days).
        $events = collect($access->assignedEvents($user))->pluck('event');
        $lastEnd = $events->map(fn ($e) => $e->ends_at ?? $e->starts_at->copy()->addHours(6))->max();
        $expires = $lastEnd ? $lastEnd->copy()->addHours(config('ticketkatun.staff_token_ttl_hours_after_event')) : now()->addDays(3);
        if ($expires->isPast()) {
            $expires = now()->addHours(12);
        }

        $token = $user->createToken('device:'.$device->id, $abilities, $expires);
        $token->accessToken->forceFill(['device_id' => $device->id, 'kind' => PersonalAccessToken::KIND_DEVICE, 'ip' => $ip])->save();

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expires->toIso8601String(),
            'mode' => $mode,
            'device_id' => $device->id,
            'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $member->role->value],
        ]);
    }

    public function deviceLogout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }
}
