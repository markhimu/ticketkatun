<?php

namespace App\Support;

use Illuminate\Log\Logger;

/** Logging "tap" (config/logging.php) that adds the redaction processor to a channel. */
final class RedactLogsTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof \Monolog\Logger) {
            $monolog->pushProcessor(new LogRedactor);
        }
    }
}
