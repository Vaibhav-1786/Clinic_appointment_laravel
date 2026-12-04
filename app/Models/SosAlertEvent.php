<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `sos_alert_events`: history of an in-app assistance request. */
class SosAlertEvent extends Model
{
    protected $table = 'sos_alert_events';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    protected $fillable = ['sos_alert_id', 'event', 'actor_user_id', 'actor_role', 'note'];

    protected function casts(): array
    {
        return ['sos_alert_id' => 'integer', 'actor_user_id' => 'integer', 'created_at' => 'datetime'];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(SosAlert::class, 'sos_alert_id', 'id');
    }
}
