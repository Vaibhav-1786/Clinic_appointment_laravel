<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `duplicate_detection_results` (original ClinicConnect schema). */
class DuplicateDetectionResult extends Model
{
    protected $table = 'duplicate_detection_results';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'application_id',
        'doctor_id',
        'matched_doctor_id',
        'overall_match_pct',
        'name_match_pct',
        'registration_number_match_pct',
        'mobile_match_pct',
        'email_match_pct',
        'dob_match_pct',
        'admin_decision',
        'decided_by_admin_id',
        'decided_at'
    ];

    protected function casts(): array
    {
        return [
        'application_id' => 'integer',
        'doctor_id' => 'integer',
        'matched_doctor_id' => 'integer',
        'overall_match_pct' => 'decimal:2',
        'name_match_pct' => 'decimal:2',
        'registration_number_match_pct' => 'decimal:2',
        'mobile_match_pct' => 'decimal:2',
        'email_match_pct' => 'decimal:2',
        'dob_match_pct' => 'decimal:2',
        'decided_by_admin_id' => 'integer',
        'decided_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(DoctorApplication::class, 'application_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function matchedDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'matched_doctor_id', 'id');
    }
}
