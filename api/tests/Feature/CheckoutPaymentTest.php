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

function reserve($test, int $qty = 2, string $phone = '01712345678', string $gateway = 'bkash')
{
    return $test->postJson('/api/v1/checkout/reserve', [
        'event_id' => $test->event->id, 'items' => [['ticket_type_id' => $test->type->id, 'quantity' => $qty]],
        'buyer' => ['name' => 'Buyer', 'phone' => $phone, 'email' => 'b@example.com'], 'gateway' => $gateway, 'accept_terms' => true,
    ]);
}

/**
 * Recorded-shape bKash Checkout (v1.2.0-beta) answers. $query changes what bKash reports for the payment
 * (Execute and Query); $execute replaces the Execute answer entirely (e.g. an error).
 */
function fakeBkash(array $query = [], array $create = [], ?array $execute = null)
{
    $state = function (string $paymentId) use ($query) {
        $p = Payment::query()->where('val_id', $paymentId)->first();

        return array_merge([
            'paymentID' => $paymentId, 'transactionStatus' => 'Completed', 'trxID' => 'TRX9',
            'amount' => number_format(($p?->amount_paisa ?? 0) / 100, 2, '.', ''), 'currency' => 'BDT',
            'intent' => 'sale', 'merchantInvoiceNumber' => $p?->tran_id,
        ], $query);
    };
    Http::fake([
        '*/checkout/token/grant' => Http::response(['token_type' => 'Bearer', 'id_token' => 'IDT', 'refresh_token' => 'RT', 'expires_in' => 3600]),
        '*/checkout/payment/create' => function () use ($create) {
            $p = Payment::query()->latest('id')->first();

            return Http::response(array_merge([
                'paymentID' => 'CH0011PAY'.$p->id.'T'.$p->tran_id[-1], 'createTime' => '2026-12-20T18:00:00:000 GMT+0600', 'orgName' => 'Test',
                'transactionStatus' => 'Initiated', 'amount' => number_format($p->amount_paisa / 100, 2, '.', ''), 'currency' => 'BDT',
                'intent' => 'sale', 'merchantInvoiceNumber' => $p->tran_id,
            ], $create));
        },
        '*/checkout/payment/execute/*' => fn ($request) => Http::response($execute ?? $state(basename($request->url()))),
        '*/checkout/payment/query/*' => fn ($request) => Http::response($state(basename($request->url()))),
        '*/checkout/payment/refund' => Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RF-1', 'originalTrxID' => 'TRX9']),
    ]);
}

/** Starts payment for a reserved order; returns the Payment and the signed bKash page URL. */
function startPayment($test, $reserveResponse): array
{
    $url = $test->withHeader('X-Order-Token', $reserveResponse->json('data.access_token'))
        ->postJson('/api/v1/checkout/orders/'.$reserveResponse->json('data.code').'/pay', ['gateway' => 'bkash'])->assertOk()->json('redirect_url');

    return [Payment::query()->latest('id')->first(), $url];
}

function bkashUrl(Payment $payment, string $action, int $minutes = 15): string
{
    return URL::temporarySignedRoute('checkout.bkash.'.$action, now()->addMinutes($minutes), ['payment' => $payment->id]);
}

/** Create (as checkout.js does) then execute; returns the execute response. */
function payWithBkash($test, Payment $payment)
{
    $id = $test->postJson(bkashUrl($payment, 'create'))->assertOk()->json('paymentID');

    return $test->postJson(bkashUrl($payment, 'execute'), ['paymentID' => $id]);
}

it('quotes with server-side fees and never trusts client totals', function () {
    $this->postJson('/api/v1/checkout/quote', ['event_id' => $this->event->id, 'items' => [['ticket_type_id' => $this->type->id, 'quantity' => 2]], 'total' => 1])
        ->assertOk()->assertJsonPath('data.subtotal_paisa', 300000)->assertJsonPath('data.buyer_fee_paisa', 15000)->assertJsonPath('data.total_paisa', 315000);
});

