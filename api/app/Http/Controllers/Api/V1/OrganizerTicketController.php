<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireRecentPassword;
use App\Http\Requests\BulkStatusRequest;
use App\Http\Requests\OverrideRequest;
use App\Http\Requests\ReallocateRequest;
use App\Http\Requests\RefundRequest;
use App\Jobs\BulkStatusJob;
use App\Jobs\RenderBatchPdf;
use App\Models\AuditLog;
use App\Models\CheckinOverride;
use App\Models\Event;
use App\Models\EventAnalytics;
use App\Models\FraudFlag;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ScanLog;
use App\Models\Settlement;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Models\VerifyView;
use App\Services\Notifier;
use App\Services\RefundService;
use App\Services\SettlementService;
use App\Services\TicketOperations;
use App\Services\TicketPdfRenderer;
use App\Services\TicketPresenter;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Money;
use App\Support\OrderCode;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizerTicketController extends Controller
{
    public function __construct(private readonly TicketOperations $ops, private readonly TicketPresenter $presenter) {}

    private function ticket(Event $event, string $id): Ticket
    {
        return Ticket::query()->where('event_id', $event->id)->findOrFail($id);
    }

    // ---- Batches -------------------------------------------------------------

    public function batches(Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        return response()->json(['data' => TicketBatch::query()->where('event_id', $event->id)->with('event:id')->latest('id')->get()
            ->map(fn ($b) => $b->only(['id', 'ticket_type_id', 'channel', 'serial_from', 'serial_to', 'count', 'layout', 'status', 'error', 'downloaded_count', 'last_downloaded_at', 'created_at'])
                + ['files' => count($b->files ?? [])])]);
    }

    /** Issues a 15-minute signed URL (password re-entry + permission required). */
    public function batchDownloadUrl(Request $request, Event $event, int $batchId): JsonResponse
    {
        Gate::authorize('downloadPdf', $event);
        $batch = TicketBatch::query()->where('event_id', $event->id)->findOrFail($batchId);
        if ($batch->status !== 'ready' || ! $batch->zip_path) {
            throw new ApiException('BATCH_NOT_READY', 'The PDF files are still being generated.', 409);
        }

        return response()->json(['url' => URL::temporarySignedRoute('batches.download', now()->addMinutes(15), ['batch' => $batch->id, 'user' => $request->user()->id])]);
    }

    public function rerender(Event $event, int $batchId): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $batch = TicketBatch::query()->where('event_id', $event->id)->findOrFail($batchId);
        $batch->forceFill(['status' => 'queued', 'layout' => $event->setting('print_layout')])->save();
        RenderBatchPdf::dispatch($batch->id);

        return response()->json(['ok' => true]);
    }

    // ---- Bulk activate / deactivate -----------------------------------------

    public function bulkPreview(BulkStatusRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('bulkStatus', $event);

        return response()->json(['data' => $this->ops->previewBulk($event, $request->validated(), $request->input('action'))]);
    }

    public function bulkApply(BulkStatusRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('bulkStatus', $event);
        $preview = $this->ops->previewBulk($event, $request->validated(), $request->input('action'));
        if ($preview['will_change'] > config('ticketkatun.bulk_queue_threshold')) {
            BulkStatusJob::dispatch($event->id, $request->validated(), $request->input('action'), $request->user()->id);

            return response()->json(['queued' => true, 'data' => $preview], 202);
        }

        return response()->json(['data' => $this->ops->bulk($event, $request->validated(), $request->input('action'), $request->user())]);
    }

    public function setActivationRequired(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('bulkStatus', $event);
        $request->validate(['required' => ['required', 'boolean']]);

        return response()->json(['data' => $this->ops->setActivationRequired($event, $request->boolean('required'), $request->user())]);
    }

    public function reallocate(ReallocateRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('generateTickets', $event);

        return response()->json(['data' => $this->ops->reallocate($event, (int) $request->input('ticket_type_id'), $request->input('direction'), (int) $request->input('quantity'), $request->user(), $request->boolean('void_printed'))]);
    }

    // ---- Tickets ---------------------------------------------------------------

    public function search(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        $request->validate([
            'serial' => ['nullable', 'integer', 'min:1'], 'phone_last4' => ['nullable', 'digits:4'], 'phone' => ['nullable', 'string', 'max:20'],
            'order_code' => ['nullable', 'string', 'max:16'], 'status' => ['nullable', 'in:available,reserved,inactive,active,used,void'],
            'channel' => ['nullable', 'in:online,offline'], 'ticket_type_id' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = Ticket::query()->where('event_id', $event->id)->with(['ticketType:id,name_en,name_bn', 'usedGate:id,name', 'seller:id,name', 'order:id,code']);
        $q->when($request->input('serial'), fn ($w, $s) => $w->where('serial', $s))
            ->when($request->input('status'), fn ($w, $s) => $w->where('status', $s))
            ->when($request->input('channel'), fn ($w, $s) => $w->where('channel', $s))
            ->when($request->input('ticket_type_id'), fn ($w, $s) => $w->where('ticket_type_id', $s))
            ->when($request->input('phone_last4'), fn ($w, $s) => $w->where('holder_phone_masked', 'like', '%'.$s))
            ->when($request->input('phone'), fn ($w, $p) => $w->where('holder_phone_hash', Phone::hash($p) ?? 'none'))
            ->when($request->input('order_code'), fn ($w, $c) => $w->whereHas('order', fn ($o) => $o->where('code', OrderCode::normalize($c))));
        $page = $q->orderBy('serial')->paginate(50);
        $total = $this->presenter->totalFor($event->id);

        return response()->json([
            'data' => collect($page->items())->map(fn (Ticket $t) => [
                'id' => $t->id, 'serial' => $t->serial, 'serial_label' => $t->serialLabel($total), 'ticket_type' => $t->ticketType->name_en,
                'channel' => $t->channel->value, 'status' => $t->status->value, 'holder_name' => $t->holder_name, 'holder_phone_masked' => $t->holder_phone_masked,
                'sold_at' => $t->sold_at?->toIso8601String(), 'seller' => $t->seller?->name, 'order_code' => $t->order?->code,
                'used_at' => $t->used_at?->toIso8601String(), 'used_gate' => $t->usedGate?->name, 'token_version' => $t->token_version, 'batch_id' => $t->batch_id,
            ]),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('view', $event);
        $t = $this->ticket($event, $ticketId);

        return response()->json(['data' => $this->presenter->forStaff($t) + [
            'holder_name' => $t->holder_name, 'token_version' => $t->token_version, 'manual_code' => $this->presenter->manualCode($t),
            'timeline' => $this->timeline($t),
        ]]);
    }

    /** generation → activation → scans → overrides, from logs. */
    public function timeline(Ticket $t): array
    {
        $items = collect();
        $items->push(['at' => $t->created_at?->toIso8601String(), 'type' => 'generated', 'detail' => $t->channel->value]);
        AuditLog::query()->where('subject_type', 'Ticket')->where('subject_id', $t->id)->get()
            ->each(fn ($a) => $items->push(['at' => $a->created_at?->toIso8601String(), 'type' => $a->action, 'detail' => $a->after]));
        ScanLog::query()->where('ticket_id', $t->id)->leftJoin('gates', 'gates.id', '=', 'scan_logs.gate_id')->leftJoin('users', 'users.id', '=', 'scan_logs.user_id')
            ->get(['scan_logs.created_at', 'scan_logs.result', 'scan_logs.kind', 'scan_logs.method', 'gates.name as gate', 'users.name as user'])
            ->each(fn ($s) => $items->push(['at' => Carbon::parse($s->created_at)->toIso8601String(), 'type' => $s->kind.'.'.$s->result, 'detail' => ['gate' => $s->getAttribute('gate'), 'by' => $s->getAttribute('user'), 'method' => $s->method]]));
        CheckinOverride::query()->where('ticket_id', $t->id)->get()
            ->each(fn ($o) => $items->push(['at' => Carbon::parse($o->created_at)->toIso8601String(), 'type' => 'override', 'detail' => ['reason' => $o->reason]]));
        if ($t->order_id) {
            $items->push(['at' => $t->sold_at?->toIso8601String(), 'type' => 'sold_online', 'detail' => null]);
        }

        return $items->sortBy('at')->values()->all();
    }

    public function reissue(Request $request, Event $event, string $ticketId, TicketPdfRenderer $renderer): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $t = $this->ops->reissue($this->ticket($event, $ticketId), $request->user(), $request->input('reason'));

        return response()->json(['data' => $this->presenter->forStaff($t) + ['token_version' => $t->token_version],
            'pdf_url' => URL::temporarySignedRoute('tickets.single-pdf', now()->addMinutes(15), ['ticket' => $t->id, 'user' => $request->user()->id])]);
    }

    public function void(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $data = $request->validate(['ticket_ids' => ['required', 'array', 'min:1', 'max:5000'], 'ticket_ids.*' => ['string', 'size:26'], 'reason' => ['required', 'string', 'min:5', 'max:255']]);
        $sold = Ticket::query()->where('event_id', $event->id)->whereIn('id', $data['ticket_ids'])->whereNotNull('order_id')->whereIn('status', ['active'])->exists();
        if ($sold) {
            throw new ApiException('USE_REFUND', 'Online-sold tickets are voided through a refund.', 422);
        }

        return response()->json(['voided' => $this->ops->voidTickets($event, $data['ticket_ids'], $data['reason'], $request->user())]);
    }

    public function override(OverrideRequest $request, Event $event, string $ticketId): JsonResponse
    {
        Gate::authorize('overrideCheckin', $event);
        $t = $this->ops->overrideCheckin($this->ticket($event, $ticketId), $request->user(), $request->input('reason'), $request->user()->isPlatformAdmin());

        return response()->json(['data' => $this->presenter->forStaff($t)]);
    }

    // ---- Live check-in dashboard (§12.5) -------------------------------------

    public function live(Event $event): JsonResponse
    {
        Gate::authorize('reports', $event);
        // Columns are table-qualified: the joins below add gates/ticket_types, which also have event_id.
        $base = Ticket::query()->where('tickets.event_id', $event->id);
        $entered = (clone $base)->where('tickets.status', 'used')->count();
        $valid = (clone $base)->whereIn('tickets.status', ['active', 'used'])->count();
        $byGate = (clone $base)->where('tickets.status', 'used')->leftJoin('gates', 'gates.id', '=', 'tickets.used_gate_id')
            ->selectRaw('COALESCE(gates.name, "—") gate, COUNT(*) c')->groupBy('gates.name')->pluck('c', 'gate');
        $byType = (clone $base)->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->selectRaw('ticket_types.name_en name, SUM(tickets.status = "used") entered, SUM(tickets.status IN ("active","used")) valid')
            ->groupBy('ticket_types.name_en')->get();
        $perMinute = ScanLog::query()->where('event_id', $event->id)->where('result', 'approved')->where('created_at', '>=', now()->subHour())
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m-%dT%H:%i:00Z') m, COUNT(*) c")->groupBy('m')->orderBy('m')->pluck('c', 'm');
        $last = ScanLog::query()->where('scan_logs.event_id', $event->id)->where('kind', 'checkin')
            ->leftJoin('tickets', 'tickets.id', '=', 'scan_logs.ticket_id')->leftJoin('gates', 'gates.id', '=', 'scan_logs.gate_id')
            ->latest('scan_logs.id')->limit(50)->get(['scan_logs.created_at', 'scan_logs.result', 'tickets.serial', 'gates.name as gate', 'scan_logs.method']);
        $problems = ScanLog::query()->where('scan_logs.event_id', $event->id)->whereIn('result', ['already_used', 'inactive', 'invalid_signature', 'stale_token', 'void', 'wrong_gate'])
            ->leftJoin('tickets', 'tickets.id', '=', 'scan_logs.ticket_id')
            ->selectRaw('scan_logs.result, tickets.serial, COUNT(*) c')->groupBy('scan_logs.result', 'tickets.serial')->orderByDesc('c')->limit(20)->get();
        $suspicious = ScanLog::query()->where('scan_logs.event_id', $event->id)->where('kind', 'checkin')->whereNotNull('ticket_id')
            ->join('tickets', 'tickets.id', '=', 'scan_logs.ticket_id')
            ->selectRaw('tickets.serial, COUNT(*) c')->groupBy('tickets.serial')->having('c', '>', 3)->orderByDesc('c')->limit(20)->get();

        return response()->json([
            'entered' => $entered, 'valid_total' => $valid, 'by_gate' => $byGate, 'by_type' => $byType, 'per_minute' => $perMinute,
            'last_scans' => $last, 'problems' => $problems, 'suspicious' => $suspicious,
            'flags' => FraudFlag::query()->where('event_id', $event->id)->whereNull('resolved_at')->latest()->limit(20)->get(['id', 'type', 'message', 'created_at']),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    // ---- Orders, attendees, exports --------------------------------------------

    public function orders(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('reports', $event);
        $request->validate(['status' => ['nullable', 'string', 'max:20'], 'code' => ['nullable', 'string', 'max:16'], 'phone_last4' => ['nullable', 'digits:4']]);
        $page = Order::query()->where('event_id', $event->id)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('code'), fn ($q, $c) => $q->where('code', OrderCode::normalize($c)))
            ->when($request->input('phone_last4'), fn ($q, $s) => $q->where('buyer_phone_masked', 'like', '%'.$s))
            ->withCount('tickets')->latest()->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (Order $o) => [
                'id' => $o->id, 'code' => $o->code, 'status' => $o->status->value, 'buyer_name' => $o->buyer_name, 'buyer_phone_masked' => $o->buyer_phone_masked,
                'tickets' => $o->tickets_count, 'total' => Money::present($o->total_paisa), 'organizer_net' => Money::present($o->organizer_net_paisa),
                'gateway' => $o->gateway, 'paid_at' => $o->paid_at?->toIso8601String(), 'created_at' => $o->created_at?->toIso8601String(),
            ]),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * CSV of attendees. Masked phones by default; full phones only for the owner with a
     * recent password confirmation (route middleware) — audited either way.
     */
    public function export(Request $request, Event $event): StreamedResponse
    {
        Gate::authorize('reports', $event);
        $full = $request->boolean('full_phones');
        if ($full) {
            Gate::authorize('exportFullPhones', $event);
            RequireRecentPassword::assertFresh($request);
        }
        Audit::record('export.attendees', $event, null, ['full_phones' => $full], $event->organization_id);
        $total = $this->presenter->totalFor($event->id);

        return response()->streamDownload(function () use ($event, $full, $total) {
            $rows = [];
            Ticket::query()->where('event_id', $event->id)->whereIn('status', ['active', 'used', 'void'])->whereNotNull('sold_at')
                ->with(['ticketType:id,name_en', 'order:id,code', 'seller:id,name', 'usedGate:id,name'])->orderBy('serial')
                ->chunk(1000, function ($chunk) use (&$rows, $full, $total) {
                    foreach ($chunk as $t) {
                        $rows[] = [$t->serialLabel($total), $t->ticketType->name_en, $t->channel->value, $t->status->value, $t->holder_name,
                            $full ? Phone::local($t->holder_phone) : $t->holder_phone_masked, $t->order?->code, $t->seller?->name,
                            $t->sale_method, $t->sale_amount_paisa !== null ? $t->sale_amount_paisa / 100 : null, $t->sold_at?->toDateTimeString(),
                            $t->used_at?->toDateTimeString(), $t->usedGate?->name];
                    }
                });
            echo Csv::build(['serial', 'ticket_type', 'channel', 'status', 'holder_name', 'phone', 'order', 'seller', 'method', 'amount_bdt', 'sold_at', 'used_at', 'gate'], $rows);
        }, 'attendees-'.$event->slug.'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    public function reports(Event $event): JsonResponse
    {
        Gate::authorize('reports', $event);
        $tz = '+06:00';
        $salesByDay = Ticket::query()->where('event_id', $event->id)->whereNotNull('sold_at')->whereIn('status', ['active', 'used'])
            ->selectRaw("DATE(CONVERT_TZ(sold_at, '+00:00', '{$tz}')) d, channel, COUNT(*) c, SUM(sale_amount_paisa) s")->groupBy('d', 'channel')->orderBy('d')->get();
        $byType = Ticket::query()->where('tickets.event_id', $event->id)->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->selectRaw('ticket_types.name_en name, tickets.channel, tickets.status, COUNT(*) c')->groupBy('ticket_types.name_en', 'tickets.channel', 'tickets.status')->get();
        $bySeller = Ticket::query()->where('tickets.event_id', $event->id)->where('channel', 'offline')->whereNotNull('sold_by_user_id')
            ->join('users', 'users.id', '=', 'tickets.sold_by_user_id')
            ->selectRaw('users.name, tickets.sale_method, COUNT(*) c, SUM(tickets.sale_amount_paisa) s')->groupBy('users.name', 'tickets.sale_method')->get();
        $checkin = ScanLog::query()->where('event_id', $event->id)->where('kind', 'checkin')->selectRaw('result, COUNT(*) c')->groupBy('result')->pluck('c', 'result');
        $views = VerifyView::query()->whereIn('ticket_id', Ticket::query()->where('event_id', $event->id)->select('id'))->count();
        $analytics = EventAnalytics::query()->where('event_id', $event->id)->orderBy('date')->get(['date', 'views', 'checkout_starts', 'orders']);
        $online = Order::query()->where('event_id', $event->id)->whereIn('status', ['paid', 'partially_refunded', 'refunded']);
        $refunds = SettlementService::organizerRefunds($event->id);
        $offline = SettlementService::offlineMoney($event->id);

        return response()->json([
            'sales_by_day' => $salesByDay, 'by_type' => $byType, 'by_seller' => $bySeller, 'checkin' => $checkin,
            'verify_views' => $views, 'analytics' => $analytics,
            'online' => [
                'orders' => (clone $online)->where('status', '!=', 'refunded')->count(),
                // Same basis as the settlement: price after promo discount, refunds the organizer bears taken off.
                'gross' => Money::present((int) (clone $online)->sum(DB::raw('subtotal_paisa - discount_paisa'))),
                'fees' => Money::present((int) (clone $online)->sum('platform_fee_paisa')),
                'gateway_fees' => Money::present((int) (clone $online)->sum('gateway_fee_paisa')),
                'refunds' => Money::present($refunds),
                'net' => Money::present((int) (clone $online)->sum('organizer_net_paisa') - $refunds),
            ],
            'offline' => [
                'tickets' => $offline['tickets'], 'complimentary' => $offline['complimentary'],
                'collected' => Money::present($offline['collected']), 'due' => Money::present($offline['due']),
            ],
        ]);
    }

    /**
     * Owner asks for a settlement of one event. Allowed only after the hold period; prepares the
     * statement (draft) and alerts TicketKatun finance, who approve and pay it.
     */
    public function requestSettlement(Request $request, SettlementService $settlements): JsonResponse
    {
        $data = $request->validate(['event_id' => ['required', 'string', 'size:26']]);
        $event = Event::query()->findOrFail($data['event_id']);
        Gate::authorize('viewFinance', $event->organization);
        $s = $settlements->generate($event);
        $s->forceFill(['requested_at' => now(), 'requested_by' => $request->user()->id])->save();
        app(Notifier::class)->alertAdmin('settlement_requested', ['event' => $event->title_en, 'net' => Money::format((int) $s->net_payable_paisa)]);
        Audit::record('settlement.request', $s, null, ['event' => $event->title_en, 'net_payable_paisa' => $s->net_payable_paisa], $event->organization_id);

        return response()->json(['data' => $s->load('event:id,title_en,slug')], 201);
    }

    public function settlements(Request $request): JsonResponse
    {
        return response()->json([
            'settlements' => Settlement::query()->with('event:id,title_en,slug')->latest()->get(),
            'invoices' => Invoice::query()->latest()->get(),
        ]);
    }

    public function settlementCsv(int $id): Response
    {
        $s = Settlement::query()->with('event')->findOrFail($id);
        $csv = Csv::build(['event', 'period_from', 'period_to', 'gross_online_bdt', 'platform_fee_bdt', 'gateway_fee_bdt', 'refunds_bdt', 'offline_fee_invoiced_bdt', 'net_payable_bdt', 'status', 'payout_reference'], [[
            $s->event->title_en, $s->period_from, $s->period_to, $s->gross_online_paisa / 100, $s->platform_fee_paisa / 100, $s->gateway_fee_paisa / 100,
            $s->refunds_paisa / 100, $s->offline_fee_invoiced_paisa / 100, $s->net_payable_paisa / 100, $s->status, $s->payout_reference,
        ]]);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="settlement-'.$s->id.'.csv"']);
    }

    public function requestRefund(RefundRequest $request, Event $event, string $orderId, RefundService $refunds): JsonResponse
    {
        Gate::authorize('requestRefund', $event);
        $order = Order::query()->where('event_id', $event->id)->findOrFail($orderId);
        $refund = $refunds->request($order, $request->input('ticket_ids', []), $request->input('reason'), $request->user());

        return response()->json(['data' => $refund], 201);
    }
}
