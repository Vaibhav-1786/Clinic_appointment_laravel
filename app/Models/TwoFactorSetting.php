<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `two_factor_settings` (original ClinicConnect schema). */
class TwoFactorSetting extends Model
{
    protected $table = 'two_factor_settings';
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'enabled'
    ];

    protected function casts(): array
    {
        return [
        'enabled' => 'boolean',
        'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
