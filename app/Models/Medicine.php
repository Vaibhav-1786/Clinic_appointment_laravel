<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `medicines` (original ClinicConnect schema). */
class Medicine extends Model
{
    protected $table = 'medicines';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;   // the column exists (M6c) but is maintained explicitly by MedicineCatalogueService

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'name',
        'generic_name',
        'strength',
        'dosage_form',
        'category',
        'allergen_tags',
        'price',
        'stock',
        'expiry_date',
        'supplier',
        'batch_number'
    ];

    protected function casts(): array
    {
        return [
        'price' => 'decimal:2',
        'stock' => 'integer',
        'expiry_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
        'updated_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function drugInteractionsByMedicineA(): HasMany
    {
        return $this->hasMany(DrugInteraction::class, 'medicine_a_id', 'id');
    }

    public function drugInteractionsByMedicineB(): HasMany
    {
        return $this->hasMany(DrugInteraction::class, 'medicine_b_id', 'id');
    }

    public function prescriptionItems(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class, 'medicine_id', 'id');
    }
}
