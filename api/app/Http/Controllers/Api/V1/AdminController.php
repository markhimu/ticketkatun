<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EventStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommissionRuleRequest;
use App\Http\Requests\OverrideRequest;
use App\Jobs\SendOutboxMessage;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CheckinOverride;
use App\Models\City;
use App\Models\CommissionRule;
use App\Models\Event;
use App\Models\Faq;
use App\Models\FraudFlag;
use App\Models\Invoice;
use App\Models\LoginAttempt;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Page;
use App\Models\PaymentEvent;
use App\Models\Post;
use App\Models\Refund;
use App\Models\ScanLog;
use App\Models\Setting;
use App\Models\Settlement;
use App\Models\Ticket;
use App\Models\Venue;
use App\Services\FeeCalculator;
use App\Services\ImageService;
use App\Services\Notifier;
use App\Services\Payments\GatewayVerification;
use App\Services\Payments\PaymentService;
use App\Services\RefundService;
use App\Services\ReservationService;
use App\Services\SettlementService;
use App\Services\TicketOperations;
use App\Services\TicketPresenter;
use App\Services\TicketStateMachine;
use App\Support\Audit;
use App\Support\EventView;
use App\Support\HtmlSanitizer;
use App\Support\Money;
use App\Support\OrderCode;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/** Platform admin panel API (spec §17). Route middleware restricts by platform role + 2FA. */
class AdminController extends Controller
{
    // ---- Organizers ---------------------------------------------------------

    public function organizations(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:pending,approved,suspended'], 'q' => ['nullable', 'string', 'max:100']]);
        $page = Organization::query()
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->withCount('events')->latest()->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn ($o) => $o->only(['id', 'name', 'slug', 'status', 'is_trusted', 'phone', 'email', 'trade_license_no', 'owner_nid_last4', 'created_at', 'approved_at', 'events_count'])
                + ['trade_license_url' => $o->trade_license_path ? URL::temporarySignedRoute('documents.download', now()->addMinutes(15), ['organization' => $o->id]) : null]),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function setOrganizationStatus(Request $request, Organization $organization, Notifier $notifier): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:approved,suspended,pending'], 'is_trusted' => ['nullable', 'boolean']]);
        $before = $organization->only(['status', 'is_trusted']);
        $organization->status = $data['status'];
        if ($data['status'] === 'approved' && ! $organization->approved_at) {
            $organization->approved_at = now();
            $organization->approved_by = $request->user()->id;
        }
        if (array_key_exists('is_trusted', $data)) {
            $organization->is_trusted = (bool) $data['is_trusted'];
        }
        $organization->save();
        Audit::record('organization.status', $organization, $before, $organization->only(['status', 'is_trusted']), $organization->id);
        if ($data['status'] === 'approved' && $before['status'] !== 'approved') {
            $notifier->notifyOwners($organization->id, 'organizer_approved', ['name' => $organization->name]);
        }

