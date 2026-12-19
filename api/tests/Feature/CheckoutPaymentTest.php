<?php

use App\Models\CommissionRule;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Services\Payments\PaymentService;
use App\Support\OrderAccess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    [$this->org] = $this->organization();
    $this->event = $this->event($this->org, [[150000, 20, 10]]);
    $this->type = $this->event->ticketTypes()->first();
    CommissionRule::create(['scope' => 'global', 'applies_to' => 'online', 'type' => 'percent', 'value' => 500, 'payer' => 'buyer']);
});

function reserve($test, int $qty = 2, string $phone = '01712345678', string $gateway = 'sslcommerz')
{
    return $test->postJson('/api/v1/checkout/reserve', [
        'event_id' => $test->event->id, 'items' => [['ticket_type_id' => $test->type->id, 'quantity' => $qty]],
        'buyer' => ['name' => 'Buyer', 'phone' => $phone, 'email' => 'b@example.com'], 'gateway' => $gateway, 'accept_terms' => true,
    ]);
}

/** Recorded-shape SSLCommerz responses; $override changes the Validation API answer. */
function fakeSsl(array $override = [])
{
    Http::fake([
        '*/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/xyz', 'sessionkey' => 'abc']),
        '*/validationserverAPI.php*' => function ($request) use ($override) {
            $payment = Payment::query()->latest('id')->first();
            $taka = number_format($payment->amount_paisa / 100, 2, '.', '');

            return Http::response(array_merge([
                'status' => 'VALID', 'tran_id' => $payment->tran_id, 'val_id' => $request['val_id'], 'amount' => $taka,
                'store_amount' => number_format($payment->amount_paisa / 100 * 0.975, 2, '.', ''), 'currency' => 'BDT', 'currency_type' => 'BDT',
                'currency_amount' => $taka, 'bank_tran_id' => 'BANK123', 'risk_level' => '0',
            ], $override));
        },
        '*/merchantTransIDvalidationAPI.php*' => Http::response(['APIConnect' => 'DONE', 'status' => 'success', 'refund_ref_id' => 'RF-1']),
    ]);
}

function startPayment($test, $reserveResponse, string $gateway = 'sslcommerz'): Payment
{
    $test->withHeader('X-Order-Token', $reserveResponse->json('data.access_token'))
        ->postJson('/api/v1/checkout/orders/'.$reserveResponse->json('data.code').'/pay', ['gateway' => $gateway])->assertOk();

    return Payment::query()->latest('id')->first();
}

it('quotes with server-side fees and never trusts client totals', function () {
    $this->postJson('/api/v1/checkout/quote', ['event_id' => $this->event->id, 'items' => [['ticket_type_id' => $this->type->id, 'quantity' => 2]], 'total' => 1])
        ->assertOk()->assertJsonPath('data.subtotal_paisa', 300000)->assertJsonPath('data.buyer_fee_paisa', 15000)->assertJsonPath('data.total_paisa', 315000);
});

it('reserves with SKIP LOCKED, issues after SSLCommerz validation, and is idempotent', function () {
    fakeSsl();
    $r = reserve($this)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.total.paisa', 315000);
    $code = $r->json('data.code');
    $access = $r->json('data.access_token');
    expect(Ticket::query()->where('status', 'reserved')->count())->toBe(2);

    $payment = startPayment($this, $r);

    // Success redirect → validated with the API → issued.
    $this->post('/api/v1/checkout/pay/sslcommerz/return/success', ['tran_id' => $payment->tran_id, 'val_id' => 'VAL1', 'status' => 'VALID'])->assertRedirect();
    $order = Order::query()->where('code', $code)->first();
    expect($order->status->value)->toBe('paid')->and((int) $order->gateway_fee_paisa)->toBeGreaterThan(0)
        ->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(2)
        ->and(Ticket::query()->where('order_id', $order->id)->first()->holder_phone_masked)->toBe('017*****678');

    // IPN for the same val_id is a no-op (idempotent).
    $paid = $order->paid_at;
    app(PaymentService::class)->handle($payment->fresh(), ['val_id' => 'VAL1'], 'ipn');
    expect($order->fresh()->paid_at->eq($paid))->toBeTrue();

    // Order + tickets visible to the holder only with the access token.
    $this->withoutHeader('X-Order-Token');
    $this->getJson("/api/v1/checkout/orders/{$code}/tickets")->assertStatus(404);
    $this->withHeader('X-Order-Token', $access)->getJson("/api/v1/checkout/orders/{$code}/tickets")->assertOk()->assertJsonCount(2, 'tickets');
});

