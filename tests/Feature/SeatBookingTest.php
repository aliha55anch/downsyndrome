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
