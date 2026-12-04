<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `notification_preferences` (original ClinicConnect schema). */
class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'category',
        'enabled'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
