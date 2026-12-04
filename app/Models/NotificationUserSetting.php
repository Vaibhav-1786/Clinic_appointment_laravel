<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table `notification_user_settings` (Milestone 8): e-mail on/off, quiet hours, reminder lead time. */
class NotificationUserSetting extends Model
{
    protected $table = 'notification_user_settings';
    public $timestamps = false;
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'reminder_lead_hours' => 'integer'];
    }
}
