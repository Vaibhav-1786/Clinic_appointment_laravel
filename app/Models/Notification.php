<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `notifications` (original ClinicConnect schema). */
class Notification extends Model
{
    protected $table = 'notifications';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'type',
        'category',
        'title',
        'message',
        'is_read',
        'archived'
    ];
    // clinic_id, priority, related_type, related_id and read_at (Milestone 8) are set by the services with forceFill, never from user input.
    public const PRIORITIES = ['normal', 'high', 'urgent'];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'is_read' => 'boolean',
        'archived' => 'boolean',
        'clinic_id' => 'integer',
        'related_id' => 'integer',
        'read_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
