<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $channel
 * @property string $to
 * @property string $template
 * @property ?array<string, mixed> $data
 * @property string $locale
 * @property string $status
 * @property int $attempts
 */
class NotificationOutbox extends Model
{
    protected $table = 'notifications_outbox';

    protected $guarded = ['id'];

    protected $hidden = ['to'];

    protected function casts(): array
    {
        return ['to' => 'encrypted', 'data' => 'array', 'sent_at' => 'datetime'];
    }
}
