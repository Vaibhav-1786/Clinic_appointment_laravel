<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `staff_leaves` (original ClinicConnect schema). */
class StaffLeave extends Model
{
    protected $table = 'staff_leaves';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'staff_id',
        'leave_date',
        'reason',
        'status'
    ];

    protected function casts(): array
    {
        return [
        'staff_id' => 'integer',
        'leave_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_id', 'id');
    }
}
