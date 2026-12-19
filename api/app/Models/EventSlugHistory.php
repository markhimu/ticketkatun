<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventSlugHistory extends Model
{
    protected $table = 'event_slug_history';

    protected $fillable = ['event_id', 'old_slug'];
}
