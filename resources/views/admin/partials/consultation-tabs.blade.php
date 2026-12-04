{{-- Shared header for the combined Consultation Management area (requests, appointments, refunds). --}}
<div class="page-title admin-dashboard-heading section-heading">
    <div>
        <h1>Consultation Management</h1>
        <p>Consultation requests, booked appointments and refund cases in one place.</p>
    </div>
</div>
<nav class="section-tabs" aria-label="Consultation management sections">
    <a href="{{ route('admin.consultations.index') }}" @if($active === 'requests') aria-current="page" @endif>Consultation requests</a>
    <a href="{{ route('admin.appointments.index') }}" @if($active === 'appointments') aria-current="page" @endif>Appointments</a>
    <a href="{{ route('admin.refunds.index') }}" @if($active === 'refunds') aria-current="page" @endif>Refunds</a>
</nav>
