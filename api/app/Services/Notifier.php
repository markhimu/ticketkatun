<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendOutboxMessage;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\OrganizationMember;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use App\Support\Phone;
use App\Support\TicketToken;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Every SMS / email goes through notifications_outbox with retries (spec §22).
 */
final class Notifier
{
    public function __construct(private readonly TicketToken $tokens) {}

    public function queue(string $channel, string $to, string $template, array $data = [], string $locale = 'bn'): ?NotificationOutbox
    {
        if ($channel === 'sms' && ! Setting::get('sms_enabled', true)) {
            return null;
        }
        $msg = NotificationOutbox::create([
            'channel' => $channel, 'to' => $to, 'template' => $template, 'data' => $data, 'locale' => $locale, 'status' => 'queued',
        ]);
        SendOutboxMessage::dispatch($msg->id)->afterCommit();

        return $msg;
    }

    /**
     * Send immediately and do NOT keep a copy in the outbox (one-time codes must not rest in the DB).
     * Throws ApiException when the provider fails so the user can retry.
     */
    public function sendNow(string $channel, string $to, string $template, array $data, string $locale): void
    {
        $locale = in_array($locale, ['bn', 'en'], true) ? $locale : 'en';
        try {
            if ($channel === 'sms') {
                app(SmsGateway::class)->send($to, __("notifications.{$template}.sms", $data, $locale));
            } else {
                $subject = __("notifications.{$template}.subject", $data, $locale);
                $body = __("notifications.{$template}.email", $data, $locale);
                Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
            }
        } catch (\Throwable $e) {
            Log::warning('notify.send_now_failed', ['channel' => $channel, 'template' => $template, 'error' => $e->getMessage()]);
            throw new ApiException('SEND_FAILED', $channel === 'sms' ? 'Could not send the SMS. Try again or use e-mail.' : 'Could not send the e-mail. Try again or use your phone.', 503);
        }
    }

    public function orderConfirmed(Order $order): void
    {
        $order->loadMissing('event');
        $link = config('ticketkatun.frontend_url').'/my-tickets/'.$order->code;
        $pdf = URL::temporarySignedRoute('tickets.order-pdf', now()->addDays(7), ['order' => $order->id]);
        $data = [
            'event' => $order->event->title($order->locale), 'code' => $order->code, 'link' => $link, 'pdf' => $pdf,
            'count' => $order->tickets()->count(), 'name' => $order->buyer_name,
        ];
        $phone = Phone::e164($order->buyer_phone);
        if ($phone) {
            $this->queue('sms', $phone, 'order_confirmed', $data, $order->locale);
        }
        if ($order->buyer_email) {
            $this->queue('email', $order->buyer_email, 'order_confirmed', $data, $order->locale);
        }
    }

    public function ticketActivated(Ticket $ticket, string $phone): void
    {
        $e164 = Phone::e164($phone);
        if (! $e164) {
            return;
        }
        $this->queue('sms', $e164, 'ticket_activated', [
            'serial' => $ticket->serialLabel(),
            'event' => $ticket->event->title_bn,
            'link' => $this->tokens->url($ticket),
        ]);
    }

    public function notifyOwners(string $organizationId, string $template, array $data): void
    {
        $owners = User::query()->whereIn('id', OrganizationMember::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)->where('role', 'owner')->where('is_active', true)->pluck('user_id'))->get();
        foreach ($owners as $owner) {
            if ($owner->email) {
                $this->queue('email', $owner->email, $template, $data, $owner->locale ?? 'bn');
            }
            if ($owner->phone && ($e = Phone::e164($owner->phone))) {
                $this->queue('sms', $e, $template, $data, $owner->locale ?? 'bn');
            }
        }
    }

    public function alertAdmin(string $template, array $data): void
    {
        $to = config('ticketkatun.alert_email');
        if ($to) {
            $this->queue('email', $to, $template, $data, 'en');
        }
    }
}
