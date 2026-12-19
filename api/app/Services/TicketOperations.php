<?php

namespace App\Services;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Jobs\RenderBatchPdf;
use App\Models\Account;
use App\Models\CheckinOverride;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Organizer/admin ticket operations: bulk activate/deactivate, reallocation, reissue, void,
 * check-in override. All status writes go through TicketStateMachine.
 */
final class TicketOperations
{
    public function __construct(
        private readonly TicketStateMachine $machine,
        private readonly TicketGenerator $generator,
        private readonly Notifier $notifier,
    ) {}

    /**
     * Scope = { ticket_type_id?, batch_id?, serial_from?, serial_to? } on offline tickets of $event.
     */
    public function offlineScope(Event $event, array $scope): Builder
    {
        $q = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('channel', TicketChannel::Offline->value);
        if (! empty($scope['ticket_type_id'])) {
            $q->where('ticket_type_id', (int) $scope['ticket_type_id']);
        }
        if (! empty($scope['batch_id'])) {
            $q->where('batch_id', (int) $scope['batch_id']);
        }
        if (! empty($scope['serial_from']) || ! empty($scope['serial_to'])) {
            $q->whereBetween('serial', [(int) ($scope['serial_from'] ?? 1), (int) ($scope['serial_to'] ?? PHP_INT_MAX)]);
        }

        return $q;
    }

    public function previewBulk(Event $event, array $scope, string $action): array
    {
        $q = $this->offlineScope($event, $scope);
        $byStatus = (clone $q)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all();
        $affected = $action === 'activate' ? ($byStatus['inactive'] ?? 0) : ($byStatus['active'] ?? 0);

        return ['action' => $action, 'by_status' => $byStatus, 'will_change' => $affected, 'skipped_used' => $byStatus['used'] ?? 0];
    }

    public function bulk(Event $event, array $scope, string $action, Account $by): array
    {
        $q = $this->offlineScope($event, $scope);
        $preview = $this->previewBulk($event, $scope, $action);
        $changed = DB::transaction(function () use ($q, $action, $by) {
            if ($action === 'activate') {
                // Organizer-side activation: no seller, no buyer data.
                return $this->machine->transitionMany($q, [TicketStatus::Inactive], TicketStatus::Active, ['activated_at' => now(), 'activated_by' => $by->id]);
            }

            // Deactivation never touches used tickets (state machine also forbids used → inactive).
            return $this->machine->transitionMany($q, [TicketStatus::Active], TicketStatus::Inactive, ['activated_at' => null, 'activated_by' => null]);
        });
        Audit::record('tickets.bulk_'.$action, $event, null, ['scope' => $scope, 'changed' => $changed, 'skipped_used' => $preview['skipped_used']], $event->organization_id);

        return ['changed' => $changed, 'skipped_used' => $preview['skipped_used']];
    }

    /** Turning activation off activates all inactive offline tickets (after confirmation). */
    public function setActivationRequired(Event $event, bool $required, Account $by): array
    {
        $settings = $event->settings ?? [];
        $before = $event->setting('offline_activation_required');
        $settings['offline_activation_required'] = $required;
        $event->forceFill(['settings' => $settings])->save();
        $result = ['changed' => 0];
        if (! $required) {
            $result = $this->bulk($event, [], 'activate', $by);
        }
        Audit::record('event.activation_required', $event, ['offline_activation_required' => $before], ['offline_activation_required' => $required, 'activated' => $result['changed']], $event->organization_id);

        return $result;
    }

