@extends(auth()->user()->hasRole(\App\Models\User::ROLE_APPROVED_DOCTOR) ? 'layouts.doctor' : (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_STAFF) ? 'layouts.admin' : 'layouts.dashboard'))
@section('title', 'Prescription')
@section('heading', 'Prescription')
@section(auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_STAFF) ? 'content' : (auth()->user()->hasRole(\App\Models\User::ROLE_APPROVED_DOCTOR) ? 'doctor-content' : 'dashboard-content'))
<div class="rx-actions">
    <a class="btn btn-blue" href="{{ route(auth()->user()->hasRole(\App\Models\User::ROLE_APPROVED_DOCTOR) ? 'doctor.prescriptions.download' : 'prescriptions.download', $appointment) }}">Download PDF</a>
    <button class="btn btn-outline" onclick="window.print()" type="button">Print</button>
</div>
@include('prescriptions._paper')
@endsection
