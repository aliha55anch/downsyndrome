<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pages rendered for a signed-in user must not be reused from the browser cache
 * after logout (for example through the Back button), so HTML responses for
 * authenticated sessions are marked no-store.
 */
class PreventAuthenticatedPageCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }

        $isHtml = str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html');
        if ($isHtml && ($request->user() !== null || $request->routeIs('logout'))) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
