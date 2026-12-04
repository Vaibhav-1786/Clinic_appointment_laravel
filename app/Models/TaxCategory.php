<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Configurable tax category. No rates are shipped; only EXEMPT exists by default. Verify applicability/rates before production use. */
class TaxCategory extends Model
{
    protected $table = 'tax_categories';
    protected $fillable = ['code', 'name', 'rate_percent', 'is_exempt', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['rate_percent' => 'decimal:2', 'is_exempt' => 'boolean', 'is_active' => 'boolean'];
    }
}
