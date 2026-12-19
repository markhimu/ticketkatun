<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** JSON shapes for events on the public site. */
final class EventView
{
    public static function image(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    public static function card(Event $e): array
    {
        $min = $e->relationLoaded('ticketTypes') ? $e->ticketTypes->where('is_hidden', false)->min('price_paisa') : null;

        return [
            'id' => $e->id,
            'slug' => $e->slug,
            'title_bn' => $e->title_bn,
            'title_en' => $e->title_en,
            'starts_at' => $e->starts_at?->toIso8601String(),
            'sales_start_at' => $e->sales_start_at?->toIso8601String(),
            'sales_end_at' => $e->salesEndsAt()->toIso8601String(),
            'sales_phase' => $e->salesPhase(),
            'status' => $e->status->value,
            'cover_image' => self::image($e->cover_image),
            'category' => $e->category ? ['slug' => $e->category->slug, 'name_bn' => $e->category->name_bn, 'name_en' => $e->category->name_en] : null,
            'city' => $e->city ? ['slug' => $e->city->slug, 'name_bn' => $e->city->name_bn, 'name_en' => $e->city->name_en] : null,
            'venue' => $e->venue ? ['slug' => $e->venue->slug, 'name' => $e->venue->name] : null,
            'min_price' => $min !== null ? Money::present((int) $min) : null,
            'is_featured' => $e->is_featured,
        ];
    }

    public static function detail(Event $e): array
    {
        $e->loadMissing(['ticketTypes.allocations', 'category', 'city', 'venue.city', 'organization']);
        $avail = DB::table('tickets')->where('event_id', $e->id)->where('channel', 'online')->where('status', 'available')
            ->selectRaw('ticket_type_id, COUNT(*) c')->groupBy('ticket_type_id')->pluck('c', 'ticket_type_id');
        $generated = $e->tickets_generated_at !== null;

        $types = $e->ticketTypes->where('is_hidden', false)->values()->map(function ($t) use ($avail, $generated) {
            $online = $t->allocation('online');
            $left = (int) ($avail[$t->id] ?? 0);
            $state = match (true) {
                ! $generated || $online === 0 => 'unavailable',
                $t->sales_start_at && $t->sales_start_at->isFuture() => 'pre_order',
                $t->sales_end_at && $t->sales_end_at->isPast() => 'ended',
                $left === 0 => 'sold_out',
                $left < max(1, (int) ceil($online * 0.1)) => 'few_left',
                default => 'available',
            };

            return [
                'id' => $t->id, 'name_bn' => $t->name_bn, 'name_en' => $t->name_en, 'description' => $t->description,
                'price' => Money::present((int) $t->price_paisa), 'min_per_order' => $t->min_per_order, 'max_per_order' => min($t->max_per_order, max(0, $left)),
                'sales_start_at' => $t->sales_start_at?->toIso8601String(), 'sales_end_at' => $t->sales_end_at?->toIso8601String(),
                'availability' => $state, 'color' => $t->color,
            ];
        });

        $prices = $types->pluck('price.paisa');

        return self::card($e) + [
            'summary_bn' => $e->summary_bn,
            'summary_en' => $e->summary_en,
            'description_bn' => $e->description_bn, // sanitized on write
            'description_en' => $e->description_en,
            'lineup' => $e->lineup ?? [],
            'ends_at' => $e->ends_at?->toIso8601String(),
            'doors_open_at' => $e->doors_open_at?->toIso8601String(),
            'timezone' => $e->timezone,
            'age_limit' => $e->age_limit,
            'terms_bn' => $e->terms_bn,
            'terms_en' => $e->terms_en,
            'faq' => $e->faq ?? [],
            'seo_title' => $e->seo_title,
            'seo_description' => $e->seo_description,
            'og_image' => self::image($e->og_image) ?? self::image($e->cover_image),
            'gallery' => array_map([self::class, 'image'], $e->gallery ?? []),
            'cancelled_reason' => $e->cancelled_reason,
            'has_ended' => $e->hasEnded(),
            'on_sale' => $e->isOnSale() && $generated,
            'queue_enabled' => $e->queue_enabled,
            'refund_policy' => $e->setting('refund_policy'),
            'price_range' => $prices->isEmpty() ? null : ['min' => Money::present((int) $prices->min()), 'max' => Money::present((int) $prices->max())],
            'ticket_types' => $types,
            'venue' => $e->venue ? [
                'slug' => $e->venue->slug, 'name' => $e->venue->name, 'address' => $e->venue->address,
                'city_bn' => $e->venue->city?->name_bn, 'city_en' => $e->venue->city?->name_en,
                'lat' => $e->venue->lat, 'lng' => $e->venue->lng, 'map_url' => $e->venue->map_url,
            ] : null,
            'organizer' => [
                'slug' => $e->organization->slug, 'name' => $e->organization->name,
                'logo' => self::image($e->organization->logo_path), 'phone' => Phone::display($e->setting('helpline') ?? $e->organization->phone),
            ],
            'updated_at' => $e->updated_at?->toIso8601String(),
        ];
    }

    public static function ticketCount(string $eventId): int
    {
        return Ticket::query()->withoutGlobalScopes()->where('event_id', $eventId)->count();
    }
}
