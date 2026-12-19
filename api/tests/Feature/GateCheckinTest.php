<?php

use App\Models\ScanLog;
use App\Models\Ticket;
use App\Support\KeyRing;
use App\Support\ManualCode;
use App\Support\TicketToken;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
    $this->event = $this->event($this->org, [[100000, 20, 10], [300000, 10, 5]]);
    $types = $this->event->ticketTypes()->get();
    $this->gate = $this->gate($this->event, [$types[0]->id], 'Gate 1');
    $this->vipGate = $this->gate($this->event, [$types[1]->id], 'Gate 2 – VIP');
    [$this->staffUser, $this->token, $this->device] = $this->staff($this->org, $this->event, 'gate_staff');
    $this->ticket = $this->setStatus($this->offlineTicket($this->event), 'active');
});

function scan($test, string $token, ?int $gateId = null)
{
    return $test->bearer($test->token)->postJson('/api/v1/gate/scan', ['token' => $token, 'gate_id' => $gateId ?? $test->gate->id]);
}

it('runs the two-step scan → approve flow and rejects the copy as ALREADY USED', function () {
    $tk = $this->tokenFor($this->ticket);
    $r = scan($this, 'https://ticketkatun.com/t/'.$tk)->assertOk()->assertJsonPath('result', 'valid_pending')->assertJsonPath('color', 'green');
    $session = $r->json('scan_session_id');

    $this->bearer($this->token)->postJson('/api/v1/gate/approve', ['scan_session_id' => $session])
        ->assertOk()->assertJsonPath('result', 'approved');
    expect($this->ticket->fresh()->status->value)->toBe('used');

    // Photocopy / screenshot scanned later.
    scan($this, $tk)->assertOk()->assertJsonPath('result', 'already_used')->assertJsonPath('ticket.used_gate', 'Gate 1');
    // Session cannot be reused.
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/gate/approve', ['scan_session_id' => $session]), 409, 'SCAN_SESSION_CONSUMED');
    expect(ScanLog::query()->where('ticket_id', $this->ticket->id)->count())->toBe(3);
});

it('auto-approves when require_approve_tap is off', function () {
    $this->event->forceFill(['settings' => ['require_approve_tap' => false]])->save();
    scan($this, $this->tokenFor($this->ticket))->assertJsonPath('result', 'approved');
    expect($this->ticket->fresh()->status->value)->toBe('used');
});

it('reports inactive, void, wrong gate and wrong event', function () {
    $inactive = $this->offlineTicket($this->event, 1);
    scan($this, $this->tokenFor($inactive))->assertJsonPath('result', 'inactive')->assertJsonPath('color', 'orange');

    $void = $this->setStatus($this->offlineTicket($this->event, 2), 'void');
    scan($this, $this->tokenFor($void))->assertJsonPath('result', 'void');

    $vip = $this->setStatus(Ticket::query()->where('event_id', $this->event->id)->where('ticket_type_id', $this->vipGate->allowed_ticket_type_ids[0])->where('channel', 'offline')->first(), 'active');
    scan($this, $this->tokenFor($vip))->assertJsonPath('result', 'wrong_gate')->assertJsonPath('right_gates.0.name', 'Gate 2 – VIP');

    $other = $this->event($this->org);
    $foreign = $this->setStatus($this->offlineTicket($other), 'active');
    scan($this, $this->tokenFor($foreign))->assertJsonPath('result', 'wrong_event');
    expect($foreign->fresh()->status->value)->toBe('active');
});

it('rejects forged, modified and stale tokens', function () {
    $tk = $this->tokenFor($this->ticket);
    $flipped = substr($tk, 0, 50).($tk[50] === 'A' ? 'B' : 'A').substr($tk, 51);
    scan($this, $flipped)->assertJsonPath('result', fn ($r) => in_array($r, ['invalid_signature', 'malformed'], true))->assertJsonMissingPath('ticket');

    $otherKey = new TicketToken(new KeyRing(1, base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())), []));
    scan($this, $otherKey->issue($this->ticket))->assertJsonPath('result', 'invalid_signature');

    // A token naming this ticket but signed for another event's short id = forged.
    $wrongEvent = app(TicketToken::class)->issueRaw($this->ticket->id, (string) Str::ulid(), 1);
    scan($this, $wrongEvent)->assertJsonPath('result', 'invalid_signature');

    // Reissue: the old printout dies.
    Ticket::query()->whereKey($this->ticket->id)->increment('token_version');
    scan($this, $tk)->assertJsonPath('result', 'stale_token');
    scan($this, 'garbage')->assertJsonPath('result', 'malformed');
});

it('accepts manual entry only with serial AND the right manual code', function () {
    $code = ManualCode::format(ManualCode::for($this->ticket->id, 1));
    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $this->ticket->serial, 'manual_code' => 'AAAA-AAAA'])
        ->assertJsonPath('result', 'invalid_signature');
    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $this->ticket->serial, 'manual_code' => strtolower($code)])
        ->assertJsonPath('result', 'valid_pending');
    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $this->ticket->serial])->assertStatus(422);
    expect(ScanLog::query()->where('method', 'manual')->count())->toBe(2);
});

