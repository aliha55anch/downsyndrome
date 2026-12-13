<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Doctor portal landing page: essential profile details, verification status and documents. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $profile = $request->user()->doctorProfile()->with([
            'currentDocuments' => fn ($query) => $query->orderBy('document_type'),
            'history.actor',
        ])->firstOrFail();
        app(\App\Services\AppointmentBookingService::class)->expireOverdue(doctorProfileId: $profile->id);

        $missingRequirements = $profile->missingRequirements();
        $profileComplete = collect(DoctorProfile::REQUIRED_PROFILE_FIELDS)->keys()
            ->every(fn (string $field) => ! blank($profile->{$field}));
        $documents = $profile->currentDocuments->keyBy('document_type');
        $documentsComplete = collect(DoctorProfile::REQUIRED_DOCUMENTS)->keys()
            ->every(fn (string $type) => isset($documents[$type]) && $documents[$type]->status !== 'rejected');
        $state = $profile->verificationState();

        return view('doctor.dashboard', [
            'profile' => $profile,
            'user' => $request->user(),
            'state' => $state,
            'missingRequirements' => $missingRequirements,
            'profileComplete' => $profileComplete,
            'documentsComplete' => $documentsComplete,
            'canSubmit' => in_array($state, ['not_submitted', DoctorProfile::STATUS_REJECTED], true) && $missingRequirements === [],
            'isApproved' => $request->user()->hasRole(User::ROLE_APPROVED_DOCTOR)
                && $profile->status === DoctorProfile::STATUS_APPROVED,
            'upcomingCount' => $profile->appointments()
                ->whereIn('status', \App\Models\Appointment::BLOCKING_STATUSES)
                ->where('starts_at', '>=', now('UTC'))->count(),
        ]);
    }
}
