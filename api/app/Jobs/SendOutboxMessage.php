<?php

namespace App\Jobs;

use App\Models\NotificationOutbox;
use App\Services\Sms\SmsGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOutboxMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public int $outboxId) {}

    public function handle(SmsGateway $sms): void
    {
        $msg = NotificationOutbox::find($this->outboxId);
        if (! $msg || $msg->status === 'sent') {
            return;
        }
        $msg->increment('attempts');
        try {
            $locale = in_array($msg->locale, ['bn', 'en'], true) ? $msg->locale : 'bn';
            $data = $msg->data ?? [];
            if ($msg->channel === 'sms') {
                $sms->send($msg->to, __("notifications.{$msg->template}.sms", $data, $locale));
            } else {
                $subject = __("notifications.{$msg->template}.subject", $data, $locale);
                $body = __("notifications.{$msg->template}.email", $data, $locale);
                Mail::raw($body, fn ($m) => $m->to($msg->to)->subject($subject));
            }
            $msg->forceFill(['status' => 'sent', 'sent_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $msg->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500), 'status' => $msg->attempts >= $this->tries ? 'failed' : 'queued'])->save();
            throw $e;
        }
    }
}
