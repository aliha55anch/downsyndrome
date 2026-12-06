@extends('layouts.doctor')
@section('title','Booked consultations')
@section('heading','Booked consultations')
@section('doctor-content')
<section class="doctor-panel appointment-overview-panel">
    <div class="panel-heading appointment-overview-heading"><div><h2>Your patients' bookings</h2><p>Upcoming visits, requests that need a decision, and completed consultations.</p></div><div class="btn-row appointment-overview-links"><a class="btn btn-outline btn-small" href="{{ route('doctor.appointments.history') }}">Appointment history</a><a class="btn btn-outline btn-small" href="{{ route('doctor.revenue') }}">Payment summary</a></div></div>
    <div class="appointment-tabs" role="tablist" aria-label="Appointment status">
        @foreach([['upcoming','Upcoming',$upcoming],['pending','Pending',$pending],['completed','Completed',$completed],['cancelled','Cancelled',$closed]] as [$key,$label,$items])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" data-appointment-tab="{{ $key }}">{{ $label }} <span>{{ $items->total() }}</span></button>
        @endforeach
    </div>
    @foreach([['upcoming','Upcoming',$upcoming],['pending','Pending',$pending],['completed','Completed',$completed],['cancelled','Cancelled',$closed]] as [$key,$label,$items])
        <section class="appointment-status-panel" id="panel-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" data-appointment-panel="{{ $key }}" @if(!$loop->first) hidden @endif>
            <div class="appointment-status-heading"><div><span class="eyebrow">{{ $label }} care</span><h3>{{ $label }} appointments</h3></div><span class="appointment-status-count">{{ $items->total() }} {{ strtolower($label) }}</span></div>
            @if($key==='pending')
                <h4>Cancellation requests</h4>
                @forelse($cancellationRequests as $appointment)
                    <article class="doctor-panel appointment-cancellation-card"><h4>{{ $appointment->patient->name }} <span>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }}</span></h4><p>Requested {{ $appointment->cancellationRequest?->requested_at?->diffForHumans() }}</p><p>{{ $appointment->cancellationRequest?->reason }}</p><form method="POST" action="{{ route('doctor.appointments.cancellation-review', $appointment) }}">@csrf @method('PATCH')<label for="response-{{ $appointment->id }}">Response for patient</label><textarea id="response-{{ $appointment->id }}" name="response" maxlength="1000"></textarea><div class="appointment-review-actions"><button class="btn btn-blue" name="decision" value="approve">Approve cancellation</button><button class="btn btn-outline" name="decision" value="reject">Decline request</button></div></form></article>
                @empty<p class="muted">No cancellation requests need review.</p>@endforelse{{ $cancellationRequests->links() }}
            @endif
            @forelse($items as $appointment)
                <article class="doctor-panel appointment-list-card"><div class="appointment-list-main"><strong>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} <span>({{ $appointment->timezone }})</span></strong><p>{{ $appointment->patient->name }}</p><div class="appointment-list-meta"><span>{{ ucfirst(str_replace('_',' ',$appointment->consultation_type)) }}</span>@if($appointment->check_in_code)<span class="appointment-code">Code {{ $appointment->check_in_code }}</span>@endif<span>{{ ucfirst(str_replace('_',' ',$appointment->status)) }}</span><span>Payment {{ $appointment->payments->first()?->status ?? 'not required' }}</span></div></div><a class="btn btn-outline btn-small" href="{{ route('doctor.appointments.show',$appointment) }}">View appointment</a></article>
            @empty<p class="muted">No {{ strtolower($label) }} appointments.</p>@endforelse
            {{ $items->links() }}
        </section>
    @endforeach
</section>
<script>
(function () {
    var tabs = document.querySelectorAll('[data-appointment-tab]');
    function activate(key, updateUrl) {
        var tab = document.querySelector('[data-appointment-tab="' + key + '"]');
        if (!tab) return;
        tabs.forEach(function (item) { item.setAttribute('aria-selected', 'false'); item.tabIndex = -1; });
        document.querySelectorAll('[data-appointment-panel]').forEach(function (panel) { panel.hidden = true; });
        tab.setAttribute('aria-selected', 'true'); tab.tabIndex = 0;
        document.getElementById(tab.getAttribute('aria-controls')).hidden = false;
        if (updateUrl) { var url = new URL(window.location.href); url.searchParams.set('tab', key); history.replaceState(null, '', url); }
    }
    tabs.forEach(function (tab) { tab.addEventListener('click', function () { activate(tab.dataset.appointmentTab, true); }); });
    // Keep the selected tab when paginating inside it.
    document.querySelectorAll('[data-appointment-panel]').forEach(function (panel) {
        panel.querySelectorAll('nav a[href]').forEach(function (link) {
            var url = new URL(link.href, window.location.href); url.searchParams.set('tab', panel.dataset.appointmentPanel); link.href = url.toString();
        });
    });
    var initial = new URL(window.location.href).searchParams.get('tab');
    if (initial) activate(initial, false);
})();
</script>
@endsection
