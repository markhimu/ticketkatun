<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EventStatus;
use App\Enums\OrgRole;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AllocationsRequest;
use App\Http\Requests\EventRequest;
use App\Http\Requests\GateRequest;
use App\Http\Requests\PromoCodeRequest;
use App\Http\Requests\SellerRangeRequest;
use App\Http\Requests\StaffAssignRequest;
use App\Http\Requests\TicketTypeRequest;
use App\Models\City;
use App\Models\Event;
use App\Models\EventSlugHistory;
use App\Models\EventStaff;
use App\Models\Gate as GateModel;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\PromoCode;
use App\Models\SellerRange;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\AllocationValidator;
use App\Services\ImageService;
use App\Services\TicketGenerator;
use App\Support\Audit;
use App\Support\EventSettings;
use App\Support\EventView;
use App\Support\HtmlSanitizer;
use App\Support\Money;
use App\Support\OrgContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrganizerEventController extends Controller
{
    public function __construct(private readonly OrgContext $ctx) {}

    public function index(Request $request): JsonResponse
    {
        $events = Event::query()->with(['city', 'category'])->withCount([
            'tickets as tickets_total',
            'tickets as tickets_sold' => fn ($q) => $q->whereIn('status', ['active', 'used']),
            'tickets as tickets_used' => fn ($q) => $q->where('status', 'used'),
        ])->orderByDesc('starts_at')->get();

        return response()->json(['data' => $events->map(fn (Event $e) => [
            'id' => $e->id, 'slug' => $e->slug, 'title_bn' => $e->title_bn, 'title_en' => $e->title_en, 'status' => $e->status->value,
            'starts_at' => $e->starts_at->toIso8601String(), 'capacity' => $e->capacity, 'city' => $e->city?->name_en, 'category' => $e->category?->name_en,
            'tickets_total' => (int) $e->getAttribute('tickets_total'), 'tickets_sold' => (int) $e->getAttribute('tickets_sold'), 'tickets_used' => (int) $e->getAttribute('tickets_used'),
            'tickets_generated_at' => $e->tickets_generated_at?->toIso8601String(),
        ])]);
    }

    public function show(Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        $event->load(['ticketTypes.allocations', 'gates', 'category', 'city', 'venue']);

        return response()->json(['data' => $this->present($event)]);
    }

    private function present(Event $e): array
    {
        $counts = Ticket::query()->where('event_id', $e->id)->selectRaw('ticket_type_id, channel, status, COUNT(*) c')
            ->groupBy('ticket_type_id', 'channel', 'status')->get();

        return $e->only(['id', 'slug', 'category_id', 'venue_id', 'city_id', 'title_bn', 'title_en', 'summary_bn', 'summary_en', 'description_bn', 'description_en',
            'lineup', 'timezone', 'capacity', 'visibility', 'age_limit', 'terms_bn', 'terms_en', 'faq', 'seo_title', 'seo_description', 'cancelled_reason', 'is_featured', 'queue_enabled'])
            + [
                'status' => $e->status->value,
                'starts_at' => $e->starts_at?->toIso8601String(), 'ends_at' => $e->ends_at?->toIso8601String(), 'doors_open_at' => $e->doors_open_at?->toIso8601String(),
                'sales_start_at' => $e->sales_start_at?->toIso8601String(), 'sales_end_at' => $e->sales_end_at?->toIso8601String(), 'sales_phase' => $e->salesPhase(),
                'cover_image' => EventView::image($e->cover_image), 'og_image' => EventView::image($e->og_image),
                'settings' => $e->settingsDto()->toArray(),
                'tickets_generated_at' => $e->tickets_generated_at?->toIso8601String(),
                'ticket_types' => $e->ticketTypes->map(fn (TicketType $t) => $t->only(['id', 'name_bn', 'name_en', 'description', 'price_paisa', 'quantity', 'min_per_order', 'max_per_order', 'sort', 'is_hidden', 'color'])
                    + [
                        'price' => Money::present((int) $t->price_paisa),
                        'sales_start_at' => $t->sales_start_at?->toIso8601String(), 'sales_end_at' => $t->sales_end_at?->toIso8601String(),
                        'allocation' => ['online' => $t->allocation('online'), 'offline' => $t->allocation('offline')],
                        'counts' => $counts->where('ticket_type_id', $t->id)->groupBy(fn ($r) => $r->channel->value)->map(fn ($g) => $g->mapWithKeys(fn ($r) => [$r->status->value => (int) $r->getAttribute('c')])),
                    ]),
                'gates' => $e->gates,
                'allocation_errors' => app(AllocationValidator::class)->errors($e),
            ];
    }

    private function slugFor(array $data, ?Event $existing = null): string
    {
        $city = City::query()->find($data['city_id'] ?? $existing?->city_id);
        $year = Carbon::parse($data['starts_at'] ?? $existing?->starts_at)->year;
        $base = Str::slug(($data['title_en'] ?? $existing->title_en).' '.($city->slug ?? '').' '.$year) ?: 'event-'.$year;
        $base = mb_substr($base, 0, 140);
        $slug = $base;
        $i = 2;
        while (Event::query()->withoutGlobalScopes()->withTrashed()->where('slug', $slug)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()
            || EventSlugHistory::query()->where('old_slug', $slug)->when($existing, fn ($q) => $q->where('event_id', '!=', $existing->id))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function clean(array $data): array
    {
        foreach (['description_bn', 'description_en'] as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = HtmlSanitizer::clean($data[$f]);
            }
        }
        foreach (['summary_bn', 'summary_en', 'terms_bn', 'terms_en'] as $f) {
            if (isset($data[$f])) {
                $data[$f] = strip_tags($data[$f]);
            }
        }
        if (isset($data['faq'])) {
            $data['faq'] = array_values(array_map(fn ($f) => array_map(fn ($v) => is_string($v) ? strip_tags($v) : $v, $f), $data['faq']));
        }

        return $data;
    }

    public function store(EventRequest $request): JsonResponse
    {
        $org = Organization::query()->findOrFail($this->ctx->id());
        Gate::authorize('createEvents', $org);
        $data = $this->clean($request->safe()->except('settings'));
        $event = new Event($data);
        $event->organization_id = $org->id;
        $event->slug = $this->slugFor($data);
        $event->status = EventStatus::Draft;
        $event->settings = EventSettings::from($request->input('settings', []))->toArray();
        $event->save();
        Audit::record('event.create', $event, null, ['title_en' => $event->title_en], $org->id);

        return response()->json(['data' => ['id' => $event->id, 'slug' => $event->slug]], 201);
    }

    public function update(EventRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        $data = $this->clean($request->safe()->except('settings'));
        $generated = Ticket::query()->where('event_id', $event->id)->where('status', '!=', 'void')->count();
        if (($data['capacity'] ?? $event->capacity) < $generated) {
            throw new ApiException('CAPACITY_BELOW_TICKETS', "Capacity cannot be lower than the {$generated} tickets already generated.", 422);
        }
        $before = $event->only(array_keys($data));
        $event->fill($data);
        if ($event->isDirty(['title_en', 'city_id', 'starts_at'])) {
            $newSlug = $this->slugFor($data, $event);
            if ($newSlug !== $event->slug) {
                EventSlugHistory::query()->firstOrCreate(['old_slug' => $event->slug], ['event_id' => $event->id]);
                $event->slug = $newSlug;
            }
        }
        if ($request->has('settings')) {
            $settings = array_merge($event->settings ?? [], $request->input('settings'));
            // Turning off offline activation is a bulk action with its own confirmed endpoint.
            $settings['offline_activation_required'] = $event->setting('offline_activation_required');
            if (array_key_exists('allow_manager_pdf_download', $request->input('settings')) && ! Gate::allows('downloadPdf', $event) && ! $request->user()->hasOrgRole($event->organization_id, OrgRole::Owner)) {
                unset($settings['allow_manager_pdf_download']);
            }
            $event->settings = EventSettings::from($settings)->toArray();
        }
        $dirty = array_keys($event->getDirty());
        $event->save();
        Audit::record('event.update', $event, array_intersect_key($before, array_flip($dirty)), array_intersect_key($event->only($dirty), array_flip($dirty)) + ['published' => $event->status === EventStatus::Published], $event->organization_id);

        return response()->json(['data' => ['id' => $event->id, 'slug' => $event->slug]]);
    }

    public function uploadImage(Request $request, Event $event, ImageService $images): JsonResponse
    {
        Gate::authorize('update', $event);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'], 'kind' => ['required', 'in:cover,og,gallery']]);
        $path = $images->storePublicImage($request->file('file'), 'events/'.$event->id, $request->input('kind') === 'og' ? 1200 : 1920);
        match ($request->input('kind')) {
            'cover' => $event->cover_image = $path,
            'og' => $event->og_image = $path,
            default => $event->gallery = array_slice(array_merge($event->gallery ?? [], [$path]), 0, 20),
        };
        if ($request->input('kind') === 'cover' && ! $event->og_image) {
            $event->og_image = $images->generateOgImage($path, $event->title_en, $event->setting('accent_color'));
        }
        $event->save();

        return response()->json(['path' => EventView::image($path)]);
    }

    /** Draft → pending_review, or published directly for trusted organizers (§16). */
    public function submit(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        if (! in_array($event->status, [EventStatus::Draft, EventStatus::PendingReview], true)) {
            throw new ApiException('NOT_DRAFT', 'Only draft events can be submitted.', 422);
        }
        $org = $event->organization;
        $owners = User::query()->whereIn('id', OrganizationMember::query()->where('organization_id', $org->id)->where('role', 'owner')->where('is_active', true)->select('user_id'))->get();
        if ($owners->contains(fn (User $u) => ! $u->hasTwoFactorEnabled())) {
            throw new ApiException('OWNER_2FA_REQUIRED', 'The organization owner must turn on two-factor authentication before an event can go live.', 422);
        }
        $event->loadMissing('ticketTypes.allocations');
        if ($errors = app(AllocationValidator::class)->errors($event)) {
            throw new ApiException('INVALID_ALLOCATIONS', $errors[0], 422, ['errors' => $errors]);
        }
        $publishedBefore = Event::query()->where('organization_id', $org->id)->whereNotNull('published_at')->count();
        $auto = $org->isApproved() && ($org->is_trusted || $publishedBefore >= 3);
        $event->status = $auto ? EventStatus::Published : EventStatus::PendingReview;
        if ($auto) {
            $event->published_at = now();
        }
        $event->save();
        Audit::record($auto ? 'event.publish' : 'event.submit', $event, null, ['status' => $event->status->value], $org->id);

        return response()->json(['data' => ['status' => $event->status->value]]);
    }

    public function setStatus(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        $request->validate(['status' => ['required', 'in:sales_paused,published,postponed,completed'], 'reason' => ['nullable', 'string', 'max:500']]);
        $to = EventStatus::from($request->input('status'));
        $allowed = [
            'published' => ['sales_paused', 'postponed', 'completed'],
            'sales_paused' => ['published', 'postponed', 'completed'],
            'postponed' => ['published', 'sales_paused', 'completed'],
        ];
        if (! in_array($to->value, $allowed[$event->status->value] ?? [], true)) {
            throw new ApiException('INVALID_STATUS', 'This status change is not allowed. Cancellation goes through TicketKatun support.', 422);
        }
        $before = $event->status->value;
        $event->status = $to;
        $event->save();
        Audit::record('event.status', $event, ['status' => $before], ['status' => $to->value, 'reason' => $request->input('reason')], $event->organization_id);

        return response()->json(['data' => ['status' => $to->value]]);
    }

    /** Organizer asks for cancellation; admin approves and refunds (§15.5). */
    public function requestCancel(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('requestRefund', $event);
        $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $event->forceFill(['cancelled_reason' => $request->input('reason')])->save();
        Audit::record('event.cancel_request', $event, null, ['reason' => $request->input('reason')], $event->organization_id);

        return response()->json(['ok' => true]);
    }

    // ---- Ticket types & allocations ------------------------------------------------

    public function storeType(TicketTypeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        $type = new TicketType($request->validated());
        $type->event_id = $event->id;
        $type->save();
        $type->allocations()->create(['channel' => 'online', 'quantity' => $type->quantity]);
        $type->allocations()->create(['channel' => 'offline', 'quantity' => 0]);
        Audit::record('ticket_type.create', $type, null, $type->only(['name_en', 'price_paisa', 'quantity']), $event->organization_id);

        return response()->json(['data' => ['id' => $type->id]], 201);
    }

    public function updateType(TicketTypeRequest $request, Event $event, int $typeId): JsonResponse
    {
        Gate::authorize('update', $event);
        $type = $event->ticketTypes()->findOrFail($typeId);
        $data = $request->validated();
        $existing = Ticket::query()->where('ticket_type_id', $type->id)->where('status', '!=', 'void')->count();
        if (isset($data['quantity']) && $data['quantity'] < $existing) {
            throw new ApiException('QUANTITY_BELOW_TICKETS', "{$existing} tickets of this type already exist. Void tickets first to reduce the quantity.", 422);
        }
        $before = $type->only(array_keys($data));
        $type->fill($data)->save();
        if ($type->wasChanged('quantity')) {
            // Keep Σ allocations = quantity by adjusting the online share.
            $offline = $type->allocation('offline');
            $type->allocations()->updateOrCreate(['channel' => 'online'], ['quantity' => max(0, $type->quantity - $offline)]);
        }
        Audit::record('ticket_type.update', $type, $before, $type->only(array_keys($data)), $event->organization_id);

        return response()->json(['ok' => true]);
    }

    public function deleteType(Event $event, int $typeId): JsonResponse
    {
        Gate::authorize('update', $event);
        $type = $event->ticketTypes()->findOrFail($typeId);
        if (Ticket::query()->where('ticket_type_id', $type->id)->exists()) {
            throw new ApiException('TYPE_HAS_TICKETS', 'Tickets of this type already exist; hide it instead.', 422);
        }
        $type->delete();
        Audit::record('ticket_type.delete', 'TicketType:'.$typeId, null, null, $event->organization_id);

        return response()->json(['ok' => true]);
    }

    public function allocations(AllocationsRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $types = $event->ticketTypes()->with('allocations')->get()->keyBy('id');
        DB::transaction(function () use ($request, $types, $event) {
            foreach ($request->input('allocations') as $row) {
                $type = $types[$row['ticket_type_id']] ?? throw ApiException::notFound('Ticket type not found.');
                if ((int) $row['online'] + (int) $row['offline'] !== (int) $type->quantity) {
                    throw new ApiException('ALLOCATION_MISMATCH', "Online + offline must equal {$type->quantity} for {$type->name_en}.", 422);
                }
                foreach (['online', 'offline'] as $ch) {
                    $have = Ticket::query()->where('ticket_type_id', $type->id)->where('channel', $ch)->where('status', '!=', 'void')->count();
                    if ((int) $row[$ch] < $have) {
                        throw new ApiException('ALLOCATION_BELOW_TICKETS', "{$have} {$ch} tickets of {$type->name_en} already exist. Use reallocation to move them.", 422);
                    }
                    $type->allocations()->updateOrCreate(['channel' => $ch], ['quantity' => (int) $row[$ch]]);
                }
            }
            Audit::record('allocations.update', $event, null, ['allocations' => $request->input('allocations')], $event->organization_id);
        });
        $event->load('ticketTypes.allocations');

        return response()->json(['errors' => app(AllocationValidator::class)->errors($event)]);
    }

    public function generationPlan(Event $event, TicketGenerator $generator): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $event->load('ticketTypes.allocations');

        return response()->json([
            'plan' => collect($generator->plan($event))->map(fn ($p) => ['ticket_type_id' => $p['type']->id, 'name_en' => $p['type']->name_en, 'channel' => $p['channel'], 'count' => $p['count']]),
            'errors' => app(AllocationValidator::class)->errors($event),
        ]);
    }

    public function generate(Request $request, Event $event, TicketGenerator $generator): JsonResponse
    {
        Gate::authorize('generateTickets', $event);
        $request->validate(['serial_order' => ['nullable', 'in:online_first,offline_first']]);
        if ($request->filled('serial_order') && ! $event->tickets_generated_at) {
            $s = $event->settings ?? [];
            $s['serial_order'] = $request->input('serial_order');
            $event->forceFill(['settings' => EventSettings::from($s)->toArray()])->save();
        }

        return response()->json(['data' => $generator->generate($event, $request->user()->id)]);
    }

    // ---- Gates, staff, ranges, promo codes ---------------------------------------------

    public function storeGate(GateRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        $gate = new GateModel($request->validated());
        $gate->event_id = $event->id;
        $gate->save();
        Audit::record('gate.create', $gate, null, $gate->only(['name', 'allowed_ticket_type_ids']), $event->organization_id);

        return response()->json(['data' => $gate], 201);
    }

    public function updateGate(GateRequest $request, Event $event, int $gateId): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        $gate = $event->gates()->findOrFail($gateId);
        $gate->fill($request->validated())->save();
        Audit::record('gate.update', $gate, null, $gate->only(['name', 'allowed_ticket_type_ids', 'is_active']), $event->organization_id);

        return response()->json(['data' => $gate]);
    }

    public function staff(Event $event): JsonResponse
    {
        Gate::authorize('manageStaff', $event);

        return response()->json([
            'assignments' => EventStaff::query()->where('event_id', $event->id)->with(['member.user:id,name,phone', 'gate:id,name'])->get()
                ->map(fn ($a) => ['id' => $a->id, 'role' => $a->role, 'member_id' => $a->organization_member_id, 'name' => $a->member?->user?->name, 'gate' => $a->gate?->name, 'gate_id' => $a->gate_id]),
            'ranges' => SellerRange::query()->where('event_id', $event->id)->with('member.user:id,name')->get()
                ->map(fn ($r) => ['id' => $r->id, 'member_id' => $r->organization_member_id, 'name' => $r->member?->user?->name, 'ticket_type_id' => $r->ticket_type_id, 'serial_from' => $r->serial_from, 'serial_to' => $r->serial_to]),
        ]);
    }

    public function assignStaff(StaffAssignRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        $member = OrganizationMember::query()->where('organization_id', $event->organization_id)->findOrFail($request->input('organization_member_id'));
        $role = $request->input('role');
        if ($member->role->value !== $role && ! $member->role->isManagement()) {
            throw new ApiException('ROLE_MISMATCH', 'This team member does not have the '.$role.' role.', 422);
        }
        $gateId = $request->input('gate_id');
        if ($gateId && ! $event->gates()->whereKey($gateId)->exists()) {
            throw ApiException::notFound('Gate not found.');
        }
        $a = EventStaff::query()->firstOrCreate(['event_id' => $event->id, 'organization_member_id' => $member->id, 'role' => $role, 'gate_id' => $gateId]);
        // Reassignment re-enables an account that auto-disabled after a past event.
        $member->user()->update(['disabled_after' => null]);
        Audit::record('staff.assign', $a, null, ['member_id' => $member->id, 'role' => $role, 'gate_id' => $gateId], $event->organization_id);

        return response()->json(['data' => ['id' => $a->id]], 201);
    }

    public function unassignStaff(Event $event, int $id): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        EventStaff::query()->where('event_id', $event->id)->findOrFail($id)->delete();
        Audit::record('staff.unassign', 'EventStaff:'.$id, null, null, $event->organization_id);

        return response()->json(['ok' => true]);
    }

    public function storeRange(SellerRangeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        $member = OrganizationMember::query()->where('organization_id', $event->organization_id)->where('role', 'seller')->findOrFail($request->input('organization_member_id'));
        $overlap = SellerRange::query()->where('event_id', $event->id)->where('organization_member_id', '!=', $member->id)
            ->where('serial_from', '<=', $request->input('serial_to'))->where('serial_to', '>=', $request->input('serial_from'))->exists();
        if ($overlap) {
            throw new ApiException('RANGE_OVERLAP', 'This serial range overlaps another seller\'s range.', 422);
        }
        $range = SellerRange::create($request->validated() + ['event_id' => $event->id]);
        Audit::record('seller_range.create', $range, null, $range->only(['organization_member_id', 'serial_from', 'serial_to']), $event->organization_id);

        return response()->json(['data' => $range], 201);
    }

    public function deleteRange(Event $event, int $id): JsonResponse
    {
        Gate::authorize('manageStaff', $event);
        SellerRange::query()->where('event_id', $event->id)->findOrFail($id)->delete();
        Audit::record('seller_range.delete', 'SellerRange:'.$id, null, null, $event->organization_id);

        return response()->json(['ok' => true]);
    }

    public function promoCodes(Event $event): JsonResponse
    {
        Gate::authorize('update', $event);

        return response()->json(['data' => $event->promoCodes()->get()]);
    }

    public function storePromo(PromoCodeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        $data = $request->validated();
        $data['code'] = strtoupper($data['code']);
        if ($data['type'] === 'percent' && $data['value'] > 100) {
            throw new ApiException('INVALID_PROMO', 'Percent discounts cannot exceed 100.', 422);
        }
        if (PromoCode::query()->where('event_id', $event->id)->where('code', $data['code'])->exists()) {
            throw new ApiException('PROMO_EXISTS', 'This code already exists.', 422);
        }
        $promo = new PromoCode($data);
        $promo->event_id = $event->id;
        $promo->save();
        Audit::record('promo.create', $promo, null, $promo->only(['code', 'type', 'value']), $event->organization_id);

        return response()->json(['data' => $promo], 201);
    }

    public function updatePromo(Request $request, Event $event, int $id): JsonResponse
    {
        Gate::authorize('update', $event);
        $promo = $event->promoCodes()->findOrFail($id);
        $promo->fill($request->validate(['is_active' => ['sometimes', 'boolean'], 'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1'], 'ends_at' => ['sometimes', 'nullable', 'date']]))->save();
        Audit::record('promo.update', $promo, null, $promo->only(['is_active', 'max_uses', 'ends_at']), $event->organization_id);

        return response()->json(['data' => $promo]);
    }
}
