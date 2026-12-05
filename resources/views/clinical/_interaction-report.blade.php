{{-- @var \App\Services\Clinical\Interactions\InteractionReport|array $report (array = stored snapshot) --}}
@php
    $r = is_array($report) ? $report : $report->toArray();
    $sev = ['severe' => 'danger', 'moderate' => 'warning', 'mild' => 'info'];
@endphp
<section class="card border-{{ $r['status'] === 'unavailable' ? 'danger' : ($r['interactions'] || $r['allergy_alerts'] ? 'warning' : 'secondary') }}" aria-labelledby="ixh{{ $idSuffix ?? '' }}">
    <div class="card-body">
        <h3 class="h6 mb-2" id="ixh{{ $idSuffix ?? '' }}"><i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>Interaction &amp; allergy check</h3>
        @if (($r['provider'] ?? '') !== 'unconfigured')
        <div class="alert alert-warning py-2 mb-2 small" role="note" data-testid="ix-demo-notice"><strong>Demonstration data only.</strong> The interaction reference is a small, unlicensed demonstration set, not a clinical drug database. It is not production-grade medication safety; always verify with an authoritative source.</div>
        @endif
        <p class="small text-body-secondary mb-2" data-testid="ix-allergy-limits"><strong>Allergy screening limits:</strong> it only compares the patient's recorded free-text allergies with the drug name, generic name and catalogue allergen tags. It does not know drug classes unless tagged, and cannot detect allergies that were not recorded. No alert does not mean no allergy risk.</p>
        @if (($r['provider'] ?? '') === 'unconfigured')
            <div class="alert alert-danger py-2 mb-2" role="alert" data-testid="ix-blocked-notice"><strong>Drug-interaction checking is not available.</strong> This feature is Blocked / Awaiting Licensed Provider. Check interactions with an authoritative source yourself before prescribing.</div>
        @endif
        @if ($r['status'] === 'unavailable')
            <div class="alert alert-danger py-2 mb-2" role="alert"><strong>Check unavailable.</strong> {{ $r['error'] }} You can still issue this prescription, but only after you confirm you reviewed it yourself.</div>
        @elseif ($r['status'] === 'clear')
            <div class="alert alert-secondary py-2 mb-2">No interactions found <strong>in the limited reference data</strong>. This does not mean the combination is safe.</div>
        @endif
        @foreach ($r['interactions'] as $i)
            <div class="alert alert-{{ $sev[$i['severity']] ?? 'secondary' }} py-2 mb-2" role="alert">
                <span class="badge text-bg-{{ $sev[$i['severity']] ?? 'secondary' }} me-1">{{ ucfirst($i['severity']) }}</span>
                <strong>{{ $i['a'] }}</strong> + <strong>{{ $i['b'] }}</strong>@if ($i['description']) — {{ $i['description'] }}@endif
            </div>
        @endforeach
        @foreach ($r['allergy_alerts'] as $al)
            <div class="alert alert-danger py-2 mb-2" role="alert"><span class="badge text-bg-danger me-1">Allergy</span> Patient allergy "<strong>{{ $al['allergy'] }}</strong>" may apply to <strong>{{ $al['drug'] }}</strong> <span class="small">(matched on {{ $al['basis'] }})</span></div>
        @endforeach
        @if ($r['unchecked'] && $r['status'] !== 'unavailable')
            <p class="small mb-2"><i class="bi bi-question-circle me-1" aria-hidden="true"></i><strong>Not in the reference data, so not checked:</strong> {{ implode(', ', $r['unchecked']) }}</p>
        @endif
        <p class="small text-body-secondary mb-0">Source: {{ $r['provider_label'] }}@if (! empty($r['dataset_version'])) (dataset version {{ $r['dataset_version'] }})@endif. Checked {{ \Illuminate\Support\Carbon::parse($r['checked_at'])->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}. Decision support only; the prescriber remains responsible.</p>
    </div>
</section>
