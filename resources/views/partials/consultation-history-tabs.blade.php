{{-- Tabs for the parent "Consultation History" section. Each tab keeps its own page and pagination. --}}
<nav class="section-tabs" aria-label="Consultation history sections">
    <a href="{{ route('appointments.index') }}" @if($active === 'upcoming') aria-current="page" @endif>Upcoming</a>
    <a href="{{ route('appointments.history') }}" @if($active === 'past') aria-current="page" @endif>Past appointments</a>
    <a href="{{ route('appointments.doctors-consulted') }}" @if($active === 'doctors') aria-current="page" @endif>Doctors consulted</a>
    <a href="{{ route('payments.history') }}" @if($active === 'payments') aria-current="page" @endif>Payments</a>
    <a href="{{ route('consultations.mine') }}" @if($active === 'requests') aria-current="page" @endif>Consultation requests</a>
</nav>
