<?php

use App\Models\FraudFlag;
use App\Models\Ticket;
use App\Models\VerifyView;
use App\Services\ActivationService;
use App\Support\TicketToken;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
    $this->event = $this->event($this->org);
});

it('shows Not activated for an unsold printed ticket', function () {
    $t = $this->offlineTicket($this->event);
    $this->getJson('/api/v1/public/verify/'.$this->tokenFor($t))
        ->assertOk()->assertJsonPath('data.status', 'inactive')->assertJsonPath('data.sold_via', null)
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('shows active ticket with seller name + business phone and masked buyer phone', function () {
    [$seller, $token, $device] = $this->staff($this->org, $this->event, 'seller');
    $t = $this->offlineTicket($this->event);
    app(ActivationService::class)->activate($seller, $device, $t->id, ['buyer_phone' => '01712345678', 'buyer_name' => 'Secret Name', 'sale_method' => 'cash'], '127.0.0.1');

    $r = $this->getJson('/api/v1/public/verify/'.$this->tokenFor($t))->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.sold_via.type', 'seller')
        ->assertJsonPath('data.sold_via.name', $seller->name)
        ->assertJsonPath('data.buyer_phone_masked', '017*****678');
    $body = $r->getContent();
    expect($body)->not->toContain('Secret Name')->not->toContain('01712345678')->not->toContain('12345678')
        ->not->toContain($this->tokenFor($t))->not->toContain('device');
});

it('hides phones when the event settings say so', function () {
    $this->event->forceFill(['settings' => ['show_buyer_phone_on_verify' => false, 'show_seller_phone_on_verify' => false]])->save();
    [$seller, , $device] = $this->staff($this->org, $this->event, 'seller');
    $t = $this->offlineTicket($this->event);
    app(ActivationService::class)->activate($seller, $device, $t->id, ['buyer_phone' => '01712345678', 'sale_method' => 'cash'], null);
    $this->getJson('/api/v1/public/verify/'.$this->tokenFor($t))
        ->assertJsonPath('data.buyer_phone_masked', null)->assertJsonPath('data.sold_via.phone', null);
});

it('shows used status with time and gate, never staff names', function () {
    $gate = $this->gate($this->event, null, 'Gate 2');
    [$staff] = $this->staff($this->org, $this->event, 'gate_staff');
    $t = $this->setStatus($this->offlineTicket($this->event), 'used', ['used_at' => now(), 'used_gate_id' => $gate->id, 'used_by_user_id' => $staff->id]);
    $r = $this->getJson('/api/v1/public/verify/'.$this->tokenFor($t))->assertJsonPath('data.status', 'used')->assertJsonPath('data.used_gate', 'Gate 2');
    expect($r->getContent())->not->toContain($staff->name);
});

it('answers every invalid token with the same generic 404', function () {
    $t = $this->offlineTicket($this->event);
    $valid = $this->tokenFor($t);
    $flipped = substr($valid, 0, 60).($valid[60] === 'A' ? 'B' : 'A').substr($valid, 61);
    Ticket::query()->whereKey($t->id)->increment('token_version');
    foreach (['nonsense', $flipped, $valid /* stale */] as $bad) {
        $this->getJson('/api/v1/public/verify/'.$bad)->assertStatus(404)->assertExactJson(['error' => ['code' => 'TICKET_INVALID', 'message' => 'This ticket is not valid.', 'details' => []]]);
    }
});

it('serves TV1 verify tokens on /v but never on /t', function () {
    $t = $this->offlineTicket($this->event);
    $tv1 = $this->tokenFor($t, TicketToken::FORMAT_VERIFY);
    $this->getJson('/api/v1/public/verify-v/'.$tv1)->assertOk();
    $this->getJson('/api/v1/public/verify/'.$tv1)->assertStatus(404);
});

it('records views and the monitor flags spikes', function () {
    $t = $this->offlineTicket($this->event);
    $tk = $this->tokenFor($t);
    for ($i = 0; $i < 21; $i++) {
        $this->getJson('/api/v1/public/verify/'.$tk);
    }
    expect(VerifyView::query()->where('ticket_id', $t->id)->count())->toBe(21);
    $this->artisan('tk:monitor')->assertSuccessful();
    expect(FraudFlag::query()->where('type', 'verify_spike')->where('ticket_id', $t->id)->exists())->toBeTrue();
});

it('rate limits verify to 30 per minute per IP', function () {
    $tk = $this->tokenFor($this->offlineTicket($this->event));
    for ($i = 0; $i < 30; $i++) {
        $this->getJson('/api/v1/public/verify/'.$tk)->assertOk();
    }
    $this->getJson('/api/v1/public/verify/'.$tk)->assertStatus(429);
});
