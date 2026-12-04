<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `application_timeline_events` (original ClinicConnect schema). */
class ApplicationTimelineEvent extends Model
{
    protected $table = 'application_timeline_events';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'application_id',
        'step_key',
        'status',
        'performed_by_admin_id',
        'comment',
        'metadata'
    ];

    protected function casts(): array
    {
        return [
        'application_id' => 'integer',
        'performed_by_admin_id' => 'integer',
        'metadata' => 'array',
        'created_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(DoctorApplication::class, 'application_id', 'id');
    }

    public function performedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_admin_id', 'id');
    }
}
