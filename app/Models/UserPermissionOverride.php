<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `user_permission_overrides` (original ClinicConnect schema). */
class UserPermissionOverride extends Model
{
    protected $table = 'user_permission_overrides';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'permission_key',
        'granted',
        'granted_by_user_id'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'granted' => 'boolean',
        'granted_by_user_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function permissionKeyRef(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_key', 'permission_key');
    }
}
