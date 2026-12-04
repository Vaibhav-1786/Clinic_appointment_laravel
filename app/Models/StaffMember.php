<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `staff_members` (original ClinicConnect schema). */
class StaffMember extends Model
{
    protected $table = 'staff_members';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'staff_type',
        'full_name',
        'phone',
        'email',
        'clinic_id',
        'department',
        'specialization',
        'working_hours',
        'is_active'
    ];

    protected function casts(): array
    {
        return [
        'clinic_id' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        ];
    }

    public function staffLeaves(): HasMany
    {
        return $this->hasMany(StaffLeave::class, 'staff_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
