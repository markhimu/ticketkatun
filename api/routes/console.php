<?php

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\Event;
use App\Models\FraudFlag;
use App\Models\Order;
use App\Models\ScanLog;
use App\Models\TicketBatch;
use App\Models\VerifyView;
use App\Services\Notifier;
use App\Services\ReservationService;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

Artisan::command('tk:keys:generate {--key-id=1} {--file= : write the secret to this file (0600) instead of printing}', function () {
    $pair = sodium_crypto_sign_keypair();
    $secret = base64_encode(sodium_crypto_sign_secretkey($pair));
    $public = base64_encode(sodium_crypto_sign_publickey($pair));
    $id = (int) $this->option('key-id');
    if ($file = $this->option('file')) {
        file_put_contents($file, $secret);
        @chmod($file, 0600);
        $this->info("Secret key written to {$file} (chmod 600). Set TICKET_SIGNING_SECRET_FILE={$file}");
    } else {
        $this->line('Add to .env (keep the secret ONLY there, never commit it):');
        $this->line("TICKET_SIGNING_KEY_ID={$id}");
        $this->line("TICKET_SIGNING_SECRET={$secret}");
    }
    $this->line("Public key (add to TICKET_PUBLIC_KEYS when rotating): {$id}:{$public}");
})->purpose('Generate an Ed25519 ticket signing keypair');

Artisan::command('tk:admin:create {email} {--name=Admin} {--role=super_admin : super_admin or manager}', function () {
    $email = mb_strtolower(trim((string) $this->argument('email')));
    $role = (string) $this->option('role');
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! in_array($role, ['super_admin', 'manager'], true)) {
        $this->error('Give a valid e-mail and --role=super_admin|manager.');

        return 1;
    }
    if (Admin::query()->where('email', $email)->exists()) {
        $this->error('An admin with this e-mail already exists.');

        return 1;
    }
    // Asked interactively so the password never lands in shell history.
    $password = (string) $this->secret('Password (at least 12 characters)');
    if (mb_strlen($password) < 12 || $password !== (string) $this->secret('Repeat the password')) {
        $this->error('Passwords must match and be at least 12 characters.');

        return 1;
    }
    $admin = new Admin;
    $admin->forceFill(['name' => (string) $this->option('name'), 'email' => $email, 'password' => $password, 'role' => $role, 'locale' => 'en'])->save();
    $this->info("Admin {$email} ({$role}) created. Log in at /admin/login and set up the authenticator on the first page; the admin panel stays locked until 2FA is on.");

    return 0;
})->purpose('Create a platform admin account (first super admin on a new server)');

Artisan::command('tk:heartbeat', function () {
    Cache::forever('tk:scheduler_heartbeat', now()->timestamp);
})->purpose('Scheduler heartbeat (checked by tk:doctor)');

Artisan::command('tk:expire-reservations', function (ReservationService $reservations) {
    $n = $reservations->expireStale();
    if ($n) {
        $this->info("Expired {$n} orders.");
    }
})->purpose('Release tickets of unpaid orders past reserved_until');

Artisan::command('tk:monitor', function (Notifier $notifier) {
    // Invalid-signature scan bursts per event (§20.8).
    $rows = ScanLog::query()->where('created_at', '>=', now()->subMinute())->where('result', 'invalid_signature')
        ->whereNotNull('event_id')->selectRaw('event_id, COUNT(*) c')->groupBy('event_id')->having('c', '>', 20)->get();
    foreach ($rows as $r) {
        FraudFlag::raise($r->event_id, 'invalid_signature_burst', "{$r->c} invalid-signature scans in the last minute.");
        $event = Event::withoutGlobalScopes()->find($r->event_id);
        $notifier->alertAdmin('system_alert', ['title' => 'Invalid scans', 'message' => "{$r->c} invalid-signature scans/min at {$event?->title_en}"]);
        if ($event) {
            $notifier->notifyOwners($event->organization_id, 'system_alert', ['title' => 'Invalid scans', 'message' => "{$r->c} invalid ticket scans in one minute at {$event->title_en}."]);
        }
    }
    // Verify-page spikes (> 20 views/hour on one ticket).
    $spikes = VerifyView::query()->where('created_at', '>=', now()->subHour())->selectRaw('ticket_id, COUNT(*) c')
        ->groupBy('ticket_id')->having('c', '>', config('ticketkatun.verify.spike_per_hour'))->get();
    foreach ($spikes as $s) {
        $t = DB::table('tickets')->where('id', $s->ticket_id)->first(['event_id', 'serial']);
        FraudFlag::raise($t?->event_id, 'verify_spike', "Ticket No. {$t?->serial} verify page viewed {$s->c} times in an hour.", $s->ticket_id);
    }
    // Queue backlog and scheduler health.
    $backlog = DB::table('jobs')->count();
    if ($backlog > 500) {
        $notifier->alertAdmin('system_alert', ['title' => 'Queue backlog', 'message' => "{$backlog} jobs waiting."]);
    }
})->purpose('Fraud and health monitors');

