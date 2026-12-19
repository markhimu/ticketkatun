<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Event;

/** Spec §7.2: Σ allocations per type = type.quantity and Σ type quantities ≤ event.capacity. */
final class AllocationValidator
{
    public function errors(Event $event): array
    {
        $errors = [];
        $total = 0;
        foreach ($event->ticketTypes as $type) {
            $sum = $type->allocation('online') + $type->allocation('offline');
            if ($sum !== (int) $type->quantity) {
                $errors[] = "Allocations for '{$type->name_en}' add up to {$sum}, but the quantity is {$type->quantity}.";
            }
            $total += (int) $type->quantity;
        }
        if ($event->ticketTypes->isEmpty()) {
            $errors[] = 'Add at least one ticket type.';
        }
        if ($total > $event->capacity) {
            $errors[] = "Ticket quantities ({$total}) exceed the event capacity ({$event->capacity}).";
        }

        return $errors;
    }

    public function assertValid(Event $event): void
    {
        $errors = $this->errors($event);
        if ($errors) {
            throw new ApiException('INVALID_ALLOCATIONS', $errors[0], 422, ['errors' => $errors]);
        }
    }
}
