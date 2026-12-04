<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `application_risk_scores` (original ClinicConnect schema). */
class ApplicationRiskScore extends Model
{
    protected $table = 'application_risk_scores';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'application_id',
        'risk_score',
        'risk_level',
        'factors',
        'computed_at'
    ];

    protected function casts(): array
    {
        return [
        'application_id' => 'integer',
        'risk_score' => 'decimal:2',
        'factors' => 'array',
        'computed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(DoctorApplication::class, 'application_id', 'id');
    }
}
