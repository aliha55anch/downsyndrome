@extends('layouts.doctor')
@section('title', 'Revenue')
@section('heading', 'Revenue')
@section('doctor-content')
@php($money = fn (int $minor) => number_format($minor / 100, 2))
<section class="doctor-panel revenue-toolbar">
    <div class="panel-heading">
        <div><h2>Earnings from completed consultations</h2><p class="muted">Verified payments for completed appointments, less verified refunds.</p></div>
        <a class="btn btn-outline btn-small" href="{{ route('doctor.revenue.csv', request()->query()) }}">Download CSV</a>
    </div>
    <form method="GET" class="appointment-history-filters revenue-filters">
        <div><label for="month">Month</label><select id="month" name="month"><option value="">Any month</option>@foreach(range(1,12) as $month)<option value="{{ $month }}" @selected((string) $selectedMonth === (string) $month)>{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('F') }}</option>@endforeach</select></div>
        <div><label for="year">Year</label><select id="year" name="year"><option value="">Any year</option>@foreach(range(now()->year, now()->year - 5) as $year)<option value="{{ $year }}" @selected((string) $selectedYear === (string) $year)>{{ $year }}</option>@endforeach</select></div>
        <div><label for="date_from">From date</label><input id="date_from" type="date" name="date_from" value="{{ $dateFrom }}"></div>
        <div><label for="date_to">To date</label><input id="date_to" type="date" name="date_to" value="{{ $dateTo }}"></div>
        <button class="btn btn-blue" type="submit">Apply filters</button>
    </form>
    @if(request()->query())<p><a href="{{ route('doctor.revenue') }}">Clear filters</a></p>@endif
</section>

@forelse($totals as $currency => $amount)
    <section class="revenue-tiles" aria-label="{{ $currency }} totals">
        <article class="revenue-tile revenue-tile--hero"><small>Net earnings</small><strong>{{ $currency }} {{ $money($amount['net_minor']) }}</strong><span>{{ $currency }} · Gross {{ $money($amount['gross_minor']) }} · Refunds {{ $money($amount['refunded_minor']) }} · Net after refunds {{ $money($amount['net_minor']) }}</span></article>
        <article class="revenue-tile"><small>Collected from patients</small><strong>{{ $money($amount['gross_minor']) }}</strong><span>Before refunds</span></article>
        <article class="revenue-tile"><small>Refunded</small><strong>{{ $money($amount['refunded_minor']) }}</strong><span>Verified refunds</span></article>
        <article class="revenue-tile"><small>Gateway fees</small><strong>{{ $money($amount['gateway_fee_minor']) }}</strong><span>Safepay reported net {{ $money($amount['provider_net_minor']) }}</span></article>
    </section>
@empty
    <section class="doctor-panel"><div class="appointment-history-empty"><h3>No verified revenue for this period</h3><p>Paid consultations appear here once the appointment is marked completed.</p></div></section>
@endforelse

<section class="revenue-counts" aria-label="Appointments in all time">
    @foreach(['Completed' => $counts['completed'], 'Awaiting payment or confirmation' => $counts['pending'], 'Cancelled' => $counts['cancelled'], 'Did not attend' => $counts['no_show']] as $label => $count)
        <div><strong>{{ $count }}</strong><span>{{ $label }}</span></div>
    @endforeach
</section>

@if($monthly->isNotEmpty())
    <div class="revenue-columns">
        @foreach($monthly->groupBy('currency') as $currency => $rows)
            @php($peak = max(1, $rows->max('amount_minor')))
            <section class="doctor-panel">
                <div class="panel-heading"><div><h2>Net earnings by month ({{ $currency }})</h2></div></div>
                <ul class="revenue-bars">
                    @foreach($rows->sortBy('period') as $row)
                        @php($label = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $row['period'])->format('M Y'))
                        <li title="{{ $label }}: {{ $currency }} {{ $money($row['amount_minor']) }} from {{ $row['count'] }} paid consultation(s)">
                            <span class="revenue-bars__label">{{ $label }}</span>
                            <span class="revenue-bars__track" aria-hidden="true"><span style="width:{{ max(0, round($row['amount_minor'] / $peak * 100, 1)) }}%"></span></span>
                            <span class="revenue-bars__value">{{ $money($row['amount_minor']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <section class="doctor-panel">
            <div class="panel-heading"><div><h2>By appointment date</h2></div></div>
            <div class="table-wrap">
                <table class="revenue-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Consultations</th><th scope="col">Net</th></tr></thead>
                    <tbody>
                        @foreach($daily->take(31) as $row)
                            <tr><td>{{ \Carbon\CarbonImmutable::parse($row['period'])->format('d M Y') }}</td><td>{{ $row['count'] }}</td><td>{{ $row['currency'] }} {{ $money($row['amount_minor']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endif
@endsection