it('reserves with SKIP LOCKED, issues after bKash execute + query, and is idempotent', function () {
    fakeBkash();
    $r = reserve($this)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.total.paisa', 315000);
    $code = $r->json('data.code');
    $access = $r->json('data.access_token');
    expect(Ticket::query()->where('status', 'reserved')->count())->toBe(2);

    [$payment, $pageUrl] = startPayment($this, $r);
    expect($pageUrl)->toContain('/api/v1/checkout/pay/bkash/'.$payment->id)->toContain('signature=');

    // Our payment page: loads bKash's script under a nonce-based CSP.
    $page = $this->get($pageUrl)->assertOk()->assertSee($code)->assertSee('bKash-checkout-sandbox.js', false);
    expect($page->headers->get('Content-Security-Policy'))->toContain("script-src 'nonce-")->toContain("frame-ancestors 'none'");

    // checkout.js createRequest → our server → bKash, with the order total (not anything the browser sends).
    $created = $this->postJson(bkashUrl($payment, 'create'), ['amount' => '1.00'])->assertOk()->assertJsonPath('amount', '3150.00');
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/checkout/payment/create') && $req['amount'] === '3150.00' && $req['merchantInvoiceNumber'] === $payment->tran_id);

    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => $created->json('paymentID')])
        ->assertOk()->assertJsonPath('paid', true)->assertJsonPath('status', 'paid');
    $order = Order::query()->where('code', $code)->first();
    expect($order->status->value)->toBe('paid')->and((int) $order->gateway_fee_paisa)->toBeGreaterThan(0)
        ->and($payment->fresh()->gateway_txn_id)->toBe('TRX9')
        ->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(2)
        ->and(Ticket::query()->where('order_id', $order->id)->first()->holder_phone_masked)->toBe('017*****678');

    // A replayed execute is a no-op: bKash is not called again and nothing is issued twice.
    $paid = $order->paid_at;
    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => $created->json('paymentID')])->assertOk()->assertJsonPath('paid', true);
    expect($order->fresh()->paid_at->eq($paid))->toBeTrue();
    Http::assertSentCount(3); // grant, create, execute (Completed, so no query needed)

    // Order + tickets visible to the holder only with the access token.
    $this->withoutHeader('X-Order-Token');
    $this->getJson("/api/v1/checkout/orders/{$code}/tickets")->assertStatus(404);
    $this->withHeader('X-Order-Token', $access)->getJson("/api/v1/checkout/orders/{$code}/tickets")->assertOk()->assertJsonCount(2, 'tickets');
});

it('does not issue when bKash does not confirm, or the amount, currency or invoice differ', function (array $query, string $expected) {
    fakeBkash($query);
    $r = reserve($this);
    [$payment] = startPayment($this, $r);
    payWithBkash($this, $payment)->assertOk()->assertJsonPath('paid', false);
    $order = Order::query()->where('code', $r->json('data.code'))->first();
    expect($order->status->value)->toBe($expected)
        ->and(Ticket::query()->where('order_id', $order->id)->where('status', 'active')->count())->toBe(0);
})->with([
    'not completed' => [['transactionStatus' => 'Initiated'], 'pending'],
    'amount tampered' => [['amount' => '1.00'], 'needs_review'],
    'wrong currency' => [['currency' => 'USD'], 'needs_review'],
    'other invoice' => [['merchantInvoiceNumber' => 'TK-OTHER-1'], 'needs_review'],
]);

it('falls back to Query Payment when Execute does not answer Completed', function () {
    fakeBkash([], [], ['errorCode' => '2056', 'errorMessage' => 'Invalid Payment State']);
    [$payment] = startPayment($this, reserve($this));
    payWithBkash($this, $payment)->assertOk()->assertJsonPath('paid', true);
    Http::assertSent(fn ($req) => str_contains($req->url(), '/checkout/payment/query/') && $req->hasHeader('Content-Type', 'application/json'));
});

