<?php

namespace App\Exceptions;

use App\Enums\ScanResult;
use RuntimeException;

class TokenException extends RuntimeException
{
    public function __construct(public readonly ScanResult $reason)
    {
        parent::__construct($reason->value);
    }
}
