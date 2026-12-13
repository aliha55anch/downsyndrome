<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Seats per slot, filters, the 3-minute payment window and its server-side release. */
class SeatBookingTest extends TestCase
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
        $this->doctor = $this->user('Seat Doctor', User::ROLE_APPROVED_DOCTOR);
        $this->profile = $this->doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics',
            'qualification' => 'MBBS', 'institution' => 'Test University', 'years_experience' => 7, 'city' => 'Lahore',
            'license_number' => 'SEAT-'.Str::upper(Str::random(10)), 'issuing_authority' => 'Council',
            'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
            'availability_published_at' => now(),
        ]);
    }

    public function test_review_holds_share_capacity_and_all_portals_show_the_same_remaining_seats(): void
    {
        $slot = $this->slot(2, 0);
        $a = $this->user('Review A', User::ROLE_PARENT);
        $b = $this->user('Review B', User::ROLE_PARENT);
        $payload = ['consultation_option_id' => $slot->consultation_option_id, 'doctor_appointment_slot_id' => $slot->id,
            'starts_at' => $slot->localStartsAt()->format('Y-m-d\\TH:i'), 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($a)->post(route('appointments.review', $this->profile), $payload)->assertOk();
        $this->get(route('appointments.browse'))->assertViewHas('slots', fn ($slots) => $slots->first()->seats_left === 1);
        $this->post(route('appointments.review', $this->profile), array_replace($payload, ['idempotency_key' => (string) Str::uuid()]))->assertSessionHasErrors('slot');
        $second = array_replace($payload, ['idempotency_key' => (string) Str::uuid()]);
        $this->actingAs($b)->post(route('appointments.review', $this->profile), $second)->assertOk();
        $this->assertSame(0, $slot->seatsLeft());
        $this->get(route('appointments.browse'))->assertViewHas('slots', fn ($slots) => $slots->isEmpty());
        $this->actingAs($this->doctor)->get(route('doctor.consultations.online'))
            ->assertViewHas('reservedSlots', fn ($slots) => $slots->contains('id', $slot->id));
        $this->actingAs($a)->post(route('appointments.store', $this->profile), $payload)->assertSessionHasNoErrors();
        $this->actingAs($b)->post(route('appointments.store', $this->profile), $second)->assertSessionHasNoErrors();
        $this->assertSame(2, Appointment::where('status', Appointment::CONFIRMED)->count());
        $this->assertSame(0, $slot->fresh()->seatsLeft());
    }

    public function test_patient_and_doctor_can_reschedule_dated_slots_without_stale_seats_or_meeting_links(): void
    {
        $old = $this->slot(1, 0);
        $next = $this->slot(1, 0, day: 5);
        $next->update(['meeting_url' => 'https://meet.example.test/replacement']);
        $patient = $this->user('Moving Parent', User::ROLE_PARENT);
        $this->book($patient, $old)->assertSessionHasNoErrors();
        $appointment = Appointment::firstOrFail();
        $this->post(route('appointments.reschedule', $appointment), ['starts_at' => $next->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame($next->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertSame($next->meeting_url, $appointment->fresh()->meeting_link);
        $this->assertSame(1, $old->seatsLeft());
        $this->assertSame(0, $next->seatsLeft());
        $this->actingAs($this->doctor)->post(route('doctor.appointments.reschedule', $appointment), ['starts_at' => $old->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame($old->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertSame(1, $next->seatsLeft());
        $this->assertSame(0, $old->seatsLeft());
        $this->assertSame(4, $appointment->emailOutbox()->where('email_type', 'appointment_rescheduled')->count());
    }

    public function test_rescheduling_to_a_full_slot_keeps_the_original_booking(): void
    {
        $old = $this->slot(1, 0);
        $full = $this->slot(1, 0, day: 5);
        $patient = $this->user('Original Parent', User::ROLE_PARENT);
        $this->book($patient, $old);
        $appointment = Appointment::firstOrFail();
        $this->book($this->user('Other Parent', User::ROLE_PARENT), $full);
        $this->actingAs($patient)->post(route('appointments.reschedule', $appointment), ['starts_at' => $full->localStartsAt()->format('Y-m-d\\TH:i')])->assertSessionHasErrors('starts_at');
        $this->assertSame($old->id, $appointment->fresh()->doctor_appointment_slot_id);
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status);
    }

    public function test_late_payment_releases_capacity_and_admin_reclaims_only_an_available_seat(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot(1);
        $patient = $this->user('Late Paid Parent', User::ROLE_PARENT);
        $this->book($patient, $slot);
        $appointment = Appointment::firstOrFail();
        $this->travel(4)->minutes();
        $payment = $appointment->payments()->first();
        $this->webhook(['token' => 'late-seat', 'type' => 'payment.succeeded', 'data' => [
            'tracker' => $payment->provider_reference, 'amount' => $payment->amount_minor, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(Appointment::PENDING_CONFIRMATION, $appointment->fresh()->status);
        $this->assertSame(1, $slot->seatsLeft());
        $this->actingAs($patient)->get(route('appointments.pay', $appointment))->assertRedirect(route('appointments.show', $appointment));
        $admin = $this->user('Review Admin', User::ROLE_ADMIN);
        $this->actingAs($admin)->post(route('admin.appointments.resolve', $appointment), ['decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status);
        $this->assertSame(0, $slot->seatsLeft());
        $this->assertSame('slot:'.$slot->id.':seat:1', $appointment->fresh()->slot_lock_key);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $patient->id]);
    }

    public function test_late_payment_cancellation_creates_a_refund_review(): void
    {
        $this->fakeSafepay(1);
        $this->book($this->user('Refund Parent', User::ROLE_PARENT), $this->slot(1));
        $appointment = Appointment::firstOrFail();
        $appointment->update(['status' => Appointment::PENDING_CONFIRMATION, 'slot_lock_key' => null]);
        $appointment->payments()->first()->update(['status' => PaymentTransaction::PAID, 'paid_at' => now()]);
        $this->actingAs($this->user('Refund Admin', User::ROLE_ADMIN))->post(route('admin.appointments.resolve', $appointment), ['decision' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertSame(Appointment::CANCELLED, $appointment->fresh()->status);
        $this->assertDatabaseHas('appointment_refund_cases', ['appointment_id' => $appointment->id, 'status' => 'pending_review']);
    }

    public function test_doctor_leave_hides_dated_slots_and_cannot_override_a_review_hold(): void
    {
        $slot = $this->slot(1, 0);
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
        $this->book($patient, $this->slot(1));
        $appointment = Appointment::firstOrFail();
        $this->travel(4)->minutes();
        $this->get(route('appointments.history'))->assertViewHas('appointments', fn ($rows) => $rows->contains('id', $appointment->id));
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
        $appointment->update(['status' => Appointment::CONFIRMED, 'starts_at' => now('UTC')->subHour(), 'ends_at' => now('UTC')->subMinutes(30)]);
        $this->get(route('appointments.history'))->assertViewHas('appointments', fn ($rows) => $rows->contains('id', $appointment->id));
    }

    public function test_unmatched_webhook_is_retried_after_the_tracker_has_been_saved(): void
    {
        $this->fakeSafepay(1);
        $this->book($this->user('Webhook Parent', User::ROLE_PARENT), $this->slot(1));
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
        $slot = $this->slot(1, 0);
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
        $slot = $this->slot(1, 0);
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
        $this->book($this->user('Unpaid Parent', User::ROLE_PARENT), $this->slot(1));
        $appointment = Appointment::firstOrFail();
        $appointment->update(['status' => Appointment::PENDING_CONFIRMATION, 'slot_lock_key' => null]);
        $this->actingAs($this->user('Unpaid Admin', User::ROLE_ADMIN))->post(route('admin.appointments.resolve', $appointment), ['decision' => 'confirm'])
            ->assertSessionHasErrors('decision');
        $this->assertSame(Appointment::PENDING_CONFIRMATION, $appointment->fresh()->status);
    }

    public function test_payment_window_never_extends_past_the_appointment_start_and_requires_no_password(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot(1);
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

    private function slot(int $seats, int $fee = 2500, string $type = 'online', int $day = 4, int $hour = 11): DoctorAppointmentSlot
    {
        $option = $this->profile->consultationOptions()->where('type', $type)->first()
            ?? $this->profile->consultationOptions()->create(['type' => $type, 'duration_minutes' => 30, 'fee' => $fee, 'is_active' => true]);
        $start = CarbonImmutable::now('Asia/Karachi')->addDays($day)->setTime($hour, 0);

        return DoctorAppointmentSlot::create([
            'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $option->id, 'seats' => $seats,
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
        foreach (range(1, $bookings) as $i) {
            $sequence->push(['data' => ['tracker' => ['token' => 'track_'.$i]]])->push(['data' => 'tbt-'.$i]);
        }
    }

    public function test_doctor_chooses_seats_and_can_change_them_but_not_below_what_is_taken(): void
    {
        $option = $this->profile->consultationOptions()->create(['type' => 'online', 'duration_minutes' => 30, 'fee' => 0, 'is_active' => true]);
        $date = CarbonImmutable::now('Asia/Karachi')->addDays(3)->toDateString();
        $this->actingAs($this->doctor)->post(route('doctor.availability.slots.store'), [
            'consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '10:00', 'seats' => 4, 'meeting_url' => 'https://meet.example.test/a',
        ])->assertSessionHasNoErrors();
        $slot = DoctorAppointmentSlot::firstOrFail();
        $this->assertSame(4, $slot->seats);
        $this->get(route('doctor.consultations.online'))->assertOk()->assertSee('of 4 seats free');

        $this->fakeSafepay(0);
        $parent = $this->user('Parent One', User::ROLE_PARENT);
        $this->book($parent, $slot)->assertRedirect();
        $this->actingAs($this->doctor)->put(route('doctor.availability.slots.seats', $slot), ['seats' => 6])->assertSessionHasNoErrors();
        $this->assertSame(5, $slot->fresh()->seatsLeft());
        $this->put(route('doctor.availability.slots.seats', $slot), ['seats' => 0])->assertSessionHasErrors('seats');
        $this->put(route('doctor.availability.slots.seats', $slot), ['seats' => 1])->assertSessionHasNoErrors();
        $this->put(route('doctor.availability.slots.seats', $slot), ['seats' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $slot->fresh()->seatsLeft());
    }

    public function test_parents_browse_open_seats_and_filter_them(): void
    {
        $specialty = MedicalSpecialty::create(['name' => 'Speech therapy', 'slug' => 'speech-therapy', 'is_active' => true]);
        $this->profile->specialties()->attach($specialty->id);
        $online = $this->slot(3, 0, 'online', 4);
        $clinic = $this->slot(1, 0, 'in_person', 5);
        $full = $this->slot(1, 0, 'online', 6);
        $parent = $this->user('Browser Parent', User::ROLE_PARENT);
        $this->book($parent, $full)->assertRedirect();

        $this->get(route('appointments.browse'))->assertOk()
            ->assertSee('3 seats left')->assertSee('Last seat')->assertSee('Seat Doctor')
            ->assertDontSee($full->localStartsAt()->format('D, M j, Y'));
        $this->get(route('appointments.browse', ['seats' => 2]))->assertOk()->assertSee('3 seats left')->assertDontSee('Last seat');
        $this->get(route('appointments.browse', ['type' => 'in_person']))->assertOk()->assertSee('Last seat')->assertDontSee('3 seats left');
        $this->get(route('appointments.browse', ['date' => $online->localStartsAt()->toDateString()]))->assertOk()->assertSee('3 seats left')->assertDontSee('Last seat');
        $this->get(route('appointments.browse', ['specialty' => $specialty->id, 'doctor' => $this->profile->id]))->assertOk()->assertSee('3 seats left');
        $this->get(route('appointments.browse', ['doctor' => 9999]))->assertOk()->assertSee('No seats match');
        $this->get(route('appointments.browse', ['seats' => 5]))->assertOk()->assertSee('No seats match');
    }

    public function test_selecting_a_seat_reserves_it_and_sends_the_parent_to_the_three_minute_payment_page(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot(2);
        $parent = $this->user('Paying Parent', User::ROLE_PARENT);

        $response = $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();
        $response->assertRedirect(route('appointments.pay', $appointment));
        $this->assertSame(Appointment::PENDING_PAYMENT, $appointment->status); // never confirmed before payment
        $this->assertEqualsWithDelta(180, now('UTC')->diffInSeconds($appointment->holdExpiresAtUtc(), false), 5);
        $this->assertSame(1, $slot->fresh()->seatsLeft());

        $this->get(route('appointments.pay', $appointment))->assertOk()
            ->assertSee('Time left to pay')->assertSee('data-remaining=', false)->assertSee('Pay securely with Safepay');
        $this->getJson(route('appointments.pay.status', $appointment))->assertOk()->assertJson(['status' => 'pending_payment'])
            ->assertJsonPath('remaining_seconds', fn ($seconds) => $seconds > 150 && $seconds <= 180);
        // Another parent cannot open this payment page.
        $other = $this->user('Other Parent', User::ROLE_PARENT);
        $this->actingAs($other)->get(route('appointments.pay', $appointment))->assertNotFound();
    }

    public function test_two_parents_cannot_book_the_same_remaining_seat(): void
    {
        $this->fakeSafepay(3);
        $slot = $this->slot(2);
        $a = $this->user('Parent A', User::ROLE_PARENT);
        $b = $this->user('Parent B', User::ROLE_PARENT);
        $c = $this->user('Parent C', User::ROLE_PARENT);

        $this->book($a, $slot)->assertRedirect();
        $this->book($b, $slot)->assertRedirect();
        $this->book($c, $slot)->assertSessionHasErrors('slot');
        $this->assertSame(2, Appointment::count());
        $this->assertSame(2, Appointment::whereNotNull('slot_lock_key')->distinct('slot_lock_key')->count('slot_lock_key')); // each seat has its own key
        $this->assertSame(0, $slot->fresh()->seatsLeft());

        // The same parent cannot take two seats of one slot.
        $this->book($a, $slot)->assertSessionHasErrors('slot');
    }

    public function test_unpaid_seat_is_released_after_three_minutes_even_if_nobody_returns(): void
    {
        $this->fakeSafepay(2);
        $slot = $this->slot(1);
        $first = $this->user('Slow Parent', User::ROLE_PARENT);
        $second = $this->user('Quick Parent', User::ROLE_PARENT);
        $this->book($first, $slot)->assertRedirect();
        $appointment = Appointment::firstOrFail();
        $this->book($second, $slot)->assertSessionHasErrors('slot');

        $this->travel(181)->seconds();
        // The seat is free for others immediately, with no page open and no scheduler run.
        $this->assertSame(1, $slot->fresh()->seatsLeft());
        $this->get(route('appointments.browse'))->assertOk()->assertSee('Last seat');

        // The scheduled command cleans up the records and marks the payment expired.
        $this->artisan('appointments:expire-pending')->assertSuccessful();
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
        $this->assertNull($appointment->fresh()->slot_lock_key);

        // The slow parent sees a clear message and must choose a seat again; the next parent gets the seat.
        $this->actingAs($first)->get(route('appointments.pay', $appointment))->assertOk()->assertSee('Time ran out')->assertSee('Choose a seat again');
        $this->book($second, $slot)->assertRedirect();
        $this->assertSame(2, Appointment::count());
    }

    public function test_opening_the_payment_page_after_the_deadline_releases_the_seat_itself(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot(1);
        $parent = $this->user('Late Parent', User::ROLE_PARENT);
        $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();
        $this->travel(4)->minutes();

        $this->getJson(route('appointments.pay.status', $appointment))->assertJson(['status' => 'expired', 'remaining_seconds' => 0]);
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::EXPIRED, $appointment->payments()->first()->status);
    }

    public function test_parent_can_give_the_seat_back_before_paying(): void
    {
        $this->fakeSafepay(1);
        $slot = $this->slot(1);
        $parent = $this->user('Changing Parent', User::ROLE_PARENT);
        $this->book($parent, $slot);
        $appointment = Appointment::firstOrFail();

        $this->post(route('appointments.pay.release', $appointment))->assertRedirect(route('appointments.browse'));
        $this->assertSame(Appointment::EXPIRED, $appointment->fresh()->status);
        $this->assertSame(PaymentTransaction::CANCELLED, $appointment->payments()->first()->status);
        $this->assertSame(1, $slot->fresh()->seatsLeft());
        $this->get(route('appointments.pay', $appointment))->assertOk()->assertSee('You gave this seat back');
    }

    public function test_free_consultation_is_confirmed_without_a_timer(): void
    {
        $slot = $this->slot(2, 0);
        $parent = $this->user('Free Parent', User::ROLE_PARENT);
        $this->book($parent, $slot)->assertRedirect();
        $appointment = Appointment::firstOrFail();
        $this->assertSame(Appointment::CONFIRMED, $appointment->status);
        $this->assertNull($appointment->hold_expires_at);
        $this->assertSame(1, $slot->fresh()->seatsLeft());
    }
}
