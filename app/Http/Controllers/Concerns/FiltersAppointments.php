<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\Appointments\AppointmentFilterRequest;
use Illuminate\Database\Eloquent\Builder;

trait FiltersAppointments
{
    /**
     * @param  bool  $searchPatient  staff search patient name/code/booking code; patients search the doctor's name
     * @param  string  $dateColumn   appointment_date | requested_date
     */
    protected function filterQuery(Builder $q, AppointmentFilterRequest $request, bool $searchPatient, string $dateColumn = 'appointment_date', ?string $defaultSort = null): Builder
    {
        $f = $request->validated();
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['from'])) {
            $q->whereDate($dateColumn, '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $q->whereDate($dateColumn, '<=', $f['to']);
        }
        if (! empty($f['doctor_id'])) {
            $q->where('doctor_id', (int) $f['doctor_id']);
        }
        if (! empty($f['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%';
            if ($searchPatient) {
                $q->where(function ($w) use ($term, $dateColumn) {
                    $w->whereHas('patient', fn ($p) => $p->where('full_name', 'like', $term)->orWhere('patient_code', 'like', $term));
                    if ($dateColumn === 'appointment_date') {
                        $w->orWhere('booking_code', 'like', $term);
                    }
                });
            } else {
                $q->whereHas('doctor', fn ($d) => $d->where('full_name', 'like', $term));
            }
        }
        $dir = ($f['sort'] ?? $defaultSort ?? 'date_desc') === 'date_asc' ? 'asc' : 'desc';

        return $q->orderBy($dateColumn, $dir)->orderBy($dateColumn === 'appointment_date' ? 'appointment_time' : 'requested_time', $dir);
    }
}
