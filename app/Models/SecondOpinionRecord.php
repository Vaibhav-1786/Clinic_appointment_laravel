<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `second_opinion_records`: the exact records the patient chose to share for one request. */
class SecondOpinionRecord extends Model
{
    protected $table = 'second_opinion_records';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = ['request_id', 'record_type', 'record_id'];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'record_id' => 'integer'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(SecondOpinionRequest::class, 'request_id', 'id');
    }
}
