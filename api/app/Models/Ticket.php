<?php

namespace App\Models;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Models\Concerns\ScopedToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Status changes go ONLY through App\Services\TicketStateMachine.
 *
 * @property string $id
 * @property string $event_id
 * @property int $ticket_type_id
 * @property int $serial
 * @property TicketChannel $channel
 * @property TicketStatus $status
 * @property int $token_version
 * @property ?string $order_id
 * @property ?Carbon $sold_at
 * @property ?string $sold_by_user_id
 * @property ?string $sale_method
 * @property ?int $sale_amount_paisa
 * @property ?string $holder_name
 * @property ?string $holder_phone
 * @property ?string $holder_phone_hash
 * @property ?string $holder_phone_masked
 * @property ?string $holder_email_masked
 * @property ?Carbon $activated_at
 * @property ?Carbon $used_at
 * @property ?int $used_gate_id
 * @property ?Carbon $voided_at
 * @property ?int $batch_id
 * @property ?Carbon $reserved_until
 * @property ?string $suspended_from
 * @property ?string $suspend_reason
 * @property ?Carbon $suspended_at
 * @property ?string $suspended_by
 * @property ?string $watch_note
 * @property ?Carbon $watched_at
 * @property ?string $watched_by
 * @property ?string $issue_note
 * @property ?string $payment_status
 * @property ?Carbon $created_at
 */
class Ticket extends Model
{
    use HasUlids, ScopedToOrganization;

    public bool $organizationViaEvent = true;

    protected $guarded = ['id', 'status'];

    protected $hidden = ['holder_phone', 'holder_phone_hash'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'channel' => TicketChannel::class,
            'holder_phone' => 'encrypted',
            'sold_at' => 'datetime',
            'activated_at' => 'datetime',
            'used_at' => 'datetime',
            'voided_at' => 'datetime',
            'reserved_until' => 'datetime',
            'suspended_at' => 'datetime',
            'watched_at' => 'datetime',
            'token_version' => 'integer',
            'serial' => 'integer',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<TicketType, $this> */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by_user_id');
    }

    /** @return BelongsTo<Gate, $this> */
    public function usedGate(): BelongsTo
    {
        return $this->belongsTo(Gate::class, 'used_gate_id');
    }

    /** @return BelongsTo<TicketBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(TicketBatch::class, 'batch_id');
    }

    public function serialLabel(?int $total = null): string
    {
        $width = max(4, strlen((string) ($total ?? $this->serial)));
        $s = str_pad((string) $this->serial, $width, '0', STR_PAD_LEFT);

        return $total ? $s.'/'.str_pad((string) $total, $width, '0', STR_PAD_LEFT) : $s;
    }
}
