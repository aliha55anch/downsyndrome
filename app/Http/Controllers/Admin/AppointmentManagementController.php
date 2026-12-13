<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DoctorConsultationOption;
use App\Models\DoctorProfile;
use App\Services\AppointmentAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AppointmentManagementController extends Controller
{
    public function index(Request $request): View
    {
        app(\App\Services\AppointmentBookingService::class)->expireOverdue();
        $query = Appointment::with(['patient', 'doctorProfile.user', 'payments']);
        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')));
        $query->when($request->filled('payment_status'), fn ($q) => $q->whereHas('payments', fn ($p) => $p->where('status', $request->string('payment_status'))));
        $query->when($request->filled('date'), fn ($q) => $q->whereDate('starts_at', $request->date('date')));
        $query->when($request->filled('search'), fn ($q) => $q->where(fn ($sub) => $sub->whereHas('patient', fn ($u) => $u->where('name', 'like', '%'.$request->search.'%'))->orWhereHas('doctorProfile.user', fn ($u) => $u->where('name', 'like', '%'.$request->search.'%'))));
        $appointments = $query->orderByDesc('starts_at')->paginate(25)->withQueryString();
        return view('admin.appointments.index', compact('appointments'));
    }

    public function show(Appointment $appointment): View
    {
        return view('admin.appointments.show', ['appointment' => $appointment->load(['patient', 'doctorProfile.user', 'payments.refunds', 'events', 'emailOutbox.recipient', 'cancellationRequest.requester', 'cancellationRequest.reviewer', 'refundCases'])]);
    }

    public function resolve(Request $request, Appointment $appointment, AppointmentAvailabilityService $availability)
    {
        $data = $request->validate(['decision' => ['required', 'in:confirm,cancel']]);
        DB::transaction(function () use ($request, $appointment, $data, $availability): void {
            $profile = DoctorProfile::whereKey($appointment->doctor_profile_id)->lockForUpdate()->firstOrFail();
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Appointment::PENDING_CONFIRMATION) abort(409);
            $from = $locked->status;
            if ($data['decision'] === 'confirm') {
                if ($locked->amount_minor > 0 && ! $locked->payments()->whereIn('status', ['paid', 'partially_refunded'])->whereNotNull('paid_at')->exists()) {
                    throw ValidationException::withMessages(['decision' => 'A verified payment is required before confirming this appointment.']);
                }
                $option = DoctorConsultationOption::where('doctor_profile_id', $profile->id)->where('type', $locked->consultation_type)->where('is_active', true)->first();
                if (! $option) {
                    throw ValidationException::withMessages(['decision' => 'The original slot is no longer available. Cancel this booking and contact the patient about the captured payment.']);
                }
                $attributes = app(\App\Services\AppointmentBookingService::class)->replacementSlotAttributes($locked, $profile, $option, $locked->localStartsAt());
                $locked->update($attributes + ['status' => Appointment::CONFIRMED, 'hold_expires_at' => null]);
            } else {
                $locked->update(['status' => Appointment::CANCELLED, 'slot_lock_key' => null, 'meeting_link' => null, 'hold_expires_at' => null, 'cancelled_by' => $request->user()->id, 'cancellation_reason' => 'Cancelled during manual review of a late payment. Refund review requested.']);
                app(\App\Services\AppointmentRefundCaseService::class)->requestRemainingAmount($locked, $request->user(), $locked->cancellation_reason);
            }
            $locked->events()->create(['actor_user_id' => $request->user()->id, 'event_type' => 'admin_resolved_late_payment', 'from_status' => $from, 'to_status' => $locked->fresh()->status, 'details' => ['decision' => $data['decision'], 'payment_remains_recorded' => true], 'created_at' => now()]);
        }, attempts: 3);
        $fresh = $appointment->fresh();
        app(\App\Services\AppointmentMeetingService::class)->provision($fresh);
        $event = $fresh->status === Appointment::CONFIRMED ? 'appointment_confirmed' : 'appointment_cancelled';
        app(\App\Services\AppointmentEmailDispatcher::class)->dispatch($fresh, $event);
        app(\App\Services\AppointmentLifecycleNotifier::class)->notify($fresh, $event, 'Appointment review completed',
            'Appointment LS-APT-'.$fresh->id.' is now '.$fresh->status.'.', true);
        return back()->with('status', 'Late payment booking review saved. The payment record remains unchanged.');
    }
}
