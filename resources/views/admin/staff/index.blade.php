@extends('layouts.app')
@section('title', 'Staff')
@section('content')
<h1 class="h3">Staff directory</h1>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h5">Doctors</h2>
        <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Doctors</caption>
        <thead><tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Permissions</th><th scope="col"></th></tr></thead>
        <tbody>
        @forelse ($doctors as $d)
        <tr>
            <td>{{ $d->full_name }}</td>
            <td>{{ $d->is_active ? 'Active' : 'Inactive' }}</td>
            <td><a href="{{ route('admin.staff.permissions', $d->user_id) }}">Edit</a></td>
            <td>
                <form method="POST" action="{{ route('admin.staff.doctors.toggle', $d) }}" onsubmit="return confirm('Change this doctor\'s active status?');">
                    @csrf<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $d->is_active ? 'Deactivate' : 'Activate' }}</button>
                </form>
            </td>
        </tr>
        @empty
        <tr><td colspan="4" class="text-body-secondary">No doctors.</td></tr>
        @endforelse
        </tbody></table></div>
        {{ $doctors->links() }}
    </div>
    <div class="col-lg-6">
        <h2 class="h5">Receptionists</h2>
        <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Receptionists</caption>
        <thead><tr><th scope="col">Name</th><th scope="col">Clinic</th><th scope="col">Status</th><th scope="col">Permissions</th><th scope="col"></th></tr></thead>
        <tbody>
        @forelse ($receptionists as $r)
        <tr>
            <td>{{ $r->full_name }}</td>
            <td>{{ $r->clinic_id }}</td>
            <td>{{ $r->is_active ? 'Active' : 'Inactive' }}</td>
            <td><a href="{{ route('admin.staff.permissions', $r->user_id) }}">Edit</a></td>
            <td>
                <form method="POST" action="{{ route('admin.staff.receptionists.toggle', $r) }}" onsubmit="return confirm('Change this receptionist\'s active status?');">
                    @csrf<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $r->is_active ? 'Deactivate' : 'Activate' }}</button>
                </form>
            </td>
        </tr>
        @empty
        <tr><td colspan="5" class="text-body-secondary">No receptionists.</td></tr>
        @endforelse
        </tbody></table></div>
        {{ $receptionists->links() }}
    </div>
</div>
@endsection
