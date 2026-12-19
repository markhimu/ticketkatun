<?php

namespace App\Services;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Jobs\RenderBatchPdf;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Models\TicketType;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates every ticket up front (spec §9.1). Idempotent: it only creates what the allocations
 * require beyond the tickets that already exist, so running it twice creates nothing new.
 */
final class TicketGenerator
{
    public const CHUNK = 500;

    public function __construct(private readonly AllocationValidator $validator) {}

    /**
     * @return array{created:int, batches:int[]}
     */
    public function generate(Event $event, ?string $userId): array
    {
        $lock = Cache::lock("event:{$event->id}:generate", 300);
        if (! $lock->get()) {
            throw new ApiException('GENERATION_IN_PROGRESS', 'Ticket generation is already running for this event.', 409);
        }

        try {
            $event = Event::query()->withoutGlobalScopes()->with('ticketTypes.allocations')->findOrFail($event->id);
            $this->validator->assertValid($event);

            $plan = $this->plan($event);
            $needed = array_sum(array_column($plan, 'count'));
            $existingNonVoid = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('status', '!=', TicketStatus::Void->value)->count();
            if ($existingNonVoid + $needed > $event->capacity) {
                throw new ApiException('CAPACITY_EXCEEDED', 'Total tickets would exceed the event capacity.', 422, ['capacity' => $event->capacity, 'existing' => $existingNonVoid, 'requested' => $needed]);
            }

            $created = 0;
            $batchIds = [];
            foreach ($plan as $part) {
                if ($part['count'] <= 0) {
                    continue;
                }
                [$n, $batchId] = $this->createTickets($event, $part['type'], $part['channel'], $part['count'], $userId);
                $created += $n;
                if ($batchId) {
                    $batchIds[] = $batchId;
                }
            }

            Event::query()->withoutGlobalScopes()->whereKey($event->id)->update(['tickets_generated_at' => now()]);
            if ($created > 0) {
                Audit::record('tickets.generate', $event, null, ['created' => $created, 'batches' => $batchIds], $event->organization_id);
            }
            foreach ($batchIds as $id) {
                RenderBatchPdf::dispatch($id)->afterCommit();
            }

            return ['created' => $created, 'batches' => $batchIds];
        } finally {
            $lock->release();
        }
    }

    /** Missing tickets per (type, channel), in serial order: ticket-type order, then channel order. */
    public function plan(Event $event): array
    {
        $channels = $event->setting('serial_order') === 'offline_first' ? ['offline', 'online'] : ['online', 'offline'];
        $existing = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('status', '!=', 'void')
            ->selectRaw('ticket_type_id, channel, COUNT(*) c')->groupBy('ticket_type_id', 'channel')->get()
            ->mapWithKeys(fn ($r) => [$r->ticket_type_id.':'.$r->channel->value => (int) $r->getAttribute('c')]);

        $plan = [];
        foreach ($event->ticketTypes as $type) {
            foreach ($channels as $channel) {
                $want = $type->allocation($channel);
                $have = $existing[$type->id.':'.$channel] ?? 0;
                $plan[] = ['type' => $type, 'channel' => $channel, 'count' => max(0, $want - $have)];
            }
        }

        return $plan;
    }

    /**
     * Reserve a contiguous serial block under a row lock, then insert in chunks of 500.
     *
     * @return array{0:int,1:?int}
     */
    public function createTickets(Event $event, TicketType $type, string $channel, int $count, ?string $userId, bool $withBatch = true): array
    {
        $channelEnum = TicketChannel::from($channel);
        $status = TicketStateMachine::initialStatus($channelEnum, (bool) $event->setting('offline_activation_required'));

        [$from, $batchId] = DB::transaction(function () use ($event, $type, $channel, $count, $userId, $withBatch) {
            $next = (int) DB::table('events')->where('id', $event->id)->lockForUpdate()->value('next_serial');
            DB::table('events')->where('id', $event->id)->update(['next_serial' => $next + $count]);
            $batchId = null;
            if ($channel === 'offline' && $withBatch) {
                $batchId = TicketBatch::create([
                    'event_id' => $event->id, 'ticket_type_id' => $type->id, 'channel' => 'offline',
                    'serial_from' => $next, 'serial_to' => $next + $count - 1, 'count' => $count,
                    'layout' => $event->setting('print_layout'), 'status' => 'queued', 'created_by' => $userId,
                ])->id;
            }

            return [$next, $batchId];
        });

        $now = now();
        for ($offset = 0; $offset < $count; $offset += self::CHUNK) {
            $rows = [];
            $n = min(self::CHUNK, $count - $offset);
            for ($i = 0; $i < $n; $i++) {
                $rows[] = [
                    'id' => (string) Str::ulid(),
                    'event_id' => $event->id,
                    'ticket_type_id' => $type->id,
                    'serial' => $from + $offset + $i,
                    'channel' => $channel,
                    'status' => $status->value,
                    'token_version' => 1,
                    'batch_id' => $batchId,
                    'activated_at' => $status === TicketStatus::Active ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::transaction(fn () => TicketStateMachine::insertNew($rows));
        }

        return [$count, $batchId];
    }
}
