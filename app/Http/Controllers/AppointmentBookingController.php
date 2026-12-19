<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentSlotHold;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorConsultationOption;
use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentBookingService;
use App\Services\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AppointmentBookingController extends Controller
{
    public function create(DoctorProfile $doctorProfile): View
    {
        abort_unless($doctorProfile->isPubliclyBookable(), 404);
        if (auth()->user()->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR)) {
            return view('appointments.doctor-booking-restricted', ['profile' => $doctorProfile->load('user')]);
        }

        abort_unless(auth()->user()->hasRole(User::ROLE_PARENT), 403);
        // Days with published times, so parents never have to guess a date. Live availability is still checked per day.
        $openDates = $doctorProfile->appointmentSlots()->where('status', DoctorAppointmentSlot::OPEN)->where('starts_at', '>', now('UTC'))
            ->orderBy('starts_at')->limit(120)->get()
            ->groupBy('consultation_option_id')
            ->map(fn ($slots) => $slots->map(fn (DoctorAppointmentSlot $slot) => $slot->localStartsAt()->toDateString())->unique()->take(8)->values());

        return view('appointments.create', [
            'profile' => $doctorProfile->load(['user', 'consultationOptions' => fn ($q) => $q->where('is_active', true)]),
            'idempotencyKey' => (string) Str::uuid(),
            'openDates' => $openDates,
        ]);
    }


    /** Parents browse upcoming appointment slots (one patient each) and filter by doctor, specialty, date and consultation type. */
    public function browse(Request $request, AppointmentBookingService $booking)
    {
        $filters = $request->validate([
            'doctor' => ['nullable', 'integer'], 'specialty' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', 'in:online,in_person'],
        ]);
        // Free reservations whose payment time ran out, so their slots show as available again.
        $booking->expireOverdue();
        $now = now('UTC');
        $slots = DoctorAppointmentSlot::query()
            ->with(['doctorProfile.user', 'doctorProfile.specialties', 'consultationOption'])
            ->select('doctor_appointment_slots.*')
            ->whereIn('doctor_appointment_slots.status', [DoctorAppointmentSlot::OPEN, DoctorAppointmentSlot::BOOKED])
            ->where('doctor_appointment_slots.starts_at', '>', $now)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('doctor_unavailable_periods')
                ->whereColumn('doctor_unavailable_periods.doctor_profile_id', 'doctor_appointment_slots.doctor_profile_id')
                ->whereColumn('doctor_unavailable_periods.starts_at', '<', 'doctor_appointment_slots.ends_at')
                ->whereColumn('doctor_unavailable_periods.ends_at', '>', 'doctor_appointment_slots.starts_at'))
            ->whereHas('doctorProfile', fn ($q) => $q->publiclyBookable())
            ->whereHas('consultationOption', fn ($q) => $q->where('is_active', true)->when($filters['type'] ?? null, fn ($t, $type) => $t->where('type', $type)))
            ->when($filters['doctor'] ?? null, fn ($q, $id) => $q->where('doctor_profile_id', $id))
            ->when($filters['specialty'] ?? null, fn ($q, $id) => $q->whereHas('doctorProfile.specialties', fn ($sp) => $sp->where('medical_specialties.id', $id)))
            ->when($filters['date'] ?? null, function ($q, string $date): void {
                // The date is the calendar day in the doctor's own timezone.
                $q->where(function ($day) use ($date): void {
                    foreach (DoctorProfile::query()->publiclyBookable()->distinct()->pluck('timezone') as $tz) {
                        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz ?: config('app.timezone'));
                        $day->orWhere(fn ($one) => $one->where('doctor_appointment_slots.timezone', $tz)
                            ->where('doctor_appointment_slots.starts_at', '>=', $start->utc())->where('doctor_appointment_slots.starts_at', '<', $start->addDay()->utc()));
                    }
                });
            })
            ->orderBy('doctor_appointment_slots.starts_at')->paginate(12)->withQueryString();
        $slots->getCollection()->each(fn (DoctorAppointmentSlot $slot) => $slot->setAttribute('booking_state', $slot->bookingState()));

        return view('appointments.browse', [
            'slots' => $slots, 'filters' => $filters,
            'doctors' => DoctorProfile::query()->publiclyBookable()->with('user')->get()->sortBy(fn ($d) => $d->user->name)->values(),
            'specialties' => MedicalSpecialty::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /** Payment page with the server-controlled countdown for a reserved time slot. */
    public function pay(Request $request, Appointment $appointment, AppointmentBookingService $booking)
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);
        $booking->expireOverdue(null, $appointment->id);
        $appointment->refresh()->load(['doctorProfile.user', 'payments', 'doctorSlot']);

        if ($appointment->status === Appointment::PENDING_CONFIRMATION) {
            return redirect()->route('appointments.show', $appointment);
        }

        if (in_array($appointment->status, [Appointment::CONFIRMED, Appointment::RESCHEDULED], true)) {
            return redirect()->route('appointments.show', $appointment)->with('status', 'Payment received. Your appointment is confirmed.');
        }

        return view('appointments.pay', ['appointment' => $appointment, 'payment' => $appointment->payments->sortByDesc('id')->first()]);
    }

    /** Small JSON endpoint the countdown uses; it also releases the slot the moment the time is up. */
    public function payStatus(Request $request, Appointment $appointment, AppointmentBookingService $booking)
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);
        $booking->expireOverdue(null, $appointment->id);
        $appointment->refresh();
        $remaining = $appointment->status === Appointment::PENDING_PAYMENT ? max(0, (int) ceil(now('UTC')->floatDiffInSeconds($appointment->holdExpiresAtUtc(), false))) : 0;

        return response()->json(['status' => $appointment->status, 'remaining_seconds' => $remaining]);
    }

    /** The parent gives the reserved time slot back before paying. */
    public function releasePayment(Request $request, Appointment $appointment, AppointmentBookingService $booking)
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);
        \Illuminate\Support\Facades\DB::transaction(function () use ($appointment, $booking): void {
            $appointment->payments()->lockForUpdate()->get();
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === Appointment::PENDING_PAYMENT) {
                $booking->release($locked, 'payment_abandoned_slot_released', PaymentTransaction::CANCELLED);
            }
        }, attempts: 3);

        return redirect()->route('appointments.browse')->with('status', 'Your reserved time was released. Choose another time whenever you are ready.');
    }

    public function slots(Request $request, DoctorProfile $doctorProfile, AppointmentAvailabilityService $availability)
    {
        abort_unless($doctorProfile->isPubliclyBookable(), 404);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'consultation_option_id' => ['required', 'integer']]);
        $option = DoctorConsultationOption::whereKey($data['consultation_option_id'])->where('doctor_profile_id', $doctorProfile->id)->where('is_active', true)->firstOrFail();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], $doctorProfile->timezone);
        return response()->json(['slots' => $availability->slotsForDate($doctorProfile, $option, $date)->map(fn ($slot) => ['value' => $slot['value'], 'label' => $slot['label'], 'slot_id' => $slot['doctor_appointment_slot_id'], 'clinic_location' => $slot['clinic_location']])]);
    }

    public function review(Request $request, DoctorProfile $doctorProfile, AppointmentBookingService $booking): View
    {
        abort_unless($request->user()->hasRole(User::ROLE_PARENT), 403);
        abort_unless($doctorProfile->isPubliclyBookable(), 404);
        $data = $request->validate([
            'consultation_option_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'idempotency_key' => ['required', 'uuid'],
            'doctor_appointment_slot_id' => ['nullable', 'integer'],
        ]);
        $option = DoctorConsultationOption::whereKey($data['consultation_option_id'])
            ->where('doctor_profile_id', $doctorProfile->id)->where('is_active', true)->firstOrFail();
        $localStart = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i', $data['starts_at'], $doctorProfile->timezone);
        $hold = $booking->reserveSlot($request->user(), $doctorProfile->id, $option->id, $localStart, $data['idempotency_key'], isset($data['doctor_appointment_slot_id']) ? (int) $data['doctor_appointment_slot_id'] : null);

        return view('appointments.review', [
            'profile' => $doctorProfile->load('user'), 'option' => $option, 'localStart' => $localStart, 'hold' => $hold->load('doctorSlot'),
            'idempotencyKey' => $data['idempotency_key'],
        ]);
    }

    public function releaseSlot(Request $request, AppointmentSlotHold $hold, AppointmentBookingService $booking)
    {
        abort_unless($hold->patient_user_id === $request->user()->id, 404);
        $profile = $hold->doctorProfile;
        $booking->releaseSlotHold($request->user(), $hold);
        return redirect()->route('appointments.create', $profile)->with('status', 'Your temporary time hold was released. Choose another available slot.');
    }

    public function store(Request $request, DoctorProfile $doctorProfile, AppointmentBookingService $booking)
    {
        $data = $request->validate([
            'consultation_option_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'idempotency_key' => ['required', 'uuid'],
            'doctor_appointment_slot_id' => ['nullable', 'integer'],
        ]);
        abort_unless($doctorProfile->isPubliclyBookable(), 404);
        abort_unless($doctorProfile->hasPublishedAvailability(), 404);
        $localStart = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i', $data['starts_at'], $doctorProfile->timezone);
        abort_unless($request->user()->hasRole(User::ROLE_PARENT), 403);
        // The same form can be sent again with another time (browser Back from the payment page). Never answer
        // that with the earlier booking: point to the time still reserved, or start a fresh booking.
        $earlier = Appointment::where('patient_user_id', $request->user()->id)->where('idempotency_key', $data['idempotency_key'])->first();
        if ($earlier && ! $earlier->startsAtUtc()->equalTo($localStart->utc())) {
            $booking->expireOverdue(null, $earlier->id);
            if ($earlier->fresh()->status === Appointment::PENDING_PAYMENT) {
                return redirect()->route('appointments.pay', $earlier)->withErrors([
                    'appointment' => 'You still have '.$earlier->localStartsAt()->format('D, M j').' at '.$earlier->localStartsAt()->format('g:i A').' reserved. Pay for it here, or release it first and then choose a different time.',
                ]);
            }
            $data['idempotency_key'] = (string) Str::uuid();
        }
        $result = $booking->book($request->user(), $doctorProfile->id, (int) $data['consultation_option_id'], $localStart, $data['idempotency_key'], isset($data['doctor_appointment_slot_id']) ? (int) $data['doctor_appointment_slot_id'] : null);
        $appointment = $result['appointment'];
        if ($result['ended'] ?? false) {
            return redirect()->route('appointments.create', $doctorProfile)
                ->withErrors(['appointment' => 'This booking attempt has ended. Choose an available time to start a new booking.']);
        }
        if ($appointment->status === Appointment::PENDING_PAYMENT) {
            return redirect()->route('appointments.pay', $appointment);
        }
        return redirect()->route('appointments.show', $appointment)->with('status', $appointment->status === Appointment::CONFIRMED ? 'Your appointment is confirmed.' : 'Your booking is being processed.');
    }

    public function paymentReturn(Request $request, Appointment $appointment)
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);

        // Safepay's browser redirect is not proof of payment. Once the signed
        // webhook has marked the payment paid, send the patient to the booked
        // appointment page. Until then, show a waiting page that checks again.
        $payment = $appointment->payments()->latest('id')->first();
        if ($payment?->status === PaymentTransaction::PAID) {
            return redirect()->route('appointments.show', $appointment);
        }

        return view('appointments.payment-return', [
            'appointment' => $appointment->load(['doctorProfile.user', 'payments']),
            'checkoutWasCancelled' => false,
        ]);
    }

    public function paymentCancel(Request $request, Appointment $appointment): View
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);
        return view('appointments.payment-return', [
            'appointment' => $appointment->load(['doctorProfile.user', 'payments']),
            'checkoutWasCancelled' => true,
        ]);
    }

    public function retryPayment(Request $request, Appointment $appointment, PaymentService $payments)
    {
        abort_unless($request->user()->id === $appointment->patient_user_id, 404);

        $payment = $appointment->payments()->where('status', PaymentTransaction::PENDING)->latest('id')->first();
        if (! $payment || $appointment->status !== Appointment::PENDING_PAYMENT || ! $appointment->holdExpiresAtUtc()?->isFuture()) {
            return redirect()->route('appointments.payment.return', $appointment)
                ->withErrors(['payment' => 'This payment hold has expired or is already complete. Check the appointment status before trying again.']);
        }

        try {
            $payment = $payments->refreshPendingSafepayCheckout(
                $payment,
                route('appointments.payment.return', $appointment, absolute: true),
                route('appointments.payment.cancel', $appointment, absolute: true),
            );
        } catch (Throwable $exception) {
            report($exception);
            return redirect()->route('appointments.payment.return', $appointment)
                ->withErrors(['payment' => 'Safepay could not restart checkout. No new payment was submitted. Please try again or contact support.']);
        }

        if ($payment->status === PaymentTransaction::PENDING && $payment->checkout_url) {
            return redirect()->away($payment->checkout_url);
        }

        return redirect()->route('appointments.payment.return', $appointment)
            ->with('status', 'The payment status changed while checkout was being refreshed. Review the latest status below.');
    }
}

