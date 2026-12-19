<?php

use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\LoginCode;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\PersonalAccessToken;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Services\Auth\GoogleIdToken;
use App\Services\ReservationService;
use App\Services\Sms\LogSmsGateway;
use App\Support\Integrations;
use App\Support\OrderCode;

function otpFromSms(): string
{
    $last = end(LogSmsGateway::$sent);
    preg_match('/\b(\d{6})\b/', (string) ($last['message'] ?? $last[1] ?? json_encode($last)), $m);

    return $m[1] ?? '';
}

function buy($test, $event, string $phone, ?string $email = null): Order
{
    $type = $event->ticketTypes()->first();

    return app(ReservationService::class)->reserve($event, [['ticket_type_id' => $type->id, 'quantity' => 1]], ['name' => 'Buyer', 'phone' => $phone, 'email' => $email], null, 'bkash');
}

// ---- One-time code login --------------------------------------------------------------

it('logs in with a phone OTP, creates the account and never stores the code in plain text', function () {
    $this->postJson('/api/v1/auth/otp/request', ['identifier' => '01755500011'])->assertOk()->assertJsonPath('channel', 'sms')->assertJsonPath('to', '017*****011');
    $code = otpFromSms();
    expect($code)->toHaveLength(6)
        ->and(NotificationOutbox::query()->count())->toBe(0)
        ->and(LoginCode::query()->first()->code_hash)->not->toContain($code);

    $r = $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '01755500011', 'code' => $code])->assertOk()
        ->assertJsonPath('user.phone_verified', true)->assertJsonPath('created', true)->assertJsonPath('auth.kind', 'customer');
    $this->bearer($r->json('auth.token'))->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.phone', '01755500011');
    // A code works once.
    $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '01755500011', 'code' => $code])->assertStatus(422);
});

it('burns an OTP after 5 wrong tries and rate limits resends', function () {
    $this->postJson('/api/v1/auth/otp/request', ['identifier' => '01755500012'])->assertOk();
    $code = otpFromSms();
    $wrong = $code === '000000' ? '111111' : '000000';
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '01755500012', 'code' => $wrong])->assertStatus(422);
    }
    // Locked out, and the code itself is burned.
    $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '01755500012', 'code' => $code])->assertStatus(429);
    expect(LoginCode::query()->latest('id')->first()->consumed_at)->not->toBeNull();
    $this->postJson('/api/v1/auth/otp/request', ['identifier' => '01755500012'])->assertStatus(429)->assertJsonPath('error.code', 'OTP_TOO_SOON');
});

it('asks for the TOTP after an OTP login when the account has 2FA', function () {
    $u = $this->buyer(['phone' => '+8801755500013', 'two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    $this->postJson('/api/v1/auth/otp/request', ['identifier' => '01755500013'])->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '01755500013', 'code' => otpFromSms()])->assertOk()
        ->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('auth');
});

it('rejects a forged Google ID token', function () {
    Integrations::save(['google_login_enabled' => true, 'google_client_id' => 'client.apps.googleusercontent.com']);
    config(['ticketkatun.google.client_id' => 'client.apps.googleusercontent.com']);
    $this->postJson('/api/v1/auth/google', ['credential' => 'aaa.bbb.ccc'])->assertStatus(422)->assertJsonPath('error.code', 'GOOGLE_TOKEN_INVALID');
    expect(fn () => app(GoogleIdToken::class)->verify('x', ''))->toThrow(ApiException::class);
});

// ---- Token sessions -------------------------------------------------------------------

it('does not accept a 30-day customer session on panel routes', function () {
    [$org, $owner] = $this->organization();
    $this->bearer($this->sessionToken($owner, 'customer'))->withHeader('X-Organization-Id', $org->id)
        ->getJson('/api/v1/organizer/organization')->assertStatus(401)->assertJsonPath('error.code', 'REAUTH_REQUIRED');
    $this->panel($owner, $org->id)->getJson('/api/v1/organizer/organization')->assertOk();
});

it('does not let a device token act as a browser session', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    [, $token] = $this->staff($org, $event, 'gate_staff');
    $this->bearer($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    $this->bearer($token)->getJson('/api/v1/account/overview')->assertStatus(401);
});

it('lists and revokes the user own sessions only', function () {
    $u = $this->user();
    $other = $this->user();
    $mine = $this->sessionToken($u, 'customer');
    $this->sessionToken($u, 'customer');
    $this->sessionToken($other, 'customer');
    $list = $this->bearer($mine)->getJson('/api/v1/auth/sessions')->assertOk()->json('data');
    expect($list)->toHaveCount(2);
    $otherId = PersonalAccessToken::query()->where('tokenable_id', $other->id)->value('id');
    $this->bearer($mine)->deleteJson("/api/v1/auth/sessions/{$otherId}")->assertStatus(404);
    $this->bearer($mine)->postJson('/api/v1/auth/sessions/revoke-others')->assertOk()->assertJsonPath('revoked', 1);
    $this->bearer($mine)->postJson('/api/v1/auth/logout')->assertOk()->assertJsonPath('auth_clear', true);
    $this->bearer($mine)->getJson('/api/v1/auth/me')->assertStatus(401);
});

// ---- Buyer account ----------------------------------------------------------------------

it('shows orders for a VERIFIED phone only, never for an unverified e-mail', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    $order = buy($this, $event, '01755500021', 'victim@x.test');

    // An attacker registers with the victim's e-mail (unverified): sees nothing.
    $attacker = $this->buyer(['email' => 'victim@x.test', 'phone' => null]);
    $this->customer($attacker)->getJson('/api/v1/account/orders')->assertOk()->assertJsonCount(0, 'data');
    $this->customer($attacker)->getJson("/api/v1/account/orders/{$order->code}")->assertStatus(404);

    // The real owner proved their phone with an OTP: sees it, and the code lookup is case-insensitive.
    $owner = $this->buyer(['phone' => '+8801755500021', 'phone_verified_at' => now()]);
    $this->customer($owner)->getJson('/api/v1/account/orders/'.strtolower($order->code))->assertOk()->assertJsonPath('data.code', $order->code);
});

it('issues 6-character mixed upper-case order codes', function () {
    foreach (range(1, 200) as $i) {
        $c = OrderCode::random();
        expect($c)->toMatch('/^[A-HJ-NP-Z2-9]{6}$/')->and(OrderCode::isMixed($c))->toBeTrue();
    }
    expect(OrderCode::normalize(' ab3-k9z '))->toBe('AB3K9Z');
    [$org] = $this->organization();
    $order = buy($this, $this->event($org), '01755500031');
    expect($order->code)->toMatch('/^[A-Z2-9]{6}$/');
});

// ---- Sales window -------------------------------------------------------------------------

it('enforces the organizer sales window', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    $event->forceFill(['sales_start_at' => now()->addDay()])->save();
    expect(fn () => buy($this, $event->fresh(), '01755500041'))->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('SALES_NOT_STARTED'));
    $event->forceFill(['sales_start_at' => now()->subDays(2), 'sales_end_at' => now()->subMinute()])->save();
    expect(fn () => buy($this, $event->fresh(), '01755500041'))->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('SALES_CLOSED'));
    $this->getJson("/api/v1/public/events/{$event->slug}")->assertOk()->assertJsonPath('data.sales_phase', 'closed')->assertJsonPath('data.on_sale', false);
});

// ---- Admin: log in as ------------------------------------------------------------------------

it('lets a super admin log in as an organizer, audited, and blocks impersonating admins', function () {
    $admin = $this->admin();
    [$org, $owner] = $this->organization();
    $other = $this->admin('manager');

    $this->panel($admin, null, confirmed: false)->postJson("/api/v1/admin/users/user/{$owner->id}/impersonate", ['reason' => 'Help with event setup'])->assertStatus(423);
    // Admin accounts can never be impersonated (the route does not even exist for them).
    $this->panel($admin)->postJson("/api/v1/admin/users/admin/{$other->id}/impersonate", ['reason' => 'Should not work'])->assertStatus(404);
    // An admin id passed under another table's type finds nothing.
    $this->panel($admin)->postJson("/api/v1/admin/users/user/{$other->id}/impersonate", ['reason' => 'Should not work'])->assertStatus(404);
    $r = $this->panel($admin)->postJson("/api/v1/admin/users/user/{$owner->id}/impersonate", ['reason' => 'Help with event setup'])
        ->assertOk()->assertJsonPath('auth.impersonating', true);
    $token = $r->json('auth.token');

    $this->bearer($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $owner->id)->assertJsonPath('user.impersonator.id', $admin->id);
    $this->bearer($token)->withHeader('X-Organization-Id', $org->id)->putJson('/api/v1/organizer/organization', ['about' => 'Edited by support'])->assertOk();
    expect(AuditLog::query()->where('action', 'organization.update')->value('impersonator_id'))->toBe($admin->id);

    // No credential changes while impersonating, and no admin routes.
    $this->bearer($token)->putJson('/api/v1/auth/password', ['password' => 'NewPassword123!', 'current_password' => 'Password123!'])->assertStatus(403);
    $this->bearer($token)->getJson('/api/v1/admin/users')->assertStatus(403);
    // Sensitive actions re-confirm with the ADMIN's password.
    $this->bearer($token)->postJson('/api/v1/auth/confirm-password', ['password' => 'Password123!'])->assertOk();

    $this->bearer($token)->postJson('/api/v1/auth/impersonation/stop')->assertOk()->assertJsonPath('auth_restore', true);
    $this->bearer($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    expect(AuditLog::query()->where('action', 'admin.impersonation_started')->exists())->toBeTrue();
});

it('lets a manager admin manage any organization through the organizer API, but not other users', function () {
    $support = $this->admin('manager');
    [$org] = $this->organization();
    $event = $this->event($org);
    $this->panel($support, $org->id)->getJson('/api/v1/organizer/events')->assertOk()->assertJsonPath('data.0.id', $event->id);

    $stranger = $this->user();
    $this->panel($stranger, $org->id)->getJson('/api/v1/organizer/events')->assertStatus(403);
    [$org2, $owner2] = $this->organization();
    $this->panel($owner2, $org->id)->getJson('/api/v1/organizer/events')->assertStatus(403);
});

// ---- Admin: bookings, orders, integrations ----------------------------------------------------

it('books complimentary tickets that are issued at zero cost', function () {
    $admin = $this->admin();
    [$org] = $this->organization();
    $event = $this->event($org);
    $type = $event->ticketTypes()->first();
    $r = $this->panel($admin)->postJson('/api/v1/admin/bookings', [
        'event_id' => $event->id, 'mode' => 'complimentary', 'items' => [['ticket_type_id' => $type->id, 'quantity' => 2]],
        'buyer' => ['name' => 'Guest of honour', 'phone' => '01755500051'],
    ])->assertCreated();
    $order = Order::query()->where('code', $r->json('data.code'))->firstOrFail();
    expect($order->status->value)->toBe('paid')->and($order->total_paisa)->toBe(0)
        ->and(Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(2);
});

it('never returns integration secrets and only lets super admins edit them', function () {
    $admin = $this->admin();
    $this->panel($admin)->putJson('/api/v1/admin/integrations', ['bulksmsbd_api_key' => 'SECRET-KEY-123456', 'sms_driver' => 'bulksmsbd', 'bulksmsbd_sender_id' => '8809617'])->assertOk();
    $r = $this->panel($admin)->getJson('/api/v1/admin/integrations')->assertOk();
    expect(json_encode($r->json()))->not->toContain('SECRET-KEY-123456')->toContain('3456');
    expect(json_encode(Setting::query()->where('key', 'int.bulksmsbd_api_key')->value('value')))->not->toContain('SECRET-KEY');
    expect(Integrations::get('bulksmsbd_api_key'))->toBe('SECRET-KEY-123456');
    expect(AuditLog::query()->where('action', 'settings.integrations')->latest('id')->first()->after)->not->toHaveKey('bulksmsbd_api_key');

    $this->panel($this->admin('manager'))->getJson('/api/v1/admin/integrations')->assertStatus(403);
    $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonMissingPath('data.bulksmsbd_api_key');
});

it('lets an admin edit an order buyer and keeps tickets in sync', function () {
    $admin = $this->admin();
    [$org] = $this->organization();
    $r = $this->panel($admin)->postJson('/api/v1/admin/bookings', [
        'event_id' => $this->event($org)->id, 'mode' => 'manual', 'items' => [['ticket_type_id' => TicketType::query()->latest('id')->value('id'), 'quantity' => 1]],
        'buyer' => ['name' => 'Old Name', 'phone' => '01755500061'],
    ])->assertCreated();
    $order = Order::query()->where('code', $r->json('data.code'))->firstOrFail();
    $this->panel($admin)->putJson("/api/v1/admin/orders/{$order->id}", ['buyer_name' => 'New Name', 'buyer_phone' => '01755500062'])->assertOk();
    $t = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)->first();
    expect($t->holder_name)->toBe('New Name')->and($t->holder_phone_masked)->toBe('017*****062');
});

it('needs 3 characters to search', function () {
    $this->getJson('/api/v1/public/search?q=ab')->assertStatus(422);
    [$org] = $this->organization();
    $this->event($org);
    $this->getJson('/api/v1/public/search?q=test')->assertOk()->assertJsonPath('data.events.0.title_en', 'Test Event');
});
