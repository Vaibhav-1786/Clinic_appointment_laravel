<x-mail::message>
# {{ __('onboarding.receptionist_heading', ['name' => $fullName]) }}

{{ __('onboarding.receptionist_intro', ['app' => config('app.name'), 'clinic' => $clinicName]) }}

<x-mail::panel>
**{{ __('onboarding.receptionist_id') }}:** {{ $receptionistCode }}<br>
**{{ __('onboarding.clinic_id') }}:** {{ $clinicCode }}<br>
**{{ __('onboarding.clinic_name') }}:** {{ $clinicName }}
</x-mail::panel>

{{ __('onboarding.setup_intro') }}

<x-mail::button :url="$setupUrl">{{ __('onboarding.setup_button') }}</x-mail::button>

{{ __('onboarding.link_notice', ['hours' => $hours]) }}

## {{ __('onboarding.first_login_title') }}

1. {{ __('onboarding.receptionist_step_1') }}
2. {{ __('onboarding.receptionist_step_2', ['url' => $loginUrl]) }}
3. {{ __('onboarding.receptionist_step_3') }}

{{ __('onboarding.security_note') }}

{{ __('onboarding.thanks') }}<br>
{{ config('app.name') }}
</x-mail::message>