it('reports a manually typed ticket of a sibling event as WRONG EVENT, never as entered', function () {
    $other = $this->event($this->org);
    $foreign = $this->setStatus($this->offlineTicket($other), 'active');
    $code = ManualCode::format(ManualCode::for($foreign->id, $foreign->token_version));

    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $foreign->serial, 'manual_code' => $code])
        ->assertOk()->assertJsonPath('result', 'wrong_event')->assertJsonPath('ticket_event', $other->title_en)->assertJsonMissingPath('ticket');
    expect($foreign->fresh()->status->value)->toBe('active');

    // A wrong code is still invalid, and another organizer's events are never searched.
    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $foreign->serial, 'manual_code' => 'AAAA-AAAA'])
        ->assertJsonPath('result', fn ($r) => in_array($r, ['invalid_signature', 'not_found'], true))->assertJsonMissingPath('ticket_event');
    [$otherOrg] = $this->organization();
    $stranger = $this->setStatus($this->offlineTicket($this->event($otherOrg)), 'active');
    $this->bearer($this->token)->postJson('/api/v1/gate/manual', ['gate_id' => $this->gate->id, 'serial' => $stranger->serial, 'manual_code' => ManualCode::format(ManualCode::for($stranger->id, $stranger->token_version))])
        ->assertJsonPath('result', fn ($r) => in_array($r, ['invalid_signature', 'not_found'], true))->assertJsonMissingPath('ticket_event');
});

it('blocks approving a session from another device or after expiry', function () {
    $session = scan($this, $this->tokenFor($this->ticket))->json('scan_session_id');
    [, $otherToken] = $this->staff($this->org, $this->event, 'gate_staff');
    $this->assertError($this->bearer($otherToken)->postJson('/api/v1/gate/approve', ['scan_session_id' => $session]), 403, 'SCAN_SESSION_FORBIDDEN');

    $this->travel(61)->seconds();
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/gate/approve', ['scan_session_id' => $session]), 410, 'SCAN_SESSION_EXPIRED');
    expect($this->ticket->fresh()->status->value)->toBe('active');
});

it('lets exactly one of two gates win when copies are approved', function () {
    [, $token2] = $this->staff($this->org, $this->event, 'gate_staff');
    $tk = $this->tokenFor($this->ticket);
    $s1 = scan($this, $tk)->json('scan_session_id');
    $s2 = $this->bearer($token2)->postJson('/api/v1/gate/scan', ['token' => $tk, 'gate_id' => $this->gate->id])->json('scan_session_id');

    $r1 = $this->bearer($this->token)->postJson('/api/v1/gate/approve', ['scan_session_id' => $s1])->json('result');
    $r2 = $this->bearer($token2)->postJson('/api/v1/gate/approve', ['scan_session_id' => $s2])->json('result');
    expect([$r1, $r2])->toBe(['approved', 'already_used']);
});

it('enforces device tokens, abilities, revocation and gate assignment', function () {
    // Seller device cannot scan at the gate.
    [, $sellerToken] = $this->staff($this->org, $this->event, 'seller');
    $this->assertError($this->bearer($sellerToken)->postJson('/api/v1/gate/scan', ['token' => 'x', 'gate_id' => $this->gate->id]), 403);

    // Staff restricted to Gate 1 cannot scan at Gate 2.
    [, $g1Token] = $this->staff($this->org, $this->event, 'gate_staff', $this->gate);
    $this->assertError($this->bearer($g1Token)->postJson('/api/v1/gate/scan', ['token' => 'x', 'gate_id' => $this->vipGate->id]), 403);

    // Revoked device.
    $this->device->forceFill(['revoked_at' => now()])->save();
    $this->assertError(scan($this, 'x'), 401, 'DEVICE_REVOKED');
});

it('does not let a panel session (cookie) act as a scanner device', function () {
    $this->withoutHeader('Authorization');
    $this->panel($this->owner);
    $this->assertError($this->postJson('/api/v1/gate/scan', ['token' => 'x', 'gate_id' => $this->gate->id]), 401, 'DEVICE_TOKEN_REQUIRED');
});

it('has no undo endpoint for gate staff and forbids them the override', function () {
    $this->setStatus($this->ticket, 'used');
    $routes = collect(app('router')->getRoutes())->map->uri()->filter(fn ($u) => str_starts_with($u, 'api/v1/gate'));
    expect($routes->filter(fn ($u) => str_contains($u, 'undo') || str_contains($u, 'revert') || str_contains($u, 'override')))->toBeEmpty();

    $this->panel($this->staffUser);
    $this->postJson("/api/v1/organizer/events/{$this->event->id}/tickets/{$this->ticket->id}/override", ['reason' => 'Guest left and came back'])
        ->assertStatus(403);
    expect($this->ticket->fresh()->status->value)->toBe('used');
});

it('rate limits a device and logs it', function () {
    for ($i = 0; $i < 120; $i++) {
        scan($this, 'garbage');
    }
    $this->assertError(scan($this, 'garbage'), 429, 'RATE_LIMITED');
    expect(ScanLog::query()->where('result', 'rate_limited')->count())->toBe(1);
});

it('accepts device bearer tokens from the SPA origin without CSRF, but never a cookie session', function () {
    $this->withHeader('Origin', 'https://ticketkatun.com');
    scan($this, $this->tokenFor($this->ticket))->assertOk()->assertJsonPath('result', 'valid_pending');
    $this->withoutHeader('Authorization');
    $this->panel($this->owner);
    $this->postJson('/api/v1/gate/scan', ['token' => 'x', 'gate_id' => $this->gate->id])->assertStatus(401);
});
