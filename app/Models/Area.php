<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `areas` (original ClinicConnect schema). */
class Area extends Model
{
    protected $table = 'areas';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'city_id',
        'name'
    ];

    protected function casts(): array
    {
        return [
        'city_id' => 'integer',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id', 'id');
    }

    public function clinics(): HasMany
    {
        return $this->hasMany(Clinic::class, 'area_id', 'id');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'area_id', 'id');
    }
}
