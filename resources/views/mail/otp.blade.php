<p>{{ __('mail.otp_intro') }}</p>
<p style="font-size:24px;letter-spacing:4px;font-weight:bold;">{{ $code }}</p>
<p>{{ __('mail.otp_expiry', ['minutes' => $minutes]) }}</p>