        return response()->json(['ok' => true]);
    }

    // ---- Events ---------------------------------------------------------------

    public function events(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:100'], 'organization_id' => ['nullable', 'string', 'size:26']]);
        $page = Event::query()->with('organization:id,name')
            ->when($request->input('organization_id'), fn ($q, $o) => $q->where('organization_id', $o))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where('title_en', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->orderByDesc('starts_at')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn ($e) => $e->only(['id', 'slug', 'title_en', 'title_bn', 'capacity', 'is_featured', 'queue_enabled', 'cancelled_reason'])
                + ['status' => $e->status->value, 'starts_at' => $e->starts_at->toIso8601String(), 'organization' => $e->organization?->name, 'organization_id' => $e->organization_id]),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Recent edits to already-published events (review queue "diff of changes after publish"). */
    public function eventChanges(): JsonResponse
    {
        return response()->json(['data' => AuditLog::query()->where('action', 'event.update')->where('after->published', true)->latest('id')->limit(100)->get()]);
    }

    public function reviewEvent(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);
        if ($event->status !== EventStatus::PendingReview) {
            throw new ApiException('NOT_PENDING', 'This event is not waiting for review.', 422);
        }
        if ($data['decision'] === 'approve') {
            if (! $event->organization->isApproved()) {
                throw new ApiException('ORG_NOT_APPROVED', 'Approve the organizer first.', 422);
            }
            $event->status = EventStatus::Published;
            $event->published_at = now();
        } else {
            $event->status = EventStatus::Draft;
        }
        $event->save();
        Audit::record('event.review', $event, ['status' => 'pending_review'], ['status' => $event->status->value, 'note' => $data['note'] ?? null], $event->organization_id);

        return response()->json(['ok' => true]);
    }

    public function updateEventFlags(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate(['is_featured' => ['sometimes', 'boolean'], 'queue_enabled' => ['sometimes', 'boolean']]);
        $before = $event->only(array_keys($data));
        $event->forceFill($data)->save();
        Audit::record('event.flags', $event, $before, $data, $event->organization_id);

        return response()->json(['ok' => true]);
    }

    /** §15.5: approve cancellation → refund online orders, void every ticket, notify buyers. */
    public function cancelEvent(Request $request, Event $event, RefundService $refunds, TicketStateMachine $machine, Notifier $notifier): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $event->forceFill(['status' => EventStatus::Cancelled, 'cancelled_reason' => $data['reason']])->save();
        Audit::record('event.cancel', $event, null, ['reason' => $data['reason']], $event->organization_id);

        $results = ['refunds_requested' => 0, 'refunds_processed' => 0, 'failed' => 0];
        Order::query()->where('event_id', $event->id)->whereIn('status', ['paid', 'partially_refunded'])
            ->each(function (Order $o) use ($refunds, $request, $notifier, $event, &$results) {
                try {
                    $r = $refunds->request($o, [], 'Event cancelled', $request->user());
                    $results['refunds_requested']++;
                    $refunds->execute($r, $request->user());
                    $results['refunds_processed']++;
                } catch (Throwable) {
                    // Stays "requested" for finance to complete manually.
                    $results['failed']++;
                }
                if ($p = Phone::e164($o->buyer_phone)) {
                    $notifier->queue('sms', $p, 'event_cancelled', ['event' => $event->title($o->locale), 'code' => $o->code], $o->locale);
                }
                if ($o->buyer_email) {
                    $notifier->queue('email', $o->buyer_email, 'event_cancelled', ['event' => $event->title($o->locale), 'code' => $o->code], $o->locale);
                }
            });
        $results['voided'] = $machine->void(Ticket::query()->where('event_id', $event->id), 'Event cancelled', $request->user()->id);

        return response()->json(['data' => $results]);
    }

    // ---- Commission rules ------------------------------------------------------

    public function rules(): JsonResponse
    {
        return response()->json(['data' => CommissionRule::query()->latest()->get()]);
    }

    public function storeRule(CommissionRuleRequest $request): JsonResponse
    {
        $rule = new CommissionRule($request->validated());
        $rule->created_by = $request->user()->id;
        $rule->save();
        Audit::record('commission_rule.create', $rule, null, $rule->toArray());

        return response()->json(['data' => $rule], 201);
    }

    public function updateRule(CommissionRuleRequest $request, CommissionRule $rule): JsonResponse
    {
        $before = $rule->toArray();
        $rule->fill($request->validated())->save();
        Audit::record('commission_rule.update', $rule, $before, $rule->toArray());

        return response()->json(['data' => $rule]);
    }

    public function deleteRule(CommissionRule $rule): JsonResponse
    {
        Audit::record('commission_rule.delete', $rule, $rule->toArray());
        $rule->delete();

        return response()->json(['ok' => true]);
    }

    public function previewFee(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:percent,flat_per_ticket,flat_per_event'], 'value' => ['required', 'integer', 'min:0'],
            'payer' => ['required', 'in:buyer,organizer,split'], 'split_buyer_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'min_fee_paisa' => ['nullable', 'integer'], 'max_fee_paisa' => ['nullable', 'integer'],
            'price_paisa' => ['required', 'integer', 'min:0'], 'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $fee = FeeCalculator::calculate($data, $data['price_paisa'], $data['quantity']);
        $subtotal = $data['price_paisa'] * $data['quantity'];

        return response()->json(['data' => $fee->toArray() + [
            'subtotal' => Money::present($subtotal),
            'buyer_pays' => Money::present($subtotal + $fee->buyerFee),
            'organizer_gets_before_gateway' => Money::present($subtotal - $fee->organizerFee),
        ]]);
    }

    // ---- Tickets & orders --------------------------------------------------------

    public function searchTickets(Request $request, TicketPresenter $presenter): JsonResponse
    {
        $request->validate(['event_id' => ['nullable', 'string', 'size:26'], 'serial' => ['nullable', 'integer'], 'order_code' => ['nullable', 'string', 'max:16'], 'phone' => ['nullable', 'string', 'max:20']]);
        if (! $request->filled('serial') && ! $request->filled('order_code') && ! $request->filled('phone')) {
            throw new ApiException('SEARCH_TERM_REQUIRED', 'Enter a serial (with event), an order code or a phone number.', 422);
        }
        $q = Ticket::query()->with(['event', 'ticketType', 'order:id,code', 'usedGate', 'seller']);
        if ($request->filled('serial')) {
            $q->where('serial', $request->input('serial'))->when($request->input('event_id'), fn ($w, $e) => $w->where('event_id', $e));
        }
        if ($request->filled('order_code')) {
            $q->whereHas('order', fn ($w) => $w->where('code', OrderCode::normalize($request->input('order_code'))));
        }
        if ($request->filled('phone')) {
            // The admin types a phone; we only ever compare HMAC hashes.
            $hash = Phone::hash($request->input('phone')) ?? 'none';
            $q->where(fn ($w) => $w->where('holder_phone_hash', $hash)->orWhereHas('order', fn ($o) => $o->where('buyer_phone_hash', $hash)));
        }

        return response()->json(['data' => $q->limit(100)->get()->map(fn ($t) => $presenter->forStaff($t) + ['order_code' => $t->order?->code])]);
    }

    public function ticketTimeline(string $id, OrganizerTicketController $tickets, TicketPresenter $presenter): JsonResponse
    {
        $t = Ticket::query()->findOrFail($id);

        return response()->json(['data' => $presenter->forStaff($t) + ['timeline' => $tickets->timeline($t), 'token_version' => $t->token_version]]);
    }

    public function overrideTicket(OverrideRequest $request, string $id, TicketOperations $ops, TicketPresenter $presenter): JsonResponse
    {
        $t = $ops->overrideCheckin(Ticket::query()->findOrFail($id), $request->user(), $request->input('reason'), true);

        return response()->json(['data' => $presenter->forStaff($t)]);
    }

    public function restoreTicket(Request $request, string $id, TicketStateMachine $machine, TicketPresenter $presenter): JsonResponse
    {
        $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $t = Ticket::query()->with('event')->findOrFail($id);
        if ($t->status->value !== 'void') {
            throw new ApiException('NOT_VOID', 'Only void tickets can be restored.', 422);
        }
        if (! $machine->restore($t)) {
            throw new ApiException('STATE_CHANGED', 'The ticket changed meanwhile.', 409);
        }
        Audit::record('ticket.restore', $t, ['status' => 'void'], ['status' => $t->status->value, 'reason' => $request->input('reason')], $t->event->organization_id, 'platform_admin');

        return response()->json(['data' => $presenter->forStaff($t->refresh())]);
    }

    public function bulkStatus(Request $request, Event $event, TicketOperations $ops): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:activate,deactivate'], 'preview' => ['nullable', 'boolean'],
            'ticket_type_id' => ['nullable', 'integer'], 'batch_id' => ['nullable', 'integer'],
            'serial_from' => ['nullable', 'integer', 'min:1'], 'serial_to' => ['nullable', 'integer', 'min:1'],
        ]);
        if ($request->boolean('preview')) {
            return response()->json(['data' => $ops->previewBulk($event, $data, $data['action'])]);
        }

        return response()->json(['data' => $ops->bulk($event, $data, $data['action'], $request->user())]);
    }

    public function orders(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'string', 'max:20'], 'code' => ['nullable', 'string', 'max:16']]);
        $page = Order::query()->with('event:id,title_en')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('code'), fn ($q, $c) => $q->where('code', OrderCode::normalize($c)))
            ->latest()->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn ($o) => [
                'id' => $o->id, 'code' => $o->code, 'status' => $o->status->value, 'event' => $o->event?->title_en, 'buyer_name' => $o->buyer_name,
                'buyer_phone_masked' => $o->buyer_phone_masked, 'total' => Money::present($o->total_paisa), 'gateway' => $o->gateway,
                'review_reason' => $o->review_reason, 'created_at' => $o->created_at?->toIso8601String(), 'paid_at' => $o->paid_at?->toIso8601String(),
            ]),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function order(string $id): JsonResponse
    {
        $o = Order::query()->with(['payments', 'refunds', 'items.ticketType', 'event:id,title_en'])->findOrFail($id);

        return response()->json(['data' => $o->only(['id', 'code', 'buyer_name', 'buyer_phone_masked', 'buyer_email', 'admin_note', 'gateway', 'review_reason', 'created_at', 'paid_at'])
            + [
                'status' => $o->status->value,
                'event' => $o->event?->title_en,
                'total' => Money::present($o->total_paisa),
                'payments' => $o->payments,
                'refunds' => $o->refunds,
                'items' => $o->items,
                'payment_events' => PaymentEvent::query()->where('idempotency_key', 'like', '%'.addcslashes($o->code, '%_\\').'%')->latest()->limit(20)->get(),
            ]]);
    }

    /** needs_review → issue (payment checked manually) or refund. */
    public function resolveReview(Request $request, string $id, PaymentService $payments, ReservationService $reservations): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:issue,cancel'], 'note' => ['required', 'string', 'min:5', 'max:500']]);
        $o = Order::query()->findOrFail($id);
        if ($o->status->value !== 'needs_review') {
            throw new ApiException('NOT_IN_REVIEW', 'This order is not in review.', 422);
        }
        $payment = $o->payments()->where('status', 'validated')->latest('id')->firstOrFail();
        Audit::record('order.review_'.$data['decision'], $o, null, ['note' => $data['note']]);

        if ($data['decision'] === 'issue') {
            $o = $payments->issue($o, $payment, new GatewayVerification(true, $payment->tran_id, (int) $payment->amount_paisa, 'BDT', $payment->gateway_txn_id, $payment->val_id));
        } else {
            $ref = $payments->gateway($payment->gateway)->refund($payment, (int) $payment->amount_paisa, 'Rejected in review: '.$data['note']);
            $o->refunds()->create([
                'ticket_ids' => [], 'amount_paisa' => $payment->amount_paisa, 'reason' => $data['note'], 'status' => 'processed',
                'approved_by' => $request->user()->id, 'gateway_refund_ref' => $ref, 'processed_at' => now(),
            ]);
            $reservations->release($o);
            $o->forceFill(['status' => 'refunded'])->save();
        }

        return response()->json(['data' => ['status' => $o->refresh()->status->value]]);
    }

    public function refunds(Request $request): JsonResponse
    {
        return response()->json(['data' => Refund::query()->with('order:id,code,event_id')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))->latest()->limit(200)->get()]);
    }

    public function requestRefund(Request $request, string $orderId, RefundService $refunds): JsonResponse
    {
        $data = $request->validate(['ticket_ids' => ['nullable', 'array'], 'ticket_ids.*' => ['string', 'size:26'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);

        return response()->json(['data' => $refunds->request(Order::query()->findOrFail($orderId), $data['ticket_ids'] ?? [], $data['reason'], $request->user())], 201);
    }

    public function executeRefund(Request $request, Refund $refund, RefundService $refunds): JsonResponse
    {
        $data = $request->validate(['manual_reference' => ['nullable', 'string', 'max:120'], 'reject' => ['nullable', 'boolean']]);
        if ($request->boolean('reject')) {
            $refund->forceFill(['status' => 'rejected', 'approved_by' => $request->user()->id])->save();
            Audit::record('refund.reject', $refund);

            return response()->json(['data' => $refund]);
        }

        return response()->json(['data' => $refunds->execute($refund, $request->user(), $data['manual_reference'] ?? null)]);
    }

    // ---- Settlements & invoices ----------------------------------------------------

    public function settlements(): JsonResponse
    {
        return response()->json([
            'data' => Settlement::query()->with('event:id,title_en')->latest()->limit(200)->get(),
            'invoices' => Invoice::query()->latest()->limit(200)->get(),
        ]);
    }

    public function generateSettlement(Request $request, Event $event, SettlementService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->generate($event, $request->boolean('force'))], 201);
    }

    public function approveSettlement(Request $request, Settlement $settlement, SettlementService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->approve($settlement, $request->user())]);
    }

    public function paySettlement(Request $request, Settlement $settlement, SettlementService $svc): JsonResponse
    {
        $request->validate(['reference' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $svc->markPaid($settlement, $request->input('reference'), $request->user())]);
    }

    public function payInvoice(Invoice $invoice): JsonResponse
    {
        $invoice->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        Audit::record('invoice.paid', $invoice, null, null, $invoice->organization_id);

        return response()->json(['data' => $invoice]);
    }

    // ---- Fraud monitor, audit, notifications ------------------------------------------

    public function fraud(): JsonResponse
    {
        return response()->json([
            'flags' => FraudFlag::query()->whereNull('resolved_at')->latest()->limit(100)->get(),
            'invalid_scans' => ScanLog::query()->whereIn('result', ['invalid_signature', 'malformed', 'stale_token'])->where('created_at', '>=', now()->subDay())
                ->selectRaw('event_id, device_id, result, COUNT(*) c')->groupBy('event_id', 'device_id', 'result')->orderByDesc('c')->limit(50)->get(),
            'repeated_used' => ScanLog::query()->where('result', 'already_used')->where('created_at', '>=', now()->subDay())
                ->selectRaw('event_id, ticket_id, COUNT(*) c')->groupBy('event_id', 'ticket_id')->having('c', '>', 1)->orderByDesc('c')->limit(50)->get(),
            'login_failures' => LoginAttempt::query()->where('success', false)->where('created_at', '>=', now()->subDay())
                ->selectRaw('ip, COUNT(*) c')->groupBy('ip')->orderByDesc('c')->limit(50)->get(),
            'overrides' => CheckinOverride::query()->latest('id')->limit(50)->get(),
        ]);
    }

    public function resolveFlag(int $id): JsonResponse
    {
        FraudFlag::query()->findOrFail($id)->forceFill(['resolved_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function audit(Request $request): JsonResponse
    {
        $request->validate([
            'action' => ['nullable', 'string', 'max:60'], 'organization_id' => ['nullable', 'string', 'size:26'],
            'actor_user_id' => ['nullable', 'string', 'size:26'], 'subject_id' => ['nullable', 'string', 'max:40'],
        ]);
        $page = AuditLog::query()
            ->when($request->input('action'), fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_\\').'%'))
            ->when($request->input('organization_id'), fn ($q, $o) => $q->where('organization_id', $o))
            ->when($request->input('actor_user_id'), fn ($q, $u) => $q->where('actor_user_id', $u))
            ->when($request->input('subject_id'), fn ($q, $s) => $q->where('subject_id', $s))
            ->orderByDesc('id')->cursorPaginate(100);

        return response()->json(['data' => $page->items(), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    public function notifications(): JsonResponse
    {
        return response()->json(['data' => NotificationOutbox::query()->where('status', 'failed')->latest()->limit(200)
            ->get(['id', 'channel', 'template', 'status', 'attempts', 'last_error', 'created_at'])]);
    }

    public function retryNotification(int $id): JsonResponse
    {
        $m = NotificationOutbox::query()->findOrFail($id);
        $m->forceFill(['status' => 'queued', 'attempts' => 0])->save();
        SendOutboxMessage::dispatch($m->id);

        return response()->json(['ok' => true]);
    }

    // ---- CMS & settings -----------------------------------------------------------------

    /** type => [model, rules, html fields sanitized on write] */
    private function cms(string $type): array
    {
        $types = [
            'pages' => [Page::class, [
                'slug' => 'required|string|max:80', 'title_bn' => 'required|string|max:191', 'title_en' => 'required|string|max:191',
                'body_bn' => 'nullable|string|max:100000', 'body_en' => 'nullable|string|max:100000', 'seo_description' => 'nullable|string|max:300', 'is_published' => 'nullable|boolean',
            ], ['body_bn', 'body_en']],
            'posts' => [Post::class, [
                'slug' => 'required|string|max:160', 'title_bn' => 'required|string|max:191', 'title_en' => 'required|string|max:191',
                'excerpt_bn' => 'nullable|string|max:500', 'excerpt_en' => 'nullable|string|max:500', 'body_bn' => 'nullable|string|max:200000', 'body_en' => 'nullable|string|max:200000',
                'cover' => 'nullable|string|max:255', 'category' => 'nullable|string|max:60', 'tags' => 'nullable|array', 'tags.*' => 'string|max:40',
                'seo_title' => 'nullable|string|max:191', 'seo_description' => 'nullable|string|max:300', 'published_at' => 'nullable|date',
            ], ['body_bn', 'body_en']],
            'faqs' => [Faq::class, [
                'question_bn' => 'required|string|max:191', 'question_en' => 'required|string|max:191', 'answer_bn' => 'required|string|max:5000',
                'answer_en' => 'required|string|max:5000', 'group' => 'nullable|string|max:40', 'sort' => 'nullable|integer',
            ], []],
            'categories' => [Category::class, [
                'slug' => 'required|string|max:80', 'name_bn' => 'required|string|max:191', 'name_en' => 'required|string|max:191', 'icon' => 'nullable|string|max:40',
                'intro_bn' => 'nullable|string|max:5000', 'intro_en' => 'nullable|string|max:5000', 'faq' => 'nullable|array', 'sort' => 'nullable|integer', 'is_active' => 'nullable|boolean',
            ], []],
            'cities' => [City::class, [
                'slug' => 'required|string|max:80', 'name_bn' => 'required|string|max:191', 'name_en' => 'required|string|max:191',
                'intro_bn' => 'nullable|string|max:5000', 'intro_en' => 'nullable|string|max:5000', 'faq' => 'nullable|array', 'sort' => 'nullable|integer',
            ], []],
            'venues' => [Venue::class, [
                'slug' => 'required|string|max:120', 'name' => 'required|string|max:191', 'address' => 'nullable|string|max:255', 'city_id' => 'nullable|integer|exists:cities,id',
                'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'capacity' => 'nullable|integer|min:0',
                'map_url' => 'nullable|url:https|max:500', 'about' => 'nullable|string|max:5000',
            ], []],
        ];

        return $types[$type] ?? throw ApiException::notFound();
    }

    public function cmsIndex(string $type): JsonResponse
    {
        [$model] = $this->cms($type);

        return response()->json(['data' => $model::query()->orderByDesc('id')->limit(500)->get()]);
    }

    public function cmsSave(Request $request, string $type, ?int $id = null): JsonResponse
    {
        [$model, $rules, $html] = $this->cms($type);
        $data = $request->validate($rules);
        if (isset($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }
        foreach ($html as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = HtmlSanitizer::clean($data[$field]);
            }
        }
        $row = $id ? $model::query()->findOrFail($id) : new $model;
        $before = $id ? $row->only(array_keys($data)) : null;
        $row->fill($data)->save();
        Audit::record("cms.{$type}.save", $row, $before ? array_diff_key($before, array_flip($html)) : null, array_diff_key($data, array_flip($html)));

        return response()->json(['data' => $row], $id ? 200 : 201);
    }

    public function cmsDelete(string $type, int $id): JsonResponse
    {
        [$model] = $this->cms($type);
        $row = $model::query()->findOrFail($id);
        Audit::record("cms.{$type}.delete", $row);
        $row->delete();

        return response()->json(['ok' => true]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => Setting::publicValues() + ['logo' => EventView::image(Setting::get('logo_path'))]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand_name' => ['sometimes', 'string', 'max:60'], 'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_whatsapp' => ['sometimes', 'nullable', 'string', 'max:40'], 'contact_email' => ['sometimes', 'nullable', 'email'],
            'contact_address' => ['sometimes', 'nullable', 'string', 'max:300'], 'contact_hours' => ['sometimes', 'nullable', 'string', 'max:120'],
            'facebook_url' => ['sometimes', 'nullable', 'url', 'max:300'], 'instagram_url' => ['sometimes', 'nullable', 'url', 'max:300'],
            'youtube_url' => ['sometimes', 'nullable', 'url', 'max:300'], 'linkedin_url' => ['sometimes', 'nullable', 'url', 'max:300'], 'x_url' => ['sometimes', 'nullable', 'url', 'max:300'], 'trade_license' => ['sometimes', 'nullable', 'string', 'max:120'],
            'refund_guarantee_bn' => ['sometimes', 'string', 'max:300'], 'refund_guarantee_en' => ['sometimes', 'string', 'max:300'],
            'sms_enabled' => ['sometimes', 'boolean'], 'maintenance_mode' => ['sometimes', 'boolean'], 'block_ai_crawlers' => ['sometimes', 'boolean'],
            'featured_event_ids' => ['sometimes', 'array'], 'featured_event_ids.*' => ['string', 'size:26'],
            'home_blocks' => ['sometimes', 'array'], 'home_blocks.*' => ['string', 'max:30'],
        ]);
        $before = collect(Setting::allWithDefaults())->only(array_keys($data))->all();
        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }
        Audit::record('settings.update', 'Setting:global', $before, $data);

        return response()->json(['data' => Setting::publicValues() + ['logo' => EventView::image(Setting::get('logo_path'))]]);
    }

    public function uploadImage(Request $request, ImageService $images): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'], 'folder' => ['nullable', 'in:posts,venues,cms']]);
        $path = $images->storePublicImage($request->file('file'), $request->input('folder', 'cms'));

        return response()->json(['path' => $path, 'url' => EventView::image($path)]);
    }
}
