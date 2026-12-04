<?php

namespace App\Models;

use App\Exceptions\ClinicalIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `consultation_note_addenda` (Milestone 6). Append-only. */
class ConsultationNoteAddendum extends Model
{
    protected $table = 'consultation_note_addenda';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    protected $fillable = ['consultation_note_id', 'doctor_id', 'body'];

    protected function casts(): array
    {
        return ['consultation_note_id' => 'integer', 'doctor_id' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ClinicalIntegrityException('Addenda are append-only.'));
        static::deleting(fn () => throw new ClinicalIntegrityException('Addenda are append-only.'));
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(ConsultationNote::class, 'consultation_note_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
