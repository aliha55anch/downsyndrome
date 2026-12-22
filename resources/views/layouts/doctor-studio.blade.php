{{-- Lets the shared activity editor pages sit inside the doctor portal with the same styling. --}}
@extends('layouts.doctor')

@section('doctor-content')
<div class="admin-workspace-main doctor-studio">
    @yield('content')
</div>
@endsection
