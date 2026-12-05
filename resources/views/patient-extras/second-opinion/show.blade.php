@extends('layouts.app')
@section('title', 'Second-opinion request')
@section('content')
<x-breadcrumbs :items="[['Second opinion', route('patient.second-opinions.index')], ['Request #'.$r->id, null]]" />
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<div class="card"><div class="card-body"><div class="d-flex justify-content-between"><h1 class="h4">Request #{{ $r->id }}</h1><x-status-badge :status="$r->status" /></div>
<p>To Dr. {{ $r->targetDoctor?->full_name }}. {{ $r->patient_note }}</p>
<p class="small text-body-secondary">Shared: {{ $shared->groupBy('record_type')->map->count()->map(fn ($n, $t) => $n.' '.$t)->implode(', ') }}. @if ($r->consent_id)<a href="{{ route('patient.consents.show', $r->consent_id) }}">View consent</a>@endif</p>
@if ($r->status === 'REVIEWED')<h2 class="h5">Doctor's response</h2><div class="border rounded p-3" style="white-space:pre-wrap">{{ $r->opinion_text }}</div>@elseif ($r->status === 'DECLINED')<div class="alert alert-secondary">The doctor declined this request.@if ($r->opinion_text) {{ $r->opinion_text }}@endif</div>@endif
@if ($r->status === 'PENDING')<form method="POST" action="{{ route('patient.second-opinions.cancel', $r) }}" data-confirm="Cancel this request? Sharing consent for it will be withdrawn.">@csrf<button class="btn btn-outline-danger" type="submit">Cancel request</button></form>@endif
</div></div>
@endsection
