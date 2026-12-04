<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `drug_interactions` (original ClinicConnect schema). */
class DrugInteraction extends Model
{
    protected $table = 'drug_interactions';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'medicine_a_id',
        'medicine_b_id',
        'severity',
        'description',
        'source',
    ];

    protected function casts(): array
    {
        return [
        'medicine_a_id' => 'integer',
        'medicine_b_id' => 'integer',
        ];
    }

    public function medicineA(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_a_id', 'id');
    }

    public function medicineB(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_b_id', 'id');
    }
}
