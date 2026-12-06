@extends('layouts.app')
@section('title', __('consent.page_title'))
@section('content')
{{-- First-time Terms of Service & Privacy Notice consent for newly registered patients.
     The modal is only the presentation: access is enforced on the server by App\Http\Middleware\EnsurePatientTermsAccepted,
     and acceptance is recorded by RegisterController::acceptTerms(). No Privacy Policy / Terms page exists in this project yet,
     so there is deliberately no link here; add real links to this view when those pages are published. --}}
<div class="card">
    <div class="card-body">
        <h1 class="h4 mb-2">{{ __('consent.review_heading') }}</h1>
        <p class="mb-0 text-body-secondary">{{ __('consent.review_text') }}</p>
        <noscript><div class="alert alert-warning mt-3 mb-0" role="alert">{{ __('consent.no_js') }}</div></noscript>
    </div>
</div>

{{-- Static backdrop + no keyboard dismissal + no close button: the only ways forward are accepting or logging out. --}}
<div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalTitle" aria-describedby="termsModalIntro" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="termsModalTitle">{{ __('consent.title') }}</h2>
            </div>
            {{-- Focusable so keyboard users can scroll the long text with the arrow keys. --}}
            <div class="modal-body" tabindex="0" role="region" aria-labelledby="termsModalTitle">
                <p id="termsModalIntro">{{ __('consent.intro') }}</p>
                @foreach (range(1, 5) as $i)
                    <section class="mb-3" aria-labelledby="terms-s{{ $i }}">
                        <h3 class="h6 fw-semibold mb-1" id="terms-s{{ $i }}">{{ __("consent.s{$i}_title") }}</h3>
                        <p class="mb-0">{{ __("consent.s{$i}_body") }}</p>
                    </section>
                @endforeach
                <p class="small text-body-secondary mb-0">{{ __('consent.versions', ['terms' => \App\Models\User::TERMS_VERSION, 'privacy' => \App\Models\User::PRIVACY_VERSION]) }}</p>
            </div>

            {{-- Footer stays visible while the text scrolls. The checkbox and button belong to #termsForm through the form="" attribute,
                 so the separate log-out form below is not nested inside it. --}}
            <div class="modal-footer flex-column align-items-stretch gap-3">
                <p class="small text-body-secondary mb-0">{{ __('consent.scroll_hint') }}</p>
                <div class="form-check">
                    <input class="form-check-input @error('accept_terms') is-invalid @enderror" type="checkbox" id="acceptTerms" name="accept_terms" value="1" form="termsForm" required autocomplete="off" @error('accept_terms') aria-describedby="acceptTermsError" aria-invalid="true" @enderror>
                    <label class="form-check-label" for="acceptTerms">{{ __('consent.checkbox') }}</label>
                </div>
                @error('accept_terms')
                    <div class="alert alert-danger py-2 mb-0" role="alert" id="acceptTermsError">{{ $message }}</div>
                @enderror
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-link btn-sm text-body-secondary p-0">{{ __('consent.log_out') }}</button></form>
                    <button type="submit" class="btn btn-primary" id="acceptTermsBtn" form="termsForm" disabled>{{ __('consent.agree') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<form id="termsForm" method="POST" action="{{ route('patient.terms.accept') }}" class="d-none">@csrf</form>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
    document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('termsModal');
        var box = document.getElementById('acceptTerms');
        var button = document.getElementById('acceptTermsBtn');
        if (!modal || !box || !button) { return; }
        // The button is enabled only while the box is ticked (the server re-checks the box regardless).
        var sync = function () { button.disabled = !box.checked; };
        box.addEventListener('change', sync);
        sync();
        if (window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modal, { backdrop: 'static', keyboard: false }).show();
        }
    });
</script>
@endpush
