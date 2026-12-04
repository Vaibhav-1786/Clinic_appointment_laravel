<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table `notification_delivery_attempts` (Milestone 8): one row per delivery attempt. */
class NotificationDeliveryAttempt extends Model
{
    protected $table = 'notification_delivery_attempts';
    public $timestamps = false;
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime'];
    }
}
