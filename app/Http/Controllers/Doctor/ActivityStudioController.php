<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A doctor's own activities and their submission for administrator approval. */
class ActivityStudioController extends Controller
{
    public function index(Request $request): View
    {
        return view('doctor.activities.index', [
            'activities' => Activity::where('author_id', $request->user()->id)->withCount('lessons')->latest('updated_at')->paginate(12),
        ]);
    }

    public function submit(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($activity->author_id === $request->user()->id, 404);
        abort_unless($activity->editableByAuthor(), 409, 'This activity has already been submitted.');
        abort_unless($activity->video_path || $activity->youtube_url || $activity->sections()->exists(), 409, 'Add at least one section or a video before submitting.');

        $activity->forceFill([
            'status' => Activity::STATUS_DRAFT, 'published_at' => null,
            'review_status' => Activity::REVIEW_SUBMITTED, 'submitted_at' => now(), 'review_note' => null,
        ])->save();

        $reviewers = User::where('role', User::ROLE_ADMIN)
            ->orWhere(fn ($query) => $query->where('role', User::ROLE_STAFF)->whereHas('permissions', fn ($permissions) => $permissions->where('permission', 'activities')))
            ->get();
        foreach ($reviewers as $reviewer) {
            $reviewer->notify(new InAppNotification('Activity waiting for review', $request->user()->name.' submitted "'.$activity->title.'".', route('admin.activities.index', [], false)));
        }

        return redirect()->route('doctor.activities.index')->with('status', 'Submitted for review. Families will see it only after an administrator approves it.');
    }

    public function withdraw(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($activity->author_id === $request->user()->id, 404);
        abort_unless($activity->review_status === Activity::REVIEW_SUBMITTED, 409, 'This activity is no longer waiting for review.');
        $activity->forceFill(['review_status' => Activity::REVIEW_DRAFT, 'submitted_at' => null])->save();

        return redirect()->route('doctor.activities.index')->with('status', 'Withdrawn. You can edit it again.');
    }
}
