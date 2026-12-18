<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\EnsureApprovedDoctor;
use App\Http\Middleware\EnsurePortalPermission;
use App\Http\Middleware\PreventAuthenticatedPageCaching;
use App\Http\Middleware\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Uppcoder terminates TLS at its reverse proxy; trust forwarded HTTPS headers.
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [\Illuminate\Session\Middleware\AuthenticateSession::class, SecurityHeaders::class, PreventAuthenticatedPageCaching::class]);
        $middleware->validateCsrfTokens(except: ['webhooks/safepay']);
        // Signed-in users who open a guest page (login, register) go to their own portal.
        $middleware->redirectUsersTo(fn (\Illuminate\Http\Request $request) => match (true) {
            $request->user()?->hasRole(\App\Models\User::ROLE_PENDING_DOCTOR, \App\Models\User::ROLE_APPROVED_DOCTOR) => route('doctor.dashboard'),
            (bool) $request->user()?->canAccessAdminPortal() => route('admin.dashboard'),
            default => route('dashboard'),
        });
        // The admin portal has its own entry point: guests opening /admin (or any admin page) get the administrator sign-in.
        $middleware->redirectGuestsTo(fn (\Illuminate\Http\Request $request) => $request->is('admin', 'admin/*')
            ? route('admin.login')
            : route('login'));
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'doctor.approved' => EnsureApprovedDoctor::class,
            'permission' => EnsurePortalPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Configure exception reporting here.
    })
    ->create();
