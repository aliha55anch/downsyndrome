<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="draft-owner" content="{{ auth()->id() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Doctor dashboard') | Little Steps</title>
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/interface.css') }}?v={{ filemtime(public_path('assets/css/interface.css')) }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}">
</head>
<body class="lms-body doctor-workspace">
<header class="dashboard-site-bar">
    <a class="dashboard-site-link" href="{{ url('/') }}"><span aria-hidden="true">←</span> Back to main website</a>
    <span class="dashboard-site-label">Little Steps · Professional workspace</span>
    <div class="workspace-top-actions">
        @include('notifications.bell', ['indexRoute' => route('doctor.notifications.index'), 'readRouteName' => 'doctor.notifications.read', 'readAllRoute' => route('doctor.notifications.read-all')])
        <details class="profile-menu">
            <summary class="profile-trigger" aria-label="Open account menu"><span class="profile-name">{{ auth()->user()->name }}</span></summary>
            <div class="profile-dropdown"><a href="{{ route('doctor.profile.edit') }}">Edit profile</a><a href="{{ route('doctor.notifications.index') }}">Notifications</a><a href="{{ route('password.change') }}">Change password</a><a href="{{ route('doctor.settings') }}">Settings</a></div>
        </details>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="workspace-logout" type="submit">Log out</button></form>
    </div>
</header>
<div class="dashboard-shell doctor-shell">
    <aside class="dashboard-rail">
        <div class="workspace-brand-block">
            <a class="dashboard-mark" href="{{ route('doctor.dashboard') }}">Little <span>Steps</span></a>
            <p class="dashboard-greeting">Professional workspace</p>
        </div>
        <details class="workspace-sidebar-menu" open>
            <summary><span>Workspace menu</span><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
            <nav class="dashboard-nav" aria-label="Doctor account navigation">
                <a href="{{ route('doctor.dashboard') }}" @if(request()->routeIs('doctor.dashboard', 'doctor.profile.*')) aria-current="page" @endif>Doctor profile</a>
                <a href="{{ route('doctor.consultations.online') }}" @if(request()->routeIs('doctor.consultations.online')) aria-current="page" @endif>Online consultation</a>
                <a href="{{ route('doctor.consultations.physical') }}" @if(request()->routeIs('doctor.consultations.physical')) aria-current="page" @endif>Physical consultation</a>
                @if(auth()->user()->role === 'approved_doctor')<a href="{{ route('doctor.appointments.index') }}" @if(request()->routeIs('doctor.appointments.*', 'doctor.prescriptions.*')) aria-current="page" @endif>Booked consultations</a>
                <a href="{{ route('doctor.recommendations.index') }}" @if(request()->routeIs('doctor.recommendations.*', 'doctor.activities.*')) aria-current="page" @endif>Activities</a>
                <a href="{{ route('doctor.revenue') }}" @if(request()->routeIs('doctor.revenue')) aria-current="page" @endif>Revenue</a>@endif
                <a href="{{ route('doctor.settings') }}" @if(request()->routeIs('doctor.settings')) aria-current="page" @endif>Settings</a>
            </nav>
        </details>
        <div class="workspace-sidebar-foot"><span class="workspace-status-dot" aria-hidden="true"></span><span>{{ auth()->user()->doctorProfile?->verificationLabel() ?? 'Professional account' }}</span></div>
    </aside>
    <main class="dashboard-main">
        <header class="dashboard-topbar">
            <div><small>Little Steps professional portal</small><h1>@yield('heading', 'Doctor dashboard')</h1></div>
        </header>
        @if(session('status'))<div class="site-feedback site-feedback--success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="site-feedback site-feedback--error" role="alert">@if(count($errors->all()) === 1){{ $errors->first() }}@else<strong>Please fix the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif</div>@endif
        @yield('doctor-content')
    </main>
</div>
<script>document.addEventListener('click',function(event){document.querySelectorAll('.profile-menu[open]').forEach(function(menu){if(!menu.contains(event.target))menu.removeAttribute('open')})});document.addEventListener('keydown',function(event){if(event.key==='Escape')document.querySelectorAll('.profile-menu[open]').forEach(function(menu){menu.removeAttribute('open')})});if (window.matchMedia('(max-width: 900px)').matches) { document.querySelectorAll('.workspace-sidebar-menu[open]').forEach(function (menu) { menu.removeAttribute('open'); }); }</script>
<script src="{{ asset('assets/js/ui.js') }}" defer></script>
</body>
</html>
