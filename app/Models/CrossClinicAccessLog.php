<?php

namespace App\Models;

use App\Exceptions\ClinicalIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of every cross-clinic read attempt (granted and denied). */
class CrossClinicAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'cross_clinic_access_logs';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new ClinicalIntegrityException('The access log is append-only.'));
        static::deleting(fn () => throw new ClinicalIntegrityException('The access log is append-only.'));
    }

    public function viewerDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'viewer_doctor_id');
    }

    public function sourceClinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'source_clinic_id');
    }

    public function viewerClinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'viewer_clinic_id');
    }
}
