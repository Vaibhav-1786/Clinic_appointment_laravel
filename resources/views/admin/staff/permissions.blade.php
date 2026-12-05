@extends('layouts.app')
@section('title', 'Permissions')
@section('content')
<h1 class="h3">Permissions — {{ $target->email }} ({{ $target->role }})</h1>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<p class="text-body-secondary small">An override always wins over the role default. Clearing an override falls back to what the {{ $target->role }} role normally has.</p>

<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Permissions</caption>
<thead><tr><th scope="col">Permission</th><th scope="col">Category</th><th scope="col">Effective</th><th scope="col">Set override</th></tr></thead>
<tbody>
@foreach ($permissions as $p)
<tr>
<td>{{ $p->permission_key }}<br><span class="text-body-secondary small">{{ $p->description }}</span></td>
<td>{{ $p->category }}</td>
<td>{{ in_array($p->permission_key, $effective) ? 'Granted' : 'Not granted' }}</td>
<td class="d-flex gap-2">
    <form method="POST" action="{{ route('admin.staff.permissions.update', $target) }}">
        @csrf
        <input type="hidden" name="permission_key" value="{{ $p->permission_key }}">
        <input type="hidden" name="granted" value="1">
        <button class="btn btn-sm btn-outline-success" type="submit">Grant</button>
    </form>
    <form method="POST" action="{{ route('admin.staff.permissions.update', $target) }}">
        @csrf
        <input type="hidden" name="permission_key" value="{{ $p->permission_key }}">
        <input type="hidden" name="granted" value="0">
        <button class="btn btn-sm btn-outline-danger" type="submit">Deny</button>
    </form>
    <form method="POST" action="{{ route('admin.staff.permissions.update', $target) }}">
        @csrf
        <input type="hidden" name="permission_key" value="{{ $p->permission_key }}">
        <button class="btn btn-sm btn-outline-secondary" type="submit">Clear (use role default)</button>
    </form>
</td>
</tr>
@endforeach
</tbody></table></div>
@endsection
