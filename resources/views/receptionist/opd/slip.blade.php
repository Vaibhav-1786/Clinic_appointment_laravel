<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Token {{ $entry->tokenLabel() }}</title>
<style nonce="{{ $cspNonce ?? '' }}">body{font-family:system-ui,sans-serif;text-align:center;margin:2rem}.t{font-size:4rem;font-weight:700;margin:.5rem 0}.s{color:#444}@media print{button{display:none}}</style></head>
<body>
<p class="s">{{ $entry->clinic?->name }}</p>
<p class="s">Your token number</p>
<p class="t">{{ $entry->tokenLabel() }}</p>
<p>Dr. {{ $entry->doctor?->full_name }}<br>{{ $entry->queue_date->format('d M Y') }}@if ($entry->appointment) &middot; Appointment {{ substr($entry->appointment->appointment_time, 0, 5) }}@endif</p>
<p class="s">Please wait until your number is called. Watch the display or ask at reception.</p>
<button type="button" id="pb">Print</button>
<script nonce="{{ $cspNonce ?? '' }}">document.getElementById('pb').addEventListener('click',function(){window.print();});</script>
</body></html>
