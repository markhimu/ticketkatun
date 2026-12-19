<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Domain error rendered as { "error": { "code", "message", "details" } }.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function forbidden(string $message = 'You are not allowed to do this.'): self
    {
        return new self('FORBIDDEN', $message, 403);
    }

    public static function notFound(string $message = 'Not found.'): self
    {
        return new self('NOT_FOUND', $message, 404);
    }
}
