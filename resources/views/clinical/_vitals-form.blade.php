{{-- $action: POST url. $idp: unique id prefix --}}
<form method="POST" action="{{ $action }}" data-loading class="row g-2" novalidate>
    @csrf
    @foreach ([
        ['systolic', 'Systolic', 1, 'e.g. 120', 'mmHg'], ['diastolic', 'Diastolic', 1, 'e.g. 80', 'mmHg'], ['pulse', 'Pulse', 1, 'e.g. 72', 'bpm'],
        ['temperature_f', 'Temperature', 0.1, 'e.g. 98.6', '°F'], ['spo2', 'SpO₂', 1, 'e.g. 98', '%'], ['respiratory_rate', 'Resp. rate', 1, 'e.g. 16', '/min'],
        ['weight_kg', 'Weight', 0.1, 'e.g. 70', 'kg'], ['height_cm', 'Height', 0.1, 'e.g. 170', 'cm'], ['blood_sugar', 'Blood sugar', 0.1, 'e.g. 95', 'mg/dL'],
    ] as [$n, $l, $step, $ph, $unit])
        <div class="col-6 col-md-4">
            <label class="form-label small mb-1" for="{{ $idp }}_{{ $n }}">{{ $l }} <span class="text-body-secondary">({{ $unit }})</span></label>
            <input class="form-control form-control-sm @error($n) is-invalid @enderror" id="{{ $idp }}_{{ $n }}" name="{{ $n }}" type="number" inputmode="decimal" step="{{ $step }}" placeholder="{{ $ph }}" value="{{ old($n) }}">
            @error($n)<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endforeach
    <div class="col-12"><label class="form-label small mb-1" for="{{ $idp }}_notes">Note (optional)</label>
        <input class="form-control form-control-sm" id="{{ $idp }}_notes" name="notes" maxlength="255" value="{{ old('notes') }}"></div>
    <div class="col-12"><button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Save reading</button>
        <span class="small text-body-secondary ms-2">Readings can't be edited; record a new one to correct a mistake.</span></div>
</form>
