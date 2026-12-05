@extends('layouts.app')
@section('title', __('video.title'))
@section('content')
<h1 class="h3">{{ __('video.title') }}</h1>
<p class="text-body-secondary">{{ __('video.intro') }}</p>
<div class="alert alert-info" role="note"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>{{ __('video.privacy_note') }}</div>
<div id="cc-video" data-base="{{ route('video.status', $a) }}" data-role="{{ $role }}" data-poll="{{ $poll }}" data-token="{{ csrf_token() }}"
     data-join="{{ route('video.join', $a) }}" data-signal="{{ route('video.signal', $a) }}" data-signals="{{ route('video.signals', $a) }}"
     data-leave="{{ route('video.leave', $a) }}" data-end="{{ route('video.end', $a) }}">
    <p id="cc-video-status" class="fw-semibold" role="status" aria-live="polite">{{ __('video.st_checking') }}</p>
    <p id="cc-video-error" class="text-danger" role="alert"></p>
    <div class="row g-3 mb-3">
        <div class="col-md-8"><div class="ratio ratio-16x9 bg-dark rounded"><video id="cc-remote" autoplay playsinline aria-label="{{ __('video.other') }}"></video></div></div>
        <div class="col-md-4"><div class="ratio ratio-4x3 bg-dark rounded"><video id="cc-local" autoplay playsinline muted aria-label="{{ __('video.you') }}"></video></div></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary" id="cc-join" disabled>{{ __('video.join') }}</button>
        <button type="button" class="btn btn-outline-secondary" id="cc-mute" disabled aria-pressed="false" data-on="{{ __('video.mute') }}" data-off="{{ __('video.unmute') }}">{{ __('video.mute') }}</button>
        <button type="button" class="btn btn-outline-secondary" id="cc-camera" disabled aria-pressed="false" data-on="{{ __('video.camera_off') }}" data-off="{{ __('video.camera_on') }}">{{ __('video.camera_off') }}</button>
        <button type="button" class="btn btn-outline-danger" id="cc-leave" disabled>{{ __('video.leave') }}</button>
        @if ($role === 'doctor')<button type="button" class="btn btn-danger" id="cc-end" disabled>{{ __('video.end') }}</button>@endif
    </div>
</div>
<script type="application/json" id="cc-video-i18n">@json($i18n)</script>
@endsection
