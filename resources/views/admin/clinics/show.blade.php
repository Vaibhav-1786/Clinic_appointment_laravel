@extends('layouts.app')
@section('title', $clinic->name)
@section('content')
<h1 class="h3">{{ $clinic->name }}</h1>
<p class="text-body-secondary mb-1">{{ $clinic->address }}</p>
<p><x-status-badge :status="$clinic->status" /> <x-status-badge :status="$clinic->approval_status" /></p>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h5">Edit details</h2>
        <form method="POST" action="{{ route('admin.clinics.update', $clinic) }}">
            @csrf @method('PUT')
            <div class="mb-2"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ $clinic->name }}" required></div>
            <div class="mb-2"><label class="form-label" for="address">Address</label><input class="form-control" id="address" name="address" value="{{ $clinic->address }}"></div>
            <div class="mb-2"><label class="form-label" for="contact_number">Contact number</label><input class="form-control" id="contact_number" name="contact_number" value="{{ $clinic->contact_number }}"></div>
            <div class="mb-2"><label class="form-label" for="email">Email</label><input class="form-control" id="email" type="email" name="email" value="{{ $clinic->email }}"></div>
            <div class="mb-2"><label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="active" @selected($clinic->status === 'active')>Active</option>
                    <option value="inactive" @selected($clinic->status === 'inactive')>Inactive</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Save</button>
        </form>
    </div>
    <div class="col-lg-6">
        <h2 class="h5">Doctors</h2>
        <ul class="list-group mb-3">
        @forelse ($clinic->clinicDoctors as $cd)
            <li class="list-group-item">{{ $cd->doctor?->full_name }} <span class="text-body-secondary small">({{ $cd->status }})</span></li>
        @empty
            <li class="list-group-item text-body-secondary">No doctors associated yet.</li>
        @endforelse
        </ul>
        <h2 class="h5">Receptionists</h2>
        <ul class="list-group">
        @forelse ($receptionists as $r)
            <li class="list-group-item">{{ $r->full_name }} <span class="text-body-secondary small">({{ $r->is_active ? 'active' : 'inactive' }})</span></li>
        @empty
            <li class="list-group-item text-body-secondary">No receptionists yet.</li>
        @endforelse
        </ul>
    </div>
</div>
@endsection
