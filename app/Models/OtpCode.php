<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `otp_codes` (original ClinicConnect schema). */
class OtpCode extends Model
{
    protected $table = 'otp_codes';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'role',
        'pending_token',
        'otp_hash',
        'extra_claims',
        'response_payload',
        'purpose',
        'attempts',
        'expires_at',
        'consumed_at'
    ];

    protected $hidden = ['pending_token', 'otp_hash'];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'extra_claims' => 'array',
        'response_payload' => 'array',
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
