<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_qr_profiles` (original ClinicConnect schema). */
class DoctorQrProfile extends Model
{
    protected $table = 'doctor_qr_profiles';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'public_token',
        'is_active',
        'regenerated_count'
    ];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'is_active' => 'boolean',
        'regenerated_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
