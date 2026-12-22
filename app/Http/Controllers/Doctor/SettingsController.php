<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A doctor can only ask for deletion here; an administrator decides. Nothing on this page deletes anything. */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('doctor.settings', ['profile' => $request->user()->doctorProfile()->firstOrFail()]);
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'current_password'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_if($profile->deletion_requested_at !== null, 409, 'Your request is already waiting for an administrator.');
        $profile->forceFill(['deletion_requested_at' => now(), 'deletion_reason' => $data['reason'] ?? null, 'deletion_response' => null])->save();
        $profile->history()->create(['actor_id' => $request->user()->id, 'event_type' => 'deletion_requested', 'from_status' => $profile->status, 'to_status' => $profile->status, 'created_at' => now()]);

        foreach (User::where('role', User::ROLE_ADMIN)->get() as $admin) {
            $admin->notify(new InAppNotification('Doctor account deletion requested', $request->user()->name.' asked to delete their account.', route('admin.doctors.show', $profile, false)));
        }

        return back()->with('status', 'Your request was sent. An administrator has to approve it before anything is deleted.');
    }

    public function withdrawDeletion(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_if($profile->deletion_requested_at === null, 409, 'There is no request to withdraw.');
        $profile->forceFill(['deletion_requested_at' => null, 'deletion_reason' => null])->save();
        $profile->history()->create(['actor_id' => $request->user()->id, 'event_type' => 'deletion_withdrawn', 'from_status' => $profile->status, 'to_status' => $profile->status, 'created_at' => now()]);

        return back()->with('status', 'Your deletion request was withdrawn.');
    }
}
