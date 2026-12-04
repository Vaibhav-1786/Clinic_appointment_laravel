<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Validation\Rule;

/** Query-string filters for the list pages. Every sortable/filterable value is allow-listed. */
class AppointmentFilterRequest extends BaseAppointmentRequest
{
    public const STATUSES = ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED', 'CANCELLED', 'NO_SHOW'];
    public const REQUEST_STATUSES = ['PENDING', 'UNDER_REVIEW', 'APPROVED', 'REJECTED', 'RESCHEDULED', 'CANCELLED'];

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(array_merge(self::STATUSES, self::REQUEST_STATUSES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'doctor_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date_asc', 'date_desc'])],
            'tab' => ['nullable', Rule::in(['appointments', 'requests'])],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['to.after_or_equal' => 'The "to" date must not be before the "from" date.'];
    }
}
