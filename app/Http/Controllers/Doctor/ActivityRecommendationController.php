<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityRecommendation;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Approved doctors recommend published activities to patients they have actually seen or are booked to see. */
class ActivityRecommendationController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $patients = $this->patients($profile)->orderBy('name')->get();
        $selectedPatient = $patients->firstWhere('id', $request->integer('patient'));
        $search = trim((string) $request->query('search'));
        $area = (string) $request->query('area');

        return view('doctor.activities.recommend', [
            'patients' => $patients,
            'selectedPatient' => $selectedPatient,
            'activities' => Activity::published()
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->where('title', 'like', "%{$search}%")->orWhere('short_description', 'like', "%{$search}%")))
                ->when($area !== '', fn (Builder $query) => $query->where('development_area', $area))
                ->orderBy('title')->paginate(8)->withQueryString(),
            'areas' => Activity::published()->distinct()->orderBy('development_area')->pluck('development_area'),
            'sent' => ActivityRecommendation::with(['activity', 'patient'])->where('doctor_profile_id', $profile->id)
                ->when($selectedPatient, fn (Builder $query) => $query->where('patient_user_id', $selectedPatient->id))
                ->latest()->limit(30)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'patient_user_id' => ['required', 'integer'],
            'activity_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['patient_user_id' => 'patient']);
        $patient = $this->patients($profile)->whereKey($data['patient_user_id'])->first();
        abort_unless($patient, 404);
        $activity = Activity::published()->findOrFail($data['activity_id']);

        $recommendation = ActivityRecommendation::updateOrCreate(
            ['doctor_profile_id' => $profile->id, 'patient_user_id' => $patient->id, 'activity_id' => $activity->id],
            ['note' => $data['note'] ?? null]
        );
        if ($recommendation->wasRecentlyCreated) {
            $patient->notify(new InAppNotification(
                'New activity recommendation',
                trim($profile->professional_title.' '.$request->user()->name).' recommended "'.$activity->title.'".',
                route('dashboard.recommendations', [], false)
            ));
        }

        return back()->with('status', '"'.$activity->title.'" recommended to '.$patient->name.'.');
    }

    public function destroy(Request $request, ActivityRecommendation $recommendation): RedirectResponse
    {
        abort_unless($recommendation->doctor_profile_id === $request->user()->doctorProfile()->firstOrFail()->id, 404);
        $recommendation->delete();

        return back()->with('status', 'Recommendation removed.');
    }

    private function patients(DoctorProfile $profile): Builder
    {
        return User::query()->where('role', User::ROLE_PARENT)->whereIn('id', Appointment::query()
            ->where('doctor_profile_id', $profile->id)
            ->whereIn('status', [Appointment::CONFIRMED, Appointment::RESCHEDULED, Appointment::PENDING_CANCELLATION, Appointment::COMPLETED])
            ->select('patient_user_id'));
    }
}
