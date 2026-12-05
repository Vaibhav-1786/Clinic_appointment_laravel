<x-mail::message>
# {{ __('onboarding.doctor_heading', ['name' => $fullName]) }}

{{ __('onboarding.doctor_intro', ['app' => config('app.name')]) }}

<x-mail::panel>
**{{ __('onboarding.doctor_id') }}:** {{ $doctorCode }}<br>
**{{ __('onboarding.clinic_id') }}:** {{ $clinicCode }}<br>
**{{ __('onboarding.clinic_name') }}:** {{ $clinicName }}
</x-mail::panel>

@if ($setupUrl)
{{ __('onboarding.setup_intro') }}

<x-mail::button :url="$setupUrl">{{ __('onboarding.setup_button') }}</x-mail::button>

{{ __('onboarding.link_notice', ['hours' => $hours]) }}

@else
{{ __('onboarding.existing_account', ['url' => $forgotUrl]) }}

@endif
## {{ __('onboarding.first_login_title') }}

1. {{ __('onboarding.doctor_step_1') }}
2. {{ __('onboarding.doctor_step_2', ['url' => $loginUrl]) }}
3. {{ __('onboarding.doctor_step_3') }}

{{ __('onboarding.security_note') }}

{{ __('onboarding.thanks') }}<br>
{{ config('app.name') }}
</x-mail::message>
