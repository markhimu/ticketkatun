<?php

namespace App\Services\Sms;

interface SmsGateway
{
    /** @throws \RuntimeException on failure */
    public function send(string $e164, string $message): void;
}
