@extends('layouts.app')
@section('title', __('errors.e403_title'))
@section('content')
<div class="text-center py-5">
    <div class="display-1 text-body-secondary">403</div>
    <h1 class="h3">{{ __('errors.e403_title') }}</h1>
    <p class="text-body-secondary">{{ __('errors.e403_text') }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">{{ __('common.back_to_home') }}</a>
</div>
@endsection
