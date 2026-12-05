@extends('layouts.app')
@section('title', 'Doctor verification')
@section('content')
<h1 class="h3">Doctor verification</h1>
<form class="row g-2 mb-3" method="GET" action="{{ route('admin.doctors.index') }}">
    <div class="col-auto"><label class="visually-hidden" for="q">Name</label><input class="form-control form-control-sm" id="q" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Doctor name" maxlength="80"></div>
    <div class="col-auto"><label class="visually-hidden" for="state">Status</label><select class="form-select form-select-sm" id="state" name="state"><option value="">Any status</option>@foreach (['PENDING' => 'Pending', 'VERIFIED' => 'Verified', 'REJECTED' => 'Rejected'] as $k => $l)<option value="{{ $k }}" @selected(($f['state'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Doctors and their verification status</caption>
<thead><tr><th scope="col">Doctor</th><th scope="col">Specialisation</th><th scope="col">Account</th><th scope="col">Verification</th></tr></thead><tbody>
@forelse ($doctors as $d)
    @php($st = $d->badge_id === null ? 'PENDING' : (($d->badge_granted && $d->badge_revoked_at === null) ? 'VERIFIED' : 'REJECTED'))
    <tr><th scope="row"><a href="{{ route('admin.doctors.show', $d->id) }}">Dr. {{ $d->full_name }}</a></th><td>{{ $d->specialization ?: '—' }}</td><td>{!! $d->is_active ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' !!}</td><td><x-verification-badge :state="$st" /></td></tr>
@empty<tr><td colspan="4" class="text-body-secondary">No doctors match.</td></tr>@endforelse
</tbody></table></div>
{{ $doctors->links() }}
@endsection
