<?php

use App\Models\Admin;
use App\Models\Customer;
use App\Models\EventStaff;
use App\Models\FraudFlag;
use App\Models\LoginAttempt;
use App\Models\NotificationOutbox;
use App\Models\PersonalAccessToken;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

it('logs in with e-mail or phone and regenerates the session', function () {
    $u = $this->buyer(['email' => 'a@b.test', 'phone' => '+8801711111111']);
    $this->postJson('/api/v1/auth/login', ['login' => 'a@b.test', 'password' => 'Password123!'])->assertOk()->assertJsonPath('user.id', $u->id)->assertJsonPath('user.type', 'customer');
    $this->postJson('/api/v1/auth/logout');
    $this->postJson('/api/v1/auth/login', ['login' => '01711111111', 'password' => 'Password123!'])->assertOk();
});

it('keeps the three login portals apart: each reads only its own account table', function () {
    $this->buyer(['email' => 'same@b.test']);
    $this->user(['email' => 'org@b.test']);
    $this->admin()->forceFill(['email' => 'adm@b.test'])->save();
    // A customer cannot sign in on the organizer or admin portal, and vice versa.
    $this->postJson('/api/v1/auth/login', ['portal' => 'organizer', 'login' => 'same@b.test', 'password' => 'Password123!'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['portal' => 'admin', 'login' => 'same@b.test', 'password' => 'Password123!'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['login' => 'org@b.test', 'password' => 'Password123!'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['login' => 'adm@b.test', 'password' => 'Password123!'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['portal' => 'organizer', 'login' => 'org@b.test', 'password' => 'Password123!'])->assertOk()->assertJsonPath('user.type', 'user');
    $this->postJson('/api/v1/auth/login', ['portal' => 'admin', 'login' => 'adm@b.test', 'password' => 'Password123!'])->assertOk()->assertJsonPath('two_factor_required', true);
    $this->postJson('/api/v1/auth/login', ['portal' => 'root', 'login' => 'adm@b.test', 'password' => 'Password123!'])->assertStatus(422);
});

it('never lets a token from one account table into another table\'s routes', function () {
    $customer = $this->buyer();
    $this->customer($customer)->getJson('/api/v1/organizer/events')->assertStatus(403);
    $this->customer($customer)->getJson('/api/v1/admin/events')->assertStatus(403);
    [$org, $owner] = $this->organization();
    $this->panel($owner)->getJson('/api/v1/account/overview')->assertStatus(403);
    $this->panel($owner)->getJson('/api/v1/admin/events')->assertStatus(403);
    $this->panel($this->admin())->getJson('/api/v1/account/overview')->assertStatus(403);
});

it('requires the TOTP code when 2FA is on', function () {
    $u = $this->user(['email' => 'two@b.test'], true);
    $r = $this->postJson('/api/v1/auth/login', ['portal' => 'organizer', 'login' => 'two@b.test', 'password' => 'Password123!'])->assertOk()
        ->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('auth');
    $challenge = $r->json('challenge');
    $this->postJson('/api/v1/auth/two-factor-challenge', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(422);
    $this->postJson('/api/v1/auth/two-factor-challenge', ['challenge' => 'forged', 'code' => '000000'])->assertStatus(422)->assertJsonPath('error.code', 'TWO_FACTOR_EXPIRED');
    $code = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    $ok = $this->postJson('/api/v1/auth/two-factor-challenge', ['challenge' => $challenge, 'code' => $code])->assertOk()->assertJsonPath('user.two_factor_enabled', true);
    $this->bearer($ok->json('auth.token'))->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $u->id);
});

it('locks the account after 5 failed attempts and notifies the organizer for staff', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    [$staff] = $this->staff($org, $event, 'gate_staff');
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', ['portal' => 'organizer', 'login' => $staff->phone, 'password' => 'wrong-password'])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/login', ['portal' => 'organizer', 'login' => $staff->phone, 'password' => 'Password123!'])->assertStatus(429)->assertJsonPath('error.code', 'LOGIN_LOCKED');
    expect(FraudFlag::query()->where('type', 'login_lockout')->exists())->toBeTrue()
        ->and(NotificationOutbox::query()->where('template', 'login_lockout')->exists())->toBeTrue();
});

it('blocks admin routes without 2FA and for non-admins', function () {
    $noTwoFa = $this->admin('super_admin', false);
    $this->panel($noTwoFa)->getJson('/api/v1/admin/events')->assertStatus(403)->assertJsonPath('error.code', 'TWO_FACTOR_REQUIRED');
    // Manager: everything except settings, integrations and admin accounts.
    $manager = $this->admin('manager');
    $this->panel($manager)->getJson('/api/v1/admin/organizations')->assertOk();
    $this->panel($manager)->getJson('/api/v1/admin/rules')->assertOk();
    $this->panel($manager)->getJson('/api/v1/admin/settings')->assertStatus(403);
    $this->panel($manager)->getJson('/api/v1/admin/integrations')->assertStatus(403);
    $this->panel($manager)->postJson('/api/v1/admin/users/admin', ['name' => 'X', 'email' => 'x@y.test', 'password' => 'Password123!', 'platform_role' => 'super_admin'])->assertStatus(403);
    $this->panel($manager)->postJson('/api/v1/admin/users/customer', ['name' => 'Cust', 'phone' => '01711112222'])->assertCreated();
    $super = $this->admin();
    $this->panel($manager)->putJson("/api/v1/admin/users/admin/{$super->id}", ['is_active' => false])->assertStatus(403);
    $this->panel($manager)->getJson('/api/v1/admin/users?type=admin')->assertStatus(403);
    $this->panel($manager)->getJson("/api/v1/admin/users/admin/{$super->id}")->assertStatus(403);
    expect($super->fresh()->is_active)->toBeTrue();
    $this->panel($this->user([], true))->getJson('/api/v1/admin/events')->assertStatus(403);
});

it('requires a recent password confirmation for sensitive actions', function () {
    [$org, $owner] = $this->organization();
    $event = $this->event($org);
    $this->panel($owner, null, confirmed: false)
        ->postJson("/api/v1/organizer/events/{$event->id}/bulk/apply", ['action' => 'activate'])->assertStatus(423);
    $this->postJson('/api/v1/auth/confirm-password', ['password' => 'wrong-one'])->assertStatus(422);
    $this->postJson('/api/v1/auth/confirm-password', ['password' => 'Password123!'])->assertOk();
    $this->postJson("/api/v1/organizer/events/{$event->id}/bulk/apply", ['action' => 'activate'])->assertOk();
});

it('expires panel sessions 12 hours after login and after 2 idle hours', function () {
    $u = $this->user();
    $token = $this->sessionToken($u, 'panel');
    $this->bearer($token)->getJson('/api/v1/auth/me')->assertOk();
    PersonalAccessToken::query()->update(['last_used_at' => now()->subHours(3)]);
    $this->bearer($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    expect(PersonalAccessToken::query()->count())->toBe(0); // idle token deleted

    $t2 = $this->sessionToken($u, 'panel');
    PersonalAccessToken::query()->update(['expires_at' => now()->subMinute()]);
    $this->bearer($t2)->getJson('/api/v1/auth/me')->assertStatus(401);
});

it('registers a staff device and returns a device-bound token', function () {
    [$org] = $this->organization();
    $event = $this->event($org);
    $u = $this->user(['phone' => '+8801733333333']);
    $m = $this->member($org, $u, 'gate_staff');
    EventStaff::create(['event_id' => $event->id, 'organization_member_id' => $m->id, 'role' => 'gate_staff']);
    $secret = str_repeat('a', 40);
    $r = $this->postJson('/api/v1/auth/device/register', ['phone' => '01733333333', 'password' => 'Password123!', 'device_secret' => $secret, 'device_name' => 'Gate phone', 'mode' => 'gate'])->assertOk();
    $this->bearer($r->json('token'))->getJson('/api/v1/gate/me')->assertOk()->assertJsonPath('events.0.id', $event->id);
    // Sellers cannot get a gate token and vice versa.
    $this->postJson('/api/v1/auth/device/register', ['phone' => '01733333333', 'password' => 'Password123!', 'device_secret' => $secret, 'device_name' => 'x', 'mode' => 'sell'])->assertStatus(403);
});

it('does not allow mass-assigning a platform role at registration', function () {
    $this->postJson('/api/v1/auth/register', ['name' => 'Eve', 'email' => 'eve@x.test', 'password' => 'Password123!', 'platform_role' => 'super_admin', 'is_active' => true])->assertCreated()->assertJsonPath('auth.kind', 'customer')->assertJsonPath('user.type', 'customer');
    expect(Admin::query()->where('email', 'eve@x.test')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'eve@x.test')->exists())->toBeFalse()
        ->and(Customer::query()->where('email', 'eve@x.test')->exists())->toBeTrue();
});

it('rejects short passwords', function () {
    $this->postJson('/api/v1/auth/register', ['name' => 'Eve', 'email' => 'eve2@x.test', 'password' => 'short'])->assertStatus(422);
});

it('does not count page-load session checks against the login rate limit', function () {
    $token = $this->sessionToken($this->buyer(), 'customer');
    for ($i = 0; $i < 30; $i++) {
        $this->bearer($token)->getJson('/api/v1/auth/me')->assertOk();
    }
    // Login attempts still have their own strict limit.
    $this->postJson('/api/v1/auth/login', ['login' => 'nobody@x.test', 'password' => 'wrong-password'])->assertStatus(422);
});

it('uses the visitor IP from the website server only when it carries the shared secret', function () {
    config(['ticketkatun.bff_secret' => 'test-bff-secret-123']);
    $this->withHeaders(['X-TK-BFF' => 'wrong', 'X-TK-Client-IP' => '203.0.113.9'])
        ->postJson('/api/v1/auth/login', ['login' => 'a@x.test', 'password' => 'wrong-password'])->assertStatus(422);
    expect(LoginAttempt::query()->latest('id')->value('ip'))->toBe('127.0.0.1');
    $this->withHeaders(['X-TK-BFF' => 'test-bff-secret-123', 'X-TK-Client-IP' => '203.0.113.9'])
        ->postJson('/api/v1/auth/login', ['login' => 'a@x.test', 'password' => 'wrong-password'])->assertStatus(422);
    expect(LoginAttempt::query()->latest('id')->value('ip'))->toBe('203.0.113.9');
});