it('lets a payment that bKash confirmed late be checked again and issued once', function () {
    $confirmed = false;
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'IDT']),
        '*/checkout/payment/create' => fn () => Http::response(['paymentID' => 'CH0011LATE01', 'amount' => '3150.00', 'merchantInvoiceNumber' => Payment::query()->latest('id')->value('tran_id')]),
        '*/checkout/payment/execute/*' => Http::response(['errorCode' => '9999', 'errorMessage' => 'System is undergoing maintenance']),
        '*/checkout/payment/query/*' => function () use (&$confirmed) {
            return $confirmed
                ? Http::response(['paymentID' => 'CH0011LATE01', 'transactionStatus' => 'Completed', 'trxID' => 'TRXL', 'amount' => '3150.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => Payment::query()->latest('id')->value('tran_id')])
                : Http::response(['errorCode' => '2033', 'errorMessage' => 'Transaction Not Found']);
        },
    ]);
    [$payment] = startPayment($this, reserve($this));
    payWithBkash($this, $payment)->assertJsonPath('paid', false);
    expect(Order::query()->first()->status->value)->toBe('pending');

    $confirmed = true;
    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => 'CH0011LATE01'])->assertJsonPath('paid', true);
    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => 'CH0011LATE01'])->assertJsonPath('paid', true);
    expect(Ticket::query()->where('status', 'active')->where('channel', 'online')->count())->toBe(2)
        ->and(Payment::query()->first()->gateway_txn_id)->toBe('TRXL');
});

it('accepts bKash payment calls only through valid, unexpired signed links', function () {
    fakeBkash();
    [$payment, $pageUrl] = startPayment($this, reserve($this));

    $this->get('/api/v1/checkout/pay/bkash/'.$payment->id)->assertStatus(403);
    $this->get($pageUrl.'x')->assertStatus(403);
    $this->postJson('/api/v1/checkout/pay/bkash/'.$payment->id.'/create')->assertStatus(403);
    $this->postJson(bkashUrl($payment, 'create').'0')->assertStatus(403);
    $this->postJson(bkashUrl($payment, 'execute', -1), ['paymentID' => 'CH0011ABCDEFGH'])->assertStatus(403);
    // A link for one payment cannot be used for another buyer's payment.
    [$stranger] = startPayment($this, reserve($this, 1, '01812345678'));
    $other = str_replace('/bkash/'.$payment->id.'/', '/bkash/'.$stranger->id.'/', bkashUrl($payment, 'create'));
    $this->postJson($other)->assertStatus(403);

    expect(Order::query()->where('status', 'pending')->count())->toBe(2);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/checkout/payment/'));
});

it('ignores a paymentID that this payment did not create', function () {
    fakeBkash();
    [$payment] = startPayment($this, reserve($this));
    $this->postJson(bkashUrl($payment, 'create'))->assertOk();
    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => 'CH0011SOMEONEELSE'])->assertOk()->assertJsonPath('paid', false);
    $this->postJson(bkashUrl($payment, 'execute'), ['paymentID' => '../../token/grant'])->assertStatus(422);
    expect(Order::query()->first()->status->value)->toBe('pending');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/checkout/payment/execute/'));
});

it('refuses to create a bKash payment for an old attempt or after the hold ends', function () {
    fakeBkash();
    $r = reserve($this);
    [$first] = startPayment($this, $r);
    [$second] = startPayment($this, $r);
    $this->assertError($this->postJson(bkashUrl($first, 'create')), 409, 'ORDER_NOT_PAYABLE');
    $this->postJson(bkashUrl($second, 'create'))->assertOk();

    $this->travel(11)->minutes();
    $this->assertError($this->postJson(bkashUrl($second, 'create')), 409, 'ORDER_NOT_PAYABLE');
});

it('rejects a create answer from bKash that does not match the order', function () {
    fakeBkash([], ['amount' => '1.00']);
    [$payment] = startPayment($this, reserve($this));
    $this->assertError($this->postJson(bkashUrl($payment, 'create')), 502, 'GATEWAY_UNAVAILABLE');
    expect($payment->fresh()->val_id)->toBeNull();
});

