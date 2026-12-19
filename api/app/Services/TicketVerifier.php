<?php

namespace App\Services;

use App\Enums\ScanResult;
use App\Exceptions\TokenException;
use App\Models\Ticket;
use App\Support\TicketToken;

/**
 * Spec §8.5 steps 1–5. Returns the ticket or throws TokenException with the precise reason.
 * The public verify page collapses every failure into a generic "invalid"; staff see the reason.
 */
final class TicketVerifier
{
    public function __construct(private readonly TicketToken $tokens) {}

    /** @throws TokenException */
    public function resolve(string $scanned, int $format = TicketToken::FORMAT_ENTRY, bool $lockForUpdate = false): Ticket
    {
        $parsed = $this->tokens->parse(TicketToken::extractFromScan($scanned), $format);

        $q = Ticket::query()->withoutGlobalScopes()->whereKey($parsed->ticketId);
        if ($lockForUpdate) {
            $q->lockForUpdate();
        }
        $ticket = $q->first();
        if (! $ticket) {
            throw new TokenException(ScanResult::NotFound);
        }
        if (! hash_equals(TicketToken::eventShortId($ticket->event_id), $parsed->eventShortId)) {
            throw new TokenException(ScanResult::InvalidSignature);
        }
        if ($parsed->tokenVersion !== $ticket->token_version) {
            throw new TokenException($parsed->tokenVersion < $ticket->token_version ? ScanResult::StaleToken : ScanResult::InvalidSignature);
        }

        return $ticket;
    }
}
