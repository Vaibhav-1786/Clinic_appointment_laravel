<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `match_weight_profiles` (original ClinicConnect schema). */
class MatchWeightProfile extends Model
{
    protected $table = 'match_weight_profiles';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'name',
        'is_active',
        'location_weight',
        'specialization_weight',
        'availability_weight',
        'capacity_weight',
        'distance_weight',
        'doctor_distribution_weight',
        'updated_by_admin_id'
    ];

    protected function casts(): array
    {
        return [
        'is_active' => 'boolean',
        'location_weight' => 'decimal:2',
        'specialization_weight' => 'decimal:2',
        'availability_weight' => 'decimal:2',
        'capacity_weight' => 'decimal:2',
        'distance_weight' => 'decimal:2',
        'doctor_distribution_weight' => 'decimal:2',
        'updated_by_admin_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function organizationRecommendations(): HasMany
    {
        return $this->hasMany(OrganizationRecommendation::class, 'weight_profile_id', 'id');
    }
}
