<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property ?string $address
 * @property ?int $city_id
 * @property ?float $lat
 * @property ?float $lng
 * @property ?string $map_url
 * @property ?array<int, string> $images
 */
class Venue extends Model
{
    protected $fillable = ['slug', 'name', 'address', 'city_id', 'lat', 'lng', 'capacity', 'map_url', 'about', 'images'];

    protected function casts(): array
    {
        return ['images' => 'array', 'lat' => 'float', 'lng' => 'float'];
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
