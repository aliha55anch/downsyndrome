<?php

namespace App\Http\Middleware;

use App\Models\Activity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Doctors may only open their own activities, and may only change them while they are not under review or live. */
class EnsureOwnActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $activity = $request->route('activity');
        if ($activity === null) {
            return $next($request);
        }
        $activity = $activity instanceof Activity ? $activity : Activity::findOrFail($activity);
        abort_unless($activity->author_id === $request->user()->id, 404);

        $reading = $request->routeIs('doctor.activities.preview', 'doctor.activities.lessons.preview', 'doctor.activities.icon');
        if (! $reading && ! $activity->editableByAuthor()) {
            $reason = $activity->review_status === Activity::REVIEW_SUBMITTED
                ? 'This activity is waiting for review. Withdraw it first if you need to change it.'
                : 'This activity has been approved and can no longer be edited here. Contact the administrator to change it.';
            abort_unless($request->isMethod('GET'), 409, $reason);

            return redirect()->route('doctor.activities.index')->with('status', $reason);
        }

        return $next($request);
    }
}
