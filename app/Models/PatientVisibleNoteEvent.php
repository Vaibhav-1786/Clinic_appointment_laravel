<?php

namespace App\Models;

use App\Exceptions\ClinicalIntegrityException;
use Illuminate\Database\Eloquent\Model;

/** Append-only publication / modification history of a patient-visible note (stores hashes and ids, never the text). */
class PatientVisibleNoteEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'patient_visible_note_events';

    protected $fillable = ['note_id', 'event', 'version', 'actor_user_id', 'actor_role', 'content_hash', 'detail'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new ClinicalIntegrityException('Note history is append-only.'));
        static::deleting(fn () => throw new ClinicalIntegrityException('Note history is append-only.'));
    }
}
