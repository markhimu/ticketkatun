<?php

use App\Exceptions\ApiException;
use App\Models\CommissionRule;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\RefundService;
use App\Services\SettlementService;

it('produces a settlement and an offline fee invoice after the hold period', function () {
    [$org] = $this->organization();
    $event = $this->event($org, [[100000, 10, 5]]);
    CommissionRule::create(['scope' => 'global', 'applies_to' => 'offline', 'type' => 'flat_per_ticket', 'value' => 1000, 'payer' => 'organizer', 'basis' => 'activated']);
    $this->setStatus($this->offlineTicket($event, 0), 'active', ['activated_at' => now()]);
    $this->setStatus($this->offlineTicket($event, 1), 'used', ['activated_at' => now()]);
    Order::query()->create([
        'code' => 'TK-AAAAAA', 'event_id' => $event->id, 'buyer_name' => 'B', 'buyer_phone' => '01712345678', 'buyer_phone_hash' => 'h', 'buyer_phone_masked' => '017****5678',
        'status' => 'paid', 'subtotal_paisa' => 200000, 'buyer_fee_paisa' => 10000, 'total_paisa' => 210000, 'platform_fee_paisa' => 10000,
        'gateway_fee_paisa' => 5000, 'organizer_net_paisa' => 195000, 'paid_at' => now(),
    ]);

    $svc = app(SettlementService::class);
    expect(fn () => $svc->generate($event))->toThrow(ApiException::class);
    $this->travel(20)->days();
    $s = $svc->generate($event->fresh());
    expect($s->gross_online_paisa)->toBe(200000)->and($s->offline_fee_invoiced_paisa)->toBe(2000)
        ->and($s->net_payable_paisa)->toBe(195000 - 2000)
        ->and(Invoice::query()->where('event_id', $event->id)->value('amount_paisa'))->toBe(2000);

    $finance = $this->admin('manager');
    $this->panel($finance)->postJson("/api/v1/admin/settlements/{$s->id}/paid", ['reference' => 'X'])->assertStatus(422);
    $this->postJson("/api/v1/admin/settlements/{$s->id}/approve")->assertOk();
    $this->postJson("/api/v1/admin/settlements/{$s->id}/paid", ['reference' => 'BRAC-TRX-1'])->assertOk()->assertJsonPath('data.status', 'paid');
});

it('refunds part of a discounted order at the price really paid, never twice and never above the order total', function () {
    [$org, $owner] = $this->organization();
    $event = $this->event($org, [[150000, 10, 5]]);
    $order = Order::query()->create([
        'code' => 'RFND23', 'event_id' => $event->id, 'buyer_name' => 'B', 'buyer_phone' => '01712345678', 'buyer_phone_hash' => 'h', 'buyer_phone_masked' => '017*****678',
        'status' => 'paid', 'subtotal_paisa' => 300000, 'discount_paisa' => 30000, 'buyer_fee_paisa' => 10000, 'total_paisa' => 280000,
        'platform_fee_paisa' => 10000, 'gateway_fee_paisa' => 5000, 'organizer_net_paisa' => 265000, 'paid_at' => now(),
    ]);
    $tickets = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('channel', 'online')->orderBy('serial')->take(2)->get();
    foreach ($tickets as $t) {
        $this->setStatus($t, 'active', ['order_id' => $order->id, 'sale_amount_paisa' => 150000, 'sold_at' => now()]);
    }
    $svc = app(RefundService::class);
    // One of two tickets: 1,500 less its share of the 300 discount = 1,350.
    expect($svc->request($order, [$tickets[0]->id], 'Cannot attend', $owner)->amount_paisa)->toBe(135000);
    expect(fn () => $svc->request($order, [$tickets[0]->id], 'Asked again', $owner))->toThrow(ApiException::class);
    // The rest: capped by what is left of the 2,800 total.
    $second = $svc->request($order->fresh(), [], 'Whole order now', $owner);
    expect($second->amount_paisa)->toBe(135000)
        ->and((int) $order->refunds()->sum('amount_paisa'))->toBeLessThanOrEqual(280000);
});
