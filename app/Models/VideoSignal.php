<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `video_signals` (original ClinicConnect schema). */
class VideoSignal extends Model
{
    protected $table = 'video_signals';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'session_id',
        'sender_role',
        'signal_type',
        'payload'
    ];

    protected function casts(): array
    {
        return [
        'session_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(VideoSession::class, 'session_id', 'id');
    }
}
