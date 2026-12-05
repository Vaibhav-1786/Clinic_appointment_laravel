<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Appointment slip {{ $a->booking_code }}</title>
    <style nonce="{{ $cspNonce ?? '' }}">
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; margin: 0; padding: 24px; background: #fff; }
        .slip { max-width: 640px; margin: 0 auto; border: 2px solid #111; border-radius: 8px; padding: 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; } .sub { color: #555; margin-bottom: 16px; }
        .code { font-size: 28px; font-weight: 700; letter-spacing: 2px; border: 2px dashed #111; padding: 8px 12px; display: inline-block; margin: 8px 0 16px; }
        table { width: 100%; border-collapse: collapse; } th { text-align: left; width: 35%; padding: 6px 0; vertical-align: top; color: #333; } td { padding: 6px 0; }
        .note { margin-top: 16px; font-size: 13px; color: #333; } .actions { text-align: center; margin: 16px 0; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
<div class="actions"><button type="button" id="print-btn">Print this slip</button></div>
<div class="slip">
    <h1>{{ $a->clinic->name }}</h1><div class="sub">Appointment confirmation slip</div>
    <div class="code" aria-label="Booking ID">{{ $a->booking_code }}</div>
    <table>
        <tr><th scope="row">Status</th><td>{{ ucwords(strtolower(str_replace('_', ' ', $a->status))) }}</td></tr>
        <tr><th scope="row">Patient</th><td>{{ $a->familyMember?->full_name ?? $a->patient->full_name }} ({{ $a->patient->patient_code }})</td></tr>
        <tr><th scope="row">Doctor</th><td>Dr. {{ $a->doctor->full_name }}@if($a->doctor->specialization), {{ $a->doctor->specialization }}@endif</td></tr>
        <tr><th scope="row">Date</th><td>{{ $a->appointment_date->format('l, d F Y') }}</td></tr>
        <tr><th scope="row">Time</th><td>{{ substr($a->appointment_time, 0, 5) }}@if($a->end_time) &ndash; {{ substr($a->end_time, 0, 5) }}@endif</td></tr>
        <tr><th scope="row">Visit type</th><td>{{ $a->consultation_mode === 'ONLINE' ? 'Online' : 'In person' }}</td></tr>
    </table>
    <p class="note">Please arrive 10 minutes early and show this slip or your Booking ID at reception. To cancel or reschedule, log in to ClinicConnect.</p>
</div>
<script nonce="{{ $cspNonce ?? '' }}">/* auto-open the print dialog only when asked: ?print=1 */ document.getElementById('print-btn').addEventListener('click', function () { window.print(); });
if (location.search.indexOf('print=1') !== -1) window.print();</script>
</body></html>