    /**
     * §9.2 reallocation.
     *  online→offline: available online tickets become offline (inactive) and go to a new print batch.
     *  offline→online: only inactive tickets of never-downloaded batches move; otherwise the printed
     *  serials must be voided and NEW online serials are issued (capacity-capped).
     */
    public function reallocate(Event $event, int $ticketTypeId, string $direction, int $quantity, Account $by, bool $voidPrinted = false): array
    {
        $type = $event->ticketTypes()->whereKey($ticketTypeId)->firstOrFail();

        return DB::transaction(function () use ($event, $type, $direction, $quantity, $by, $voidPrinted) {
            if ($direction === 'to_offline') {
                $ids = DB::table('tickets')->where('event_id', $event->id)->where('ticket_type_id', $type->id)
                    ->where('channel', 'online')->where('status', 'available')->orderByDesc('serial')->limit($quantity)
                    ->lockForUpdate()->pluck('id')->all();
                if (count($ids) < $quantity) {
                    throw new ApiException('NOT_ENOUGH_AVAILABLE', 'Only '.count($ids).' unsold online tickets can be moved.', 422);
                }
                $serials = DB::table('tickets')->whereIn('id', $ids)->selectRaw('MIN(serial) a, MAX(serial) b')->first();
                $batch = TicketBatch::create([
                    'event_id' => $event->id, 'ticket_type_id' => $type->id, 'channel' => 'offline',
                    'serial_from' => $serials->a, 'serial_to' => $serials->b, 'count' => count($ids),
                    'layout' => $event->setting('print_layout'), 'status' => 'queued', 'created_by' => $by->id,
                ]);
                $to = $event->setting('offline_activation_required') ? TicketStatus::Inactive : TicketStatus::Active;
                Ticket::query()->withoutGlobalScopes()->whereIn('id', $ids)->update(['channel' => 'offline', 'batch_id' => $batch->id]);
                $this->machine->transitionMany(Ticket::query()->withoutGlobalScopes()->whereIn('id', $ids), [TicketStatus::Available], $to,
                    $to === TicketStatus::Active ? ['activated_at' => now()] : []);
                $this->shiftAllocation($type->id, 'online', -$quantity);
                $this->shiftAllocation($type->id, 'offline', $quantity);
                RenderBatchPdf::dispatch($batch->id)->afterCommit();
                Audit::record('tickets.reallocate', $event, null, ['ticket_type_id' => $type->id, 'direction' => $direction, 'quantity' => $quantity, 'batch_id' => $batch->id], $event->organization_id);

                return ['moved' => count($ids), 'batch_id' => $batch->id];
            }

            // to_online
            $movable = DB::table('tickets')
                ->join('ticket_batches', 'ticket_batches.id', '=', 'tickets.batch_id')
                ->where('tickets.event_id', $event->id)->where('tickets.ticket_type_id', $type->id)
                ->where('tickets.channel', 'offline')->where('tickets.status', 'inactive')
                ->where('ticket_batches.downloaded_count', 0)
                ->orderByDesc('tickets.serial')->limit($quantity)->lockForUpdate()->pluck('tickets.id')->all();

            if (count($movable) >= $quantity) {
                Ticket::query()->withoutGlobalScopes()->whereIn('id', $movable)->update(['channel' => 'online', 'batch_id' => null]);
                $this->machine->transitionMany(Ticket::query()->withoutGlobalScopes()->whereIn('id', $movable), [TicketStatus::Inactive], TicketStatus::Available);
                $this->shiftAllocation($type->id, 'offline', -$quantity);
                $this->shiftAllocation($type->id, 'online', $quantity);
                Audit::record('tickets.reallocate', $event, null, ['ticket_type_id' => $type->id, 'direction' => $direction, 'quantity' => $quantity, 'printed' => false], $event->organization_id);

                return ['moved' => $quantity, 'voided' => 0, 'new_online' => 0];
            }

            // Paper may exist: void printed inactive serials, then issue fresh online serials.
            if (! $voidPrinted) {
                throw new ApiException('PRINTED_TICKETS', 'These tickets were already downloaded for printing. Void the printed serials and issue new online tickets instead.', 409, ['movable_unprinted' => count($movable)]);
            }
            $voidIds = DB::table('tickets')->where('event_id', $event->id)->where('ticket_type_id', $type->id)
                ->where('channel', 'offline')->where('status', 'inactive')->orderByDesc('serial')->limit($quantity)
                ->lockForUpdate()->pluck('id')->all();
            if (count($voidIds) < $quantity) {
                throw new ApiException('NOT_ENOUGH_INACTIVE', 'Only '.count($voidIds).' unsold offline tickets exist.', 422);
            }
            $this->machine->void(Ticket::query()->withoutGlobalScopes()->whereIn('id', $voidIds), 'Reallocated to online (printed copy voided)', $by->id);
            $this->shiftAllocation($type->id, 'offline', -$quantity);
            $this->shiftAllocation($type->id, 'online', $quantity);
            $fresh = $event->fresh();
            [$created] = $this->generator->createTickets($fresh, $type, 'online', $quantity, $by->id, false);
            Audit::record('tickets.reallocate', $event, null, ['ticket_type_id' => $type->id, 'direction' => $direction, 'quantity' => $quantity, 'printed' => true, 'voided' => count($voidIds)], $event->organization_id);

            return ['moved' => 0, 'voided' => count($voidIds), 'new_online' => $created];
        });
    }

