@extends('layouts.app')
@section('title', 'Prescription #'.$rx->id.' (print)')
@push('head')<style>@media print { .navbar, footer, .skip-link, .d-print-none { display: none !important; } main { padding: 0 !important; } .card { border: 0 !important; } }</style>@endpush
@section('content')
<p class="d-print-none text-body-secondary small">Use your browser's Print command (Ctrl/Cmd + P) to print or save as PDF.</p>
@include('prescriptions._document')
@endsection
