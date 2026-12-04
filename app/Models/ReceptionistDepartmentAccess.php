<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `receptionist_department_access` (original ClinicConnect schema). */
class ReceptionistDepartmentAccess extends Model
{
    protected $table = 'receptionist_department_access';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'receptionist_id',
        'department'
    ];

    protected function casts(): array
    {
        return [
        'receptionist_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function receptionist(): BelongsTo
    {
        return $this->belongsTo(Receptionist::class, 'receptionist_id', 'id');
    }
}
