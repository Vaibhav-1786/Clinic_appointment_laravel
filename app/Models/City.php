<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `cities` (original ClinicConnect schema). */
class City extends Model
{
    protected $table = 'cities';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'state_id',
        'name'
    ];

    protected function casts(): array
    {
        return [
        'state_id' => 'integer',
        ];
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class, 'city_id', 'id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id', 'id');
    }

    public function clinics(): HasMany
    {
        return $this->hasMany(Clinic::class, 'city_id', 'id');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'city_id', 'id');
    }
}
