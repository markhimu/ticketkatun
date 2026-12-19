<?php

namespace App\Services;

use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Exceptions\TokenException;
use App\Models\Event;
use App\Models\FraudFlag;
use App\Models\Gate;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\ScanSession;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Audit;
use App\Support\ManualCode;
use App\Support\Phone;
use App\Support\TicketToken;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Two-step, race-safe gate check-in (spec §12.2).
 */
final class CheckinService
{
    public function __construct(
        private readonly TicketVerifier $verifier,
        private readonly TicketStateMachine $machine,
        private readonly StaffAccess $access,
        private readonly TicketPresenter $presenter,
    ) {}

    /**
     * Step 1. Exactly one of $token or ($serial + $manualCode) is given.
     */
    public function scan(User $user, ?ScannerDevice $device, Gate $gate, ?string $token, ?int $serial, ?string $manualCode, ?string $ip): array
    {
        if (! $gate->is_active || ! $this->access->canScanAt($user, $gate)) {
            throw ApiException::forbidden('You are not assigned to this gate.');
        }
        $event = $gate->event;
        $method = $token !== null ? 'qr' : 'manual';
        $payloadHash = $token !== null ? hash('sha256', $token) : hash('sha256', 'manual:'.$serial.':'.strtoupper((string) $manualCode));

        $ticket = null;
        $result = null;
        try {
            if ($token !== null) {
                $ticket = $this->verifier->resolve($token, TicketToken::FORMAT_ENTRY);
            } else {
                $ticket = $this->resolveManual($event->id, (int) $serial, (string) $manualCode);
            }
        } catch (TokenException $e) {
            $result = $e->reason;
            // A correct serial + code for another event of the same organizer is a real ticket at
            // the wrong entrance, not a fake. The code is the credential, so this reveals nothing.
            if ($token === null && in_array($result, [ScanResult::NotFound, ScanResult::InvalidSignature], true)) {
                $elsewhere = $this->findManualInSiblingEvents($event, (int) $serial, (string) $manualCode);
                if ($elsewhere) {
                    $ticket = $elsewhere;
                    $result = ScanResult::WrongEvent;
                }
            }
        }

        $extra = [];
        if ($result === null) {
            $result = $this->classify($ticket, $gate, $extra);
        }

        if ($result === ScanResult::ValidPending) {
            if (! $event->setting('require_approve_tap')) {
                $won = $this->machine->checkIn($ticket->id, $gate->id, $user->id, $device?->id);
                $result = $won ? ScanResult::Approved : ScanResult::AlreadyUsed;
                $ticket->refresh();
            } else {
                $session = ScanSession::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $user->id,
                    'device_id' => $device?->id,
                    'gate_id' => $gate->id,
                    'expires_at' => now()->addSeconds(config('ticketkatun.scan_session_seconds')),
                ]);
                $extra['scan_session_id'] = $session->id;
                $extra['expires_in'] = config('ticketkatun.scan_session_seconds');
            }
        }

        $this->log($event->id, $ticket?->id, $gate->id, $user->id, $device?->id, $payloadHash, $result, $ip, $method);
        $this->watchForFraud($event->id, $ticket, $device, $result);
        if ($ticket && $ticket->holder_phone_hash && in_array($result, [ScanResult::ValidPending, ScanResult::Approved], true)) {
            $extra['phone_check'] = self::phoneCheckToken($ticket, $user, $device);
        }

        return $this->response($result, $ticket, $extra);
    }

    /**
     * Short-lived proof that this device just scanned this ticket. Only with it can staff ask the
     * server whether the guest's 5 hidden phone digits are right (never the number itself).
     */
    public static function phoneCheckToken(Ticket $ticket, User $user, ?ScannerDevice $device): string
    {
        return Crypt::encryptString(json_encode(['p' => 'pc', 't' => $ticket->id, 'u' => $user->id, 'd' => $device?->id, 'exp' => time() + 180]));
    }

    /** Compares the 5 hidden middle digits (019*****001) with the holder's phone. Rate limited per ticket and device. */
    public function checkHiddenDigits(User $user, ?ScannerDevice $device, string $proof, string $digits): bool
    {
        try {
            $c = json_decode(Crypt::decryptString($proof), true, 3, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $c = null;
        }
        if (! is_array($c) || ($c['p'] ?? '') !== 'pc' || (int) ($c['exp'] ?? 0) < time() || ($c['u'] ?? null) !== $user->id || ($c['d'] ?? null) !== $device?->id) {
            throw new ApiException('PHONE_CHECK_EXPIRED', 'Scan the ticket again.', 422);
        }
        $key = 'phone-check:'.$c['t'].':'.($device !== null ? $device->id : $user->id);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new ApiException('PHONE_CHECK_LOCKED', 'Too many wrong tries for this ticket. Send the guest to the organizer desk.', 429);
        }
        RateLimiter::hit($key, 600);
        $ticket = Ticket::query()->withoutGlobalScopes()->findOrFail($c['t']);
        $local = Phone::local($ticket->holder_phone);
        $ok = $local !== null && preg_match('/^\d{5}$/', $digits) === 1 && hash_equals(substr($local, 3, 5), $digits);
        Audit::record('gate.phone_check', $ticket, null, ['match' => $ok, 'serial' => $ticket->serial], null, 'gate_staff');

        return $ok;
    }

    /** Step 2. */
    public function approve(User $user, ?ScannerDevice $device, string $sessionId, ?string $ip): array
    {
        [$result, $ticketId, $gateId, $eventId] = DB::transaction(function () use ($user, $device, $sessionId) {
            $session = ScanSession::query()->whereKey($sessionId)->lockForUpdate()->first();
            if (! $session) {
                throw new ApiException('SCAN_SESSION_NOT_FOUND', 'Scan again.', 404);
            }
            if ($session->user_id !== $user->id || $session->device_id !== $device?->id) {
                throw new ApiException('SCAN_SESSION_FORBIDDEN', 'This scan belongs to another device.', 403);
            }
            if ($session->consumed_at !== null) {
                throw new ApiException('SCAN_SESSION_CONSUMED', 'This scan was already handled. Scan again.', 409);
            }
            if ($session->expires_at->isPast()) {
                throw new ApiException('SCAN_SESSION_EXPIRED', 'Scan expired. Scan the ticket again.', 410);
            }
            $won = $this->machine->checkIn($session->ticket_id, $session->gate_id, $user->id, $device?->id);
            $session->forceFill(['consumed_at' => now()])->save();
            $eventId = Ticket::query()->withoutGlobalScopes()->whereKey($session->ticket_id)->value('event_id');

            return [$won ? ScanResult::Approved : ScanResult::AlreadyUsed, $session->ticket_id, $session->gate_id, $eventId];
        });

        $ticket = Ticket::query()->withoutGlobalScopes()->with(['ticketType', 'usedGate', 'seller', 'event'])->find($ticketId);
        $this->log($eventId, $ticketId, $gateId, $user->id, $device?->id, null, $result, $ip, 'qr');
        $this->watchForFraud($eventId, $ticket, $device, $result);

        return $this->response($result, $ticket, []);
    }

    /** @throws TokenException */
    public function resolveManual(string $eventId, int $serial, string $code): Ticket
    {
        $ticket = Ticket::query()->withoutGlobalScopes()->where('event_id', $eventId)->where('serial', $serial)->first();
        if (! $ticket) {
            throw new TokenException(ScanResult::NotFound);
        }
        if (! ManualCode::matches($ticket->id, $ticket->token_version, $code)) {
            // Serial alone is never a credential (§20.1).
            throw new TokenException(ScanResult::InvalidSignature);
        }

        return $ticket;
    }

    private function findManualInSiblingEvents(Event $event, int $serial, string $code): ?Ticket
    {
        $siblingIds = Event::query()->withoutGlobalScopes()->where('organization_id', $event->organization_id)
            ->whereKeyNot($event->id)->pluck('id');
        if ($siblingIds->isEmpty()) {
            return null;
        }

        return Ticket::query()->withoutGlobalScopes()->with('event')->whereIn('event_id', $siblingIds)->where('serial', $serial)->get()
            ->first(fn (Ticket $t) => ManualCode::matches($t->id, $t->token_version, $code));
    }

    private function classify(Ticket $ticket, Gate $gate, array &$extra): ScanResult
    {
        if ($ticket->event_id !== $gate->event_id) {
            return ScanResult::WrongEvent;
        }
        if (! $gate->allows($ticket->ticket_type_id)) {
            $extra['right_gates'] = Gate::query()->where('event_id', $gate->event_id)->where('is_active', true)->get()
                ->filter(fn (Gate $g) => $g->allows($ticket->ticket_type_id))->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all();

            return ScanResult::WrongGate;
        }

        return match ($ticket->status) {
            TicketStatus::Active => ScanResult::ValidPending,
            TicketStatus::Used => ScanResult::AlreadyUsed,
            TicketStatus::Inactive => ScanResult::Inactive,
            TicketStatus::Void => ScanResult::Void,
            TicketStatus::Suspended => ScanResult::Suspended,
            // Online tickets that are not sold yet cannot enter either.
            TicketStatus::Available, TicketStatus::Reserved => ScanResult::Inactive,
        };
    }

    private function response(ScanResult $result, ?Ticket $ticket, array $extra): array
    {
        $data = [
            'result' => $result->value,
            'color' => $result->color(),
            'sound' => $result->sound(),
        ];
        // Ticket details are shown to staff only for tickets of a recognised event.
        if ($ticket && ! in_array($result, [ScanResult::InvalidSignature, ScanResult::Malformed, ScanResult::NotFound, ScanResult::StaleToken, ScanResult::WrongEvent], true)) {
            $data['ticket'] = $this->presenter->forStaff($ticket);
            // Organizer asked gates to look out for this ticket.
            if ($ticket->watch_note) {
                $data['watch'] = $ticket->watch_note;
            }
            if ($result === ScanResult::Suspended && $ticket->suspend_reason) {
                $data['suspend_reason'] = $ticket->suspend_reason;
            }
        }
        if ($result === ScanResult::WrongEvent && $ticket) {
            $data['ticket_event'] = $ticket->event?->title_en;
            $data['ticket_event_bn'] = $ticket->event?->title_bn;
        }

        return $data + $extra;
    }

    private function log(?string $eventId, ?string $ticketId, ?int $gateId, string $userId, ?string $deviceId, ?string $payloadHash, ScanResult $result, ?string $ip, string $method): void
    {
        ScanLog::create([
            'event_id' => $eventId,
            'ticket_id' => $ticketId,
            'gate_id' => $gateId,
            'user_id' => $userId,
            'device_id' => $deviceId,
            'method' => $method,
            'kind' => 'checkin',
            'scanned_payload_hash' => $payloadHash,
            'result' => $result->value,
            'ip' => $ip,
        ]);
    }

    private function watchForFraud(?string $eventId, ?Ticket $ticket, ?ScannerDevice $device, ScanResult $result): void
    {
        if ($ticket && $result === ScanResult::AlreadyUsed) {
            $count = ScanLog::query()->where('ticket_id', $ticket->id)->where('kind', 'checkin')->count();
            if ($count > config('ticketkatun.fraud.repeat_scans_threshold')) {
                FraudFlag::raise($eventId, 'repeat_scans', "Ticket No. {$ticket->serial} scanned {$count} times.", $ticket->id);
            }
        }
        if (in_array($result, [ScanResult::InvalidSignature, ScanResult::Malformed], true) && $device) {
            $recent = ScanLog::query()->where('device_id', $device->id)->whereIn('result', ['invalid_signature', 'malformed'])
                ->where('created_at', '>=', now()->subMinute())->count();
            if ($recent > config('ticketkatun.fraud.invalid_scans_per_minute')) {
                FraudFlag::raise($eventId, 'invalid_scans', "{$recent} invalid ticket scans in one minute from device {$device->device_name}.", null, ['device_id' => $device->id]);
            }
        }
    }
}
