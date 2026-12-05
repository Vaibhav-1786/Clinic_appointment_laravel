@extends('layouts.app')
@section('title', __('dashboard.admin_title'))
@section('content')
<div class="cc-dash">
<x-dash.hero :title="__('dashboard.welcome_back', ['name' => $adminName])" :initial="$adminName" :role="__('common.role_admin')">
    <x-slot:meta>{{ __('dashboard.admin_title') }}</x-slot:meta>
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('admin.doctors.create') }}"><i class="bi bi-person-plus" aria-hidden="true"></i>{{ __('nav.add_doctor') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('admin.applications.index') }}"><i class="bi bi-card-checklist" aria-hidden="true"></i>{{ __('dashboard.review_applications') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('admin.billing.overview') }}"><i class="bi bi-receipt" aria-hidden="true"></i>{{ __('dashboard.billing_overview') }}</a>
    </x-slot:actions>
</x-dash.hero>

<x-dash.kpis>
    @foreach ([['patient', 'bi-people'], ['doctor', 'bi-heart-pulse'], ['receptionist', 'bi-person-badge'], ['admin', 'bi-shield-check']] as [$r, $icon])
        <x-ui.stat-card :label="__('common.role_'.$r).' '.__('dashboard.role_accounts')" :value="$usersByRole[$r] ?? 0" :icon="$icon" />
    @endforeach
    <x-ui.stat-card :label="__('dashboard.approved_clinics')" :value="$clinics" icon="bi-hospital" tone="success" :href="route('admin.clinics.index')" />
    <x-ui.stat-card :label="__('dashboard.pending_applications')" :value="$pendingApplications" icon="bi-file-earmark-medical" tone="warning" :href="route('admin.applications.index')" />
    <x-ui.stat-card :label="__('dashboard.appointments_today')" :value="$appointmentsToday" icon="bi-calendar2-check" tone="info" />
    <x-ui.stat-card :label="__('dashboard.open_alerts')" :value="$openAlerts" icon="bi-bell" tone="danger" :href="route('admin.alerts.index')" />
</x-dash.kpis>

