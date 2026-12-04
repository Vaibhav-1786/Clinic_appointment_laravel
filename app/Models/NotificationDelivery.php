<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `notification_deliveries` (Milestone 8). See the migration docblock for the status vocabulary. */
class NotificationDelivery extends Model
{
    protected $table = 'notification_deliveries';
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime', 'queued_at' => 'datetime', 'sent_at' => 'datetime', 'failed_at' => 'datetime', 'attempts' => 'integer', 'max_attempts' => 'integer'];
    }

    public function attemptLog(): HasMany
    {
        return $this->hasMany(NotificationDeliveryAttempt::class, 'delivery_id')->orderBy('id');
    }
}
