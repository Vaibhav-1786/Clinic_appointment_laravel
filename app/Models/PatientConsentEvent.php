<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Table `patient_consent_events`: append-only audit history. Updates and deletes are refused here AND by database triggers. */
class PatientConsentEvent extends Model
{
    protected $table = 'patient_consent_events';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    protected $fillable = ['consent_id', 'patient_id', 'event', 'actor_user_id', 'actor_role', 'detail'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consent history is immutable.'));
        static::deleting(fn () => throw new LogicException('Consent history is immutable.'));
    }

    protected function casts(): array
    {
        return ['consent_id' => 'integer', 'patient_id' => 'integer', 'actor_user_id' => 'integer', 'created_at' => 'datetime'];
    }

    public function consent(): BelongsTo
    {
        return $this->belongsTo(PatientConsent::class, 'consent_id', 'id');
    }
}
