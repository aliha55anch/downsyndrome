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
        // An expired or damaged verification link leads to the page that can send a new one, not to a bare 403.
        $exceptions->render(fn (\Illuminate\Routing\Exceptions\InvalidSignatureException $exception, \Illuminate\Http\Request $request) => $request->routeIs('verification.verify')
            ? redirect()->route('verification.notice')->withErrors(['access' => 'This verification link has expired or is incomplete. Request a new one below.'])
            : null);

        // A form action that is not possible (something missing, already done, page open too long, too many tries)
        // returns to the same page with the reason, and keeps what was typed, instead of ending on an error page.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $exception, \Illuminate\Http\Request $request) {
            if ($request->isMethod('GET') || $request->expectsJson() || ! $request->hasSession() || $request->is('webhooks/*')) {
                return null;
            }
            $reason = match ($exception->getStatusCode()) {
                409, 422 => $exception->getMessage() ?: 'This is no longer possible because the item has changed. The latest status is shown on this page.',
                419 => 'This page was open for too long, so nothing was saved yet. Your text is still here; please send it again.',
                429 => 'Too many attempts in a short time. Wait a minute, then try again.',
                default => null,
            };

            return $reason === null ? null : back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->withErrors(['action' => $reason]);
        });
    })
    ->create();
