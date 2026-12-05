@if ($invoices->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-receipt fs-1" aria-hidden="true"></i><p class="mt-2">No invoices match these filters.</p></div>
@else
<div class="table-responsive"><table class="table table-hover align-middle"><caption class="visually-hidden">Invoices</caption>
    <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th>@if ($showPatient ?? true)<th scope="col">Patient</th>@endif @if ($showClinic ?? false)<th scope="col">Clinic</th>@endif<th scope="col">Status</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Balance</th></tr></thead>
    <tbody>@foreach ($invoices as $i)
        <tr><td><a href="{{ route('invoices.show', $i) }}">{{ $i->invoice_number }}</a>@if ($i->needs_review) <span class="badge text-bg-danger ms-1">Review</span>@endif</td>
            <td>{{ $i->created_at?->format('d M Y') }}</td>
            @if ($showPatient ?? true)<td>{{ $i->patient?->full_name }}<br><span class="small text-body-secondary">{{ $i->patient?->patient_code }}</span></td>@endif
            @if ($showClinic ?? false)<td>{{ $i->clinic?->name }}</td>@endif
            <td><x-invoice-status :status="$i->status" /></td>
            <td class="text-end">@money($i->total_amount)</td><td class="text-end">@if (in_array($i->status, ['ISSUED', 'PARTIALLY_PAID']))<strong>@money($i->balance_due)</strong>@else &ndash; @endif</td></tr>
    @endforeach</tbody></table></div>
{{ $invoices->links() }}
@endif
