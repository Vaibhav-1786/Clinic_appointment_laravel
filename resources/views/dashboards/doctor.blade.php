@extends('layouts.app')
@section('title', __('dashboard.doctor_title'))
@php
    $deskMode = app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor(auth()->user());
    $rawName = (string) $doctor?->full_name;
    $heroTitle = (\Illuminate\Support\Str::startsWith($rawName, 'Dr') ? '' : 'Dr. ').$rawName;
    $heroInitial = trim(preg_replace('/^Dr\.?\s+/i', '', $rawName));
    // Same rule as before: an online visit is joinable only while its status is open.
    $canJoin = fn ($a) => $a->consultation_mode === 'ONLINE' && in_array($a->status, \App\Services\Video\VideoCallService::OPEN_STATUSES, true);
@endphp
@section('content')
<div class="cc-dash">
<x-dash.hero :title="$heroTitle" :initial="$heroInitial" :role="__('common.role_doctor')">
    <x-slot:meta>{{ $doctor?->doctor_code }} &middot; {{ $clinic?->name }} ({{ $clinic?->clinic_code }})</x-slot:meta>
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('doctor.queue') }}"><i class="bi bi-people" aria-hidden="true"></i>{{ __('nav.my_queue') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('doctor.appointments.index') }}"><i class="bi bi-calendar2-check" aria-hidden="true"></i>{{ __('dashboard.view_all_appointments') }}</a>
    </x-slot:actions>
</x-dash.hero>

{{-- Six real counts for this doctor at this clinic (controller unchanged). --}}
<x-dash.kpis :cols="6">
    <x-ui.stat-card :label="__('dashboard.today_active')" :value="$today" icon="bi-calendar2-check" :href="route('doctor.appointments.index')" />
    <x-ui.stat-card :label="__('dashboard.waiting_now')" :value="$waitingNow" icon="bi-hourglass-split" tone="warning" :href="route('doctor.queue')" />
    <x-ui.stat-card :label="__('dashboard.todays_completed')" :value="$completedToday" icon="bi-check2-circle" tone="success" />
    <x-ui.stat-card :label="__('dashboard.online_today')" :value="$onlineToday" icon="bi-camera-video" tone="info" />
    @if ($deskMode)
        <x-ui.stat-card :label="__('dashboard.pending_requests')" :value="$pendingRequests" icon="bi-inbox" tone="warning" :href="route('doctor.desk.requests.index')" />
    @else
        <x-ui.stat-card :label="__('dashboard.pending_requests')" :value="$pendingRequests" icon="bi-inbox" tone="warning" :note="__('dashboard.handled_by_reception')" />
    @endif
    <x-ui.stat-card :label="__('dashboard.unread_notifications')" :value="$unreadNotifications" icon="bi-bell" tone="info" :href="route('notifications.index')" />
</x-dash.kpis>

