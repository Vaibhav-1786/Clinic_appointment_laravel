@extends('layouts.app')
@section('title', __('dashboard.patient_title'))
@section('content')
@php
    // Open (joinable) online visits keep their "Join video consultation" button, exactly as before.
    $canJoin = fn ($a) => $a->consultation_mode === 'ONLINE' && in_array($a->status, \App\Services\Video\VideoCallService::OPEN_STATUSES, true);
    $next = $nextAppointments->first();      // soonest active visit (the controller already orders and scopes these to this patient)
    $later = $nextAppointments->slice(1);
@endphp
<div class="cc-dash">
<x-dash.hero :title="__('dashboard.hello', ['name' => $patient?->full_name])" :initial="$patient?->full_name" :role="__('common.role_patient')">
    <x-slot:meta>{{ __('dashboard.patient_id') }} <strong>{{ $patient?->patient_code }}</strong></x-slot:meta>
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('patient.appointments.create') }}"><i class="bi bi-calendar-plus" aria-hidden="true"></i>{{ __('dashboard.book_now') }}</a>
    </x-slot:actions>
</x-dash.hero>

{{-- Three real counts. Destinations without a number (token, records) are action tiles, not KPI cards. --}}
<x-dash.kpis :cols="3">
    <x-ui.stat-card :label="__('dashboard.upcoming')" :value="$upcoming" icon="bi-calendar2-week" :href="route('patient.appointments.index')" />
    <x-ui.stat-card :label="__('dashboard.pending_requests')" :value="$pendingRequests" icon="bi-hourglass-split" tone="warning" :href="route('patient.appointments.index', ['tab' => 'requests'])" />
    <x-ui.stat-card :label="__('dashboard.unread_notifications')" :value="$unreadNotifications" icon="bi-bell" tone="info" :href="route('notifications.index')" />
</x-dash.kpis>

<div class="cc-action-row">
    <x-dash.action :href="route('patient.queue')" icon="bi-qr-code-scan" :label="__('nav.my_token')" />
    <x-dash.action :href="route('patient.records.index')" icon="bi-heart-pulse" :label="__('nav.health_records')" />
</div>

