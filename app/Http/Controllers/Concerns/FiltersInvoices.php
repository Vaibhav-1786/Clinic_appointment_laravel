<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait FiltersInvoices
{
    /** Validates and applies the shared invoice search/filter form (GET). */
    protected function filterInvoices(Builder $q, Request $request): Builder
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(array_keys(self::STATUS_LABELS))],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'outstanding' => ['nullable', 'boolean'], 'review' => ['nullable', 'boolean'],
        ]);
        $term = isset($f['q']) ? trim($f['q']) : '';
        $q->when($term !== '', function ($q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('invoice_number', 'like', $like)
                ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', $like)->orWhere('patient_code', 'like', $like))
                ->orWhereHas('appointment', fn ($a) => $a->where('booking_code', 'like', $like)));
        })
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when(! empty($f['outstanding']), fn ($q) => $q->whereIn('status', [Invoice::ISSUED, Invoice::PARTIALLY_PAID])->where('balance_due', '>', 0))
            ->when(! empty($f['review']), fn ($q) => $q->where('needs_review', true));

        return $q->orderByDesc('id');
    }
}
