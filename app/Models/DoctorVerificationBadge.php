<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_verification_badges` (original ClinicConnect schema). */
class DoctorVerificationBadge extends Model
{
    protected $table = 'doctor_verification_badges';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'badge_type',
        'is_granted',
        'granted_by_admin_id',
        'granted_at',
        'revoked_at'
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'is_granted' => 'boolean',
        'granted_by_admin_id' => 'integer',
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function grantedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_admin_id', 'id');
    }
}