<div class="cc-grid cc-grid--main-side">
    <section class="cc-card" aria-labelledby="h-overview">
        <div class="cc-card-head">
            <h2 id="h-overview">{{ __('dashboard.overview') }}</h2>
            <form method="GET" action="{{ route('admin.dashboard') }}" class="cc-range">
                <label for="range" class="visually-hidden">{{ __('dashboard.range_label') }}</label>
                <select id="range" name="range" class="form-select form-select-sm" data-autosubmit>
                    @foreach (['week', 'month', 'year'] as $r)<option value="{{ $r }}" @selected($range === $r)>{{ __('dashboard.range_'.$r) }}</option>@endforeach
                </select>
                <noscript><button class="btn btn-sm btn-outline-primary" type="submit">{{ __('dashboard.range_label') }}</button></noscript>
            </form>
        </div>
        @if ($overview['total'] === 0)
            <x-dash.empty icon="bi-bar-chart-line" :title="__('dashboard.no_data')">{{ __('dashboard.no_data_hint') }}</x-dash.empty>
        @else
            <figure class="cc-bars" role="group" aria-label="{{ __('dashboard.overview_caption') }}">
                <div class="cc-bars-plot" style="--n: {{ count($overview['buckets']) }}">
                    @foreach ($overview['buckets'] as $b)
                        <div class="cc-bar" title="{{ $b['label'] }}: {{ $b['count'] }}"><span class="cc-bar-val">{{ $b['count'] ?: '' }}</span><span class="cc-bar-fill{{ $b['count'] ? '' : ' is-zero' }}" style="height: {{ round($b['count'] / $overview['max'] * 100) }}%; --i: {{ $loop->index }}"></span><span class="cc-bar-lab">{{ $b['label'] }}</span></div>
                    @endforeach
                </div>
                <figcaption>{{ __('dashboard.overview_caption') }} &middot; {{ __('dashboard.overview_total', ['count' => $overview['total']]) }}</figcaption>
            </figure>
            {{-- Text alternative to the bar chart: the same real counts, readable by screen readers and keyboard users. --}}
            <details class="cc-chart-data">
                <summary>{{ __('dashboard.chart_as_table') }}</summary>
                <x-dash.table :columns="[['label' => __('dashboard.col_period')], ['label' => __('dashboard.col_appointments')]]">
                    @foreach ($overview['buckets'] as $b)
                        <tr><td>{{ $b['label'] }}</td><td>{{ $b['count'] }}</td></tr>
                    @endforeach
                </x-dash.table>
            </details>
        @endif
    </section>

    <div class="cc-stack">
        <x-dash.card id="h-alerts" :title="__('dashboard.recent_alerts')" :href="route('admin.alerts.index')" :link-label="__('dashboard.view_all')" :count="$openAlerts > 0 ? $openAlerts : null" count-tone="warn">
            @if ($recentAlerts->isEmpty())
                <x-dash.empty inline :title="__('dashboard.no_open_alerts')" />
            @else
                <ul class="cc-rows">
                    @foreach ($recentAlerts as $al)
                        <x-dash.row :title="$al->title" :href="route('admin.alerts.index')">
                            <x-slot:meta>@if ($al->created_at)<span class="cc-row-meta"><i class="bi bi-clock" aria-hidden="true"></i>{{ $al->created_at->translatedFormat('d M Y') }}</span>@endif</x-slot:meta>
                            <x-status-badge :status="$al->severity" />
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>

        <x-dash.card id="h-apps" :title="__('dashboard.recent_applications')" :href="route('admin.applications.index')" :link-label="__('dashboard.view_all')">
            @if ($recentApplications->isEmpty())
                <x-dash.empty inline :title="__('dashboard.no_applications')" />
            @else
                <ul class="cc-rows">
                    @foreach ($recentApplications as $app)
                        <x-dash.row :title="$app->full_name" :href="route('admin.applications.show', $app)">
                            <x-slot:meta><span class="cc-row-meta"><i class="bi bi-hospital" aria-hidden="true"></i>{{ $app->clinic_name }}@if ($app->created_at) &middot; {{ __('dashboard.submitted_on', ['date' => $app->created_at->translatedFormat('d M Y')]) }}@endif</span></x-slot:meta>
                            <x-status-badge :status="$app->status" />
                        </x-dash.row>
                    @endforeach
                </ul>
            @endif
        </x-dash.card>

        <x-dash.card id="h-people" :title="__('dashboard.manage_people')">
            <x-dash.links :items="[['admin.staff.index','nav.staff','bi-people'],['admin.doctors.create','nav.add_doctor','bi-person-plus'],['admin.applications.index','nav.applications','bi-card-checklist'],['admin.clinics.index','nav.clinics','bi-hospital']]" />
        </x-dash.card>
    </div>
</div>

<div class="cc-grid cc-grid--thirds">
    <x-dash.card id="h-ops" :title="__('dashboard.manage_operations')">
            <x-dash.links :items="[['admin.doctors.index','nav.doctor_verification','bi-patch-check'],['admin.documents.index','nav.documents','bi-file-earmark-text'],['admin.medicines.index','nav.medicine_catalogue','bi-capsule']]" />
        </x-dash.card>
    <x-dash.card id="h-insights" :title="__('dashboard.manage_insights')">
            <x-dash.links :items="[['admin.analytics.index','nav.analytics','bi-graph-up']]" />
        </x-dash.card>
    <x-dash.card id="h-system" :title="__('dashboard.manage_system')">
            <x-dash.links :items="[['admin.billing.overview','nav.billing_overview','bi-wallet2'],['admin.alerts.index','nav.alerts','bi-bell'],['admin.audit.index','nav.audit_log','bi-journal-text'],['account.security','nav.account_security','bi-gear']]" />
        </x-dash.card>
</div>
</div>
@endsection
