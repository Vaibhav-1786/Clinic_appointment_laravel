@extends('layouts.app')
@section('title', 'Notification preferences')
@section('content')
<nav aria-label="Breadcrumb"><a href="{{ route('notifications.index') }}">&larr; Notifications</a></nav>
<h1 class="h3 my-3">Notification preferences</h1>
<form method="POST" action="{{ route('notifications.preferences.update') }}" class="row g-3" data-loading>@csrf @method('PUT')
    <fieldset class="col-12"><legend class="h6">In-app categories</legend>
        @foreach ($categories as $k => $l)<div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="cat-{{ $k }}" name="categories[]" value="{{ $k }}" @checked(old('categories') ? in_array($k, old('categories'), true) : $prefs['categories'][$k])><label class="form-check-label" for="cat-{{ $k }}">{{ $l }}</label></div>@endforeach
        <div class="form-text">Urgent and emergency messages are always delivered.</div></fieldset>
    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="em" name="email_enabled" value="1" @checked(old('email_enabled', $prefs['email_enabled']))><label class="form-check-label" for="em">Send me e-mail as well as in-app messages</label></div></div>
    <div class="col-md-3"><label class="form-label" for="qs">Quiet hours start (e-mail)</label><input class="form-control @error('quiet_start') is-invalid @enderror" type="time" id="qs" name="quiet_start" value="{{ old('quiet_start', $prefs['quiet_start']) }}">@error('quiet_start')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label class="form-label" for="qe">Quiet hours end</label><input class="form-control @error('quiet_end') is-invalid @enderror" type="time" id="qe" name="quiet_end" value="{{ old('quiet_end', $prefs['quiet_end']) }}">@error('quiet_end')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    @if ($isPatient)
    <div class="col-md-4"><label class="form-label" for="lh">Remind me before my appointment</label><select class="form-select" id="lh" name="reminder_lead_hours"><option value="">Default ({{ $defaultLead }} hours)</option>@foreach ($leadChoices as $h)<option value="{{ $h }}" @selected((int) old('reminder_lead_hours', $prefs['reminder_lead_hours']) === $h)>{{ $h }} hours</option>@endforeach</select></div>
    @endif
    <div class="col-12"><button class="btn btn-primary" type="submit">Save</button></div>
</form>
@endsection
