@extends('layouts.app')
@section('title', __('dashboard.receptionist_title'))
@section('content')
<div class="cc-dash">
<x-dash.hero :title="__('dashboard.welcome', ['name' => $rec?->full_name])" :initial="$rec?->full_name" :role="__('common.role_receptionist')">
    <x-slot:meta>{{ $rec?->receptionist_code }} &middot; {{ $clinic?->name }} ({{ $clinic?->clinic_code }})</x-slot:meta>
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('receptionist.book.create') }}"><i class="bi bi-telephone-plus" aria-hidden="true"></i>{{ __('nav.book_for_patient') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('receptionist.queue') }}"><i class="bi bi-people" aria-hidden="true"></i>{{ __('dashboard.waiting_queue') }}</a>
    </x-slot:actions>
</x-dash.hero>

{{-- Six real counts for this clinic (controller unchanged). --}}
<x-dash.kpis :cols="6">
    <x-ui.stat-card :label="__('dashboard.open_requests')" :value="$openRequests" icon="bi-inbox" tone="warning" :href="route('receptionist.requests.index')" />
    <x-ui.stat-card :label="__('dashboard.today_active')" :value="$today" icon="bi-calendar2-check" :note="__('dashboard.at_this_clinic')" :href="route('receptionist.appointments.index')" />
    <x-ui.stat-card :label="__('dashboard.waiting_now')" :value="$waitingNow" icon="bi-hourglass-split" tone="info" :href="route('receptionist.queue')" />
    <x-ui.stat-card :label="__('dashboard.waitlist_size')" :value="$waitlist" icon="bi-people" :href="route('receptionist.waitlist.index')" />
    <x-ui.stat-card :label="__('dashboard.todays_completed')" :value="$completedToday" icon="bi-check2-circle" tone="success" />
    <x-ui.stat-card :label="__('dashboard.unread_notifications')" :value="$unreadNotifications" icon="bi-bell" tone="info" :href="route('notifications.index')" />
</x-dash.kpis>

<div class="cc-grid cc-grid--main-side">
    <div class="cc-stack">
        <x-dash.card id="h-pending" :title="__('dashboard.pending_list')" :href="route('receptionist.requests.index')" :link-label="__('dashboard.view_all')" :count="$openRequests > 0 ? $openRequests : null" count-tone="warn">
            @if ($pendingList->isEmpty())
                <x-dash.empty icon="bi-inbox" :title="__('dashboard.no_pending')" />
            @else
                <ul class="cc-rows">
                    @foreach ($pendingList as $r)
                        <x-dash.row :title="$r->familyMember?->full_name ?? $r->patient?->full_name">
                            <x-slot:meta><span class="cc-row-meta"><i class="bi bi-calendar-event" aria-hidden="true"></i>{{ $r->requested_date?->translatedFormat('D, d M') }} {{ substr((string) $r->requested_time, 0, 5) }} &middot; {{ $r->doctor?->full_name }}</span></x-slot:meta>
                            <x-status-badge :status="$r->status" />
                            <a class="btn btn-primary btn-sm" href="{{ route('receptionist.requests.index') }}">{{ __('dashboard.review_request') }}</a>
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>

        <x-dash.card id="h-today" :title="__('dashboard.todays_schedule')" :href="route('receptionist.appointments.index')" :link-label="__('dashboard.view_all')">
            @if ($todayList->isEmpty())
                <x-dash.empty icon="bi-calendar2-check" :title="__('dashboard.no_today')" />
            @else
                <x-dash.table :columns="[['label' => __('dashboard.col_time')], ['label' => __('dashboard.col_patient')], ['label' => __('dashboard.col_doctor'), 'class' => 'd-none d-md-table-cell'], ['label' => __('dashboard.col_status')], ['label' => __('dashboard.open_item'), 'sr' => true]]">
                    @foreach ($todayList as $a)
                        <tr>
                            <td><span class="cc-time">{{ substr($a->appointment_time, 0, 5) }}</span></td>
                            <td>{{ $a->patient?->full_name }}</td>
                            <td class="d-none d-md-table-cell">{{ $a->doctor?->full_name }}</td>
                            <td><x-status-badge :status="$a->status" /></td>
                            <td class="text-end"><a class="btn btn-outline-primary btn-sm" href="{{ route('appointments.show', $a) }}">{{ __('dashboard.open_item') }}</a></td>
                        </tr>
                    @endforeach
                </x-dash.table>
            @endif
        </x-dash.card>
    </div>

    <div class="cc-stack">
        <x-dash.card id="h-docs" :title="__('dashboard.todays_doctors')">
            @if ($doctorsToday->isEmpty())
                <x-dash.empty inline :title="__('dashboard.no_doctors_today')" />
            @else
                <ul class="cc-rows">
                    @foreach ($doctorsToday as $d)
                        <x-dash.row :title="$d->doctor?->full_name">
                            <x-slot:meta>@if ($d->doctor?->specialization)<span class="cc-row-meta">{{ $d->doctor->specialization }}</span>@endif</x-slot:meta>
                            <span class="cc-chip cc-chip--brand">{{ __('dashboard.appointments_count', ['count' => $d->total]) }}</span>
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>
        <x-dash.card id="h-hub" :title="__('dashboard.workflow_hub')">
            <x-dash.links :items="[['receptionist.requests.index','dashboard.appointment_requests','bi-inbox'],['receptionist.appointments.index','dashboard.todays_appointments','bi-calendar2-check'],['receptionist.reminders.index','nav.reminders','bi-bell']]" />
        </x-dash.card>
        <x-dash.card id="h-ops" :title="__('dashboard.daily_operations')">
            <x-dash.links :items="[['receptionist.queue','dashboard.waiting_queue','bi-people'],['receptionist.billing.dashboard','dashboard.billing_desk','bi-receipt'],['receptionist.waitlist.index','nav.waitlist','bi-hourglass-split'],['receptionist.sos.index','nav.assistance_requests','bi-life-preserver']]" />
        </x-dash.card>
    </div>
</div>
</div>
@endsection