<div class="cc-grid cc-grid--main-side">
    <div class="cc-stack">
        <x-dash.card id="h-today" :title="__('dashboard.todays_schedule')" :href="route('doctor.appointments.index')" :link-label="__('dashboard.view_all')">
            @if ($todayList->isEmpty())
                <x-dash.empty icon="bi-calendar2-check" :title="__('dashboard.no_today')" />
            @else
                <x-dash.table :columns="[['label' => __('dashboard.col_time')], ['label' => __('dashboard.col_patient')], ['label' => __('dashboard.col_status')], ['label' => __('dashboard.open_item'), 'sr' => true]]">
                    @foreach ($todayList as $a)
                        <tr>
                            <td><span class="cc-time">{{ substr($a->appointment_time, 0, 5) }}</span></td>
                            <td>{{ $a->patient?->full_name }}@if ($a->consultation_mode === 'ONLINE') <i class="bi bi-camera-video text-body-secondary ms-1" aria-hidden="true"></i><span class="visually-hidden">{{ __('dashboard.online_visit') }}</span>@endif</td>
                            <td><x-status-badge :status="$a->status" /></td>
                            <td>
                                <div class="cc-row-actions">
                                    @if ($canJoin($a))
                                        <a class="btn btn-outline-primary btn-sm" href="{{ route('video.room', $a) }}"><i class="bi bi-camera-video" aria-hidden="true"></i><span class="cc-btn-label">{{ __('video.join_link') }}</span></a>
                                    @endif
                                    @can('clinical', $a)
                                        <a class="btn btn-primary btn-sm" href="{{ route('doctor.consultation.show', $a) }}"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i><span class="cc-btn-label">{{ __('dashboard.open_consultation') }}</span></a>
                                    @endcan
                                    <a class="btn btn-outline-primary btn-sm" href="{{ route('appointments.show', $a) }}">{{ __('dashboard.open_item') }}</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-dash.table>
            @endif
        </x-dash.card>

        <x-dash.card id="h-wait" :title="__('dashboard.waiting_patients')" :href="route('doctor.queue')" :link-label="__('nav.my_queue')" :count="$waitingNow > 0 ? $waitingNow : null" count-tone="warn">
            @if ($waitingList->isEmpty())
                <x-dash.empty inline :title="__('dashboard.no_waiting')" />
            @else
                <ul class="cc-rows">
                    @foreach ($waitingList as $w)
                        <x-dash.row :title="$w->patient?->full_name" :href="route('appointments.show', $w)">
                            <x-slot:lead><span class="cc-time">{{ substr($w->appointment_time, 0, 5) }}</span></x-slot:lead>
                            <x-status-badge :status="$w->status" />
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>
    </div>

    <div class="cc-stack">
        <x-dash.card id="h-fee" title="Consultation fee">
            @php($feeError = isset($errors) ? $errors->first('consultation_fee') : null)
            @php($currentFee = \App\Services\Clinics\DoctorFeeService::usable($doctor?->getRawOriginal('consultation_fee')))
            <p class="mb-2">Current fee: <strong data-current-fee>{{ $currentFee !== null ? \App\Support\Money::format($currentFee) : 'Fee not available' }}</strong></p>
            <form method="POST" action="{{ route('doctor.fee.update') }}" data-loading novalidate>
                @csrf @method('PUT')
                <label class="form-label" for="consultation_fee">New fee (₹)</label>
                <div class="input-group{{ $feeError ? ' is-invalid' : '' }}">
                    <span class="input-group-text">₹</span>
                    <input id="consultation_fee" name="consultation_fee" type="text" inputmode="decimal" autocomplete="off" required pattern="\d{1,7}(\.\d{1,2})?" maxlength="10"
                           class="form-control{{ $feeError ? ' is-invalid' : '' }}" value="{{ old('consultation_fee', $currentFee ?? '') }}" aria-describedby="fee-help">
                    <button class="btn btn-primary" type="submit">Save fee</button>
                </div>
                @if ($feeError)<div class="invalid-feedback d-block" role="alert">{{ $feeError }}</div>@endif
                <div id="fee-help" class="form-text">0 to 1,000,000, up to two decimals. Applies to every clinic you work at. Patients see it when choosing a doctor, and the receptionist's next consultation-fee suggestion uses it. Invoices that already exist are never changed.</div>
            </form>
        </x-dash.card>
        <x-dash.card id="h-quick" :title="__('dashboard.quick_actions')">
            <div class="cc-link-list">
                <x-ui.tile route="doctor.appointments.index" :label="__('dashboard.my_appointments')" icon="bi-calendar2-week" />
                <x-ui.tile route="doctor.schedule.show" :label="__('dashboard.my_schedule')" icon="bi-calendar-event" />
                <x-ui.tile route="doctor.queue" :label="__('nav.my_queue')" icon="bi-people" />
                <x-ui.tile route="doctor.reminders.index" :label="__('nav.reminders')" icon="bi-bell" />
                <x-ui.tile route="doctor.qr.show" :label="__('nav.qr_profile')" icon="bi-qr-code" />
                <x-ui.tile route="doctor.verification.show" :label="__('nav.verification')" icon="bi-patch-check" />
                @if (! $deskMode)
                    <x-ui.tile route="doctor.receptionists.index" :label="__('dashboard.assign_receptionists')" icon="bi-person-gear" />
                @endif
                <x-ui.tile route="doctor.settings.show" :label="__('nav.settings')" icon="bi-gear" />
            </div>
        </x-dash.card>
        @if ($deskMode)
            <x-dash.card id="h-desk" :title="__('nav.front_desk')">
                <x-dash.links :items="[['doctor.desk.requests.index','nav.requests','bi-inbox'],['doctor.desk.book.create','nav.book_for_patient','bi-telephone-plus'],['doctor.desk.queue','nav.queue','bi-people'],['doctor.desk.waitlist.index','nav.waitlist','bi-hourglass-split'],['doctor.desk.billing.dashboard','nav.billing','bi-receipt'],['doctor.desk.sos.index','nav.sos','bi-exclamation-octagon'],['doctor.desk.holidays.index','nav.holidays','bi-calendar-x']]" />
            </x-dash.card>
        @endif
        <x-dash.card id="h-tools" :title="__('dashboard.care_tools')">
            <x-dash.links :items="[['doctor.second-opinions.index','nav.second_opinions','bi-heart-pulse'],['doctor.cross-clinic.index','nav.shared_history','bi-folder2-open'],['doctor.voice.index','nav.voice_messages','bi-mic'],['doctor.billing.index','nav.billing','bi-receipt']]" />
        </x-dash.card>
    </div>
</div>
</div>
@endsection
