<?php

use App\Models\NotificationOutbox;
use App\Models\OrganizationMember;
use App\Models\SellerRange;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
    $this->event = $this->event($this->org, [[150000, 20, 10]]);
    [$this->seller, $this->token, $this->device] = $this->staff($this->org, $this->event, 'seller');
    $this->ticket = $this->offlineTicket($this->event);
});

it('activates an inactive printed ticket atomically and records the sale', function () {
    $this->bearer($this->token)->postJson('/api/v1/seller/scan', ['token' => $this->tokenFor($this->ticket)])
        ->assertOk()->assertJsonPath('result', 'can_activate')->assertJsonPath('price', 150000);

    $this->bearer($this->token)->postJson('/api/v1/seller/activate', [
        'ticket_id' => $this->ticket->id, 'buyer_phone' => '01812345678', 'buyer_name' => 'Rafi', 'sale_method' => 'bkash',
    ])->assertOk()->assertJsonPath('result', 'activated')->assertJsonPath('ticket.holder_phone_masked', '018*****678');

    $t = $this->ticket->fresh();
    expect($t->status->value)->toBe('active')->and($t->sold_by_user_id)->toBe($this->seller->id)
        ->and($t->sale_method)->toBe('bkash')->and((int) $t->sale_amount_paisa)->toBe(150000)
        ->and($t->holder_phone)->toBe('01812345678')->and($t->activated_at)->not->toBeNull();

    // Second activation shows the current state instead of changing anything.
    $this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678'])
        ->assertJsonPath('result', 'not_inactive');
    expect($this->ticket->fresh()->sale_method)->toBe('bkash');
});

it('never sells a printed ticket without a phone number', function () {
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash']), 422);
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '12345']), 422, 'INVALID_PHONE');
    expect($this->ticket->fresh()->status->value)->toBe('inactive');
});

it('enforces serial ranges', function () {
    [$other] = $this->staff($this->org, $this->event, 'seller');
    $otherMember = OrganizationMember::query()->where('user_id', $other->id)->first();
    SellerRange::create(['event_id' => $this->event->id, 'organization_member_id' => $otherMember->id, 'serial_from' => $this->ticket->serial, 'serial_to' => $this->ticket->serial]);

    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678']), 403);
    expect($this->ticket->fresh()->status->value)->toBe('inactive');
});

it('rejects amount tampering unless discounts are allowed', function () {
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678', 'amount_paisa' => 100]), 422, 'AMOUNT_NOT_ALLOWED');
    $this->event->forceFill(['settings' => ['allow_seller_discount' => true]])->save();
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678', 'amount_paisa' => 999999]), 422, 'AMOUNT_NOT_ALLOWED');
    $this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678', 'amount_paisa' => 120000])->assertJsonPath('result', 'activated');
});

it('validates the buyer phone and sends the optional SMS', function () {
    $this->event->forceFill(['settings' => ['send_activation_sms' => true]])->save();
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '0123']), 422, 'INVALID_PHONE');
    $this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678'])->assertJsonPath('result', 'activated');
    expect(NotificationOutbox::query()->where('template', 'ticket_activated')->count())->toBe(1);
});

it('never activates online tickets and forbids gate devices from selling', function () {
    $online = $this->onlineTicket($this->event);
    $this->assertError($this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $online->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678']), 422, 'NOT_OFFLINE_TICKET');
    $this->app['auth']->guard('sanctum')->forgetUser();
    [, $gateToken] = $this->staff($this->org, $this->event, 'gate_staff');
    $this->assertError($this->bearer($gateToken)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678']), 403);
});

it('lists my sales for reconciliation', function () {
    $this->bearer($this->token)->postJson('/api/v1/seller/activate', ['ticket_id' => $this->ticket->id, 'sale_method' => 'cash', 'buyer_phone' => '01712345678']);
    $this->bearer($this->token)->getJson('/api/v1/seller/my-sales')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('amount.paisa', 150000);
});
