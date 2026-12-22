<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityEnrollment;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ActivityEnrollmentController extends Controller
{
    public function store(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($activity->isPublished(), 404);
        $user = $request->user();
        $data = $request->validate([
            'child_id' => [
                'nullable',
                'integer',
                Rule::exists('children', 'id')->where(fn ($query) => $query->where('user_id', $user->id)),
            ],
        ]);

        $children = $user->children()->orderBy('name')->get();
        if ($children->isEmpty()) {
            // Come back to this activity once the profile is saved.
            $request->session()->put('child_return_to', route('activities.show', $activity, false));

            return redirect()->route('dashboard.children.create')
                ->with('status', 'Add your child’s profile first, then enroll them in "'.$activity->title.'".');
        }

        $child = ! empty($data['child_id'])
            ? $children->firstWhere('id', (int) $data['child_id'])
            : ($children->count() === 1 ? $children->first() : null);
        if (! $child) {
            return redirect()->route('activities.show', $activity)
                ->withErrors(['child_id' => 'Choose which child you are enrolling.']);
        }

        try {
            $created = DB::transaction(function () use ($activity, $user, $child): bool {
                Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
                if ($user->activityEnrollments()->where('activity_id', $activity->id)->where('child_id', $child->id)->exists()) {
                    return false;
                }

                ActivityEnrollment::create([
                    'user_id' => $user->id,
                    'activity_id' => $activity->id,
                    'child_id' => $child->id,
                    'status' => 'enrolled',
                    'progress_percent' => 0,
                    'enrolled_at' => now(),
                ]);

                return true;
            });
        } catch (QueryException $exception) {
            if (! $user->activityEnrollments()->where('activity_id', $activity->id)->where('child_id', $child->id)->exists()) {
                throw $exception;
            }
            $created = false;
        }

        return redirect()->route('activities.index', ['tab' => 'my', 'child_id' => $child->id])
            ->with('status', $created ? 'Successfully enrolled '.$child->name.'.' : $child->name.' is already enrolled in this activity.');
    }
}
