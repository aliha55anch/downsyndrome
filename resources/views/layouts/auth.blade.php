<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="draft-owner" content="{{ auth()->id() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Little Steps') | Little Steps</title>
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/interface.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/support-chatbot.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}">
</head>
<body class="auth-page">
    <header class="navbar auth-navbar">
        <div class="container nav-inner">
            <a class="logo" href="{{ url('/') }}">Little <span>Steps</span></a>
            <button class="menu-btn" type="button" aria-label="Open menu" aria-expanded="false" data-menu-toggle>Menu</button>
            <nav class="nav-links" data-main-nav aria-label="Main navigation">
                <a href="{{ url('/') }}">Home</a>
                <a href="{{ route('about') }}">About</a>
                <a href="{{ route('activities.index') }}">Activities</a>
                <a href="{{ route('doctors.index') }}">Professional Consultancy</a>
                <a href="{{ route('contact.create') }}">Contact</a>
            </nav>
            @include('partials.site-account')
        </div>
    </header>

    <main class="auth-main">
        <div class="container auth-shell @yield('shell_class', 'auth-shell--simple')">
            <section class="auth-panel" aria-label="Account access">
                <div class="auth-card @yield('card_class')">
                    <div class="auth-card-head">
                        <span class="auth-role">@yield('role_label', 'Family &amp; caregiver')</span>
                        <h2>@yield('form_heading', 'Welcome back')</h2>
                        <p>@yield('form_subheading', 'Sign in to continue to your Little Steps account.')</p>
                    </div>

                    @if (session('status'))
                        <div class="site-feedback site-feedback--success auth-alert" role="status">{{ session('status') }}</div>
                    @endif

                    @if ($errors->any())
                        <div class="site-feedback site-feedback--error auth-alert" role="alert">
                            <strong>{{ $errors->has('credentials') ? 'Sign-in unsuccessful.' : ($errors->has('access') ? 'Account access issue.' : 'Please check the form.') }}</strong>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </div>

                @hasSection('switch_text')
                    <p class="auth-switch">@yield('switch_text')</p>
                @endif
            </section>
        </div>
    </main>

    <footer class="auth-footer">
        <div class="container auth-footer-inner">
            <span>&copy; {{ date('Y') }} Little Steps</span>
            <span class="auth-footer-links">
                <a href="{{ url('/') }}">Home</a>
                <a href="{{ route('activities.index') }}">Activities</a>
                <a href="{{ route('doctors.index') }}">Doctors</a>
                <a href="{{ route('contact.create') }}">Contact</a>
            </span>
        </div>
    </footer>

    <script>
        document.querySelectorAll('[data-toggle-password]').forEach(function (toggle) {
            var field = document.getElementById(toggle.dataset.togglePassword);
            if (!field) return;

            toggle.addEventListener('click', function () {
                var visible = field.type === 'password';
                field.type = visible ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', visible ? 'true' : 'false');
                toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            });
        });

        var menuToggle = document.querySelector('[data-menu-toggle]');
        var mainNav = document.querySelector('[data-main-nav]');
        if (menuToggle && mainNav) {
            menuToggle.addEventListener('click', function () {
                var open = mainNav.classList.toggle('open');
                menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }

        document.addEventListener('click', function (event) {
            document.querySelectorAll('.profile-menu[open]').forEach(function (menu) {
                if (!menu.contains(event.target)) menu.removeAttribute('open');
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('.profile-menu[open]').forEach(function (menu) {
                    menu.removeAttribute('open');
                });
            }
        });
    </script>
<script src="{{ asset('assets/js/ui.js') }}" defer></script>
@include('partials.support-chatbot')
<script src="{{ asset('assets/js/support-chatbot.js') }}" defer></script>
</body>
</html>
