<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\ScopedToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $code
 * @property string $event_id
 * @property string $buyer_name
 * @property string $buyer_phone
 * @property string $buyer_phone_hash
 * @property string $buyer_phone_masked
 * @property ?string $buyer_email
 * @property ?string $customer_id
 * @property OrderStatus $status
 * @property int $subtotal_paisa
 * @property int $buyer_fee_paisa
 * @property int $discount_paisa
 * @property int $total_paisa
 * @property int $platform_fee_paisa
 * @property int $gateway_fee_paisa
 * @property int $organizer_net_paisa
 * @property ?int $promo_code_id
 * @property ?string $gateway
 * @property int $payment_attempt
 * @property ?Carbon $reserved_until
 * @property ?Carbon $paid_at
 * @property ?string $review_reason
 * @property string $locale
 * @property ?Carbon $created_at
 */
class Order extends Model
{
    use HasUlids, ScopedToOrganization;

    public bool $organizationViaEvent = true;

    protected $guarded = ['id'];

    protected $hidden = ['buyer_phone', 'buyer_email', 'buyer_phone_hash', 'buyer_email_hash', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'buyer_phone' => 'encrypted',
            'buyer_email' => 'encrypted',
            'reserved_until' => 'datetime',
            'paid_at' => 'datetime',
            'subtotal_paisa' => 'integer', 'buyer_fee_paisa' => 'integer', 'discount_paisa' => 'integer', 'total_paisa' => 'integer',
            'platform_fee_paisa' => 'integer', 'gateway_fee_paisa' => 'integer', 'organizer_net_paisa' => 'integer',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class)->orderBy('serial');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }
}
