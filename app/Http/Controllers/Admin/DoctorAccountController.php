<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Notifications\InAppNotification;
use App\Services\DoctorAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Administrator-only decisions on doctor account deletion. */
class DoctorAccountController extends Controller
{
    public function __construct(private readonly DoctorAccountService $accounts) {}

    public function decide(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'response' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
            'password' => ['required_if:decision,approve', 'nullable', 'current_password'],
        ], ['response.required_if' => 'Tell the doctor why the request is not approved.', 'password.required_if' => 'Enter your password to delete this account.']);
        abort_if($doctorProfile->deletion_requested_at === null, 409, 'This doctor has no open deletion request.');

        if ($data['decision'] === 'approve') {
            $this->accounts->close($doctorProfile, $request->user());

            return redirect()->route('admin.doctors.index')->with('status', 'The doctor account was deleted.');
        }

        $doctorProfile->forceFill(['deletion_requested_at' => null, 'deletion_response' => $data['response']])->save();
        $doctorProfile->history()->create(['actor_id' => $request->user()->id, 'event_type' => 'deletion_rejected', 'from_status' => $doctorProfile->status, 'to_status' => $doctorProfile->status, 'reason' => $data['response'], 'created_at' => now()]);
        $doctorProfile->user?->notify(new InAppNotification('Account deletion not approved', $data['response'], route('doctor.settings', [], false)));

        return back()->with('status', 'The request was rejected and the doctor was told why.');
    }

    public function destroy(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $this->accounts->close($doctorProfile, $request->user());

        return redirect()->route('admin.doctors.index')->with('status', 'The doctor account was deleted.');
    }
}
