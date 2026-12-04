<?php

namespace App\Models;

use App\Casts\LegacySafeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `insurance_profiles` (original ClinicConnect schema). */
class InsuranceProfile extends Model
{
    protected $table = 'insurance_profiles';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'provider',
        'policy_number',
        'member_id',
        'valid_from',
        'valid_until',
        'policy_holder_name',
        'policy_type',
        'sum_insured',
        'coverage_percent',
        'family_member_id',
        'coverage_details',
        'is_primary',
        'is_active'
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'family_member_id' => 'integer',
        'policy_number' => LegacySafeEncrypted::class,
        'member_id' => LegacySafeEncrypted::class,
        'sum_insured' => 'decimal:2',
        'coverage_percent' => 'decimal:2',
        'valid_from' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    /** Masked for display: only the last 4 characters are shown. */
    public function maskedPolicyNumber(): string
    {
        $v = (string) $this->policy_number;

        return str_repeat('•', max(0, mb_strlen($v) - 4)).mb_substr($v, -4);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }
}
