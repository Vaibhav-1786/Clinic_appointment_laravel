<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `role_permissions` (original ClinicConnect schema). */
class RolePermission extends Model
{
    protected $table = 'role_permissions';
    protected $primaryKey = null;
    public $incrementing = false;
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [

    ];

    protected function casts(): array
    {
        return [

        ];
    }

    public function permissionKeyRef(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_key', 'permission_key');
    }
}
