<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $fillable = ['slug', 'title_bn', 'title_en', 'excerpt_bn', 'excerpt_en', 'body_bn', 'body_en', 'cover', 'category', 'tags', 'seo_title', 'seo_description', 'published_at'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'published_at' => 'datetime'];
    }
}
