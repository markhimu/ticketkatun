<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name_bn
 * @property string $name_en
 */
class City extends Model
{
    protected $fillable = ['slug', 'name_bn', 'name_en', 'intro_bn', 'intro_en', 'faq', 'sort'];

    protected function casts(): array
    {
        return ['faq' => 'array'];
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
