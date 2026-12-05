@if ($vitals->isEmpty())
    <p class="text-body-secondary mb-0">No readings yet.</p>
@else
<div class="table-responsive" tabindex="0" role="region" aria-label="Vital sign readings (scrollable table)"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Vital sign readings, newest first</caption>
    <thead><tr><th scope="col">When</th><th scope="col">BP</th><th scope="col">Pulse</th><th scope="col">Temp °F</th><th scope="col">SpO₂</th><th scope="col">RR</th><th scope="col">Wt kg</th><th scope="col">BMI</th><th scope="col">Sugar</th><th scope="col">By</th></tr></thead>
    <tbody>@foreach ($vitals as $v)
        @php($flags = collect(\App\Services\Clinical\VitalsService::flags($v))->keyBy('field'))
        <tr>
            <td class="text-nowrap">{{ $v->recorded_at?->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}</td>
            <td class="text-nowrap">{{ $v->systolic !== null ? $v->systolic.'/'.$v->diastolic : ($v->blood_pressure ?: '—') }}
                @foreach (['systolic', 'diastolic'] as $k)@if ($flags->has($k))<span class="badge text-bg-warning" title="{{ $flags[$k]['label'] }} {{ $flags[$k]['level'] }}">{{ $flags[$k]['level'] === 'high' ? '↑' : '↓' }}<span class="visually-hidden">{{ $flags[$k]['label'] }} {{ $flags[$k]['level'] }}</span></span>@endif @endforeach</td>
            @foreach ([['pulse', $v->pulse], ['temperature_f', $v->temperature_f], ['spo2', $v->spo2], ['respiratory_rate', $v->respiratory_rate]] as [$k, $val])
                <td>{{ $val ?? '—' }} @if ($flags->has($k))<span class="badge text-bg-warning" title="{{ $flags[$k]['label'] }} {{ $flags[$k]['level'] }}">{{ $flags[$k]['level'] === 'high' ? '↑' : '↓' }}<span class="visually-hidden">{{ $flags[$k]['label'] }} {{ $flags[$k]['level'] }}</span></span>@endif</td>
            @endforeach
            <td>{{ $v->weight_kg ?? '—' }}</td><td>{{ \App\Services\Clinical\VitalsService::bmi($v) ?? '—' }}</td><td>{{ $v->blood_sugar ?? '—' }}</td>
            <td class="small">{{ $v->recorded_by_role ? ucfirst($v->recorded_by_role) : '—' }}@if ($v->recorded_by_role === 'patient') <span class="text-body-secondary">(self-reported)</span>@endif</td>
        </tr>
        @if ($v->notes)<tr><td></td><td colspan="9" class="small text-body-secondary">{{ $v->notes }}</td></tr>@endif
    @endforeach</tbody></table></div>
<p class="small text-body-secondary mt-2 mb-0">↑/↓ marks values outside general adult reference ranges. It is informational, not a diagnosis.</p>
@endif
