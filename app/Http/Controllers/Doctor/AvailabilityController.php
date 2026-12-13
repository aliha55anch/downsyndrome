<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\DoctorAppointmentSlot;
use App\Models\Appointment;
use App\Models\AppointmentSlotHold;
use App\Services\DoctorAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AvailabilityController extends Controller
{
    public function online(Request $request): View
    {
        return $this->consultationPage($request, 'online');
    }

    public function physical(Request $request): View
    {
        return $this->consultationPage($request, 'in_person');
    }

    /** One page per consultation type: its settings, open slots and reserved slots. */
    private function consultationPage(Request $request, string $type): View
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $option = $profile->consultationOptions()->where('type', $type)->first();
        $slots = $profile->appointmentSlots()->with('consultationOption')
            ->whereHas('consultationOption', fn ($query) => $query->where('type', $type))
            ->whereIn('status', [DoctorAppointmentSlot::OPEN, DoctorAppointmentSlot::BOOKED])
            ->where('ends_at', '>=', now('UTC'))
            ->orderBy('starts_at')->limit(200)->get();
        $activeAppointments = Appointment::with('patient')
            ->whereIn('doctor_appointment_slot_id', $slots->pluck('id'))
            ->holdingSeat()->orderBy('id')
            ->get()->groupBy('doctor_appointment_slot_id');
        $heldSlotIds = AppointmentSlotHold::whereIn('doctor_appointment_slot_id', $slots->pluck('id'))
            ->where('status', AppointmentSlotHold::HELD)->where('expires_at', '>', now('UTC'))
            ->pluck('doctor_appointment_slot_id')->all();
        // A slot stays open while it still has free seats; it moves to "reserved" only when it is full.
        $seatCounts = $slots->mapWithKeys(fn ($slot) => [$slot->id => $slot->seatsTaken()]);
        $isReserved = fn (DoctorAppointmentSlot $slot) => $seatCounts[$slot->id] >= (int) $slot->seats;

        return view('doctor.consultations', [
            'profile' => $profile,
            'type' => $type,
            'option' => $option,
            'openSlots' => $slots->reject($isReserved)->values(),
            'seatsTaken' => $seatCounts->all(),
            'reservedSlots' => $slots->filter($isReserved)->values(),
            'activeAppointments' => $activeAppointments,
            'heldSlotIds' => $heldSlotIds,
            'canPublishSlots' => $profile->isPubliclyBookable(),
            'hasRecurringHours' => $profile->availability_published_at !== null && $profile->availabilityPeriods()->exists(),
        ]);
    }

    /** Create or update the settings of a single consultation type without touching the other type. */
    public function saveConsultationOption(Request $request, string $type): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'duration_minutes' => ['required', 'integer', 'min:10', 'max:240'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ]);
        DB::transaction(function () use ($profile, $type, $data): void {
            DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $option = $profile->consultationOptions()->where('type', $type)->lockForUpdate()->first();
            if ($option && (int) $option->duration_minutes !== (int) $data['duration_minutes']
                && $profile->appointmentSlots()->where('consultation_option_id', $option->id)
                    ->whereIn('status', [DoctorAppointmentSlot::OPEN, DoctorAppointmentSlot::BOOKED])->where('ends_at', '>', now('UTC'))->exists()) {
                throw ValidationException::withMessages(['duration_minutes' => 'Close or finish existing slots before changing their consultation duration.']);
            }
            $profile->consultationOptions()->updateOrCreate(['type' => $type], [
                'duration_minutes' => $data['duration_minutes'],
                'fee' => ($data['fee'] ?? '') === '' ? null : $data['fee'],
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);
        });

        return back()->with('status', ($type === 'online' ? 'Online' : 'Physical').' consultation settings saved.');
    }

    /** The clinic or consultation address shown to patients for physical consultations. */
    public function saveLocation(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'workplace' => ['nullable', 'string', 'max:180'],
            'workplace_address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
        ]);
        $profile->update($data);

        return back()->with('status', 'Clinic location saved. New physical consultation slots use this address.');
    }

    /** Stops patients booking from recurring weekly hours saved with the previous scheduler. */
    public function stopRecurringHours(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $profile->forceFill(['availability_published_at' => null])->save();

        return back()->with('status', 'Recurring weekly hours are no longer bookable. Patients can book only the slots listed on this page.');
    }

    /** Edit the time (and meeting link) of an open slot that nobody has reserved. */
    public function updateAppointmentSlot(Request $request, DoctorAppointmentSlot $slot): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_unless($slot->doctor_profile_id === $profile->id, 404);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'starts_at' => ['required', 'date_format:H:i'],
            'meeting_url' => ['nullable', 'url', 'max:2048', 'regex:/^https:\/\//i'],
            'clinic_location' => ['nullable', 'string', 'max:500'],
        ]);
        $option = $slot->consultationOption()->firstOrFail();
        $clinic = trim((string) ($data['clinic_location'] ?? $slot->clinic_location ?? $profile->workplace_address));
        if ($option->type === 'in_person' && $clinic === '') {
            throw ValidationException::withMessages(['clinic_location' => 'Add a clinic location to the physical consultation slot.']);
        }
        if ($option->type === 'online' && blank($data['meeting_url'] ?? null)) {
            throw ValidationException::withMessages(['meeting_url' => 'An online slot must have its own secure HTTPS meeting URL.']);
        }
        $timezone = $profile->timezone ?: config('app.timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['starts_at'], $timezone);
        $end = $start->addMinutes((int) $option->duration_minutes);
        if ($start->lessThanOrEqualTo(CarbonImmutable::now($timezone))) {
            throw ValidationException::withMessages(['starts_at' => 'Appointment slots must start in the future.']);
        }

        DB::transaction(function () use ($slot, $profile, $option, $start, $end, $data, $clinic): void {
            DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $locked = DoctorAppointmentSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== DoctorAppointmentSlot::OPEN
                || Appointment::where('doctor_appointment_slot_id', $locked->id)->holdingSeat()->exists()) {
                throw ValidationException::withMessages(['slot' => 'This slot has been reserved and can no longer be edited.']);
            }
            if (AppointmentSlotHold::where('doctor_appointment_slot_id', $locked->id)->where('status', AppointmentSlotHold::HELD)->where('expires_at', '>', now('UTC'))->exists()) {
                throw ValidationException::withMessages(['slot' => 'A patient is reviewing this slot. Try again once their hold expires.']);
            }
            $this->ensureNoConflict($profile, $start, $end, $locked->id);
            $locked->update([
                'starts_at' => $start->utc(), 'ends_at' => $end->utc(), 'timezone' => $start->timezone->getName(),
                'meeting_url' => $option->type === 'online' ? $data['meeting_url'] : null,
                'clinic_location' => $option->type === 'in_person' ? $clinic : null,
            ]);
        }, attempts: 3);

        return back()->with('status', 'Slot updated.');
    }

    /** Rejects a time that overlaps another slot, an active appointment or a patient's active hold. */
    private function ensureNoConflict(DoctorProfile $profile, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreSlotId = null): void
    {
        if ($profile->unavailablePeriods()->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists()) {
            throw ValidationException::withMessages(['starts_at' => 'This slot overlaps an unavailable period.']);
        }
        $overlapsSlot = DoctorAppointmentSlot::where('doctor_profile_id', $profile->id)
            ->whereIn('status', [DoctorAppointmentSlot::OPEN, DoctorAppointmentSlot::BOOKED])
            ->when($ignoreSlotId, fn ($query) => $query->whereKeyNot($ignoreSlotId))
            ->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists();
        $overlapsAppointment = Appointment::where('doctor_profile_id', $profile->id)->holdingSeat()
            ->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists();
        $overlapsHold = AppointmentSlotHold::where('doctor_profile_id', $profile->id)->where('status', AppointmentSlotHold::HELD)
            ->where('expires_at', '>', now('UTC'))
            ->when($ignoreSlotId, fn ($query) => $query->where(fn ($holds) => $holds->whereNull('doctor_appointment_slot_id')->orWhere('doctor_appointment_slot_id', '!=', $ignoreSlotId)))
            ->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists();
        if ($overlapsSlot || $overlapsAppointment || $overlapsHold) {
            throw ValidationException::withMessages(['starts_at' => 'This time overlaps an existing slot, appointment, or active reservation.']);
        }
    }

    public function storeAppointmentSlot(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_unless($profile->isPubliclyBookable(), 403);
        $data = $request->validate([
            'consultation_option_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['nullable', 'date_format:H:i', 'after:starts_at'],
            'meeting_url' => ['nullable', 'url', 'max:2048', 'regex:/^https:\/\//i'],
            'clinic_location' => ['nullable', 'string', 'max:500'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $option = $profile->consultationOptions()->whereKey($data['consultation_option_id'])->where('is_active', true)->firstOrFail();
        // The end time follows from the consultation length when it is not given explicitly.
        $data['ends_at'] ??= CarbonImmutable::createFromFormat('!H:i', $data['starts_at'])->addMinutes((int) $option->duration_minutes)->format('H:i');
        if ($option->type === 'online' && blank($data['meeting_url'] ?? null)) {
            throw ValidationException::withMessages(['meeting_url' => 'An online slot must have its own secure HTTPS meeting URL.']);
        }
        $clinic = trim((string) ($data['clinic_location'] ?? $profile->workplace_address));
        if ($option->type === 'in_person' && $clinic === '') {
            throw ValidationException::withMessages(['clinic_location' => 'Add a clinic location to the physical consultation slot.']);
        }
        if ((int) CarbonImmutable::parse($data['date'].' '.$data['starts_at'], $profile->timezone)->diffInMinutes(CarbonImmutable::parse($data['date'].' '.$data['ends_at'], $profile->timezone)) !== (int) $option->duration_minutes) {
            throw ValidationException::withMessages(['ends_at' => 'The slot length must match the consultation duration ('.$option->duration_minutes.' minutes).']);
        }
        $timezone = $profile->timezone ?: config('app.timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['starts_at'], $timezone);
        $end = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['ends_at'], $timezone);
        if ($start->lessThanOrEqualTo(CarbonImmutable::now($timezone))) {
            throw ValidationException::withMessages(['starts_at' => 'Appointment slots must start in the future.']);
        }
        DB::transaction(function () use ($profile, $option, $start, $end, $timezone, $data, $clinic): void {
            DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $this->ensureNoConflict($profile, $start, $end);
            DoctorAppointmentSlot::create([
                'doctor_profile_id' => $profile->id, 'consultation_option_id' => $option->id,
                'starts_at' => $start->utc(), 'ends_at' => $end->utc(), 'timezone' => $timezone,
                'meeting_url' => $option->type === 'online' ? $data['meeting_url'] : null,
                'clinic_location' => $option->type === 'in_person' ? $clinic : null,
                'seats' => (int) ($data['seats'] ?? 1),
                'status' => DoctorAppointmentSlot::OPEN,
            ]);
        }, attempts: 3);
        return back()->with('status', 'Slot added and published to patients.');
    }

    /** Change how many seats a slot offers. It can never go below the seats parents already hold. */
    public function updateSlotSeats(Request $request, DoctorAppointmentSlot $slot): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_unless($slot->doctor_profile_id === $profile->id, 404);
        $data = $request->validate(['seats' => ['required', 'integer', 'min:1', 'max:50']]);
        DB::transaction(function () use ($slot, $data): void {
            $locked = DoctorAppointmentSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === DoctorAppointmentSlot::OPEN && $locked->starts_at->isFuture(), 409);
            $taken = $locked->seatsTaken();
            if ((int) $data['seats'] < $taken) {
                throw ValidationException::withMessages(['seats' => $taken.' '.($taken === 1 ? 'seat is' : 'seats are').' already booked or being paid for. Choose at least '.$taken.'.']);
            }
            $locked->update(['seats' => (int) $data['seats']]);
        });

        return back()->with('status', 'Seats updated. Parents now see '.$data['seats'].' in total for this slot.');
    }

    public function closeAppointmentSlot(Request $request, DoctorAppointmentSlot $slot): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_unless($slot->doctor_profile_id === $profile->id, 404);
        DB::transaction(function () use ($slot): void {
            $locked = DoctorAppointmentSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === DoctorAppointmentSlot::OPEN && $locked->starts_at->isFuture(), 409);
            if (AppointmentSlotHold::where('doctor_appointment_slot_id', $locked->id)->where('status', AppointmentSlotHold::HELD)->where('expires_at', '>', now('UTC'))->exists()) {
                throw ValidationException::withMessages(['slot' => 'A patient is reviewing this slot. Wait for their hold to expire before closing it.']);
            }
            if (Appointment::where('doctor_appointment_slot_id', $locked->id)->holdingSeat()->exists()) {
                throw ValidationException::withMessages(['slot' => 'This slot is attached to an active appointment and cannot be closed. Resolve that appointment first.']);
            }
            $locked->update(['status' => DoctorAppointmentSlot::CLOSED]);
        });
        return back()->with('status', 'Slot removed. Patients can no longer book it.');
    }

    public function saveConsultations(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'consultations' => ['nullable', 'array', 'max:2'],
            'consultations.*.type' => ['required', 'in:online,in_person', 'distinct'],
            'consultations.*.duration_minutes' => ['required', 'integer', 'min:10', 'max:240'],
            'consultations.*.fee' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'consultations.*.is_active' => ['nullable', 'boolean'],
        ]);
        if ($profile->appointments()->whereIn('status', \App\Models\Appointment::BLOCKING_STATUSES)->where('starts_at', '>', now('UTC'))->exists()) {
            throw ValidationException::withMessages(['consultations' => 'Consultation settings cannot be replaced while future appointments are active. Complete or resolve those appointments first.']);
        }
        DB::transaction(function () use ($profile, $data): void {
            DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ($profile->appointments()->holdingSeat()->where('ends_at', '>', now('UTC'))->exists()) {
                throw ValidationException::withMessages(['consultations' => 'Resolve active appointments before replacing consultation settings.']);
            }
            $profile->consultationOptions()->whereNotIn('type', array_column($data['consultations'] ?? [], 'type'))->update(['is_active' => false]);
            foreach (array_values($data['consultations'] ?? []) as $option) {
                $existing = $profile->consultationOptions()->where('type', $option['type'])->first();
                if ($existing && (int) $existing->duration_minutes !== (int) $option['duration_minutes']
                    && $profile->appointmentSlots()->where('consultation_option_id', $existing->id)->where('ends_at', '>', now('UTC'))
                        ->whereIn('status', [DoctorAppointmentSlot::OPEN, DoctorAppointmentSlot::BOOKED])->exists()) {
                    throw ValidationException::withMessages(['consultations' => 'Close existing slots before changing their consultation duration.']);
                }
                $profile->consultationOptions()->updateOrCreate(['type' => $option['type']], [
                    'type' => $option['type'], 'duration_minutes' => $option['duration_minutes'],
                    'fee' => ($option['fee'] ?? '') === '' ? null : $option['fee'], 'is_active' => (bool) ($option['is_active'] ?? false),
                ]);
            }
        });
        return back()->with('status', 'Consultation options saved.');
    }

    public function saveWeekly(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'periods' => ['nullable', 'array', 'max:42'],
            'periods.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'periods.*.starts_at' => ['required', 'date_format:H:i'],
            'periods.*.ends_at' => ['required', 'date_format:H:i', 'after:periods.*.starts_at'],
            'periods.*.breaks' => ['nullable', 'array', 'max:8'],
            'periods.*.breaks.*.label' => ['nullable', 'string', 'max:100'],
            'periods.*.breaks.*.starts_at' => ['required_with:periods.*.breaks', 'date_format:H:i'],
            'periods.*.breaks.*.ends_at' => ['required_with:periods.*.breaks', 'date_format:H:i'],
        ]);
        $periods = array_values($data['periods'] ?? []);
        $activeBookings = $profile->appointments()->whereIn('status', \App\Models\Appointment::BLOCKING_STATUSES)->where('starts_at', '>', now('UTC'))->get();
        foreach ($activeBookings as $booking) {
            $localStart = $booking->localStartsAt();
            $localEnd = $booking->localEndsAt();
            $matches = collect($periods)->filter(fn ($period) => (int) $period['day_of_week'] === $localStart->dayOfWeek)->contains(function ($period) use ($localStart, $localEnd): bool {
                $start = CarbonImmutable::parse($localStart->toDateString().' '.$period['starts_at'], $localStart->timezone);
                $end = CarbonImmutable::parse($localStart->toDateString().' '.$period['ends_at'], $localStart->timezone);
                if ($localStart->lessThan($start) || $localEnd->greaterThan($end)) return false;
                foreach ($period['breaks'] ?? [] as $break) {
                    $breakStart = CarbonImmutable::parse($localStart->toDateString().' '.$break['starts_at'], $localStart->timezone);
                    $breakEnd = CarbonImmutable::parse($localStart->toDateString().' '.$break['ends_at'], $localStart->timezone);
                    if ($localStart->lessThan($breakEnd) && $localEnd->greaterThan($breakStart)) return false;
                }
                return true;
            });
            if (! $matches) throw ValidationException::withMessages(['periods' => 'These hours would make an existing appointment unavailable. Keep its working period and break coverage, or contact support to resolve the booking first.']);
        }
        $byDay = [];
        foreach ($periods as $index => $period) {
            $start = $this->minutes($period['starts_at']);
            $end = $this->minutes($period['ends_at']);
            if ($end <= $start) {
                throw ValidationException::withMessages(["periods.$index.ends_at" => 'The end time must be after the start time.']);
            }
            foreach ($byDay[$period['day_of_week']] ?? [] as [$otherStart, $otherEnd]) {
                if ($start < $otherEnd && $end > $otherStart) {
                    throw ValidationException::withMessages(["periods.$index.starts_at" => 'Working periods on the same weekday cannot overlap.']);
                }
            }
            $byDay[$period['day_of_week']][] = [$start, $end];
            $breaks = array_values($period['breaks'] ?? []);
            usort($breaks, fn ($a, $b) => $this->minutes($a['starts_at']) <=> $this->minutes($b['starts_at']));
            $lastEnd = $start;
            foreach ($breaks as $break) {
                $breakStart = $this->minutes($break['starts_at']);
                $breakEnd = $this->minutes($break['ends_at']);
                if ($breakEnd <= $breakStart || $breakStart < $start || $breakEnd > $end || $breakStart < $lastEnd) {
                    throw ValidationException::withMessages(["periods.$index.breaks" => 'Breaks must be ordered, non-overlapping, and within their working period.']);
                }
                $lastEnd = $breakEnd;
            }
        }
        DB::transaction(function () use ($profile, $periods): void {
            $profile->availabilityPeriods()->delete();
            foreach ($periods as $period) {
                $breaks = $period['breaks'] ?? [];
                $saved = $profile->availabilityPeriods()->create([
                    'day_of_week' => $period['day_of_week'], 'starts_at' => $period['starts_at'], 'ends_at' => $period['ends_at'],
                ]);
                foreach ($breaks as $break) {
                    $saved->breaks()->create($break);
                }
            }
            $profile->forceFill(['availability_published_at' => null])->save();
        });
        return back()->with('status', 'Weekly availability saved as a draft. Review and publish it to make bookable times visible.');
    }

    public function publishWeekly(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        abort_unless($profile->isPubliclyBookable(), 403);
        if (! $profile->availabilityPeriods()->exists() || ! $profile->consultationOptions()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['availability' => 'Add at least one working period and one active consultation option before publishing.']);
        }
        $profile->forceFill(['availability_published_at' => now()])->save();
        return back()->with('status', 'Your current availability is published and can be booked.');
    }

    public function storeUnavailable(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $data = $request->validate([
            'type' => ['required', 'in:holiday,leave,temporary'], 'label' => ['nullable', 'string', 'max:150'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'all_day' => ['nullable', 'boolean'],
        ]);
        $zone = $profile->timezone ?: config('app.timezone');
        $start = CarbonImmutable::parse($data['starts_at'], $zone);
        $end = CarbonImmutable::parse($data['ends_at'], $zone);
        abort_if($start->isPast(), 422, 'Unavailable periods must start in the future.');
        DB::transaction(function () use ($profile, $data, $start, $end, $zone): void {
            DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $conflict = $profile->unavailablePeriods()->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['starts_at' => 'This period overlaps another saved unavailable period.']);
            }
            if (app(\App\Services\AppointmentAvailabilityService::class)->hasBlockingAppointment($profile, $start, $end)) {
                throw ValidationException::withMessages(['starts_at' => 'This time overlaps an active appointment. Resolve the booking before marking the doctor unavailable.']);
            }
            $profile->unavailablePeriods()->create([
                'type' => $data['type'], 'label' => $data['label'] ?? null, 'starts_at' => $start->utc(), 'ends_at' => $end->utc(),
                'all_day' => (bool) ($data['all_day'] ?? false), 'timezone' => $zone,
            ]);
        }, attempts: 3);
        return back()->with('status', 'Unavailable period saved.');
    }

    public function destroyUnavailable(Request $request, int $period): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $record = $profile->unavailablePeriods()->whereKey($period)->firstOrFail();
        abort_if($record->hasStarted(), 422, 'Past unavailable periods are retained as history.');
        $record->delete();
        return back()->with('status', 'Future unavailable period removed.');
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        return $hours * 60 + $minutes;
    }
}
