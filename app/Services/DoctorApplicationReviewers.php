<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\User;
use App\Notifications\DoctorVerificationNotification;
use App\Support\SafeMail;

/** Tells everyone who can review doctor applications that one is ready. */
class DoctorApplicationReviewers
{
    public function notifySubmitted(DoctorProfile $profile): void
    {
        $reviewers = User::query()->where('role', User::ROLE_ADMIN)
            ->orWhere(fn ($query) => $query->where('role', User::ROLE_STAFF)->whereHas('permissions', fn ($permissions) => $permissions->where('permission', 'doctors')))
            ->get();
        $doctor = $profile->user()->firstOrFail();
        foreach ($reviewers as $reviewer) {
            SafeMail::send(fn () => $reviewer->notify(new DoctorVerificationNotification(
                'Doctor application ready for review',
                $doctor->name.' submitted a doctor verification application.',
                route('admin.doctors.show', $profile),
            )));
        }
    }
}
