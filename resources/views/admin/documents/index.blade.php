@extends('layouts.app')
@section('title', 'Documents')
@section('content')
<h1 class="h3">Document verification</h1>
<form class="row g-2 mb-3" method="GET" action="{{ route('admin.documents.index') }}">
    <div class="col-auto">
        <select class="form-select form-select-sm" name="status">
            <option value="">Any status</option>
            @foreach (['PENDING','VERIFIED','REJECTED','EXPIRED'] as $s)
                <option value="{{ $s }}" @selected(($f['status'] ?? '') === $s)>{{ $s }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-auto form-check mt-1">
        <input class="form-check-input" type="checkbox" id="expiring" name="expiring" value="1" @checked(! empty($f['expiring']))>
        <label class="form-check-label" for="expiring">Expiring within 30 days</label>
    </div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Documents</caption>
<thead><tr><th scope="col">#</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Expiry</th></tr></thead>
<tbody>
@forelse ($docs as $d)
<tr>
<th scope="row"><a href="{{ route('admin.documents.show', $d) }}">#{{ $d->id }}</a></th>
<td>{{ $d->doc_type }}</td>
<td><x-status-badge :status="$d->status" /></td>
<td class="small">{{ $d->expiry_date?->format('Y-m-d') ?? '—' }}</td>
</tr>
@empty
<tr><td colspan="4" class="text-body-secondary">No documents found.</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection
