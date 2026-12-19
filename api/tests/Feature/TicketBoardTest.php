<?php

use App\Models\AuditLog;
use App\Models\Ticket;

beforeEach(function () {
    [$this->org, $this->owner] = $this->organization();
    $this->event = $this->event($this->org, [[150000, 20, 10]]);
    $this->ticket = $this->offlineTicket($this->event);
    [$this->seller] = $this->staff($this->org, $this->event, 'seller');
});

it('numbers every event from 1001', function () {
    expect(Ticket::query()->withoutGlobalScopes()->where('event_id', $this->event->id)->min('serial'))->toBe(1001);
});

it('lists tickets one by one per channel and finds them by number, order code or phone', function () {
    $this->panel($this->owner)->getJson("/api/v1/organizer/events/{$this->event->id}/board?channel=offline")
        ->assertOk()->assertJsonPath('meta.per_page', 200)->assertJsonPath('meta.total', 10)->assertJsonPath('tabs.online', 10);
    $this->getJson("/api/v1/organizer/events/{$this->event->id}/board?channel=offline&q={$this->ticket->serial}")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->ticket->id);
});

it('issues a printed ticket only with payment status, a note and a phone', function () {
    $url = "/api/v1/organizer/events/{$this->event->id}/board/{$this->ticket->id}/issue";
    $this->panel($this->owner)->postJson($url, ['payment_status' => 'paid', 'note' => 'Paid cash at office'])->assertStatus(422);
    $this->postJson($url, ['payment_status' => 'paid', 'customer_phone' => '01712345678'])->assertStatus(422);
    $this->postJson($url, ['payment_status' => 'paid', 'note' => 'Paid at office', 'seller_phone' => '01999999999'])->assertStatus(422)->assertJsonPath('error.code', 'SELLER_NOT_FOUND');

    $this->postJson($url, ['payment_status' => 'paid', 'note' => 'Paid cash at office', 'customer_name' => 'Rafi', 'seller_phone' => $this->seller->phone])
        ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.seller', $this->seller->name);
    $t = $this->ticket->fresh();
    // No customer phone: the ticket is tied to the sales person's number.
    expect($t->sold_by_user_id)->toBe($this->seller->id)->and($t->holder_phone)->toBe(substr($this->seller->phone, 3))
        ->and($t->payment_status)->toBe('paid')->and($t->issue_note)->toBe('Paid cash at office')->and($t->activated_by)->toBe($this->owner->id);
    // Cannot be issued twice.
    $this->postJson($url, ['payment_status' => 'paid', 'note' => 'Again please', 'customer_phone' => '01712345678'])->assertStatus(422);
    expect(AuditLog::query()->where('action', 'ticket.issue')->count())->toBe(1);
});

it('suspends and restores a ticket, and the gate rejects it while suspended', function () {
    $active = $this->setStatus($this->offlineTicket($this->event, 1), 'active', ['holder_phone' => encrypt('01712345678', false), 'holder_phone_hash' => 'x', 'holder_phone_masked' => '017*****678']);
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/board/{$active->id}/suspend", ['reason' => 'Reported stolen'])
        ->assertOk()->assertJsonPath('data.status', 'suspended');

    $gate = $this->gate($this->event);
    [, $gateToken] = $this->staff($this->org, $this->event, 'gate_staff');
    $this->bearer($gateToken)->postJson('/api/v1/gate/scan', ['token' => $this->tokenFor($active), 'gate_id' => $gate->id])
        ->assertOk()->assertJsonPath('result', 'suspended')->assertJsonPath('suspend_reason', 'Reported stolen');

    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/board/{$active->id}/unsuspend")->assertOk()->assertJsonPath('data.status', 'active');
    $this->bearer($gateToken)->postJson('/api/v1/gate/scan', ['token' => $this->tokenFor($active), 'gate_id' => $gate->id])->assertJsonPath('result', 'valid_pending');
});

it('shows the watch note at the gate and checks the 5 hidden digits on the server only', function () {
    $active = $this->setStatus($this->offlineTicket($this->event, 2), 'active', [
        'holder_phone' => encrypt('01712345678', false), 'holder_phone_hash' => 'x', 'holder_phone_masked' => '017*****678',
    ]);
    $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/board/{$active->id}/watch", ['note' => 'Check ID card'])->assertOk();

    $gate = $this->gate($this->event);
    [, $gateToken] = $this->staff($this->org, $this->event, 'gate_staff');
    $r = $this->bearer($gateToken)->postJson('/api/v1/gate/scan', ['token' => $this->tokenFor($active), 'gate_id' => $gate->id])
        ->assertJsonPath('watch', 'Check ID card')->assertJsonPath('ticket.holder_phone_masked', '017*****678');
    expect(json_encode($r->json()))->not->toContain('01712345678')->not->toContain('12345');
    $proof = $r->json('phone_check');

    $this->bearer($gateToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => $proof, 'digits' => '12345'])->assertOk()->assertJsonPath('match', true);
    $this->bearer($gateToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => $proof, 'digits' => '11111'])->assertOk()->assertJsonPath('match', false);
    // A forged proof, or a proof used by another device, is refused.
    $this->bearer($gateToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => 'forged', 'digits' => '12345'])->assertStatus(422);
    [, $otherToken] = $this->staff($this->org, $this->event, 'gate_staff');
    $this->bearer($otherToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => $proof, 'digits' => '12345'])->assertStatus(422);
    // Brute force stops after 5 tries.
    for ($i = 0; $i < 4; $i++) {
        $this->bearer($gateToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => $proof, 'digits' => '0000'.$i]);
    }
    $this->bearer($gateToken)->postJson('/api/v1/gate/phone-check', ['phone_check' => $proof, 'digits' => '12345'])->assertStatus(429);
});

it('lets admins and managers use the board for any organizer, but not other organizers', function () {
    $this->panel($this->admin('manager'), $this->org->id)->getJson("/api/v1/organizer/events/{$this->event->id}/board?channel=online")->assertOk();
    [, $otherOwner] = $this->organization();
    $this->panel($otherOwner)->getJson("/api/v1/organizer/events/{$this->event->id}/board?channel=online")->assertStatus(404);
    $this->panel($otherOwner, $this->org->id)->getJson("/api/v1/organizer/events/{$this->event->id}/board?channel=online")->assertStatus(403);
});

it('gives a signed PDF link only for printable tickets of the event', function () {
    $r = $this->panel($this->owner)->postJson("/api/v1/organizer/events/{$this->event->id}/board-pdf", ['ticket_ids' => [$this->ticket->id]])->assertOk();
    $this->get($r->json('url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(str_replace('ids=', 'ids=X', $r->json('url')))->assertStatus(403);
});
