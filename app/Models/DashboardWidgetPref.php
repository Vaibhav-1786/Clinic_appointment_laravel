<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `dashboard_widget_prefs` (original ClinicConnect schema). */
class DashboardWidgetPref extends Model
{
    protected $table = 'dashboard_widget_prefs';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'widget_key',
        'visible',
        'sort_order',
        'layout'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'visible' => 'boolean',
        'sort_order' => 'integer',
        'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