<div class="cc-grid cc-grid--main-side">
    <div class="cc-stack">
        <x-dash.card id="h-upcoming" :title="__('dashboard.next_visits')" :href="route('patient.appointments.index')" :link-label="__('dashboard.view_all')">
            @if (! $next)
                <x-dash.empty icon="bi-calendar2-plus" :title="__('dashboard.no_upcoming')"><a class="btn btn-primary btn-sm cc-empty-cta" href="{{ route('patient.appointments.create') }}"><i class="bi bi-calendar-plus" aria-hidden="true"></i>{{ __('dashboard.book_appt') }}</a></x-dash.empty>
            @else
                <div class="cc-next">
                    <div class="cc-next-date" aria-hidden="true">
                        <span class="cc-next-dow">{{ $next->appointment_date->translatedFormat('D') }}</span>
                        <span class="cc-next-day">{{ $next->appointment_date->format('j') }}</span>
                        <span class="cc-next-mon">{{ $next->appointment_date->translatedFormat('M') }}</span>
                    </div>
                    <div class="cc-next-main">
                        <p class="cc-next-eyebrow">{{ __('dashboard.next_appointment') }}</p>
                        <p class="cc-next-when"><a href="{{ route('appointments.show', $next) }}">{{ $next->appointment_date->translatedFormat('l, d M Y') }}</a> <span class="cc-time">{{ substr($next->appointment_time, 0, 5) }}</span></p>
                        <ul class="cc-next-facts">
                            @if ($next->doctor?->full_name)<li><i class="bi bi-person" aria-hidden="true"></i>{{ $next->doctor->full_name }}</li>@endif
                            @if ($next->clinic?->name)<li><i class="bi bi-building" aria-hidden="true"></i>{{ $next->clinic->name }}</li>@endif
                            <li>@if ($next->consultation_mode === 'ONLINE')<i class="bi bi-camera-video" aria-hidden="true"></i>{{ __('dashboard.online_visit') }}@else<i class="bi bi-person-walking" aria-hidden="true"></i>{{ __('dashboard.in_person_visit') }}@endif</li>
                        </ul>
                    </div>
                    <div class="cc-next-side">
                        <x-status-badge :status="$next->status" />
                        <div class="cc-next-actions">
                            @if ($canJoin($next))
                                <a class="btn btn-primary btn-sm" href="{{ route('video.room', $next) }}"><i class="bi bi-camera-video" aria-hidden="true"></i><span class="cc-btn-label">{{ __('video.join_link') }}</span></a>
                            @endif
                            <a class="btn {{ $canJoin($next) ? 'btn-outline-primary' : 'btn-primary' }} btn-sm" href="{{ route('appointments.show', $next) }}">{{ __('dashboard.view_details') }}</a>
                        </div>
                    </div>
                </div>

                @if ($later->isNotEmpty())
                    <h3 class="cc-subhead">{{ __('dashboard.also_coming_up') }}</h3>
                    <x-dash.table :columns="[['label' => __('dashboard.col_when')], ['label' => __('dashboard.col_doctor')], ['label' => __('dashboard.col_clinic'), 'class' => 'd-none d-md-table-cell'], ['label' => __('dashboard.col_status')], ['label' => __('dashboard.open_item'), 'sr' => true]]">
                        @foreach ($later as $a)
                            <tr>
                                <td><a href="{{ route('appointments.show', $a) }}">{{ $a->appointment_date->translatedFormat('D, d M') }}</a> <span class="cc-time">{{ substr($a->appointment_time, 0, 5) }}</span></td>
                                <td>{{ $a->doctor?->full_name }}</td>
                                <td class="d-none d-md-table-cell">{{ $a->clinic?->name }}</td>
                                <td><x-status-badge :status="$a->status" /></td>
                                <td class="text-end">
                                    @if ($canJoin($a))
                                        <a class="btn btn-outline-primary btn-sm" href="{{ route('video.room', $a) }}"><i class="bi bi-camera-video" aria-hidden="true"></i><span class="cc-btn-label">{{ __('video.join_link') }}</span></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </x-dash.table>
                @endif
            @endif
        </x-dash.card>

        <div class="cc-grid cc-grid--halves cc-grid--even">
            <x-dash.card id="h-rx" :title="__('dashboard.recent_prescriptions')" :href="route('patient.records.index')" :link-label="__('dashboard.view_all')">
                @if ($recentPrescriptions->isEmpty())
                    <x-dash.empty inline :title="__('dashboard.no_prescriptions')" />
                @else
                    <ul class="cc-rows">
                        @foreach ($recentPrescriptions as $rx)
                            <x-dash.row :title="$rx->prescription_date?->translatedFormat('d M Y')" :href="route('prescriptions.show', $rx)">
                                <x-slot:meta><span class="cc-row-meta"><i class="bi bi-person" aria-hidden="true"></i>{{ $rx->doctor?->full_name }}</span></x-slot:meta>
                                @if ($rx->status === 'cancelled')<x-status-badge status="CANCELLED" />@endif
                            </x-dash.row>
                        @endforeach
                    </ul>
                @endif
            </x-dash.card>

            <x-dash.card id="h-visits" :title="__('dashboard.recent_visits')" :href="route('patient.appointments.index')" :link-label="__('dashboard.view_all')">
                @if ($recentVisits->isEmpty())
                    <x-dash.empty inline :title="__('dashboard.no_visits')" />
                @else
                    <ul class="cc-rows">
                        @foreach ($recentVisits as $v)
                            <x-dash.row :title="$v->appointment_date->translatedFormat('d M Y')" :href="route('appointments.show', $v)">
                                <x-slot:meta><span class="cc-row-meta"><i class="bi bi-person" aria-hidden="true"></i>{{ $v->doctor?->full_name }}</span></x-slot:meta>
                                <x-status-badge :status="$v->status" />
                            </x-dash.row>
                        @endforeach
                    </ul>
                @endif
            </x-dash.card>
        </div>

        <x-dash.card id="h-clinics" :title="__('dashboard.clinics_near_you')" :href="route('clinics.index')" :link-label="__('nav.find_clinics')">
            @if (! ($hasCity ?? true))
                <x-dash.empty inline title="Tell us your city to see clinics and hospitals near you."><a class="btn btn-outline-primary btn-sm" href="{{ route('patient.profile.edit') }}">Complete your location</a></x-dash.empty>
            @elseif ($nearby->isEmpty())
                <x-dash.empty inline :title="__('dashboard.no_clinics_yet')"><a href="{{ route('clinics.index') }}">{{ __('nav.find_clinics') }}</a></x-dash.empty>
            @else
                <ul class="cc-rows">
                    @foreach ($nearby as $c)
                        @php
                            // Location line: area, city, state when known; otherwise fall back to the street address; otherwise show nothing.
                            $place = collect([$c->area_label, $c->city?->name, $c->state?->name])->filter()->implode(', ');
                            $addr = filled($c->address) ? \Illuminate\Support\Str::limit($c->address, 80) : null;
                        @endphp
                        <x-dash.row :title="$c->name" :href="route('clinics.show', $c->id)">
                            <x-slot:meta>
                                @if ($place)<span class="cc-row-meta"><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $place }}</span>@endif
                                @if ($addr)<span class="cc-row-meta{{ $place ? ' d-none d-md-flex' : '' }}"><i class="bi {{ $place ? 'bi-signpost-2' : 'bi-geo-alt' }}" aria-hidden="true"></i>{{ $addr }}</span>@endif
                                @foreach ($c->publicDoctors->take(2) as $d)<span class="cc-row-meta"><i class="bi bi-currency-rupee" aria-hidden="true"></i>Dr. {{ $d->full_name }}: {{ \App\Services\Clinics\DoctorFeeService::label($d->consultation_fee) }} at {{ $c->name }}</span>@endforeach
                            </x-slot:meta>
                            <span class="cc-row-meta"><i class="bi bi-person" aria-hidden="true"></i>{{ __('clinics.doctors_count', ['count' => $c->publicDoctors->count()]) }}</span>
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('clinics.show', $c->id) }}">{{ __('dashboard.view_details') }}</a>
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>
    </div>

    <div class="cc-stack">
        <x-dash.card id="h-info" class="cc-no-motion" :title="__('dashboard.patient_info')" :href="route('patient.profile.show')" :link-label="__('dashboard.view_profile')">
            <dl class="cc-dl">
                <div><dt>{{ __('dashboard.patient_id') }}</dt><dd>{{ $patient?->patient_code }}</dd></div>
                <div><dt>{{ __('dashboard.blood_group') }}</dt><dd>{{ $patient?->blood_group ?: __('dashboard.not_recorded') }}</dd></div>
                <div><dt>{{ __('dashboard.allergies') }}</dt><dd>{{ $patient?->allergies ? \Illuminate\Support\Str::limit($patient->allergies, 80) : __('dashboard.not_recorded') }}</dd></div>
            </dl>
        </x-dash.card>

        <x-dash.card id="h-tools" :title="__('dashboard.care_tools')">
            <x-dash.links :items="[['patient.timeline','nav.health_timeline','bi-calendar2-check'],['patient.consents.index','nav.consent_vault','bi-shield-plus'],['patient.second-opinions.index','nav.second_opinion','bi-chat-dots'],['patient.voice.index','nav.voice_messages','bi-mic'],['patient.insurance-docs.index','nav.insurance_documents','bi-folder2'],['patient.sos.index','nav.sos','bi-life-preserver']]" />
        </x-dash.card>

        <x-dash.card id="h-important" class="cc-card--note" :title="__('dashboard.important_info')">
            <p class="mb-0 small">{{ __('dashboard.important_text') }}</p>
        </x-dash.card>
    </div>
</div>
</div>
@endsection
