<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `organization_recommendations` (original ClinicConnect schema). */
class OrganizationRecommendation extends Model
{
    protected $table = 'organization_recommendations';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'application_id',
        'clinic_id',
        'match_score',
        'location_score',
        'specialization_score',
        'availability_score',
        'capacity_score',
        'distance_score',
        'distribution_score',
        'distance_km',
        'reasons',
        'weight_profile_id',
        'generated_at'
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'application_id' => 'integer',
        'clinic_id' => 'integer',
        'match_score' => 'decimal:2',
        'location_score' => 'decimal:2',
        'specialization_score' => 'decimal:2',
        'availability_score' => 'decimal:2',
        'capacity_score' => 'decimal:2',
        'distance_score' => 'decimal:2',
        'distribution_score' => 'decimal:2',
        'distance_km' => 'decimal:2',
        'reasons' => 'array',
        'weight_profile_id' => 'integer',
        'generated_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(DoctorApplication::class, 'application_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function weightProfile(): BelongsTo
    {
        return $this->belongsTo(MatchWeightProfile::class, 'weight_profile_id', 'id');
    }
}
