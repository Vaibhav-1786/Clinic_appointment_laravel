<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `sos_alerts` (original ClinicConnect schema). */
class SosAlert extends Model
{
    protected $table = 'sos_alerts';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'clinic_id',
        'latitude',
        'longitude',
        'status',
        'acknowledged_by_user_id',
        'acknowledged_at',
        'resolved_by_user_id',
        'resolved_at',
        'cancelled_at',
        'note',
        'open_key'
    ];

    protected function casts(): array
    {
        return [
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'patient_id' => 'integer',
        'clinic_id' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'created_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    /** History of the request (CREATED, ACKNOWLEDGED, RESOLVED, CANCELLED, STAFF_ALERT_FAILED), oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(SosAlertEvent::class, 'sos_alert_id', 'id')->orderBy('id');
    }
}
