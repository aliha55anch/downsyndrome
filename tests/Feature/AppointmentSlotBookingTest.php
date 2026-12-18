<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** One doctor + one time slot + one patient + one appointment, with the 3-minute payment window. */
class AppointmentSlotBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google_apps_script.web_app_url' => '', 'services.google_apps_script.shared_secret' => '',
            'services.safepay.environment' => 'sandbox', 'services.safepay.production_enabled' => false,
            'services.safepay.api_key' => 'sandbox-key', 'services.safepay.secret_key' => 'sandbox-secret',
            'services.safepay.webhook_secret' => 'sandbox-webhook',
        ]);
        $this->doctor = $this->user('Slot Doctor', User::ROLE_APPROVED_DOCTOR);
        $this->profile = $this->doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics',
            'qualification' => 'MBBS', 'institution' => 'Test University', 'years_experience' => 7, 'city' => 'Lahore',
            'license_number' => 'SLOT-'.Str::upper(Str::random(10)), 'issuing_authority' => 'Council',
            'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
            'availability_published_at' => now(),
        ]);
    }

    public function test_doctor_slots_have_no_seat_setting_and_always_take_one_patient(): void
    {
        $this->assertFalse(Schema::hasColumn('doctor_appointment_slots', 'seats'));
        $this->assertFalse(Route::has('doctor.availability.slots.seats'));
        $option = $this->profile->consultationOptions()->create(['type' => 'online', 'duration_minutes' => 30, 'fee' => 0, 'is_active' => true]);
        $date = CarbonImmutable::now('Asia/Karachi')->addDays(3)->toDateString();
        $this->actingAs($this->doctor)->get(route('doctor.consultations.online'))->assertOk()->assertDontSee('name="seats"', false);
        $this->post(route('doctor.availability.slots.store'), [
            'consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '10:00', 'seats' => 4, 'meeting_url' => 'https://meet.example.test/a',
        ])->assertSessionHasNoErrors();
        $slot = DoctorAppointmentSlot::firstOrFail();
        $this->get(route('doctor.consultations.online'))->assertOk()->assertSee('Available')->assertDontSee('seats free');

        $this->book($this->user('Only Parent', User::ROLE_PARENT), $slot)->assertRedirect();
        $this->assertSame(DoctorAppointmentSlot::STATE_BOOKED, $slot->fresh()->bookingState());
        $this->actingAs($this->doctor)->get(route('doctor.consultations.online'))->assertOk()->assertSee('Booked')
            ->assertViewHas('reservedSlots', fn ($slots) => $slots->contains('id', $slot->id))
            ->assertViewHas('openSlots', fn ($slots) => $slots->isEmpty());
        $this->book($this->user('Second Parent', User::ROLE_PARENT), $slot)->assertSessionHasErrors('slot');
        $this->assertSame(1, Appointment::count());
    }

    public function test_review_hold_reserves_the_slot_for_one_parent_only(): void
    {
        $slot = $this->slot(0);
        $a = $this->user('Review A', User::ROLE_PARENT);
        $b = $this->user('Review B', User::ROLE_PARENT);
        $payload = ['consultation_option_id' => $slot->consultation_option_id, 'doctor_appointment_slot_id' => $slot->id,
            'starts_at' => $slot->localStartsAt()->format('Y-m-d\\TH:i'), 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($a)->post(route('appointments.review', $this->profile), $payload)->assertOk();
        $this->assertSame(DoctorAppointmentSlot::STATE_RESERVED, $slot->bookingState());
        $this->get(route('appointments.browse'))->assertOk()->assertSee('Temporarily reserved')
            ->assertViewHas('slots', fn ($slots) => $slots->first()->booking_state === DoctorAppointmentSlot::STATE_RESERVED);
        // Neither the same parent (new attempt) nor a second parent can hold it at the same time.
        $this->post(route('appointments.review', $this->profile), array_replace($payload, ['idempotency_key' => (string) Str::uuid()]))->assertSessionHasErrors('slot');
        $this->actingAs($b)->post(route('appointments.review', $this->profile), array_replace($payload, ['idempotency_key' => (string) Str::uuid()]))->assertSessionHasErrors('slot');
        $this->actingAs($this->doctor)->get(route('doctor.consultations.online'))
            ->assertViewHas('reservedSlots', fn ($slots) => $slots->contains('id', $slot->id));

        $this->actingAs($a)->post(route('appointments.store', $this->profile), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Appointment::where('status', Appointment::CONFIRMED)->count());
        $this->assertSame(DoctorAppointmentSlot::STATE_BOOKED, $slot->fresh()->bookingState());
        $this->get(route('appointments.browse'))->assertOk()->assertSee('This time has been booked.');
    }

    public function test_patient_and_doctor_can_reschedule_dated_slots_without_stale_bookings_or_meeting_links(): void
    {
        $old = $this->slot(0);
        $next = $this->slot(0, day: 5);
        $next->update(['meeting_url' => 'https://meet.example.test/replacement']);
        $patient = $this->user('Moving Parent', User::ROLE_PARENT);
        $this->book($patient, $old)->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();
        $this->post(route('appointments.reschedule', $appointment), ['starts_at' => $next->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame($next->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertSame($next->meeting_url, $appointment->fresh()->meeting_link);
        $this->assertTrue($old->isAvailable());
        $this->assertFalse($next->isAvailable());
        $this->actingAs($this->doctor)->post(route('doctor.appointments.reschedule', $appointment), ['starts_at' => $old->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame($old->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertTrue($next->isAvailable());
        $this->assertFalse($old->isAvailable());
        $this->assertSame('doctor:'.$this->profile->id.':'.$old->localStartsAt()->utc()->format('YmdHis'), $appointment->fresh()->slot_lock_key);
        $this->assertSame(4, $appointment->emailOutbox()->where('email_type', 'appointment_rescheduled')->count());
    }

    public function test_rescheduling_to_a_booked_slot_keeps_the_original_booking(): void
    {
        $old = $this->slot(0);
        $booked = $this->slot(0, day: 5);
        $patient = $this->user('Original Parent', User::ROLE_PARENT);
        $this->book($patient, $old);
        $appointment = Appointment::firstOrFail();
        $this->book($this->user('Other Parent', User::ROLE_PARENT), $booked);
        $this->actingAs($patient)->post(route('appointments.reschedule', $appointment), ['starts_at' => $booked->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasErrors('starts_at');
        $this->assertSame($old->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status);
    }

    public function test_late_payment_frees_the_slot_and_admin_confirms_only_while_it_is_available(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $patient = $this->user('Late Paid Parent', User::ROLE_PARENT);
        $this->book($patient, $slot);
        $appointment = Appointment::firstOrFail();
        $this->travel(16)->minutes();
        $payment = $appointment->payments()->first();
        $this->webhook(['token' => 'late-slot', 'type' => 'payment.succeeded', 'data' => [
            'tracker' => $payment->provider_reference, 'amount' => $payment->amount_minor, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(Appointment::PENDING_CONFIRMATION, $appointment->fresh()->status);
        $this->assertTrue($slot->isAvailable());
        $this->actingAs($patient)->get(route('appointments.pay', $appointment))->assertRedirect(route('appointments.show', $appointment));
        $admin = $this->user('Review Admin', User::ROLE_ADMIN);
        $this->actingAs($admin)->post(route('admin.appointments.resolve', $appointment), ['decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status);
        $this->assertSame(DoctorAppointmentSlot::STATE_BOOKED, $slot->bookingState());
        $this->assertSame('doctor:'.$this->profile->id.':'.$slot->localStartsAt()->utc()->format('YmdHis'), $appointment->fresh()->slot_lock_key);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $patient->id]);
    }

    public function test_late_payment_cannot_be_confirmed_after_someone_else_booked_the_slot(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $late = $this->user('Too Late Parent', User::ROLE_PARENT);
        $this->book($late, $slot);
        $appointment = Appointment::firstOrFail();
        $this->travel(16)->minutes();
        $payment = $appointment->payments()->first();
        $this->webhook(['token' => 'late-slot-taken', 'type' => 'payment.succeeded', 'data' => [
            'tracker' => $payment->provider_reference, 'amount' => $payment->amount_minor, 'currency' => 'PKR',
        ]])->assertOk();
        $slot->consultationOption->update(['fee' => 0]);
        $this->book($this->user('On Time Parent', User::ROLE_PARENT), $slot)->assertSessionHasNoErrors();
        $this->actingAs($this->user('Late Admin', User::ROLE_ADMIN))->post(route('admin.appointments.resolve', $appointment), ['decision' => 'confirm'])->assertSessionHasErrors('starts_at');
        $this->assertSame(Appointment::PENDING_CONFIRMATION, $appointment->fresh()->status);
        $this->assertSame(1, Appointment::where('status', Appointment::CONFIRMED)->count());
    }

    public function test_late_payment_cancellation_creates_a_refund_review(): void
    {
        $this->fakeSafepay(1);
        $this->book($this->user('Refund Parent', User::ROLE_PARENT), $this->slot());
        $appointment = Appointment::firstOrFail();
        $appointment->update(['status' => Appointment::PENDING_CONFIRMATION, 'slot_lock_key' => null]);
        $appointment->payments()->first()->update(['status' => PaymentTransaction::PAID, 'paid_at' => now()]);
        $this->actingAs($this->user('Refund Admin', User::ROLE_ADMIN))->post(route('admin.appointments.resolve', $appointment), ['decision' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertSame(Appointment::CANCELLED, $appointment->fresh()->status);
        $this->assertDatabaseHas('appointment_refund_cases', ['appointment_id' => $appointment->id, 'status' => 'pending_review']);
    }

    public function test_doctor_leave_hides_dated_slots_and_cannot_override_a_review_hold(): void
    {
        $slot = $this->slot(0);
        $leave = ['type' => 'leave', 'starts_at' => $slot->localStartsAt()->format('Y-m-d H:i'), 'ends_at' => $slot->localEndsAt()->format('Y-m-d H:i')];
        $this->actingAs($this->doctor)->post(route('doctor.availability.unavailable.store'), $leave)->assertSessionHasNoErrors();
        $this->get(route('appointments.browse'))->assertViewHas('slots', fn ($slots) => $slots->isEmpty());
        $this->getJson(route('doctors.slots', $this->profile).'?'.http_build_query(['date' => $slot->localStartsAt()->toDateString(), 'consultation_option_id' => $slot->consultation_option_id]))->assertJsonCount(0, 'slots');
        $this->profile->unavailablePeriods()->delete();
        $this->actingAs($this->user('Review Leave Parent', User::ROLE_PARENT))->post(route('appointments.review', $this->profile), [
            'consultation_option_id' => $slot->consultation_option_id, 'doctor_appointment_slot_id' => $slot->id,
            'starts_at' => $slot->localStartsAt()->format('Y-m-d\\TH:i'), 'idempotency_key' => (string) Str::uuid(),
        ])->assertOk();
        $this->actingAs($this->doctor)->post(route('doctor.availability.unavailable.store'), $leave)->assertSessionHasErrors('starts_at');
    }

    public function test_expired_reservations_and_past_confirmed_visits_remain_visible_to_the_patient(): void
    {
        $this->fakeSafepay(1);
        $patient = $this->user('History Parent', User::ROLE_PARENT);
        $this->book($patient, $this->slot());
        $appointment = Appointment::firstOrFail();
        $this->travel(16)->minutes();
        $this->get(route('appointments.history'))->assertViewHas('appointments', fn ($rows) => $rows->contains('id', $appointment->id));
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
        $appointment->update(['status' => Appointment::CONFIRMED, 'starts_at' => now('UTC')->subHour(), 'ends_at' => now('UTC')->subMinutes(30)]);
        $this->get(route('appointments.history'))->assertViewHas('appointments', fn ($rows) => $rows->contains('id', $appointment->id));
    }

    public function test_unmatched_webhook_is_retried_after_the_tracker_has_been_saved(): void
    {
        $this->fakeSafepay(1);
        $this->book($this->user('Webhook Parent', User::ROLE_PARENT), $this->slot());
        $appointment = Appointment::firstOrFail();
        $payment = $appointment->payments()->first();
        $reference = $payment->provider_reference;
        $payment->update(['provider_reference' => null]);
        $payload = ['token' => 'early-webhook', 'type' => 'payment.succeeded', 'data' => ['tracker' => $reference, 'amount' => $payment->amount_minor, 'currency' => 'PKR']];
        $this->webhook($payload)->assertStatus(503);
        $this->assertSame(Appointment::PENDING_PAYMENT, $appointment->fresh()->status);
        $payment->update(['provider_reference' => $reference]);
        $payload['delivery_attempts'] = 2;
        $this->webhook($payload)->assertOk();
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status);
    }

    public function test_admin_cannot_forge_a_card_payment_on_a_consultation_request(): void
    {
        $patient = $this->user('Consultation Parent', User::ROLE_PARENT);
        $consultation = \App\Models\ConsultationRequest::create([
            'doctor_profile_id' => $this->profile->id, 'patient_user_id' => $patient->id,
            'consultation_type' => 'online', 'consultation_fee' => 2500, 'payment_method' => 'card',
            'payment_status' => 'pending', 'request_date' => now()->addDays(4)->toDateString(), 'status' => 'pending',
        ]);
        $this->actingAs($this->user('Consultation Admin', User::ROLE_ADMIN))
            ->patch(route('admin.consultations.update', $consultation), ['status' => 'approved', 'payment_status' => 'paid'])
            ->assertSessionHasErrors('payment_status');
        $this->assertSame('pending', $consultation->fresh()->payment_status);
        $this->patch(route('admin.consultations.update', $consultation), ['status' => 'approved', 'payment_status' => 'pending'])
            ->assertSessionHasErrors('status');
    }

    public function test_duration_changes_cannot_invalidate_slots_and_saving_options_preserves_slot_links(): void
    {
        $slot = $this->slot(0);
        $this->actingAs($this->doctor)->put(route('doctor.consultations.settings', ['type' => 'online']), [
            'duration_minutes' => 60, 'fee' => 0, 'is_active' => 1,
        ])->assertSessionHasErrors('duration_minutes');
        $this->put(route('doctor.availability.consultations'), ['consultations' => [[
            'type' => 'online', 'duration_minutes' => 30, 'fee' => 0, 'is_active' => 1,
        ]]])->assertSessionHasNoErrors();
        $this->assertNotNull($slot->fresh());
        $this->assertSame($slot->consultation_option_id, $this->profile->consultationOptions()->first()->id);
    }

    public function test_dated_slots_do_not_republish_stopped_recurring_hours(): void
    {
        $slot = $this->slot(0);
        $day = $slot->localStartsAt()->addDay();
        $this->profile->availabilityPeriods()->create(['day_of_week' => $day->dayOfWeek, 'starts_at' => '09:00', 'ends_at' => '12:00']);
        $this->profile->update(['availability_published_at' => null]);
        $this->getJson(route('doctors.slots', $this->profile).'?'.http_build_query([
            'date' => $day->toDateString(), 'consultation_option_id' => $slot->consultation_option_id,
        ]))->assertJsonCount(0, 'slots');
    }

    public function test_admin_cannot_confirm_an_unpaid_review_appointment(): void
    {
        $this->fakeSafepay(1);
        $this->book($this->user('Unpaid Parent', User::ROLE_PARENT), $this->slot());
        $appointment = Appointment::firstOrFail();
        $appointment->update(['status' => Appointment::PENDING_CONFIRMATION, 'slot_lock_key' => null]);
        $this->actingAs($this->user('Unpaid Admin', User::ROLE_ADMIN))->post(route('admin.appointments.resolve', $appointment), ['decision' => 'confirm'])
            ->assertSessionHasErrors('decision');
        $this->assertSame(Appointment::PENDING_CONFIRMATION, $appointment->fresh()->status);
    }

    public function test_payment_window_never_extends_past_the_appointment_start_and_requires_no_password(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $start = CarbonImmutable::now('UTC')->addMinutes(2)->startOfMinute();
        $slot->update(['starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
        $this->book($this->user('Near Start Parent', User::ROLE_PARENT), $slot)->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();
        $this->assertSame($start->timestamp, $appointment->holdExpiresAtUtc()->timestamp);
        $this->get(route('appointments.pay', $appointment))->assertOk()->assertSee('Pay as a guest')
            ->assertDontSee('type="password"', false);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/order/payments/v3/')
            && $request['mode'] === 'payment' && $request['metadata']['source'] === 'hosted');
    }

    public function test_parents_browse_slot_states_and_filter_them_without_seat_filters(): void
    {
        $specialty = MedicalSpecialty::create(['name' => 'Speech therapy', 'slug' => 'speech-therapy', 'is_active' => true]);
        $this->profile->specialties()->attach($specialty->id);
        $online = $this->slot(0, 'online', 4);
        $clinic = $this->slot(0, 'in_person', 5);
        $booked = $this->slot(0, 'online', 6);
        $this->book($this->user('Browser Parent', User::ROLE_PARENT), $booked)->assertRedirect();

        $this->get(route('appointments.browse'))->assertOk()
            ->assertSee('Available')->assertSee('This time has been booked.')->assertSee('Slot Doctor')
            ->assertDontSee('seats left')->assertDontSee('name="seats"', false)
            ->assertViewHas('slots', fn ($slots) => $slots->count() === 3);
        $this->get(route('appointments.browse', ['type' => 'in_person']))->assertOk()
            ->assertViewHas('slots', fn ($slots) => $slots->pluck('id')->all() === [$clinic->id]);
        $this->get(route('appointments.browse', ['date' => $online->localStartsAt()->toDateString()]))->assertOk()
            ->assertViewHas('slots', fn ($slots) => $slots->pluck('id')->all() === [$online->id]);
        $this->get(route('appointments.browse', ['specialty' => $specialty->id, 'doctor' => $this->profile->id]))->assertOk()
            ->assertViewHas('slots', fn ($slots) => $slots->count() === 3);
        $this->get(route('appointments.browse', ['doctor' => 9999]))->assertOk()->assertSee('No appointment times match');
        // The old address still works for saved links.
        $this->get('/doctors/seats')->assertRedirect('/doctors/slots');
        $this->getJson(route('doctors.slots', $this->profile).'?'.http_build_query(['date' => $online->localStartsAt()->toDateString(), 'consultation_option_id' => $online->consultation_option_id]))
            ->assertJsonCount(1, 'slots')->assertJsonMissingPath('slots.0.seats_left');
    }

    public function test_selecting_a_slot_reserves_it_and_sends_the_parent_to_the_fifteen_minute_payment_page(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $parent = $this->user('Paying Parent', User::ROLE_PARENT);

        $response = $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();
        $response->assertRedirect(route('appointments.pay', $appointment));
        $this->assertSame(Appointment::PENDING_PAYMENT, $appointment->status); // never confirmed before payment
        $this->assertEqualsWithDelta(900, now('UTC')->diffInSeconds($appointment->holdExpiresAtUtc(), false), 5);
        $this->assertSame(DoctorAppointmentSlot::STATE_RESERVED, $slot->fresh()->bookingState());

        $this->get(route('appointments.pay', $appointment))->assertOk()
            ->assertSee('Time left to pay')->assertSee('This time is reserved for you')->assertSee('data-remaining=', false)->assertSee('Pay securely with Safepay');
        $this->getJson(route('appointments.pay.status', $appointment))->assertOk()->assertJson(['status' => 'pending_payment'])
            ->assertJsonPath('remaining_seconds', fn ($seconds) => $seconds > 870 && $seconds <= 900);
        // Another parent cannot open this payment page.
        $other = $this->user('Other Parent', User::ROLE_PARENT);
        $this->actingAs($other)->get(route('appointments.pay', $appointment))->assertNotFound();
    }

    public function test_two_parents_cannot_book_the_same_slot(): void
    {
        $this->fakeSafepay(3);
        $slot = $this->slot();
        $a = $this->user('Parent A', User::ROLE_PARENT);
        $b = $this->user('Parent B', User::ROLE_PARENT);

        $this->book($a, $slot)->assertRedirect();
        $this->book($b, $slot)->assertSessionHasErrors('slot');
        $this->assertSame(1, Appointment::count());
        // The same parent cannot take the slot twice either.
        $this->book($a, $slot)->assertSessionHasErrors('slot');
        $this->assertSame(1, Appointment::count());
    }

    public function test_the_database_rejects_a_second_booking_with_the_same_doctor_and_time_key(): void
    {
        $slot = $this->slot(0);
        $this->book($this->user('First Parent', User::ROLE_PARENT), $slot)->assertRedirect();
        $first = Appointment::firstOrFail();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Appointment::create(array_merge($first->only([
            'doctor_profile_id', 'consultation_option_id', 'doctor_appointment_slot_id', 'consultation_type', 'duration_minutes',
            'timezone', 'amount_minor', 'currency', 'status', 'slot_lock_key',
        ]), [
            'patient_user_id' => $this->user('Racing Parent', User::ROLE_PARENT)->id,
            'starts_at' => $first->startsAtUtc(), 'ends_at' => $first->endsAtUtc(), 'idempotency_key' => (string) Str::uuid(),
        ]));
    }

    public function test_online_and_physical_bookings_cannot_take_the_doctor_at_the_same_time(): void
    {
        $online = $this->profile->consultationOptions()->create(['type' => 'online', 'duration_minutes' => 30, 'fee' => 0, 'is_active' => true]);
        $clinic = $this->profile->consultationOptions()->create(['type' => 'in_person', 'duration_minutes' => 30, 'fee' => 0, 'is_active' => true]);
        $this->profile->update(['workplace_address' => 'Clinic road, Lahore']);
        $day = CarbonImmutable::now('Asia/Karachi')->addDays(3)->startOfDay();
        $this->profile->availabilityPeriods()->create(['day_of_week' => $day->dayOfWeek, 'starts_at' => '09:00', 'ends_at' => '12:00']);
        $time = $day->setTime(10, 0)->format('Y-m-d\\TH:i');

        $this->actingAs($this->user('Online Parent', User::ROLE_PARENT))->post(route('appointments.store', $this->profile), [
            'consultation_option_id' => $online->id, 'starts_at' => $time, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user('Clinic Parent', User::ROLE_PARENT))->post(route('appointments.store', $this->profile), [
            'consultation_option_id' => $clinic->id, 'starts_at' => $time, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('slot');
        $this->assertSame(1, Appointment::count());
        $this->getJson(route('doctors.slots', $this->profile).'?'.http_build_query(['date' => $day->toDateString(), 'consultation_option_id' => $clinic->id]))
            ->assertJsonMissing(['value' => $time]);
    }

    public function test_unpaid_slot_is_released_after_fifteen_minutes_even_if_nobody_returns(): void
    {
        $this->fakeSafepay(2);
        $slot = $this->slot();
        $first = $this->user('Slow Parent', User::ROLE_PARENT);
        $second = $this->user('Quick Parent', User::ROLE_PARENT);
        $this->book($first, $slot)->assertRedirect();
        $appointment = Appointment::firstOrFail();
        $this->book($second, $slot)->assertSessionHasErrors('slot');

        $this->travel(901)->seconds();
        // The slot is free for others immediately, with no page open and no scheduler run.
        $this->assertTrue($slot->fresh()->isAvailable());
        $this->get(route('appointments.browse'))->assertOk()->assertViewHas('slots', fn ($slots) => $slots->first()->booking_state === DoctorAppointmentSlot::STATE_AVAILABLE);

        // The scheduled command cleans up the records and marks the payment expired.
        $this->artisan('appointments:expire-pending')->assertSuccessful();
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
        $this->assertNull($appointment->fresh()->slot_lock_key);

        // The slow parent sees a clear message and must choose a time again; the next parent gets the slot.
        $this->actingAs($first)->get(route('appointments.pay', $appointment))->assertOk()->assertSee('Time ran out')->assertSee('Choose a time again');
        $this->book($second, $slot)->assertRedirect();
        $this->assertSame(2, Appointment::count());
    }

    public function test_opening_the_payment_page_after_the_deadline_releases_the_slot_itself(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $parent = $this->user('Late Parent', User::ROLE_PARENT);
        $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();
        $this->travel(16)->minutes();

        $this->getJson(route('appointments.pay.status', $appointment))->assertJson(['status' => 'expired', 'remaining_seconds' => 0]);
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
        $this->assertTrue($slot->fresh()->isAvailable());
    }

    public function test_failed_and_cancelled_payments_release_the_slot(): void
    {
        $this->fakeSafepay(2);
        $slot = $this->slot();
        $this->book($this->user('Failing Parent', User::ROLE_PARENT), $slot);
        $failed = Appointment::firstOrFail();
        $payment = $failed->payments()->first();
        $this->webhook(['token' => 'pay-failed', 'type' => 'payment.failed', 'data' => ['tracker' => $payment->provider_reference]])->assertOk();
        $this->assertSame(Appointment::EXPIRED, $failed->fresh()->status);
        $this->assertSame(PaymentTransaction::FAILED, $payment->fresh()->status);
        $this->assertTrue($slot->fresh()->isAvailable());

        $this->book($this->user('Cancelling Parent', User::ROLE_PARENT), $slot)->assertRedirect();
        $cancelled = Appointment::latest('id')->firstOrFail();
        $cancelledPayment = $cancelled->payments()->first();
        $this->webhook(['token' => 'pay-cancelled', 'type' => 'payment.cancelled', 'data' => ['tracker' => $cancelledPayment->provider_reference]])->assertOk();
        $this->assertSame(PaymentTransaction::CANCELLED, $cancelledPayment->fresh()->status);
        $this->assertTrue($slot->fresh()->isAvailable());
    }

    public function test_parent_can_give_the_slot_back_before_paying(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot();
        $parent = $this->user('Changing Parent', User::ROLE_PARENT);
        $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();

        $this->post(route('appointments.pay.release', $appointment))->assertRedirect(route('appointments.browse'));
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::CANCELLED, $appointment->payments()->first()->status);
        $this->assertTrue($slot->fresh()->isAvailable());
        $this->get(route('appointments.pay', $appointment))->assertOk()->assertSee('You gave this time back');
    }

    public function test_free_consultation_is_confirmed_without_a_timer(): void
    {
        $slot = $this->slot(0);
        $parent = $this->user('Free Parent', User::ROLE_PARENT);
        $this->book($parent, $slot)->assertRedirect();
        $appointment = Appointment::firstOrFail();
        $this->assertSame(Appointment::CONFIRMED, $appointment->status);
        $this->assertNull($appointment->hold_expires_at);
        $this->assertSame('https://meet.example.test/x', $appointment->meeting_link);
        $this->assertSame(DoctorAppointmentSlot::STATE_BOOKED, $slot->fresh()->bookingState());
    }

    public function test_migration_keeps_legacy_shared_slots_and_moves_single_bookings_to_the_new_key(): void
    {
        Schema::table('doctor_appointment_slots', fn (Blueprint $table) => $table->unsignedSmallInteger('seats')->default(1));
        $shared = $this->slot(0);
        $single = $this->slot(0, day: 5);
        $parents = [$this->user('Legacy A', User::ROLE_PARENT), $this->user('Legacy B', User::ROLE_PARENT), $this->user('Legacy C', User::ROLE_PARENT)];
        $make = fn (DoctorAppointmentSlot $slot, User $parent, string $key) => Appointment::create([
            'patient_user_id' => $parent->id, 'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $slot->consultation_option_id,
            'doctor_appointment_slot_id' => $slot->id, 'consultation_type' => 'online', 'duration_minutes' => 30,
            'starts_at' => $slot->localStartsAt()->utc(), 'ends_at' => $slot->localEndsAt()->utc(), 'timezone' => 'Asia/Karachi',
            'amount_minor' => 0, 'currency' => 'PKR', 'status' => Appointment::CONFIRMED, 'slot_lock_key' => $key, 'idempotency_key' => (string) Str::uuid(),
        ]);
        $a = $make($shared, $parents[0], 'slot:'.$shared->id.':seat:1');
        $b = $make($shared, $parents[1], 'slot:'.$shared->id.':seat:2');
        $c = $make($single, $parents[2], 'slot:'.$single->id.':seat:1');

        (require database_path('migrations/2026_12_16_000002_make_appointment_slots_single_patient.php'))->up();

        $this->assertFalse(Schema::hasColumn('doctor_appointment_slots', 'seats'));
        // Nothing was cancelled or deleted, and the shared slot's bookings are flagged for follow-up.
        $this->assertSame(3, Appointment::where('status', Appointment::CONFIRMED)->count());
        $this->assertSame(2, AppointmentEvent::where('event_type', 'legacy_shared_slot_kept')->whereIn('appointment_id', [$a->id, $b->id])->count());
        $this->assertSame('slot:'.$shared->id.':seat:1', $a->fresh()->slot_lock_key);
        $this->assertSame('doctor:'.$this->profile->id.':'.$single->localStartsAt()->utc()->format('YmdHis'), $c->fresh()->slot_lock_key);
        $this->assertSame(DoctorAppointmentSlot::STATE_BOOKED, $shared->fresh()->bookingState());
        $this->book($this->user('New Parent', User::ROLE_PARENT), $shared)->assertSessionHasErrors('slot');
    }

    private function webhook(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        return $this->call('POST', route('webhooks.safepay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_SFPY_SIGNATURE' => hash_hmac('sha512', $body, 'sandbox-webhook'),
        ], $body);
    }

    private function user(string $name, string $role): User
    {
        $user = User::create([
            'first_name' => Str::before($name, ' '), 'last_name' => 'Test', 'name' => $name,
            'email' => Str::slug($name).'-'.Str::random(6).'@example.test', 'password' => bcrypt('StrongPassword123'),
        ]);
        $user->forceFill(['role' => $role])->save();
        $user->markEmailAsVerified();

        return $user->fresh();
    }

    private function slot(int $fee = 2500, string $type = 'online', int $day = 4, int $hour = 11): DoctorAppointmentSlot
    {
        $option = $this->profile->consultationOptions()->where('type', $type)->first()
            ?? $this->profile->consultationOptions()->create(['type' => $type, 'duration_minutes' => 30, 'fee' => $fee, 'is_active' => true]);
        $start = CarbonImmutable::now('Asia/Karachi')->addDays($day)->setTime($hour, 0);

        return DoctorAppointmentSlot::create([
            'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $option->id,
            'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(30)->utc(), 'timezone' => 'Asia/Karachi',
            'meeting_url' => $type === 'online' ? 'https://meet.example.test/x' : null,
            'clinic_location' => $type === 'in_person' ? 'Clinic road' : null, 'status' => DoctorAppointmentSlot::OPEN,
        ]);
    }

    private function book(User $parent, DoctorAppointmentSlot $slot)
    {
        $start = $slot->localStartsAt();

        return $this->actingAs($parent)->post(route('appointments.store', $this->profile), [
            'consultation_option_id' => $slot->consultation_option_id, 'starts_at' => $start->format('Y-m-d\\TH:i'),
            'idempotency_key' => (string) Str::uuid(), 'doctor_appointment_slot_id' => $slot->id,
        ]);
    }

    private function fakeSafepay(int $bookings): void
    {
        $sequence = Http::fakeSequence();
        foreach (range(1, max(1, $bookings)) as $i) {
            $sequence->push(['data' => ['tracker' => ['token' => 'track_'.$i]]])->push(['data' => 'tbt-'.$i]);
        }
    }
}
