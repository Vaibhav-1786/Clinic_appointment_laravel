<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `opd_queue_history` (Milestone 8): append-only queue audit trail. Written only by OpdQueueService. */
class OpdQueueHistory extends Model
{
    protected $table = 'opd_queue_history';
    public $timestamps = false;
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'queue_id' => 'integer', 'actor_user_id' => 'integer'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(OpdQueueEntry::class, 'queue_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