Artisan::command('tk:staff-expiry', function () {
    $hours = config('ticketkatun.staff_disable_hours_after_event');
    // Device tokens expire 24 h after the last assigned event ends; staff accounts disable after 48 h.
    $members = DB::table('organization_members')->whereIn('role', ['seller', 'gate_staff'])->where('is_active', true)->get();
    foreach ($members as $m) {
        $lastEnd = DB::table('event_staff')->join('events', 'events.id', '=', 'event_staff.event_id')
            ->where('event_staff.organization_member_id', $m->id)
            ->max(DB::raw('COALESCE(events.ends_at, DATE_ADD(events.starts_at, INTERVAL 6 HOUR))'));
        if (! $lastEnd) {
            continue;
        }
        $end = Carbon::parse($lastEnd);
        if ($end->copy()->addHours(config('ticketkatun.staff_token_ttl_hours_after_event'))->isPast()) {
            DB::table('personal_access_tokens')->where('tokenable_id', $m->user_id)->whereNotNull('device_id')->delete();
        }
        if ($end->copy()->addHours($hours)->isPast()) {
            DB::table('users')->where('id', $m->user_id)->whereNull('platform_role')->update(['disabled_after' => $end->copy()->addHours($hours)]);
        }
    }
})->purpose('Expire gate/seller tokens and staff accounts after events');

Artisan::command('tk:reminders', function (Notifier $notifier) {
    $events = Event::withoutGlobalScopes()->where('status', 'published')
        ->whereBetween('starts_at', [now()->addHours(23), now()->addHours(24)])->get();
    foreach ($events as $event) {
        if (Cache::add("reminder:{$event->id}", 1, 86400 * 2)) {
            Order::withoutGlobalScopes()->where('event_id', $event->id)->where('status', OrderStatus::Paid->value)->each(function (Order $o) use ($notifier, $event) {
                if ($p = Phone::e164($o->buyer_phone)) {
                    $notifier->queue('sms', $p, 'event_reminder', ['event' => $event->title($o->locale), 'when' => $event->starts_at->timezone('Asia/Dhaka')->format('j M, g:i A'), 'link' => config('ticketkatun.frontend_url').'/my-tickets/'.$o->code], $o->locale);
                }
            });
        }
    }
})->purpose('Send 24 h event reminders');

Artisan::command('tk:cleanup', function () {
    $retention = config('ticketkatun.batch_file_retention_days');
    TicketBatch::query()->whereNotNull('zip_path')->whereHas('event', fn ($q) => $q->withoutGlobalScopes()->where('starts_at', '<', now()->subDays($retention)))
        ->each(function (TicketBatch $b) {
            Storage::disk('local')->deleteDirectory("batches/{$b->event_id}/{$b->id}");
            $b->forceFill(['files' => [], 'zip_path' => null])->save();
        });
    VerifyView::query()->where('created_at', '<', now()->subDays(config('ticketkatun.verify.retention_days')))->delete();
    DB::table('scan_sessions')->where('expires_at', '<', now()->subDay())->delete();
    DB::table('login_attempts')->where('created_at', '<', now()->subDays(90))->delete();
    DB::table('queue_tickets')->where('created_at', '<', now()->subDays(2))->delete();
})->purpose('Delete expired batch files and old monitoring rows');
