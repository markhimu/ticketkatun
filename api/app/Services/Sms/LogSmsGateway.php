<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

class LogSmsGateway implements SmsGateway
{
    /** @var array<int,array{to:string,message:string}> captured messages (tests) */
    public static array $sent = [];

    public function send(string $e164, string $message): void
    {
        self::$sent[] = ['to' => $e164, 'message' => $message];
        Log::info('SMS (log driver)', ['to' => $e164, 'length' => mb_strlen($message)]);
        // Local development only: keep the text so one-time codes can be read. Never in production.
        if (app()->isLocal()) {
            @file_put_contents(storage_path('logs/dev-sms.log'), '['.now()->toDateTimeString().'] '.$e164.': '.$message.PHP_EOL, FILE_APPEND);
        }
    }
}
