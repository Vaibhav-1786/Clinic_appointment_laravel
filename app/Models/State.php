<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `states` (original ClinicConnect schema). */
class State extends Model
{
    protected $table = 'states';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'name'
    ];

    protected function casts(): array
    {
        return [

        ];
    }

    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'state_id', 'id');
    }

    public function clinics(): HasMany
    {
        return $this->hasMany(Clinic::class, 'state_id', 'id');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'state_id', 'id');
    }
}
