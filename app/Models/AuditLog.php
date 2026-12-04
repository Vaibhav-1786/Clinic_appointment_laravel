<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table `audit_logs` (original ClinicConnect schema). */
class AuditLog extends Model
{
    protected $table = 'audit_logs';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'role',
        'action',
        'module',
        'clinic_id',
        'description',
        'ip_address'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'clinic_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

}
