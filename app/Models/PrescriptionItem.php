<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `prescription_items` (original ClinicConnect schema). */
class PrescriptionItem extends Model
{
    protected $table = 'prescription_items';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'prescription_id',
        'medicine_id',
        'medicine_name',
        'dosage',
        'frequency',
        'duration',
        'before_after_food',
        'quantity',
        'instructions',
        'start_date',
        'end_date',
        'reminder_times'
    ];

    protected function casts(): array
    {
        return [
        'prescription_id' => 'integer',
        'medicine_id' => 'integer',
        'quantity' => 'integer',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        ];
    }

    /** Items may only change while the parent prescription is a draft (checked against the database, not the in-memory copy). */
    protected static function booted(): void
    {
        $guard = function (self $i) {
            $status = \Illuminate\Support\Facades\DB::table('prescriptions')->where('id', $i->prescription_id)->value('status');
            if ($status !== null && $status !== Prescription::STATUS_DRAFT) {
                throw new \App\Exceptions\ClinicalIntegrityException('Items of a finalized prescription cannot be changed.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id', 'id');
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id', 'id');
    }
}
