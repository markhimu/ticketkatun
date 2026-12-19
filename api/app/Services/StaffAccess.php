<?php

namespace App\Services;

use App\Enums\OrgRole;
use App\Models\Event;
use App\Models\EventStaff;
use App\Models\Gate;
use App\Models\OrganizationMember;
use App\Models\SellerRange;
use App\Models\Ticket;
use App\Models\User;

/** Answers "may this staff member act on this event / gate / ticket" (spec §5, §10, §12). */
final class StaffAccess
{
    public function member(User $user, Event $event): ?OrganizationMember
    {
        return $user->membershipFor($event->organization_id);
    }

    public function isManagement(User $user, Event $event): bool
    {
        $m = $this->member($user, $event);

        return $m !== null && $m->role->isManagement();
    }

    public function canScanAt(User $user, Gate $gate): bool
    {
        $event = $gate->event;
        $m = $this->member($user, $event);
        if (! $m) {
            return false;
        }
        if ($m->role->isManagement()) {
            return true;
        }
        if ($m->role !== OrgRole::GateStaff) {
            return false;
        }
        $assignments = EventStaff::query()->where('event_id', $event->id)
            ->where('organization_member_id', $m->id)->where('role', 'gate_staff')->get();
        if ($assignments->isEmpty()) {
            return false;
        }

        // Assigned without a gate = any gate of the event. Otherwise only the listed gates.
        return $assignments->contains(fn ($a) => $a->gate_id === null || (int) $a->gate_id === (int) $gate->id);
    }

    public function canSellFor(User $user, Event $event): bool
    {
        $m = $this->member($user, $event);
        if (! $m) {
            return false;
        }
        if ($m->role->isManagement()) {
            return true;
        }

        return $m->role === OrgRole::Seller && EventStaff::query()->where('event_id', $event->id)
            ->where('organization_member_id', $m->id)->where('role', 'seller')->exists();
    }

    /** Range rule: if any seller range covers this serial, only those sellers (or owner/manager) may activate it. */
    public function mayActivate(User $user, Ticket $ticket): bool
    {
        $event = $ticket->event;
        if (! $this->canSellFor($user, $event)) {
            return false;
        }
        $m = $this->member($user, $event);
        if ($m->role->isManagement()) {
            return true;
        }
        $covering = SellerRange::query()->where('event_id', $event->id)
            ->where('serial_from', '<=', $ticket->serial)->where('serial_to', '>=', $ticket->serial)
            ->where(fn ($q) => $q->whereNull('ticket_type_id')->orWhere('ticket_type_id', $ticket->ticket_type_id))
            ->get();

        return $covering->isEmpty() || $covering->contains('organization_member_id', $m->id);
    }

    /** Events a staff member works on (for gate/me). */
    public function assignedEvents(User $user): array
    {
        $members = $user->memberships()->withoutGlobalScopes()->where('is_active', true)->get();
        $events = collect();
        foreach ($members as $m) {
            if ($m->role->isManagement()) {
                $events = $events->merge(Event::query()->withoutGlobalScopes()->where('organization_id', $m->organization_id)
                    ->where('starts_at', '>=', now()->subDays(2))->where('starts_at', '<=', now()->addDays(60))->get()
                    ->map(fn ($e) => ['event' => $e, 'role' => $m->role->value, 'gate_ids' => null, 'can_scan' => true, 'can_sell' => true]));

                continue;
            }
            $rows = EventStaff::query()->where('organization_member_id', $m->id)->get()->groupBy('event_id');
            foreach ($rows as $eventId => $assign) {
                $event = Event::query()->withoutGlobalScopes()->find($eventId);
                if (! $event) {
                    continue;
                }
                $gateRows = $assign->where('role', 'gate_staff');
                $events->push([
                    'event' => $event,
                    'role' => $m->role->value,
                    'gate_ids' => $gateRows->contains(fn ($a) => $a->gate_id === null) ? null : $gateRows->pluck('gate_id')->filter()->values()->all(),
                    'can_scan' => $gateRows->isNotEmpty(),
                    'can_sell' => $assign->where('role', 'seller')->isNotEmpty(),
                ]);
            }
        }

        return $events->unique(fn ($e) => $e['event']->id)->values()->all();
    }
}
