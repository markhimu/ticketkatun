<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Models\Concerns\ScopedToOrganization;
use App\Support\EventSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property ?int $category_id
 * @property ?int $venue_id
 * @property ?int $city_id
 * @property string $slug
 * @property string $title_bn
 * @property string $title_en
 * @property ?string $summary_bn
 * @property ?string $summary_en
 * @property ?string $description_bn
 * @property ?string $description_en
 * @property EventStatus $status
 * @property string $visibility
 * @property Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property ?Carbon $doors_open_at
 * @property ?Carbon $sales_start_at
 * @property ?Carbon $sales_end_at
 * @property ?Carbon $published_at
 * @property ?Carbon $tickets_generated_at
 * @property string $timezone
 * @property int $capacity
 * @property ?array<string, mixed> $settings
 * @property ?array<int, mixed> $gallery
 * @property ?array<int, string> $lineup
 * @property ?array<int, array<string, string>> $faq
 * @property bool $is_featured
 * @property bool $queue_enabled
 * @property ?string $cover_image
 * @property ?string $og_image
 * @property ?string $seo_title
 * @property ?string $seo_description
 * @property ?string $cancelled_reason
 * @property ?int $age_limit
 * @property ?string $terms_bn
 * @property ?string $terms_en
 * @property int $next_serial
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class Event extends Model
{
    use HasFactory, HasUlids, ScopedToOrganization, SoftDeletes;

    protected $fillable = [
        'category_id', 'venue_id', 'city_id', 'title_bn', 'title_en', 'summary_bn', 'summary_en',
        'description_bn', 'description_en', 'lineup', 'starts_at', 'ends_at', 'doors_open_at', 'sales_start_at', 'sales_end_at', 'timezone',
        'capacity', 'visibility', 'age_limit', 'terms_bn', 'terms_en', 'faq', 'seo_title', 'seo_description',
    ];

    protected function casts(): array
    {
        return [
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'doors_open_at' => 'datetime',
            'sales_start_at' => 'datetime',
            'sales_end_at' => 'datetime',
            'published_at' => 'datetime',
            'tickets_generated_at' => 'datetime',
            'gallery' => 'array',
            'lineup' => 'array',
            'faq' => 'array',
            'settings' => 'array',
            'is_featured' => 'boolean',
            'queue_enabled' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    public function settingsDto(): EventSettings
    {
        return EventSettings::from($this->settings);
    }

    public function setting(string $key): mixed
    {
        return $this->settingsDto()->get($key);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Venue, $this> */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return HasMany<TicketType, $this> */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<Gate, $this> */
    public function gates(): HasMany
    {
        return $this->hasMany(Gate::class);
    }

    /** @return HasMany<TicketBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(TicketBatch::class);
    }

    /** @return HasMany<EventStaff, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(EventStaff::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<PromoCode, $this> */
    public function promoCodes(): HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    public function scopePubliclyListed(Builder $q): Builder
    {
        return $q->whereIn('status', [EventStatus::Published->value, EventStatus::SalesPaused->value, EventStatus::Postponed->value, EventStatus::Cancelled->value, EventStatus::Completed->value])
            ->where('visibility', 'public');
    }

    public function scopeUpcoming(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where('ends_at', '>=', now())->orWhere(fn ($x) => $x->whereNull('ends_at')->where('starts_at', '>=', now()->subHours(6))));
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this->status->value, EventStatus::publicValues(), true);
    }

    public function hasEnded(): bool
    {
        return ($this->ends_at ?? $this->starts_at->copy()->addHours(6))->isPast();
    }

    public function isOnSale(): bool
    {
        return $this->status === EventStatus::Published && ! $this->hasEnded() && $this->salesPhase() === 'open';
    }

    /** When online sales close: the organizer's deadline, else the event start. */
    public function salesEndsAt(): Carbon
    {
        return $this->sales_end_at ?? $this->starts_at;
    }

    /** upcoming | open | closed — the event-wide online sales window. */
    public function salesPhase(): string
    {
        if ($this->sales_start_at && $this->sales_start_at->isFuture()) {
            return 'upcoming';
        }

        return $this->salesEndsAt()->isPast() ? 'closed' : 'open';
    }

    public function title(string $locale = 'bn'): string
    {
        return $locale === 'en' ? $this->title_en : $this->title_bn;
    }
}
