<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\QrRenderer;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use App\Support\EventView;
use App\Support\Mask;
use App\Support\Money;
use App\Support\OrderAccess;
use App\Support\OrderCode;
use App\Support\Pepper;
use App\Support\Phone;
use App\Support\TicketToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Buyer dashboard. An order belongs to the account when it was placed while logged in, or when it
 * was placed with a phone / e-mail that this account has VERIFIED (OTP or Google). Unverified
 * contact details never unlock orders.
 */
class AccountController extends Controller
{
    /** @return Builder<Order> */
    public static function ownedOrders(Customer $user): Builder
    {
        $phoneHash = $user->phone && $user->phone_verified_at ? Phone::hash($user->phone) : null;
        $emailHash = $user->email && $user->email_verified_at ? Pepper::hash('email:'.mb_strtolower($user->email)) : null;

        return Order::query()->where(fn ($q) => $q->where('customer_id', $user->id)
            ->when($phoneHash, fn ($w) => $w->orWhere('buyer_phone_hash', $phoneHash))
            ->when($emailHash, fn ($w) => $w->orWhere('buyer_email_hash', $emailHash)));
    }

    /** @return Builder<Ticket> */
    private function ownedTickets(Customer $user): Builder
    {
        $orderIds = self::ownedOrders($user)->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->select('id');

        return Ticket::query()->withoutGlobalScopes()->whereIn('order_id', $orderIds);
    }

    public function overview(Request $request, TicketPresenter $presenter, TicketToken $tokens): JsonResponse
    {
        $user = $this->customer($request);
        $tickets = $this->ownedTickets($user)->whereIn('status', ['active', 'used'])
            ->whereIn('event_id', Event::query()->withoutGlobalScopes()->upcoming()->select('id'))
            ->with(['ticketType', 'order', 'usedGate', 'event' => fn ($q) => $q->withoutGlobalScopes()->with(['venue.city', 'organization'])])
            ->get()->sortBy(fn (Ticket $t) => $t->event->starts_at)->values();
        $orders = self::ownedOrders($user)->with('event')->latest()->limit(5)->get();
        $paid = self::ownedOrders($user)->whereIn('status', ['paid', 'partially_refunded']);

        return response()->json([
            'stats' => [
                'upcoming_tickets' => $tickets->count(),
                'upcoming_events' => $tickets->pluck('event_id')->unique()->count(),
                'orders' => (clone $paid)->count(),
                'attended' => $this->ownedTickets($user)->where('status', 'used')->count(),
                'spent' => Money::present((int) (clone $paid)->sum('total_paisa')),
            ],
            'next' => $tickets->take(6)->map(fn (Ticket $t) => $this->presentTicket($t, $presenter, $tokens))->values(),
            'recent_orders' => $orders->map(fn (Order $o) => $this->presentOrderRow($o))->values(),
        ]);
    }

    public function tickets(Request $request, TicketPresenter $presenter, TicketToken $tokens): JsonResponse
    {
        $request->validate(['scope' => ['nullable', 'in:upcoming,past,all'], 'order' => ['nullable', 'string', 'max:16']]);
        $scope = $request->input('scope', 'upcoming');
        $q = $this->ownedTickets($this->customer($request))
            ->with(['ticketType', 'order', 'usedGate', 'event' => fn ($e) => $e->withoutGlobalScopes()->with(['venue.city', 'organization'])]);
        if ($code = $request->input('order')) {
            $q->whereHas('order', fn ($o) => $o->where('code', OrderCode::normalize($code)));
        }
        if ($scope !== 'all') {
            $upcoming = Event::query()->withoutGlobalScopes()->upcoming()->select('id');
            $scope === 'upcoming' ? $q->whereIn('event_id', $upcoming) : $q->whereNotIn('event_id', $upcoming);
        }
        $tickets = $q->limit(300)->get()->sortBy([
            fn (Ticket $a, Ticket $b) => $scope === 'past' ? $b->event->starts_at <=> $a->event->starts_at : $a->event->starts_at <=> $b->event->starts_at,
            fn (Ticket $a, Ticket $b) => $a->serial <=> $b->serial,
        ])->values();

        return response()->json(['data' => $tickets->map(fn (Ticket $t) => $this->presentTicket($t, $presenter, $tokens))]);
    }

