<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="draft-owner" content="{{ auth()->id() }}">
    <title>@yield('title', 'My dashboard') | Little Steps</title>
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/interface.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}">
</head>
<body class="lms-body parent-workspace">
<header class="dashboard-site-bar">
    <a class="dashboard-site-link" href="{{ url('/') }}"><span aria-hidden="true">←</span> Back to main website</a>
    <span class="dashboard-site-label">Little Steps · Parent space</span>
    <div class="workspace-top-actions">
        @include('notifications.bell', ['indexRoute' => route('notifications.index'), 'readRouteName' => 'notifications.read', 'readAllRoute' => route('notifications.read-all')])
        <details class="profile-menu">
            <summary class="profile-trigger" aria-label="Open profile menu"><span class="profile-name">{{ auth()->user()->name }}</span></summary>
            <div class="profile-dropdown"><a href="{{ route('dashboard.profile') }}">Profile</a><a href="{{ route('dashboard.settings') }}">Settings</a><a href="{{ route('notifications.index') }}">Notifications</a></div>
        </details>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="workspace-logout" type="submit">Log out</button></form>
    </div>
</header>
<div class="dashboard-shell">
    <aside class="dashboard-rail">
        <div class="workspace-brand-block">
            <a class="dashboard-mark" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif title="Dashboard overview">Little <span>Steps</span></a>
            <p class="dashboard-greeting">Your private learning space</p>
        </div>
        <details class="workspace-sidebar-menu" open>
            <summary><span>Workspace menu</span><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
            <nav class="dashboard-nav" aria-label="Learning space navigation">
                <a href="{{ route('dashboard.progress') }}" @if(request()->routeIs('dashboard.progress')) aria-current="page" @endif>Activity Progress</a>
                <a href="{{ route('dashboard.recommendations') }}" @if(request()->routeIs('dashboard.recommendations')) aria-current="page" @endif>Recommended activities</a>
                <a href="{{ route('appointments.history') }}" @if(request()->routeIs('appointments.index', 'appointments.history', 'appointments.doctors-consulted', 'appointments.show', 'payments.history', 'consultations.mine', 'prescriptions.show')) aria-current="page" @endif>Consultation History</a>
                <a href="{{ route('dashboard.profile') }}" @if(request()->routeIs('dashboard.profile')) aria-current="page" @endif>Profile</a>
                <a href="{{ route('dashboard.settings') }}" @if(request()->routeIs('dashboard.settings')) aria-current="page" @endif>Settings</a>
            </nav>
        </details>
        <div class="workspace-sidebar-foot"><span class="workspace-status-dot" aria-hidden="true"></span><span>Private family space</span></div>
    </aside>
    <main class="dashboard-main {{ request()->routeIs('dashboard.progress') ? 'progress-page' : '' }}">
        <header class="dashboard-topbar">
            <div><small>Little Steps learning space</small><h1>@yield('heading', 'Welcome back')</h1></div>
        </header>
        @if(session('status'))<div class="site-feedback site-feedback--success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="site-feedback site-feedback--error" role="alert">{{ $errors->first() }}</div>@endif
        @yield('dashboard-content')
    </main>
</div>
<script>
document.addEventListener('click', function (event) { document.querySelectorAll('.profile-menu[open]').forEach(function (menu) { if (!menu.contains(event.target)) menu.removeAttribute('open'); }); });
document.addEventListener('keydown', function (event) { if (event.key === 'Escape') document.querySelectorAll('.profile-menu[open]').forEach(function (menu) { menu.removeAttribute('open'); }); });
if (window.matchMedia('(max-width: 900px)').matches) { document.querySelectorAll('.workspace-sidebar-menu[open]').forEach(function (menu) { menu.removeAttribute('open'); }); }
</script>
<script src="{{ asset('assets/js/ui.js') }}" defer></script>
</body>
</html>
