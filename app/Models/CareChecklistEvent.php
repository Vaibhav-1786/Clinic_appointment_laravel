<?php

namespace App\Models;

use App\Exceptions\ClinicalIntegrityException;
use Illuminate\Database\Eloquent\Model;

/** Append-only history of a care-checklist item. Rows can be created, never updated or deleted. */
class CareChecklistEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'care_checklist_events';

    protected $fillable = ['item_id', 'event', 'from_status', 'to_status', 'actor_user_id', 'actor_role', 'note'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new ClinicalIntegrityException('Checklist history is append-only.'));
        static::deleting(fn () => throw new ClinicalIntegrityException('Checklist history is append-only.'));
    }
}
