{{-- Account controls shared by every main-website header (public, activities and auth layouts). --}}
<div class="nav-account">
    @auth
        @php($accountUser = auth()->user())
        @if ($accountUser->hasRole(\App\Models\User::ROLE_PARENT))
            <a href="{{ route('dashboard') }}" aria-label="My dashboard" data-short-label="Dashboard">My dashboard</a>
        @elseif ($accountUser->canAccessAdminPortal())
            <a href="{{ route('admin.dashboard') }}" aria-label="Admin portal" data-short-label="Admin">Admin portal</a>
        @elseif ($accountUser->hasRole(\App\Models\User::ROLE_PENDING_DOCTOR, \App\Models\User::ROLE_APPROVED_DOCTOR))
            <a href="{{ route('doctor.dashboard') }}" aria-label="Doctor portal" data-short-label="Portal">Doctor portal</a>
        @endif
        <form class="nav-logout" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" aria-label="Log out" title="Log out">Log out</button>
        </form>
    @else
        <a class="nav-login" href="{{ route('login') }}" @if(request()->routeIs('login', 'admin.login', 'doctor.login')) aria-current="page" @endif>Log in</a>
        <a class="nav-register" href="{{ route('register') }}" @if(request()->routeIs('register', 'doctor.register')) aria-current="page" @endif>Register</a>
    @endauth
</div>
