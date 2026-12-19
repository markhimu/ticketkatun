<?php

namespace App\Exceptions;

class IllegalTransitionException extends ApiException
{
    public function __construct(string $from, string $to)
    {
        parent::__construct('ILLEGAL_TICKET_TRANSITION', "Ticket cannot move from {$from} to {$to}.", 409, ['from' => $from, 'to' => $to]);
    }
}
