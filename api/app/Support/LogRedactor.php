<?php

namespace App\Support;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Removes BD phone numbers, e-mail addresses and ticket tokens from log lines (§20.6).
 */
final class LogRedactor implements ProcessorInterface
{
    public static function redact(string $s): string
    {
        $s = preg_replace('/(?<!\d)(?:\+?880|0)1[3-9]\d{8}(?!\d)/', '[phone]', $s) ?? $s;
        $s = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[email]', $s) ?? $s;
        // TK1/TV1 tokens are 123 base64url chars; also catch /t/{token} URLs.
        $s = preg_replace('~(/[tv]/)[A-Za-z0-9_-]{40,}~', '$1[token]', $s) ?? $s;
        $s = preg_replace('/(?<![A-Za-z0-9_-])[A-Za-z0-9_-]{110,140}(?![A-Za-z0-9_-])/', '[token]', $s) ?? $s;

        return $s;
    }

    private static function redactArray(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_string($k) && preg_match('/pass|secret|token|otp|pin|api_key|authorization/i', $k)) {
                $a[$k] = '[redacted]';
            } elseif (is_string($v)) {
                $a[$k] = self::redact($v);
            } elseif (is_array($v)) {
                $a[$k] = self::redactArray($v);
            }
        }

        return $a;
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::redact($record->message),
            context: self::redactArray($record->context),
            extra: self::redactArray($record->extra),
        );
    }
}
