<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `admin_comments` (original ClinicConnect schema). */
class AdminComment extends Model
{
    protected $table = 'admin_comments';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'entity_type',
        'entity_id',
        'author_admin_id',
        'comment',
        'is_edited',
        'edited_at',
        'is_deleted',
        'deleted_at'
    ];

    protected function casts(): array
    {
        return [
        'entity_id' => 'integer',
        'author_admin_id' => 'integer',
        'is_edited' => 'boolean',
        'edited_at' => 'datetime',
        'is_deleted' => 'boolean',
        'deleted_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function authorAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_admin_id', 'id');
    }
}
