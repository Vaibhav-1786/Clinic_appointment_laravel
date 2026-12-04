<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `admin_alerts` (original ClinicConnect schema). */
class AdminAlert extends Model
{
    protected $table = 'admin_alerts';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'severity',
        'alert_type',
        'title',
        'description',
        'entity_type',
        'entity_id',
        'action_label',
        'action_url',
        'is_read',
        'is_resolved',
        'resolved_by_admin_id',
        'resolved_at'
    ];

    protected function casts(): array
    {
        return [
        'entity_id' => 'integer',
        'is_read' => 'boolean',
        'is_resolved' => 'boolean',
        'resolved_by_admin_id' => 'integer',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function resolvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_admin_id', 'id');
    }
}
