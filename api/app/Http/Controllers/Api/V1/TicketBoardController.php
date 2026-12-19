<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\OrganizationMember;
use App\Models\Ticket;
use App\Services\TicketOperations;
use App\Services\TicketPresenter;
use App\Services\TicketStateMachine;
use App\Support\Actor;
use App\Support\Audit;
use App\Support\Mask;
use App\Support\Money;
use App\Support\OrderCode;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * Ticket board: every ticket of an event, one by one (online and offline tabs, 200 per page), with
 * issue / holder / suspend / watch / PDF actions. Used by organizer owners and managers, and by
 * platform admins through X-Organization-Id. Every change is a guarded state transition + audit row.
 */
class TicketBoardController extends Controller
{
    public const PER_PAGE = 200;

    public function __construct(private readonly TicketPresenter $presenter, private readonly TicketStateMachine $machine, private readonly TicketOperations $ops) {}

    private function ticket(Event $event, string $id): Ticket
    {
        return Ticket::query()->where('event_id', $event->id)->with(['ticketType', 'order', 'seller', 'usedGate'])->findOrFail($id);
    }

    public function index(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        $request->validate([
            'channel' => ['required', 'in:online,offline'], 'q' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', 'in:available,reserved,inactive,active,used,void,suspended,watched'],
            'ticket_type_id' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $channel = $request->input('channel');
        // A search looks in both tabs (a ticket number may be online or printed).
        $searching = trim((string) $request->input('q')) !== '';
        $q = Ticket::query()->where('event_id', $event->id)->when(! $searching, fn ($w) => $w->where('channel', $channel))
            ->with(['ticketType:id,name_en,name_bn,color', 'order:id,code,buyer_name,buyer_email', 'seller:id,name']);
        $this->applySearch($q, (string) $request->input('q'));
        $status = $request->input('status');
        $q->when($status === 'watched', fn ($w) => $w->whereNotNull('watch_note'))
            ->when($status && $status !== 'watched', fn ($w) => $w->where('status', $status))
            ->when($request->input('ticket_type_id'), fn ($w, $t) => $w->where('ticket_type_id', $t));
        $page = $q->orderBy('serial')->paginate(self::PER_PAGE);
        $total = $this->presenter->totalFor($event->id);

        $counts = Ticket::query()->where('event_id', $event->id)->where('channel', $channel)
            ->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $watched = Ticket::query()->where('event_id', $event->id)->where('channel', $channel)->whereNotNull('watch_note')->count();

        return response()->json([
            'data' => collect($page->items())->map(fn (Ticket $t) => $this->row($t, $total)),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => self::PER_PAGE],
            'counts' => $counts->all() + ['watched' => $watched],
            'tabs' => Ticket::query()->where('event_id', $event->id)->selectRaw('channel, COUNT(*) c')->groupBy('channel')->pluck('c', 'channel'),
        ]);
    }

    /**
     * One box: ticket no. (1001), order code (K5U9V4), full phone, or name.
     *
     * @param  Builder<Ticket>  $q
     */
    private function applySearch(Builder $q, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        $digits = preg_replace('/\D/', '', $term);
        if ($phone = Phone::e164($term)) {
            $q->where('holder_phone_hash', Phone::hash($phone));
        } elseif ($digits !== '' && $digits === $term && strlen($digits) <= 7) {
            $q->where('serial', (int) $digits);
        } elseif (preg_match('/^[A-Za-z0-9]{6}$/', $term)) {
            $q->whereHas('order', fn ($o) => $o->where('code', OrderCode::normalize($term)));
        } else {
            $q->where('holder_name', 'like', '%'.addcslashes($term, '%_\\').'%');
        }
    }

    private function row(Ticket $t, int $total): array
    {
        return [
            'id' => $t->id, 'serial' => $t->serial, 'serial_label' => $t->serialLabel($total),
            'ticket_type' => ['id' => $t->ticket_type_id, 'name_en' => $t->ticketType->name_en, 'name_bn' => $t->ticketType->name_bn, 'color' => $t->ticketType->color],
            'channel' => $t->channel->value, 'status' => $t->status->value,
            'holder_name' => $t->holder_name ?? $t->order?->buyer_name,
            'holder_phone_masked' => $t->holder_phone_masked,
            'holder_email_masked' => $t->holder_email_masked ?? ($t->order ? Mask::email($t->order->buyer_email) : null),
            'order_code' => $t->order?->code, 'seller' => $t->seller?->name,
            'payment_status' => $t->payment_status, 'sale_method' => $t->sale_method,
            'amount' => $t->sale_amount_paisa !== null ? Money::present((int) $t->sale_amount_paisa) : null,
            'watch_note' => $t->watch_note, 'suspend_reason' => $t->suspend_reason,
            'sold_at' => $t->sold_at?->toIso8601String(), 'used_at' => $t->used_at?->toIso8601String(),
        ];
    }

    public function show(Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('view', $event);
        $t = $this->ticket($event, $ticketId);
        $names = Actor::names([$t->activated_by, $t->suspended_by, $t->watched_by, $t->voided_by]);

        return response()->json(['data' => $this->row($t, $this->presenter->totalFor($event->id)) + [
            'price' => Money::present((int) $t->ticketType->price_paisa),
            'manual_code' => in_array($t->status, [TicketStatus::Active, TicketStatus::Inactive], true) ? $this->presenter->manualCode($t) : null,
            'issue_note' => $t->issue_note,
            'activated_at' => $t->activated_at?->toIso8601String(), 'activated_by' => $names[$t->activated_by]['name'] ?? null,
            'suspended_at' => $t->suspended_at?->toIso8601String(), 'suspended_by' => $names[$t->suspended_by]['name'] ?? null,
            'watched_by' => $names[$t->watched_by]['name'] ?? null, 'used_gate' => $t->usedGate?->name,
            'token_version' => $t->token_version,
        ]]);
    }

    /**
     * Issue (activate) a printed ticket from the panel: payment status + note are required; a customer
     * phone and/or the phone of a sales person of this organizer must be given.
     */
    public function issue(Request $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $data = $request->validate([
            'payment_status' => ['required', 'in:paid,complimentary,unpaid'],
            'note' => ['required', 'string', 'min:5', 'max:500'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20', 'required_without:seller_phone'],
            'seller_phone' => ['nullable', 'string', 'max:20', 'required_without:customer_phone'],
            'customer_email' => ['nullable', 'email', 'max:191'],
            'sale_method' => ['nullable', 'in:cash,bkash,nagad,card,other'],
            'amount_paisa' => ['nullable', 'integer', 'min:0'],
        ]);
        $t = $this->ticket($event, $ticketId);
        if ($t->channel !== TicketChannel::Offline) {
            throw new ApiException('NOT_OFFLINE_TICKET', 'Online tickets are issued by payment or Admin → Manual booking.', 422);
        }
        if ($t->status !== TicketStatus::Inactive) {
            throw new ApiException('NOT_INACTIVE', 'Only a not-yet-activated printed ticket can be issued.', 422);
        }
        $customerPhone = null;
        if (! empty($data['customer_phone'])) {
            $customerPhone = Phone::local($data['customer_phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid customer mobile number.', 422);
        }
        $seller = null;
        if (! empty($data['seller_phone'])) {
            $seller = $this->sellerByPhone($event, $data['seller_phone']);
        }
        // The ticket is always tied to a phone: the customer's, otherwise the sales person's.
        $holderPhone = $customerPhone ?? ($seller ? Phone::local($seller->display_phone ?? $seller->user?->phone) : null);
        $price = (int) $t->ticketType->price_paisa;
        $amount = $data['payment_status'] === 'complimentary' ? 0 : (int) ($data['amount_paisa'] ?? $price);
        if ($amount > $price) {
            throw new ApiException('AMOUNT_NOT_ALLOWED', 'The amount cannot exceed the ticket price.', 422);
        }
        $actor = $request->user();

        $won = $this->machine->activate($t->id, [
            'sold_at' => now(), 'activated_by' => $actor->id,
            'sold_by_user_id' => $seller?->user_id,
            'sale_method' => $data['payment_status'] === 'complimentary' ? 'other' : ($data['sale_method'] ?? 'cash'),
            'sale_amount_paisa' => $amount,
            'payment_status' => $data['payment_status'], 'issue_note' => $data['note'],
            'holder_name' => $data['customer_name'] ?? $t->holder_name,
            'holder_phone' => $holderPhone ? encrypt($holderPhone, false) : null,
            'holder_phone_hash' => $holderPhone ? Phone::hash($holderPhone) : null,
            'holder_phone_masked' => $holderPhone ? Phone::mask($holderPhone) : null,
            'holder_email_masked' => Mask::email($data['customer_email'] ?? null) ?? $t->holder_email_masked,
        ]);
        if (! $won) {
            throw new ApiException('NOT_INACTIVE', 'Someone changed this ticket a moment ago. Reload and check it.', 409);
        }
        $after = ['serial' => $t->serial, 'payment_status' => $data['payment_status'], 'amount_paisa' => $amount, 'note' => $data['note'], 'seller_id' => $seller?->user_id];
        Audit::record('ticket.issue', $t, ['status' => 'inactive'], ['status' => 'active'] + $after, $event->organization_id);

        return $this->show($event, $t->id);
    }

    private function sellerByPhone(Event $event, string $input): OrganizationMember
    {
        $e164 = Phone::e164($input) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid sales person mobile number.', 422);
        $member = OrganizationMember::query()->withoutGlobalScopes()->with('user:id,name,phone')
            ->where('organization_id', $event->organization_id)->where('is_active', true)->whereIn('role', ['seller', 'owner', 'manager'])
            ->where(fn ($q) => $q->where('display_phone', $e164)->orWhereHas('user', fn ($u) => $u->where('phone', $e164)))->first();

        return $member ?? throw new ApiException('SELLER_NOT_FOUND', 'No active sales person of this organizer has that number. Add them under Team first.', 422);
    }

    /** Write the customer's name/phone on a printed ticket before it is printed or sold (does not activate it). */
    public function holder(Request $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:191']]);
        $t = $this->ticket($event, $ticketId);
        if ($t->channel !== TicketChannel::Offline || ! in_array($t->status, [TicketStatus::Inactive, TicketStatus::Active], true) || $t->used_at) {
            throw new ApiException('NOT_EDITABLE', 'Only printed tickets that are not used can be edited here.', 422);
        }
        $phone = null;
        if (! empty($data['phone'])) {
            $phone = Phone::local($data['phone']) ?? throw new ApiException('INVALID_PHONE', 'Enter a valid mobile number.', 422);
        }
        $before = ['holder_name' => $t->holder_name, 'holder_phone_masked' => $t->holder_phone_masked];
        Ticket::query()->withoutGlobalScopes()->whereKey($t->id)->update([
            'holder_name' => $data['name'] ?? null,
            'holder_phone' => $phone ? encrypt($phone, false) : null, 'holder_phone_hash' => $phone ? Phone::hash($phone) : null,
            'holder_phone_masked' => $phone ? Phone::mask($phone) : null,
            'holder_email_masked' => Mask::email($data['email'] ?? null), 'updated_at' => now(),
        ]);
        Audit::record('ticket.holder_set', $t, $before, ['holder_name' => $data['name'] ?? null, 'holder_phone_masked' => $phone ? Phone::mask($phone) : null], $event->organization_id);

        return $this->show($event, $t->id);
    }

    /** Block a ticket (lost, stolen, unpaid seller…): the gate rejects it until it is restored. */
    public function suspend(Request $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $t = $this->ticket($event, $ticketId);
        $this->ops->suspend($t, $request->user(), $data['reason']);

        return $this->show($event, $t->id);
    }

    public function unsuspend(Request $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $this->ops->unsuspend($this->ticket($event, $ticketId));

        return $this->show($event, $ticketId);
    }

    /** Watch list: the gate shows this note in yellow when the ticket is scanned. Null clears it. */
    public function watch(Request $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $data = $request->validate(['note' => ['nullable', 'string', 'min:3', 'max:255']]);
        $t = $this->ticket($event, $ticketId);
        $note = $data['note'] ?? null;
        Ticket::query()->withoutGlobalScopes()->whereKey($t->id)->update([
            'watch_note' => $note, 'watched_at' => $note ? now() : null, 'watched_by' => $note ? $request->user()->id : null, 'updated_at' => now(),
        ]);
        Audit::record($note ? 'ticket.watch' : 'ticket.unwatch', $t, null, ['note' => $note, 'serial' => $t->serial], $event->organization_id);

        return $this->show($event, $t->id);
    }

    /** Signed 15-minute link to a PDF of one or more tickets (max 100), for printing or sending. */
    public function pdfUrl(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('downloadPdf', $event);
        $data = $request->validate(['ticket_ids' => ['required', 'array', 'min:1', 'max:100'], 'ticket_ids.*' => ['string', 'size:26']]);
        $ids = Ticket::query()->where('event_id', $event->id)->whereIn('id', $data['ticket_ids'])
            ->whereIn('status', ['inactive', 'active'])->orderBy('serial')->pluck('id');
        if ($ids->isEmpty()) {
            throw new ApiException('NOTHING_TO_PRINT', 'None of these tickets can be printed (used, void or suspended).', 422);
        }

        return response()->json(['url' => URL::temporarySignedRoute('tickets.set-pdf', now()->addMinutes(15), [
            'event' => $event->id, 'user' => $request->user()->id, 'ids' => $ids->implode(','),
        ])]);
    }
}