    private function shiftAllocation(int $typeId, string $channel, int $delta): void
    {
        $row = DB::table('allocations')->where('ticket_type_id', $typeId)->where('channel', $channel)->first();
        if ($row) {
            DB::table('allocations')->where('id', $row->id)->update(['quantity' => max(0, $row->quantity + $delta), 'updated_at' => now()]);
        } elseif ($delta > 0) {
            DB::table('allocations')->insert(['ticket_type_id' => $typeId, 'channel' => $channel, 'quantity' => $delta, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Lost/damaged/leaked: bump token_version (old QR + manual code die instantly). */
    public function reissue(Ticket $ticket, Account $by, string $reason): Ticket
    {
        if (in_array($ticket->status, [TicketStatus::Used, TicketStatus::Void], true)) {
            throw new ApiException('CANNOT_REISSUE', 'Used or void tickets cannot be reissued.', 422);
        }
        $before = $ticket->token_version;
        Ticket::query()->withoutGlobalScopes()->whereKey($ticket->id)->increment('token_version');
        $ticket->refresh();
        Audit::record('ticket.reissue', $ticket, ['token_version' => $before], ['token_version' => $ticket->token_version, 'reason' => $reason], $ticket->event->organization_id);

        return $ticket;
    }

    public function voidTickets(Event $event, array $ticketIds, string $reason, Account $by): int
    {
        $n = $this->machine->void(Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->whereIn('id', $ticketIds), $reason, $by->id);
        Audit::record('tickets.void', $event, null, ['count' => $n, 'reason' => $reason, 'ticket_ids' => array_slice($ticketIds, 0, 200)], $event->organization_id);

        return $n;
    }

    /** §12.4: owner/admin only, reason ≥ 10 chars, daily limit per event, owners notified. */
    public function overrideCheckin(Ticket $ticket, Account $by, string $reason, bool $isPlatformAdmin): Ticket
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new ApiException('REASON_TOO_SHORT', 'Give a reason of at least 10 characters.', 422);
        }
        if ($ticket->status !== TicketStatus::Used) {
            throw new ApiException('NOT_USED', 'Only a used ticket can be reverted.', 422);
        }
        $today = CheckinOverride::query()->whereIn('ticket_id', Ticket::query()->withoutGlobalScopes()->where('event_id', $ticket->event_id)->select('id'))
            ->where('created_at', '>=', now('Asia/Dhaka')->startOfDay()->utc())->count();
        if (! $isPlatformAdmin && $today >= config('ticketkatun.override_daily_limit')) {
            $this->notifier->alertAdmin('override_limit', ['event' => $ticket->event_id]);
            throw new ApiException('OVERRIDE_LIMIT', 'Daily override limit reached for this event. Contact TicketKatun support.', 429);
        }

        $ok = DB::transaction(function () use ($ticket, $by, $reason) {
            if (! $this->machine->overrideCheckin($ticket->id)) {
                return false;
            }
            CheckinOverride::create(['ticket_id' => $ticket->id, 'from_status' => 'used', 'to_status' => 'active', 'reason' => $reason, 'performed_by' => $by->id]);

            return true;
        });
        if (! $ok) {
            throw new ApiException('STATE_CHANGED', 'The ticket changed meanwhile. Reload and try again.', 409);
        }
        $ticket->refresh();
        Audit::record('checkin.override', $ticket, ['status' => 'used'], ['status' => 'active', 'reason' => $reason, 'serial' => $ticket->serial], $ticket->event->organization_id, $isPlatformAdmin ? 'platform_admin' : 'owner');
        $this->notifier->notifyOwners($ticket->event->organization_id, 'override_alert', ['serial' => $ticket->serial, 'event' => $ticket->event->title_en, 'by' => $by->name, 'reason' => $reason]);

        return $ticket;
    }

    /** Reversible block (lost, stolen, unpaid seller…): the gate rejects the ticket until it is restored. */
    public function suspend(Ticket $ticket, Account $by, string $reason): Ticket
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new ApiException('REASON_TOO_SHORT', 'Give a reason of at least 5 characters.', 422);
        }
        if (! in_array($ticket->status, [TicketStatus::Active, TicketStatus::Inactive], true)) {
            throw new ApiException('NOT_SUSPENDABLE', 'Only an active or not-yet-activated ticket can be suspended.', 422);
        }
        $from = $ticket->status->value;
        if (! $this->machine->transition($ticket, TicketStatus::Suspended, ['suspended_from' => $from, 'suspend_reason' => $reason, 'suspended_at' => now(), 'suspended_by' => $by->id])) {
            throw new ApiException('CONFLICT', 'Someone changed this ticket a moment ago. Reload and check it.', 409);
        }
        Audit::record('ticket.suspend', $ticket, ['status' => $from], ['status' => 'suspended', 'reason' => $reason, 'serial' => $ticket->serial], $ticket->event()->withoutGlobalScopes()->value('organization_id'));

        return $ticket;
    }

    public function unsuspend(Ticket $ticket): Ticket
    {
        if ($ticket->status !== TicketStatus::Suspended) {
            throw new ApiException('NOT_SUSPENDED', 'This ticket is not suspended.', 422);
        }
        $to = $ticket->suspended_from === 'inactive' ? TicketStatus::Inactive : TicketStatus::Active;
        if (! $this->machine->transition($ticket, $to, ['suspended_from' => null, 'suspend_reason' => null, 'suspended_at' => null, 'suspended_by' => null])) {
            throw new ApiException('CONFLICT', 'Someone changed this ticket a moment ago. Reload and check it.', 409);
        }
        Audit::record('ticket.unsuspend', $ticket, ['status' => 'suspended'], ['status' => $to->value, 'serial' => $ticket->serial], $ticket->event()->withoutGlobalScopes()->value('organization_id'));

        return $ticket;
    }
}
