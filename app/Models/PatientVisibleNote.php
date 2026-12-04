<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Doctor-approved, patient-facing note. A SEPARATE record from ConsultationNote (internal): the working copy is title/body,
 * and the ONLY text a patient may read is published_title/published_body while status = published.
 */
class PatientVisibleNote extends Model
{
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const WITHDRAWN = 'withdrawn';

    protected $table = 'patient_visible_notes';

    protected $fillable = ['title', 'body'];     // everything else is set explicitly by the service

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'withdrawn_at' => 'datetime', 'published_version' => 'integer'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PatientVisibleNoteEvent::class, 'note_id')->orderBy('id');
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->status === self::PUBLISHED && ($this->title !== $this->published_title || $this->body !== $this->published_body);
    }
}
