@props(['action', 'statuses', 'doctors' => null, 'searchLabel' => 'Search', 'searchHint' => ''])
<form method="GET" action="{{ $action }}" class="card card-body mb-3" role="search" aria-label="Filter list">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label" for="f_q">{{ $searchLabel }}</label><input id="f_q" name="q" value="{{ request('q') }}" class="form-control" maxlength="100" placeholder="{{ $searchHint }}"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f_status">Status</label>
            <select id="f_status" name="status" class="form-select"><option value="">All</option>@foreach ($statuses as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucwords(strtolower(str_replace('_', ' ', $s))) }}</option>@endforeach</select></div>
        @if ($doctors)
            <div class="col-6 col-md-2"><label class="form-label" for="f_doctor">Doctor</label>
                <select id="f_doctor" name="doctor_id" class="form-select"><option value="">All</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((string) request('doctor_id') === (string) $d->id)>{{ $d->full_name }}</option>@endforeach</select></div>
        @endif
        <div class="col-6 col-md-2"><label class="form-label" for="f_from">From</label><input id="f_from" type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f_to">To</label><input id="f_to" type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
        <div class="col-6 col-md-1"><label class="form-label" for="f_sort">Order</label>
            <select id="f_sort" name="sort" class="form-select"><option value="date_desc" @selected(request('sort') === 'date_desc')>Newest</option><option value="date_asc" @selected(request('sort') === 'date_asc')>Oldest</option></select></div>
        <input type="hidden" name="tab" value="{{ request('tab') }}">
        <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Filter</button><a class="btn btn-outline-secondary" href="{{ $action }}">Reset</a></div>
    </div>
    @if ($errors->any())<div class="text-danger small mt-2" role="alert">{{ $errors->first() }}</div>@endif
</form>
