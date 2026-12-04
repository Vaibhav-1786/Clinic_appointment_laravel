<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `doctor_note_templates` (original ClinicConnect schema). */
class DoctorNoteTemplate extends Model
{
    protected $table = 'doctor_note_templates';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'clinic_id',
        'title',
        'chief_complaint',
        'examination',
        'assessment',
        'plan',
        'follow_up'
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function consultationNotes(): HasMany
    {
        return $this->hasMany(ConsultationNote::class, 'template_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
