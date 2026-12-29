@extends('layouts.dashboard')
@section('title', 'Sales figures')
@section('content')
<x-page-head eyebrow="Reviews & Ratings" title="Sales figures" subtitle="Where every number that buyers see comes from." />
<div class="card card-pad" style="font-size:14.5px;line-height:1.65"><strong>Shown sales = paid orders on this site + direct sales you confirmed.</strong> The homepage, script cards and badges all use this one figure, {{ number_format($total) }} for live scripts now. Unpaid, refunded and test orders do not count. Licences are listed only for comparison, because you can also issue them without a sale.</div>
<div class="card table-scroll" style="margin-top:16px"><table class="plain-table">
    <thead><tr><th>Script</th><th>Shown sales</th><th>Paid orders</th><th>Direct sales</th><th>Unpaid orders</th><th>Refunded</th><th>Licences</th><th></th></tr></thead>
    <tbody>@foreach ($rows as $row)
        <tr><td style="min-width:150px"><strong>{{ $row['product']->title }}</strong>@if ($row['product']->status !== 'live')<br><span class="field-hint">{{ $row['product']->status }}</span>@endif</td><td><strong>{{ number_format($row['product']->sales_count) }}</strong></td><td>{{ number_format($row['paid']) }}</td>
            <td style="min-width:190px">{{ number_format($row['direct']) }}@if ($row['direct'] && ! $row['confirmed']) <x-pill tone="wait">Not confirmed</x-pill>@endif @if ($row['product']->direct_sales_note)<br><span class="field-hint">{{ $row['product']->direct_sales_note }}</span>@endif</td>
            <td>{{ $row['unpaid'] }}</td><td>{{ $row['refunded'] }}</td><td>{{ $row['licences'] }}@if ($row['issued_by_hand'])<br><span class="field-hint">{{ $row['issued_by_hand'] }} issued by hand</span>@endif</td><td><a href="{{ route('admin.products.edit', $row['product']) }}#studio-direct-sales" class="btn btn-outline btn-sm">Edit</a></td></tr>
    @endforeach</tbody>
</table></div>
@endsection
