<?php

namespace App\Services;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Models\OrganizationMember;
use App\Models\Ticket;
use App\Support\ManualCode;
use App\Support\Phone;

final class TicketPresenter
{
    private array $totals = [];

    public function totalFor(string $eventId): int
    {
        return $this->totals[$eventId] ??= (int) Ticket::query()->withoutGlobalScopes()->where('event_id', $eventId)->max('serial');
    }

    /** What gate staff and sellers see. Masked phone only, never the full number. */
    public function forStaff(Ticket $ticket): array
    {
        $ticket->loadMissing(['ticketType', 'usedGate', 'seller', 'event']);

        return [
            'id' => $ticket->id,
            'serial' => $ticket->serial,
            'serial_label' => $ticket->serialLabel($this->totalFor($ticket->event_id)),
            'event' => ['id' => $ticket->event_id, 'title_bn' => $ticket->event->title_bn, 'title_en' => $ticket->event->title_en],
            'ticket_type' => ['id' => $ticket->ticket_type_id, 'name_bn' => $ticket->ticketType->name_bn, 'name_en' => $ticket->ticketType->name_en, 'color' => $ticket->ticketType->color],
            'status' => $ticket->status->value,
            'channel' => $ticket->channel->value,
            'holder_name' => $ticket->holder_name,
            'holder_phone_masked' => $ticket->holder_phone_masked,
            // Gate staff see the seller's phone, to call them if something looks wrong.
            'sold_via' => $this->soldVia($ticket, includePhone: true),
            'used_at' => $ticket->used_at?->toIso8601String(),
            'used_gate' => $ticket->usedGate?->name,
        ];
    }

    /** Spec §11: public verify page. No buyer name, full phone, email, amounts, token, staff names or devices. */
    public function forPublic(Ticket $ticket): array
    {
        $ticket->loadMissing(['ticketType', 'usedGate', 'event.venue.city', 'event.organization']);
        $event = $ticket->event;
        $settings = $event->settingsDto();

        $status = match ($ticket->status) {
            TicketStatus::Active => 'active',
            TicketStatus::Used => 'used',
            TicketStatus::Inactive, TicketStatus::Available, TicketStatus::Reserved => 'inactive',
            TicketStatus::Void => 'void',
            TicketStatus::Suspended => 'suspended',
        };

        return [
            'status' => $status,
            'serial_label' => $ticket->serialLabel($this->totalFor($event->id)),
            'ticket_type' => ['name_bn' => $ticket->ticketType->name_bn, 'name_en' => $ticket->ticketType->name_en],
            'used_at' => $status === 'used' ? $ticket->used_at?->toIso8601String() : null,
            'used_gate' => $status === 'used' ? $ticket->usedGate?->name : null,
            'sold_via' => in_array($status, ['active', 'used'], true) ? $this->soldVia($ticket, includePhone: (bool) $settings->get('show_seller_phone_on_verify')) : null,
            'buyer_phone_masked' => $settings->get('show_buyer_phone_on_verify') ? $ticket->holder_phone_masked : null,
            'event' => [
                'slug' => $event->slug,
                'title_bn' => $event->title_bn,
                'title_en' => $event->title_en,
                'starts_at' => $event->starts_at->toIso8601String(),
                'status' => $event->status->value,
                'venue' => $event->venue ? ['name' => $event->venue->name, 'city_bn' => $event->venue->city?->name_bn, 'city_en' => $event->venue->city?->name_en] : null,
                'helpline' => Phone::display($settings->get('helpline') ?? $event->organization->phone) ?? $settings->get('helpline') ?? $event->organization->phone,
                'organizer' => $event->organization->name,
            ],
        ];
    }

    /** Printed under the QR (§8.4). */
    public function manualCode(Ticket $ticket): string
    {
        return ManualCode::format(ManualCode::for($ticket->id, $ticket->token_version));
    }

    private function soldVia(Ticket $ticket, bool $includePhone): ?array
    {
        if ($ticket->channel === TicketChannel::Online) {
            return $ticket->sold_at ? ['type' => 'online'] : null;
        }
        if (! $ticket->sold_by_user_id) {
            return $ticket->status === TicketStatus::Active ? ['type' => 'organizer'] : null;
        }
        $member = OrganizationMember::query()->withoutGlobalScopes()
            ->where('organization_id', $ticket->event->organization_id)->where('user_id', $ticket->sold_by_user_id)->first();

        return [
            'type' => 'seller',
            'name' => $ticket->seller?->name,
            'phone' => $includePhone ? Phone::display($member->display_phone ?? $ticket->seller?->phone) : null,
        ];
    }
}
