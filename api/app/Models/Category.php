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
class Category extends Model
{
    protected $fillable = ['slug', 'name_bn', 'name_en', 'icon', 'intro_bn', 'intro_en', 'faq', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['faq' => 'array', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