it('does not issue on a redirect whose validation fails, or on amount mismatch', function (array $override, string $expected) {
    fakeSsl($override);
    $r = reserve($this);
    $payment = startPayment($this, $r);
    $this->post('/api/v1/checkout/pay/sslcommerz/return/success', ['tran_id' => $payment->tran_id, 'val_id' => 'VALX', 'amount' => '3150.00']);
    $order = Order::query()->where('code', $r->json('data.code'))->first();
    expect($order->status->value)->toBe($expected)
        ->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(0);
})->with([
    'invalid' => [['status' => 'INVALID_TRANSACTION'], 'pending'],
    'amount tampered' => [['amount' => '1.00', 'currency_amount' => '1.00'], 'needs_review'],
    'wrong currency' => [['currency_type' => 'USD', 'currency' => 'USD'], 'needs_review'],
    'risk held' => [['risk_level' => '1'], 'needs_review'],
]);

it('rejects a spoofed IPN without a valid hash', function () {
    fakeSsl();
    $payment = startPayment($this, reserve($this));
    $this->post('/api/v1/webhooks/sslcommerz/ipn', ['tran_id' => $payment->tran_id, 'val_id' => 'X', 'status' => 'VALID', 'verify_sign' => 'bad', 'verify_key' => 'status,tran_id,val_id'])->assertStatus(400);
    expect(Order::query()->first()->status->value)->toBe('pending');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'validationserverAPI'));
});

it('accepts an IPN with a valid hash but still validates via the API', function () {
    fakeSsl();
    $payment = startPayment($this, reserve($this));
    $post = ['tran_id' => $payment->tran_id, 'val_id' => 'IPN1', 'status' => 'VALID', 'amount' => '3150.00', 'verify_key' => 'amount,status,tran_id,val_id'];
    $data = ['amount' => '3150.00', 'status' => 'VALID', 'tran_id' => $payment->tran_id, 'val_id' => 'IPN1', 'store_passwd' => md5('teststore@ssl')];
    ksort($data);
    $post['verify_sign'] = md5(urldecode(http_build_query($data)));
    $this->post('/api/v1/webhooks/sslcommerz/ipn', $post)->assertOk();
    expect(Order::query()->first()->status->value)->toBe('paid');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'validationserverAPI'));
});

it('runs the bKash create → execute → query flow and handles paymentID replay', function () {
    Http::fake([
        '*/token/grant' => Http::response(['id_token' => 'IDT', 'expires_in' => 3600]),
        '*/checkout/create' => Http::response(['paymentID' => 'PAY123', 'bkashURL' => 'https://sandbox.bka.sh/pay']),
        '*/checkout/execute' => Http::response(['transactionStatus' => 'Completed', 'trxID' => 'TRX9']),
        '*/payment/status' => function () {
            $p = Payment::query()->latest('id')->first();

            return Http::response(['transactionStatus' => 'Completed', 'amount' => number_format($p->amount_paisa / 100, 2, '.', ''), 'currency' => 'BDT', 'merchantInvoiceNumber' => $p->tran_id, 'trxID' => 'TRX9']);
        },
    ]);
    $r = reserve($this, 1, '01712345678', 'bkash');
    $this->withHeader('X-Order-Token', $r->json('data.access_token'))->postJson("/api/v1/checkout/orders/{$r->json('data.code')}/pay", ['gateway' => 'bkash'])
        ->assertJsonPath('redirect_url', 'https://sandbox.bka.sh/pay');
    $this->get('/api/v1/checkout/pay/bkash/callback?paymentID=PAY123&status=success')->assertRedirect();
    $this->get('/api/v1/checkout/pay/bkash/callback?paymentID=PAY123&status=success')->assertRedirect();
    expect(Order::query()->first()->status->value)->toBe('paid')
        ->and(Ticket::query()->where('status', 'active')->where('channel', 'online')->count())->toBe(1);
    Http::assertSentCount(4); // grant, create, execute, query — the replayed callback stops at idempotency
});

it('expires unpaid reservations and returns tickets to the pool', function () {
    reserve($this, 3);
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations')->assertSuccessful();
    expect(Order::query()->first()->status->value)->toBe('expired')
        ->and(Ticket::query()->where('status', 'available')->where('channel', 'online')->count())->toBe(10);
});

