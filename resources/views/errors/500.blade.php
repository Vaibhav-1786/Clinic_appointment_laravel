@extends('layouts.app')
@section('title', __('errors.e500_title'))
@section('content')
<div class="text-center py-5">
    <div class="display-1 text-body-secondary">500</div>
    <h1 class="h3">{{ __('errors.e500_title') }}</h1>
    <p class="text-body-secondary">{{ __('errors.e500_text') }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">{{ __('common.back_to_home') }}</a>
</div>
@endsection
