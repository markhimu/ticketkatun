<?php

namespace App\Services;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus as S;
use App\Exceptions\IllegalTransitionException;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The ONLY place that writes tickets.status (spec §6). Every write is a conditional
 * UPDATE ... WHERE status IN (allowed sources), so concurrent writers cannot both win.
 * Who may trigger a transition is decided by policies/services before calling this.
 */
final class TicketStateMachine
{
    /** from => allowed targets */
    private const ALLOWED = [
        'available' => ['reserved', 'inactive', 'void'],
        'reserved' => ['available', 'active', 'void'],
        'inactive' => ['active', 'available', 'void', 'suspended'],
        'active' => ['used', 'inactive', 'void', 'suspended'],
        'used' => ['active'],
        'void' => ['active', 'inactive', 'available'],
        'suspended' => ['active', 'inactive', 'void'],
    ];

    public static function isAllowed(S $from, S $to): bool
    {
        return in_array($to->value, self::ALLOWED[$from->value], true);
    }

    public static function assertAllowed(S $from, S $to): void
    {
        if (! self::isAllowed($from, $to)) {
            Log::warning('Illegal ticket transition attempted', ['from' => $from->value, 'to' => $to->value]);
            throw new IllegalTransitionException($from->value, $to->value);
        }
    }

    /** Initial status of a freshly generated ticket. */
    public static function initialStatus(TicketChannel $channel, bool $offlineActivationRequired): S
    {
        if ($channel === TicketChannel::Online) {
            return S::Available;
        }

        return $offlineActivationRequired ? S::Inactive : S::Active;
    }

    /** Bulk insert of newly generated tickets (rows already carry their initial status). */
    public static function insertNew(array $rows): void
    {
        foreach ($rows as $row) {
            if (! in_array($row['status'], [S::Available->value, S::Inactive->value, S::Active->value], true)) {
                throw new IllegalTransitionException('new', (string) $row['status']);
            }
        }
        DB::table('tickets')->insert($rows);
    }

    /**
     * Move one ticket from its current (known) status to $to. Returns false if someone else
     * changed it first (0 rows updated) — callers re-read and report the real state.
     */
    public function transition(Ticket $ticket, S $to, array $attributes = []): bool
    {
        $from = $ticket->status;
        self::assertAllowed($from, $to);

        $affected = Ticket::query()->withoutGlobalScopes()
            ->whereKey($ticket->getKey())
            ->where('status', $from->value)
            ->update(['status' => $to->value, 'updated_at' => now()] + $attributes);

        if ($affected === 1) {
            $ticket->forceFill(['status' => $to] + $attributes)->syncOriginal();

            return true;
        }

        return false;
    }

    /**
     * Same as transition() but only knowing the id and the accepted source statuses.
     *
     * @param  S[]  $from
     */
    public function transitionById(string $ticketId, array $from, S $to, array $attributes = []): bool
    {
        foreach ($from as $f) {
            self::assertAllowed($f, $to);
        }

        return Ticket::query()->withoutGlobalScopes()
            ->whereKey($ticketId)
            ->whereIn('status', array_map(fn (S $s) => $s->value, $from))
            ->update(['status' => $to->value, 'updated_at' => now()] + $attributes) === 1;
    }

    /**
     * Bulk transition for a query of tickets. Only rows currently in $from move.
     *
     * @param  S[]  $from
     */
    public function transitionMany(Builder $query, array $from, S $to, array $attributes = []): int
    {
        foreach ($from as $f) {
            self::assertAllowed($f, $to);
        }

        return (clone $query)->whereIn('tickets.status', array_map(fn (S $s) => $s->value, $from))
            ->update(['tickets.status' => $to->value, 'tickets.updated_at' => now()] + $attributes);
    }

    // ---- Named transitions -------------------------------------------------

    public function checkIn(string $ticketId, ?int $gateId, string $userId, ?string $deviceId): bool
    {
        return $this->transitionById($ticketId, [S::Active], S::Used, [
            'used_at' => DB::raw('NOW(3)'),
            'used_gate_id' => $gateId,
            'used_by_user_id' => $userId,
            'used_device_id' => $deviceId,
        ]);
    }

    public function activate(string $ticketId, array $saleAttributes): bool
    {
        return $this->transitionById($ticketId, [S::Inactive], S::Active, $saleAttributes + ['activated_at' => now()]);
    }

    public function overrideCheckin(string $ticketId): bool
    {
        return $this->transitionById($ticketId, [S::Used], S::Active, [
            'used_at' => null, 'used_gate_id' => null, 'used_by_user_id' => null, 'used_device_id' => null,
        ]);
    }

    public function void(Builder $query, string $reason, ?string $byUserId): int
    {
        return $this->transitionMany($query, [S::Available, S::Reserved, S::Inactive, S::Active], S::Void, [
            'void_reason' => mb_substr($reason, 0, 255),
            'voided_at' => now(),
            'voided_by' => $byUserId,
            'reserved_until' => null,
        ]);
    }

    /** Admin restore of a void ticket back to the state it would have without the void. */
    public function restore(Ticket $ticket): bool
    {
        $to = match (true) {
            $ticket->sold_at !== null || $ticket->activated_at !== null => S::Active,
            $ticket->channel === TicketChannel::Offline => S::Inactive,
            default => S::Available,
        };

        return $this->transition($ticket, $to, ['void_reason' => null, 'voided_at' => null, 'voided_by' => null]);
    }
}
