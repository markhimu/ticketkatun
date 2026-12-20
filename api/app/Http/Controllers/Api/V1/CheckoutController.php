<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MyTicketsLookupRequest;
use App\Http\Requests\QuoteRequest;
use App\Http\Requests\ReserveRequest;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\QueueTicket;
use App\Models\Ticket;
use App\Services\Payments\Amount;
use App\Services\Payments\GatewayVerification;
use App\Services\Payments\PaymentService;
use App\Services\Payments\BkashGateway;
use App\Services\QrRenderer;
use App\Services\QuoteService;
use App\Services\ReservationService;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use App\Support\Integrations;
use App\Support\Money;
use App\Support\OrderAccess;
use App\Support\OrderCode;
use App\Support\Phone;
use App\Support\TicketToken;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly ReservationService $reservations,
        private readonly PaymentService $payments,
    ) {}

    private function event(string $id): Event
    {
        return Event::query()->publiclyListed()->whereKey($id)->firstOrFail();
    }

    public function quote(QuoteRequest $request): JsonResponse
    {
        $event = $this->event($request->input('event_id'));

        return response()->json(['data' => $this->quotes->quote($event, $request->input('items'), $request->input('promo_code'))]);
    }

    public function reserve(ReserveRequest $request): JsonResponse
    {
        Turnstile::assert($request->input('turnstile_token'), $request->ip());
        $event = $this->event($request->input('event_id'));
        $this->assertQueueAdmitted($event, $request);

        $order = $this->reservations->reserve($event, $request->input('items'), $request->input('buyer'), $request->input('promo_code'),
            $request->input('gateway') ?: 'complimentary', [
                'ip' => $request->ip(), 'user_agent' => (string) $request->userAgent(),
                'locale' => $request->input('locale', 'en'), 'customer_id' => self::signedInCustomer($request)?->id,
            ]);

        if ((int) $order->total_paisa === 0) {
            // Free tickets: nothing to pay, issue at once (phone limit and Turnstile still applied above).
            $order = $this->issueFree($order);
        } elseif (! $request->filled('gateway') || ! in_array($request->input('gateway'), Integrations::enabledGateways(), true)) {
            $this->reservations->cancel($order);
            throw new ApiException('GATEWAY_REQUIRED', 'Choose how to pay.', 422);
        }

        return response()->json(['data' => $this->presentOrder($order) + ['access_token' => OrderAccess::token($order)]], 201);
    }

    private function issueFree(Order $order): Order
    {
        $payment = Payment::create([
            'order_id' => $order->id, 'gateway' => 'complimentary', 'tran_id' => 'FREE-'.Str::upper(Str::random(12)),
            'amount_paisa' => 0, 'status' => 'initiated',
        ]);
        $order = $this->payments->issue($order, $payment, new GatewayVerification(true, $payment->tran_id, 0, 'BDT', gatewayFeePaisa: 0));
        $payment->forceFill(['status' => $order->status === OrderStatus::Paid ? 'validated' : 'failed', 'validated_at' => now()])->save();

        return $order;
    }

    /** §20.7 optional virtual queue: when enabled, reserve needs an admitted queue token. */
    private function assertQueueAdmitted(Event $event, Request $request): void
    {
        if (! $event->queue_enabled) {
            return;
        }
        $token = (string) $request->header('X-Queue-Token', '');
        $row = $token ? QueueTicket::query()->where('event_id', $event->id)->where('token_hash', hash('sha256', $token))->first() : null;
        if (! $row || ! $row->admitted_at || ($row->expires_at && $row->expires_at->isPast())) {
            throw new ApiException('QUEUE_REQUIRED', 'Please wait for your turn in the queue.', 409);
        }
    }

    public function joinQueue(string $eventId): JsonResponse
    {
        $event = $this->event($eventId);
        $token = Str::random(40);
        $row = QueueTicket::create(['event_id' => $event->id, 'token_hash' => hash('sha256', $token)]);

        return response()->json(['token' => $token, 'position' => $this->queuePosition($row)]);
    }

    public function queueStatus(Request $request, string $eventId): JsonResponse
    {
        $row = QueueTicket::query()->where('event_id', $eventId)->where('token_hash', hash('sha256', (string) $request->header('X-Queue-Token')))->firstOrFail();
        // Admit 50 per minute in arrival order.
        if (! $row->admitted_at) {
            $admittedLastMinute = QueueTicket::query()->where('event_id', $eventId)->where('admitted_at', '>=', now()->subMinute())->count();
            $ahead = QueueTicket::query()->where('event_id', $eventId)->whereNull('admitted_at')->where('id', '<', $row->id)->count();
            if ($ahead === 0 && $admittedLastMinute < 50) {
                $row->forceFill(['admitted_at' => now(), 'expires_at' => now()->addMinutes(15)])->save();
            }
        }

        return response()->json(['admitted' => (bool) $row->admitted_at, 'position' => $this->queuePosition($row)]);
    }

    private function queuePosition(QueueTicket $row): int
    {
        return $row->admitted_at ? 0 : QueueTicket::query()->where('event_id', $row->event_id)->whereNull('admitted_at')->where('id', '<', $row->id)->count() + 1;
    }

    /** The signed-in customer, if any (admin and organizer sessions never own orders). */
    private static function signedInCustomer(Request $request): ?Customer
    {
        $a = $request->user('sanctum');

        return $a instanceof Customer ? $a : null;
    }

    private function findOrder(Request $request, string $code): Order
    {
        $order = Order::query()->where('code', OrderCode::normalize($code))->firstOrFail();
        $owner = self::signedInCustomer($request) !== null && $order->customer_id === self::signedInCustomer($request)->id;
        if (! $owner && ! OrderAccess::check($order, $request->header('X-Order-Token') ?? $request->input('access_token'))) {
            throw ApiException::notFound();
        }

        return $order;
    }

    public function pay(Request $request, string $code): JsonResponse
    {
        $request->validate(['gateway' => ['required', 'in:bkash']]);
        // Only gateways switched on in Admin → Settings → Integrations.
        if (! in_array($request->input('gateway'), Integrations::enabledGateways(), true)) {
            throw new ApiException('GATEWAY_DISABLED', 'This payment method is not available.', 422);
        }
        $order = $this->findOrder($request, $code);

        return response()->json(['redirect_url' => $this->payments->start($order, $request->input('gateway'))]);
    }

    public function status(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->presentOrder($this->findOrder($request, $code))]);
    }

    public function cancel(Request $request, string $code): JsonResponse
    {
        $order = $this->findOrder($request, $code);
        $this->reservations->cancel($order);

        return response()->json(['data' => $this->presentOrder($order->refresh())]);
    }

    public function tickets(Request $request, string $code, TicketPresenter $presenter, TicketToken $tokens): JsonResponse
    {
        $order = $this->findOrder($request, $code);
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded], true)) {
            return response()->json(['data' => $this->presentOrder($order), 'tickets' => []]);
        }
        $tickets = Ticket::query()->where('order_id', $order->id)->with(['ticketType', 'usedGate'])->orderBy('serial')->get();
        $total = $presenter->totalFor($order->event_id);

        return response()->json([
            'data' => $this->presentOrder($order),
            'pdf_url' => URL::temporarySignedRoute('tickets.order-pdf', now()->addDays(7), ['order' => $order->id]),
            'tickets' => $tickets->map(fn (Ticket $t) => [
                'id' => $t->id,
                'serial_label' => $t->serialLabel($total),
                'ticket_type' => ['name_bn' => $t->ticketType->name_bn, 'name_en' => $t->ticketType->name_en],
                'status' => $t->status->value,
                'used_at' => $t->used_at?->toIso8601String(),
                // The holder's own QR. Shown only to the order holder.
                'qr_url' => in_array($t->status->value, ['active', 'used'], true) ? $tokens->url($t) : null,
                'manual_code' => in_array($t->status->value, ['active'], true) ? $presenter->manualCode($t) : null,
            ]),
        ]);
    }

    /** The holder's QR as SVG for the HTML ticket page (no QR library needed in the browser). */
    public function ticketQr(Request $request, string $code, string $ticketId, TicketToken $tokens, QrRenderer $qr): Response
    {
        $order = $this->findOrder($request, $code);
        $ticket = Ticket::query()->where('order_id', $order->id)->whereIn('status', ['active', 'used'])->findOrFail($ticketId);

        return response($qr->svg($tokens->url($ticket)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store, private']);
    }

    public function lookup(MyTicketsLookupRequest $request): JsonResponse
    {
        Turnstile::assert($request->input('turnstile_token'), $request->ip());
        $order = Order::query()->where('code', OrderCode::normalize($request->input('order_code')))->first();
        $ok = $order && substr((string) Phone::local($order->buyer_phone), -4) === $request->input('phone_last4');
        if (! $ok) {
            throw new ApiException('ORDER_NOT_FOUND', 'No order matches this code and phone number.', 404);
        }

        return response()->json(['data' => $this->presentOrder($order) + ['access_token' => OrderAccess::token($order)]]);
    }

    public function orderPdf(Request $request, string $order, TicketPdfRenderer $renderer): Response
    {
        $o = Order::query()->findOrFail($order);
        if (! in_array($o->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
            abort(404);
        }

        return response($renderer->renderOrder($o), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="TicketKatun-'.$o->code.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function presentOrder(Order $order): array
    {
        $order->loadMissing(['event', 'items.ticketType']);

        return [
            'code' => $order->code,
            'status' => $order->status->value,
            'event' => ['id' => $order->event_id, 'slug' => $order->event->slug, 'title_bn' => $order->event->title_bn, 'title_en' => $order->event->title_en, 'starts_at' => $order->event->starts_at->toIso8601String()],
            'buyer_name' => $order->buyer_name,
            'buyer_phone_masked' => $order->buyer_phone_masked,
            'items' => $order->items->map(fn ($i) => ['ticket_type_id' => $i->ticket_type_id, 'name_bn' => $i->ticketType->name_bn, 'name_en' => $i->ticketType->name_en, 'quantity' => $i->quantity, 'unit_price' => Money::present((int) $i->unit_price_paisa)]),
            'subtotal' => Money::present($order->subtotal_paisa),
            'discount' => Money::present($order->discount_paisa),
            'service_fee' => Money::present($order->buyer_fee_paisa),
            'total' => Money::present($order->total_paisa),
            'gateway' => $order->gateway,
            'reserved_until' => $order->reserved_until?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
        ];
    }

    // ---- Gateway result ------------------------------------------------------

    private function resultUrl(?Order $order, string $fallback = 'failed'): string
    {
        $base = config('ticketkatun.frontend_url');
        if (! $order) {
            return $base.'/checkout/result?status='.$fallback;
        }
        $locale = $order->locale === 'bn' ? '/bn' : '';

        return $base.$locale.'/checkout/result?order='.$order->code.'&t='.OrderAccess::token($order);
    }

    private function resultRedirect(?Order $order, string $fallback = 'failed'): RedirectResponse
    {
        return redirect()->away($this->resultUrl($order, $fallback));
    }

    // ---- bKash Checkout (popup) ------------------------------------------------
    // Every route below is a temporary signed URL made for one payment attempt
    // (PaymentService::start), so only the buyer who started the payment has it.

    private function bkashPayment(Payment $payment): Order
    {
        abort_unless($payment->gateway === 'bkash' && ! PaymentService::fakeEnabled(), 404);

        return Order::query()->withoutGlobalScopes()->with('event')->findOrFail($payment->order_id);
    }

    /** The page that loads bKash's checkout.js and opens the bKash popup. */
    public function bkashPage(Request $request, Payment $payment): Response|RedirectResponse
    {
        $order = $this->bkashPayment($payment);
        if ($order->status !== OrderStatus::Pending || $payment->status === 'validated') {
            return $this->resultRedirect($order);
        }

        $expires = now()->setTimestamp((int) $request->query('expires'));
        $sign = fn (string $route) => URL::temporarySignedRoute($route, $expires, ['payment' => $payment->id]);
        $nonce = Str::random(24);
        $bn = $order->locale === 'bn';

        $html = view('payments.bkash', [
            'nonce' => $nonce,
            'bn' => $bn,
            'title' => $bn ? $order->event->title_bn : $order->event->title_en,
            'code' => $order->code,
            'amount' => Money::format((int) $payment->amount_paisa),
            'sandbox' => BkashGateway::sandbox(),
            'scriptUrl' => BkashGateway::scriptUrl(),
            'cancelUrl' => $sign('checkout.bkash.cancel'),
            'cfg' => [
                'create' => $sign('checkout.bkash.create'),
                'execute' => $sign('checkout.bkash.execute'),
                'amount' => Amount::toTaka((int) $payment->amount_paisa),
                'until' => $order->reserved_until?->toIso8601String(),
                'bn' => $bn,
            ],
            'backUrl' => $this->resultUrl($order),
        ])->render();

        $bka = 'https://*.bka.sh';
        $csp = implode('; ', [
            "default-src 'none'",
            "script-src 'nonce-{$nonce}' https://code.jquery.com {$bka}",
            "style-src 'unsafe-inline' {$bka}",
            "img-src 'self' data: {$bka} https://*.amazonaws.com",
            "font-src data: {$bka}",
            "frame-src {$bka}",
            "connect-src 'self' {$bka}",
            "form-action 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
        ]);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => $csp,
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** checkout.js "createRequest": amount and invoice number come from the order, never the browser. */
    public function bkashCreate(Payment $payment): JsonResponse
    {
        $this->bkashPayment($payment);

        return response()->json($this->payments->bkashCreate($payment));
    }

    /** checkout.js "executeRequestOnAuthorization": execute + query, then issue (idempotent). */
    public function bkashExecute(Request $request, Payment $payment): JsonResponse
    {
        $this->bkashPayment($payment);
        $data = $request->validate(['paymentID' => ['required', 'string', 'regex:/^[A-Za-z0-9]{8,64}$/']]);

        $order = $this->payments->handle($payment->fresh(), ['paymentID' => $data['paymentID']], 'bkash_execute');
        $paid = $order->status === OrderStatus::Paid;
        $failure = $paid ? null : (string) (($payment->fresh()->raw_response['failure'] ?? null) ?: '');

        return response()->json([
            'paid' => $paid,
            'status' => $order->status->value,
            'message' => $paid ? null : ($failure !== '' && ! str_starts_with($failure, 'status_') && $failure !== 'payment_id_mismatch' ? $failure : null),
            'redirect_url' => $this->resultUrl($order),
        ]);
    }

    /** "Cancel and go back": releases the held tickets when the order is still unpaid. */
    public function bkashCancel(Payment $payment): RedirectResponse
    {
        $order = $this->bkashPayment($payment);
        if ($order->status === OrderStatus::Pending) {
            $this->reservations->cancel($order);
        }

        return $this->resultRedirect($order->refresh());
    }

    // ---- Local demo gateway (never in production) --------------------------

    public function fakePay(Request $request, Payment $payment): Response
    {
        abort_unless(PaymentService::fakeEnabled(), 404);
        $ok = e($this->payments->fakePayUrl($payment, 'paid'));
        $fail = e($this->payments->fakePayUrl($payment, 'failed'));
        $amount = e(Money::format((int) $payment->amount_paisa));
        $gw = e($payment->gateway);

        return response(<<<HTML
            <!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Demo payment</title>
            <style>body{font-family:system-ui;max-width:420px;margin:40px auto;padding:16px}a{display:block;padding:14px;margin:10px 0;border-radius:10px;text-align:center;text-decoration:none;font-weight:600}
            .ok{background:#16a34a;color:#fff}.no{background:#e5e7eb;color:#111}</style></head><body>
            <h1>Demo {$gw} payment</h1><p>Amount: <b>{$amount}</b></p><p>This page only exists in local development (PAYMENT_FAKE=true).</p>
            <a class="ok" href="{$ok}">Pay {$amount}</a><a class="no" href="{$fail}">Fail / cancel</a></body></html>
            HTML);
    }

    public function fakePayComplete(Request $request, Payment $payment, string $result): RedirectResponse
    {
        abort_unless(PaymentService::fakeEnabled(), 404);
        $order = $this->payments->handle($payment, ['fake_result' => $result === 'paid' ? 'paid' : 'failed'], $result === 'paid' ? 'fake_paid' : 'return_fail');

        return $this->resultRedirect($order);
    }
}