it('keeps the hold after a failed attempt so the buyer can retry, and releases it on cancel', function () {
    fakeBkash(['transactionStatus' => 'Failed']);
    $r = reserve($this);
    [$payment] = startPayment($this, $r);
    payWithBkash($this, $payment)->assertJsonPath('paid', false);
    expect(Order::query()->first()->status->value)->toBe('pending')
        ->and(Ticket::query()->where('status', 'reserved')->count())->toBe(2);

    // Retry on the same page creates a new bKash payment.
    $this->postJson(bkashUrl($payment, 'create'))->assertOk();

    $this->post(bkashUrl($payment, 'cancel'))->assertRedirect();
    expect(Order::query()->first()->status->value)->toBe('cancelled')
        ->and(Ticket::query()->where('status', 'reserved')->count())->toBe(0);
});

it('reports bKash as unavailable when its credentials are rejected', function () {
    Http::fake(['*/checkout/token/grant' => Http::response(['statusCode' => '9999', 'statusMessage' => 'Invalid or unrecognized access credentials'])]);
    $r = reserve($this);
    $this->assertError($this->withHeader('X-Order-Token', $r->json('data.access_token'))
        ->postJson('/api/v1/checkout/orders/'.$r->json('data.code').'/pay', ['gateway' => 'bkash']), 502, 'GATEWAY_UNAVAILABLE');
});

it('renews an expired bKash token once', function () {
    $grants = 0;
    Http::fake([
        '*/checkout/token/grant' => function () use (&$grants) {
            $grants++;

            return Http::response(['id_token' => 'IDT'.$grants]);
        },
        '*/checkout/payment/create' => fn ($req) => $req->header('Authorization')[0] === 'IDT1'
            ? Http::response(['message' => 'The incoming token has expired'], 401)
            : Http::response(['paymentID' => 'CH0011RENEWED', 'amount' => '3150.00', 'merchantInvoiceNumber' => Payment::query()->latest('id')->value('tran_id')]),
    ]);
    [$payment] = startPayment($this, reserve($this));
    $this->postJson(bkashUrl($payment, 'create'))->assertOk()->assertJsonPath('paymentID', 'CH0011RENEWED');
    expect($grants)->toBe(2);
});

it('no longer offers SSLCommerz', function () {
    reserve($this, 1, '01712345678', 'sslcommerz')->assertStatus(422);
    $this->post('/api/v1/webhooks/sslcommerz/ipn', ['tran_id' => 'x'])->assertNotFound();
});

it('expires unpaid reservations and returns tickets to the pool', function () {
    reserve($this, 3);
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations')->assertSuccessful();
    expect(Order::query()->first()->status->value)->toBe('expired')
        ->and(Ticket::query()->where('status', 'available')->where('channel', 'online')->count())->toBe(10);
});

it('refunds a late payment when the tickets are gone', function () {
    fakeBkash();
    $r = reserve($this, 2);
    [$payment] = startPayment($this, $r);
    $paymentId = $this->postJson(bkashUrl($payment, 'create'))->json('paymentID');
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations');
    // Everything sold out meanwhile.
    Ticket::query()->where('channel', 'online')->where('status', 'available')->update(['status' => 'void']);

    // The buyer finished in the bKash popup after the hold ended.
    app(PaymentService::class)->handle($payment->fresh(), ['paymentID' => $paymentId], 'bkash_execute');
    $order = Order::query()->where('code', $r->json('data.code'))->first();
    expect($order->status->value)->toBe('refunded')->and($order->refunds()->first()->gateway_refund_ref)->toBe('RF-1');
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/checkout/payment/refund') && $req['trxID'] === 'TRX9' && $req['amount'] === '3150.00');
});

it('re-reserves on late payment when tickets are still available', function () {
    fakeBkash();
    $r = reserve($this, 2);
    [$payment] = startPayment($this, $r);
    $paymentId = $this->postJson(bkashUrl($payment, 'create'))->json('paymentID');
    $this->travel(11)->minutes();
    $this->artisan('tk:expire-reservations');
    app(PaymentService::class)->handle($payment->fresh(), ['paymentID' => $paymentId], 'bkash_execute');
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
    fakeBkash();
    [$payment] = startPayment($this, reserve($this, 1));
    payWithBkash($this, $payment)->assertJsonPath('paid', true);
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
