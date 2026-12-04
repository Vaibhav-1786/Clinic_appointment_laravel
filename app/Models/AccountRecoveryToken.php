<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `account_recovery_tokens` (Milestone 11). Stores only the token hash. */
class AccountRecoveryToken extends Model
{
    protected $table = 'account_recovery_tokens';
    const UPDATED_AT = null;

    protected $fillable = ['user_id', 'purpose', 'token_hash', 'expires_at', 'consumed_at'];
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'expires_at' => 'datetime', 'consumed_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
