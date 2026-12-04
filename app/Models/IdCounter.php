<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table `id_counters` (original ClinicConnect schema). */
class IdCounter extends Model
{
    protected $table = 'id_counters';
    protected $primaryKey = 'counter_key';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'next_value'
    ];

    protected function casts(): array
    {
        return [
        'next_value' => 'integer',
        ];
    }

}