it('refunds a late payment when the tickets are gone', function () {
    fakeSsl();
    $r = reserve($this, 2);
    $payment = startPayment($this, $r);
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations');
    // Everything sold out meanwhile.
    Ticket::query()->where('channel', 'online')->where('status', 'available')->update(['status' => 'void']);

    app(PaymentService::class)->handle($payment, ['val_id' => 'LATE1'], 'ipn');
    $order = Order::query()->where('code', $r->json('data.code'))->first();
    expect($order->status->value)->toBe('refunded')->and($order->refunds()->count())->toBe(1);
});

it('re-reserves on late payment when tickets are still available', function () {
    fakeSsl();
    $r = reserve($this, 2);
    $payment = startPayment($this, $r);
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations');
    app(PaymentService::class)->handle($payment, ['val_id' => 'LATE2'], 'ipn');
    $order = Order::query()->where('code', $r->json('data.code'))->first();
    expect($order->status->value)->toBe('paid')->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(2);
});

it('limits tickets per phone and per order, and reports sold out', function () {
    reserve($this, 10, '01911111111')->assertCreated();
    $this->assertError(reserve($this, 1, '01911111111'), 422, 'PHONE_LIMIT');
    $this->assertError(reserve($this, 11, '01922222222'), 422, 'QUANTITY_LIMIT');
    $this->assertError(reserve($this, 1, '01933333333'), 409, 'SOLD_OUT');
});

it('cannot pay or read a stranger\'s order with only the code', function () {
    $r = reserve($this);
    $this->assertError($this->postJson("/api/v1/checkout/orders/{$r->json('data.code')}/pay", ['gateway' => 'bkash']), 404);
    $this->assertError($this->withHeader('X-Order-Token', 'wrong')->getJson("/api/v1/checkout/orders/{$r->json('data.code')}"), 404);
});

it('finds my tickets by order code + last 4 phone digits', function () {
    $r = reserve($this);
    $this->postJson('/api/v1/checkout/my-tickets/lookup', ['order_code' => $r->json('data.code'), 'phone_last4' => '0000'])->assertStatus(404);
    $this->postJson('/api/v1/checkout/my-tickets/lookup', ['order_code' => strtolower($r->json('data.code')), 'phone_last4' => '5678'])
        ->assertOk()->assertJsonPath('data.access_token', OrderAccess::token(Order::query()->first()));
});

it('serves buyer PDFs only through valid, unexpired signed URLs', function () {
    fakeSsl();
    $payment = startPayment($this, reserve($this, 1));
    app(PaymentService::class)->handle($payment, ['val_id' => 'PDF1'], 'ipn');
    $order = Order::query()->first();
    $url = URL::temporarySignedRoute('tickets.order-pdf', now()->addDays(7), ['order' => $order->id]);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($url.'x')->assertStatus(403);
    $this->get(route('tickets.order-pdf', ['order' => $order->id]))->assertStatus(403);
    $this->travel(8)->days();
    $this->get($url)->assertStatus(403);
});

it('issues free tickets at once, without a gateway or any fee, and still limits tickets per phone', function () {
    $free = $this->event($this->org, [[0, 10, 10]]);
    $type = $free->ticketTypes()->first();
    $body = fn (int $qty, string $phone) => [
        'event_id' => $free->id, 'items' => [['ticket_type_id' => $type->id, 'quantity' => $qty]],
        'buyer' => ['name' => 'Guest', 'phone' => $phone], 'accept_terms' => true,
    ];
    $r = $this->postJson('/api/v1/checkout/reserve', $body(2, '01712345600'))->assertCreated()->assertJsonPath('data.status', 'paid');
    $order = Order::query()->where('code', $r->json('data.code'))->firstOrFail();
    expect($order->total_paisa)->toBe(0)->and($order->buyer_fee_paisa)->toBe(0)
        ->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(2);

    // The per-phone cap still applies to free tickets.
    config(['ticketkatun.max_tickets_per_phone_per_event' => 3]);
    $this->postJson('/api/v1/checkout/reserve', $body(2, '01712345600'))->assertStatus(422)->assertJsonPath('error.code', 'PHONE_LIMIT');

    // A paid ticket still needs a payment method.
    $this->postJson('/api/v1/checkout/reserve', array_merge($body(1, '01712345601'), ['event_id' => $this->event->id, 'items' => [['ticket_type_id' => $this->type->id, 'quantity' => 1]]]))
        ->assertStatus(422)->assertJsonPath('error.code', 'GATEWAY_REQUIRED');
});
