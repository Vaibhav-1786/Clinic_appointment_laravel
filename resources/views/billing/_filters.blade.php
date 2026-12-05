<form method="GET" action="{{ $action }}" class="row g-2 align-items-end mb-3" role="search" aria-label="Filter invoices">
    <div class="col-md-3"><label class="form-label small mb-1" for="fq">Invoice no., patient or booking ID</label><input id="fq" class="form-control" name="q" maxlength="100" value="{{ request('q') }}"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fstatus">Status</label><select id="fstatus" class="form-select" name="status"><option value="">All</option>@foreach ($statusLabels as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="ffrom">From</label><input id="ffrom" type="date" class="form-control" name="from" value="{{ request('from') }}"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fto">To</label><input id="fto" type="date" class="form-control" name="to" value="{{ request('to') }}"></div>
    @isset($clinics)<div class="col-6 col-md-2"><label class="form-label small mb-1" for="fclinic">Clinic</label><select id="fclinic" class="form-select" name="clinic_id"><option value="">All</option>@foreach ($clinics as $c)<option value="{{ $c->id }}" @selected((int) request('clinic_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endisset
    <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="outstanding" value="1" id="fout" @checked(request('outstanding'))><label class="form-check-label" for="fout">Outstanding balance only</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="review" value="1" id="frev" @checked(request('review'))><label class="form-check-label" for="frev">Needs review</label></div>
        <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Filter</button><a class="btn btn-outline-secondary btn-sm" href="{{ $action }}">Reset</a>
    </div>
</form>
