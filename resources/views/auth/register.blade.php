@extends('layouts.app')
@section('title', __('auth.reg_title'))
@section('content')
<div class="card mx-auto" style="max-width:46rem">
    <div class="card-body p-4">
        <h1 class="h4 mb-3">{{ __('auth.reg_heading') }}</h1>
        <form method="POST" action="{{ route('register.store') }}" data-loading novalidate>
            @csrf
            <div class="row">
                <div class="col-md-6"><x-form.input name="full_name" :label="__('auth.full_name')" autocomplete="name" required /></div>
                <div class="col-md-6"><x-form.input name="mobile" :label="__('auth.mobile')" type="tel" autocomplete="tel" inputmode="tel" required /></div>
                <div class="col-md-6"><x-form.input name="email" :label="__('common.email')" type="email" autocomplete="email" required /></div>
                <div class="col-md-6"><x-form.input name="dob" :label="__('auth.dob')" type="date" autocomplete="bday" /></div>
                <div class="col-md-6"><x-form.input name="password" :label="__('common.password')" type="password" autocomplete="new-password" required :help="__('auth.password_rule')" /></div>
                <div class="col-md-6"><x-form.input name="password_confirmation" :label="__('auth.confirm_password')" type="password" autocomplete="new-password" required /></div>
                <div class="col-md-4 mb-3">
                    <label for="gender" class="form-label">{{ __('auth.gender') }}</label>
                    <select id="gender" name="gender" class="form-select">
                        <option value="">{{ __('auth.prefer_not') }}</option>
                        @foreach (['Male' => 'gender_male', 'Female' => 'gender_female', 'Other' => 'gender_other'] as $g => $gk)<option value="{{ $g }}" @selected(old('gender') === $g)>{{ __('auth.'.$gk) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4"><x-form.input name="blood_group" :label="__('auth.blood_group')" maxlength="5" /></div>
                <div class="col-md-4"><x-form.input name="emergency_contact" :label="__('auth.emergency_contact')" type="tel" /></div>
                <div class="col-md-4 mb-3">
                    <label for="state_id" class="form-label">{{ __('auth.state') }}</label>
                    <select id="state_id" name="state_id" class="form-select" data-cities-url="{{ route('locations.cities') }}">
                        <option value="">{{ __('auth.select_state') }}</option>
                        @foreach ($states as $s)<option value="{{ $s->id }}" @selected(old('state_id') == $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="city_id" class="form-label">{{ __('auth.city') }}</label>
                    <select id="city_id" name="city_id" class="form-select" data-selected="{{ old('city_id') }}"><option value="">{{ __('auth.select_city') }}</option></select>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="area_name" class="form-label">{{ __('auth.area') }}</label>
                    <input id="area_name" name="area_name" type="text" maxlength="150" autocomplete="address-level3" class="form-control @error('area_name') is-invalid @enderror" value="{{ old('area_name') }}">@error('area_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12"><x-form.input name="address" :label="__('auth.address')" autocomplete="street-address" /></div>
                <div class="col-12"><x-form.input name="allergies" :label="__('auth.allergies')" /></div>
            </div>
            <button class="btn btn-primary" type="submit">{{ __('auth.create_account') }}</button>
            <a class="btn btn-link" href="{{ route('login.show', 'patient') }}">{{ __('auth.have_account') }}</a>
        </form>
    </div>
</div>
@endsection