    public function orders(Request $request): JsonResponse
    {
        $page = self::ownedOrders($this->customer($request))->whereNotIn('status', ['pending', 'expired'])->with('event')->latest()->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (Order $o) => $this->presentOrderRow($o)),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function order(Request $request, string $code, TicketPresenter $presenter, TicketToken $tokens): JsonResponse
    {
        $order = self::ownedOrders($this->customer($request))->where('code', OrderCode::normalize($code))->with(['event', 'items.ticketType', 'refunds'])->firstOrFail();
        $tickets = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)
            ->with(['ticketType', 'order', 'usedGate', 'event' => fn ($e) => $e->withoutGlobalScopes()->with(['venue.city', 'organization'])])
            ->orderBy('serial')->get();
        $issued = in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true);

        return response()->json([
            'data' => app(CheckoutController::class)->presentOrder($order) + [
                'buyer_email' => $order->buyer_email,
                'created_at' => $order->created_at?->toIso8601String(),
                'access_token' => OrderAccess::token($order),
                'pdf_url' => $issued ? URL::temporarySignedRoute('tickets.order-pdf', now()->addMinutes(30), ['order' => $order->id]) : null,
                'refunds' => $order->refunds->map(fn ($r) => ['amount' => Money::present((int) $r->amount_paisa), 'status' => $r->status, 'created_at' => $r->created_at?->toIso8601String()]),
            ],
            'tickets' => $issued ? $tickets->map(fn (Ticket $t) => $this->presentTicket($t, $presenter, $tokens)) : [],
        ]);
    }

    /** The holder's QR as SVG. */
    public function ticketQr(Request $request, string $id, TicketToken $tokens, QrRenderer $qr): Response
    {
        $t = $this->ownedTickets($this->customer($request))->whereIn('status', ['active', 'used'])->findOrFail($id);

        return response($qr->svg($tokens->url($t)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store, private']);
    }

    /** Signed single e-ticket PDF (opened by the browser directly, no session needed). */
    public function eticket(string $ticket, TicketPdfRenderer $renderer): Response
    {
        $t = Ticket::query()->withoutGlobalScopes()->with('ticketType')->whereIn('status', ['active', 'used'])->findOrFail($ticket);
        $order = Order::query()->withoutGlobalScopes()->findOrFail($t->order_id);

        return response($renderer->renderETickets($order, collect([$t])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="TicketKatun-'.$order->code.'-'.$t->serial.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function presentOrderRow(Order $o): array
    {
        return [
            'code' => $o->code, 'status' => $o->status->value, 'total' => Money::present($o->total_paisa),
            'created_at' => $o->created_at?->toIso8601String(), 'paid_at' => $o->paid_at?->toIso8601String(),
            'gateway' => $o->gateway,
            'event' => $o->event ? ['slug' => $o->event->slug, 'title_en' => $o->event->title_en, 'title_bn' => $o->event->title_bn, 'starts_at' => $o->event->starts_at->toIso8601String(), 'cover_image' => EventView::image($o->event->cover_image)] : null,
        ];
    }

    private function presentTicket(Ticket $t, TicketPresenter $presenter, TicketToken $tokens): array
    {
        $e = $t->event;
        $live = in_array($t->status->value, ['active', 'used'], true);

        return [
            'id' => $t->id,
            'serial_label' => $t->serialLabel($presenter->totalFor($t->event_id)),
            'status' => $t->status->value,
            'used_at' => $t->used_at?->toIso8601String(),
            'used_gate' => $t->usedGate?->name,
            'ticket_type' => ['name_en' => $t->ticketType->name_en, 'name_bn' => $t->ticketType->name_bn, 'color' => $t->ticketType->color, 'price' => Money::present((int) $t->ticketType->price_paisa)],
            'manual_code' => $t->status->value === 'active' ? $presenter->manualCode($t) : null,
            'verify_url' => $live ? $tokens->url($t) : null,
            'pdf_url' => $live ? URL::temporarySignedRoute('tickets.eticket', now()->addMinutes(30), ['ticket' => $t->id]) : null,
            'order' => ['code' => $t->order?->code, 'buyer_name' => $t->order?->buyer_name, 'buyer_phone_masked' => $t->order?->buyer_phone_masked, 'buyer_email_masked' => Mask::email($t->order?->buyer_email)],
            'event' => [
                'id' => $e->id, 'slug' => $e->slug, 'title_en' => $e->title_en, 'title_bn' => $e->title_bn, 'status' => $e->status->value,
                'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at?->toIso8601String(), 'doors_open_at' => $e->doors_open_at?->toIso8601String(),
                'cover_image' => EventView::image($e->cover_image),
                'venue' => $e->venue ? ['name' => $e->venue->name, 'address' => $e->venue->address, 'city_en' => $e->venue->city?->name_en, 'city_bn' => $e->venue->city?->name_bn, 'map_url' => $e->venue->map_url] : null,
                'organizer' => ['name' => $e->organization->name, 'logo' => EventView::image($e->organization->logo_path)],
            ],
        ];
    }
}
