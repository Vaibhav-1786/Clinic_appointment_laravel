<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `permissions` (original ClinicConnect schema). */
class Permission extends Model
{
    protected $table = 'permissions';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'permission_key',
        'description',
        'category'
    ];

    protected function casts(): array
    {
        return [

        ];
    }

    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'permission_key', 'permission_key');
    }

    public function userPermissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class, 'permission_key', 'permission_key');
    }
}
