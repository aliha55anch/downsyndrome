<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ConsultationRequest;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Deleting a doctor account. Sign-in, personal contact details, files and public listing are removed for good.
 * The name and registration details stay, because appointments, payments and prescriptions belong to patients too.
 */
class DoctorAccountService
{
    /** Things that must be finished or cancelled first, so no family is left with a booking nobody will attend. */
    public function blockers(DoctorProfile $profile): array
    {
        $blockers = [];
        $appointments = $profile->appointments()
            ->whereIn('status', [Appointment::PENDING_PAYMENT, Appointment::PENDING_CONFIRMATION, Appointment::PENDING_CANCELLATION, Appointment::CONFIRMED, Appointment::RESCHEDULED])
            ->where('ends_at', '>', now('UTC'))->count();
        if ($appointments) {
            $blockers[] = $appointments.' upcoming appointment(s) must be completed or cancelled first.';
        }
        $requests = $profile->consultationRequests()
            ->whereIn('status', [ConsultationRequest::STATUS_PENDING, ConsultationRequest::STATUS_APPROVED])->count();
        if ($requests) {
            $blockers[] = $requests.' open consultation request(s) must be completed or cancelled first.';
        }

        return $blockers;
    }

    public function close(DoctorProfile $profile, User $admin): void
    {
        $files = DB::transaction(function () use ($profile, $admin): array {
            $locked = DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $user = User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            abort_if($user->closed_at !== null, 409, 'This account has already been deleted.');
            $blockers = $this->blockers($locked);
            abort_if($blockers !== [], 409, implode(' ', $blockers));

            $files = $locked->documents()->pluck('storage_path')->push($locked->profile_photo_path)->filter()->all();
            $locked->documents()->delete();
            $locked->appointmentSlots()->where('status', DoctorAppointmentSlot::OPEN)->update(['status' => DoctorAppointmentSlot::CLOSED]);
            $from = $locked->status;
            $locked->forceFill([
                'status' => DoctorProfile::STATUS_SUSPENDED, 'is_public' => false, 'availability_published_at' => null,
                'phone' => null, 'biography' => null, 'profile_photo_path' => null, 'workplace_address' => null,
                'suspension_reason' => 'Account deleted.', 'deletion_requested_at' => null,
            ])->save();
            $locked->history()->create([
                'actor_id' => $admin->id, 'event_type' => 'account_deleted', 'from_status' => $from,
                'to_status' => DoctorProfile::STATUS_SUSPENDED, 'created_at' => now(),
            ]);

            $user->notifications()->delete();
            $user->forceFill([
                'role' => User::ROLE_CLOSED, 'closed_at' => now(),
                // Frees the address for a new registration and stops password resets for the old one.
                'email' => 'deleted-'.$user->id.'-'.Str::lower(Str::random(8)).'@deleted.invalid',
                'password' => Str::random(64), 'remember_token' => null, 'email_verified_at' => null,
                'pending_email' => null, 'email_change_token_hash' => null, 'deletion_token_hash' => null,
            ])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            return $files;
        });

        Storage::disk('local')->delete($files);
    }
}
