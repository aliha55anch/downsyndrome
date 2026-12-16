<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentEmail;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisitDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $patient;
    private User $doctor;
    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_apps_script.web_app_url' => '', 'services.google_apps_script.shared_secret' => '', 'services.safepay.webhook_secret' => 'visit-secret']);
        $this->patient = $this->makeUser('patient', User::ROLE_PARENT);
        $this->doctor = $this->makeUser('doctor', User::ROLE_APPROVED_DOCTOR);
        $this->profile = $this->doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr', 'specialty' => 'Pediatrics', 'qualification' => 'MBBS',
            'institution' => 'Test University', 'years_experience' => 5, 'city' => 'Lahore', 'workplace' => 'Sunrise Clinic',
            'workplace_address' => '12 Garden Road', 'license_number' => 'VISIT-1', 'issuing_authority' => 'Council',
            'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi', 'availability_published_at' => now(),
        ]);
    }

    private function makeUser(string $prefix, string $role): User
    {
        $user = User::create(['first_name' => ucfirst($prefix), 'last_name' => 'Test', 'name' => ucfirst($prefix).' Test', 'email' => $prefix.'-'.Str::random(8).'@example.test', 'password' => bcrypt('StrongPassword123')]);
        $user->forceFill(['role' => $role])->save();
        $user->markEmailAsVerified();

        return $user;
    }

    /** Creates a paid-pending booking for the type and delivers a signed "payment succeeded" webhook. */
    private function payFor(string $type, ?string $clinic = null, ?string $link = null): array
    {
        $option = $this->profile->consultationOptions()->create(['type' => $type, 'duration_minutes' => 30, 'fee' => 2500, 'is_active' => true]);
        $start = CarbonImmutable::now('Asia/Karachi')->addDays(3)->setTime(10, 0);
        $slot = DoctorAppointmentSlot::create([
            'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $option->id,
            'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(30)->utc(), 'timezone' => 'Asia/Karachi',
            'meeting_url' => $link, 'clinic_location' => $clinic, 'status' => DoctorAppointmentSlot::OPEN,
        ]);
        $appointment = Appointment::create([
            'patient_user_id' => $this->patient->id, 'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $option->id,
            'doctor_appointment_slot_id' => $slot->id, 'consultation_type' => $type, 'duration_minutes' => 30,
            'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(30)->utc(), 'timezone' => 'Asia/Karachi',
            'amount_minor' => 250000, 'currency' => 'PKR', 'status' => Appointment::PENDING_PAYMENT, 'hold_expires_at' => now('UTC')->addMinutes(3),
            'slot_lock_key' => 'doctor:'.$this->profile->id.':'.$start->utc()->format('YmdHis'), 'idempotency_key' => (string) Str::uuid(), 'meeting_link' => $link,
        ]);
        $this->assertNull($appointment->fresh()->check_in_code, 'No code before payment.');
        $payment = $appointment->payments()->create([
            'payer_user_id' => $this->patient->id, 'provider' => 'safepay', 'status' => PaymentTransaction::PENDING, 'amount_minor' => 250000,
            'currency' => 'PKR', 'idempotency_key' => (string) Str::uuid(), 'provider_reference' => 'tracker-'.Str::random(6),
        ]);
        $body = json_encode(['token' => 'evt-'.Str::random(8), 'type' => 'payment.succeeded', 'data' => ['tracker' => $payment->provider_reference, 'amount' => 250000, 'currency' => 'PKR', 'success' => true]], JSON_THROW_ON_ERROR);
        $this->call('POST', route('webhooks.safepay'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SFPY_SIGNATURE' => hash_hmac('sha512', $body, 'visit-secret')], $body)->assertOk();

        return [$appointment->fresh(), $payment->fresh()];
    }

    public function test_in_person_payment_creates_code_receipt_doctor_view_and_emails_to_both(): void
    {
        [$appointment, $payment] = $this->payFor('in_person', 'Sunrise Clinic, 12 Garden Road, Lahore');

        $this->assertMatchesRegularExpression('/^LS-[A-HJ-NP-Z2-9]{6}$/', $appointment->check_in_code);

        $this->actingAs($this->patient)->get(route('payments.receipt', $payment))->assertOk()
            ->assertSee($appointment->check_in_code)->assertSee('Sunrise Clinic, 12 Garden Road, Lahore')
            ->assertSee('Payment date')->assertSee('2,500.00');
        $this->actingAs($this->patient)->get(route('appointments.show', $appointment))->assertOk()
            ->assertSee($appointment->check_in_code)->assertSee('Sunrise Clinic, 12 Garden Road, Lahore');

        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))->assertOk()
            ->assertSee($appointment->check_in_code)->assertSee('Patient Test')->assertSee('Patient check-in code');
        $this->actingAs($this->doctor)->get(route('doctor.appointments.index'))->assertOk()->assertSee($appointment->check_in_code);

        foreach ([$this->patient, $this->doctor] as $user) {
            $mail = AppointmentEmail::where('appointment_id', $appointment->id)->where('recipient_user_id', $user->id)->where('email_type', 'payment_succeeded')->firstOrFail();
            $this->assertSame($appointment->check_in_code, $mail->snapshot['check_in_code']);
            $this->assertSame('Sunrise Clinic, 12 Garden Road, Lahore', $mail->snapshot['clinic_address']);
            $this->assertNotEmpty($mail->snapshot['paid_at']);
            $html = view('emails.appointment', ['message' => $mail->load('recipient'), 'snapshot' => $mail->snapshot, 'brandName' => 'Little Steps', 'logoUrl' => null])->render();
            $this->assertStringContainsString($appointment->check_in_code, $html);
            $this->assertStringContainsString('12 Garden Road', $html);
        }
        $doctorHtml = view('emails.appointment', ['message' => AppointmentEmail::where('recipient_user_id', $this->doctor->id)->firstOrFail()->load('recipient'), 'snapshot' => AppointmentEmail::where('recipient_user_id', $this->doctor->id)->firstOrFail()->snapshot, 'brandName' => 'Little Steps', 'logoUrl' => null])->render();
        $this->assertStringContainsString('New booking from Patient Test', $doctorHtml);
    }

    public function test_online_payment_shows_meeting_link_without_a_code_and_emails_both(): void
    {
        [$appointment, $payment] = $this->payFor('online', null, 'https://meet.example.test/room-1');

        $this->assertNull($appointment->check_in_code);
        $this->actingAs($this->patient)->get(route('payments.receipt', $payment))->assertOk()
            ->assertSee('https://meet.example.test/room-1')->assertDontSee('check-in code');
        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))->assertOk()
            ->assertSee('https://meet.example.test/room-1')->assertSee('Patient Test');

        foreach ([$this->patient, $this->doctor] as $user) {
            $mail = AppointmentEmail::where('appointment_id', $appointment->id)->where('recipient_user_id', $user->id)->where('email_type', 'payment_succeeded')->firstOrFail();
            $this->assertSame('https://meet.example.test/room-1', $mail->snapshot['meeting_link']);
            $this->assertNull($mail->snapshot['check_in_code']);
        }
    }

    public function test_check_in_codes_are_unique(): void
    {
        $codes = collect(range(1, 40))->map(fn () => Appointment::newCheckInCode());
        $this->assertCount(40, $codes->unique());
    }

    public function test_doctor_adds_in_person_slot_with_its_own_clinic_location(): void
    {
        $option = $this->profile->consultationOptions()->create(['type' => 'in_person', 'duration_minutes' => 30, 'fee' => 1000, 'is_active' => true]);
        $date = CarbonImmutable::now('Asia/Karachi')->addDays(4)->toDateString();

        $this->actingAs($this->doctor)->get(route('doctor.consultations.physical'))->assertOk()
            ->assertSee('Clinic location for this slot')->assertSee('Sunrise Clinic, 12 Garden Road, Lahore');

        $this->actingAs($this->doctor)->post(route('doctor.availability.slots.store'), [
            'consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '15:00', 'clinic_location' => 'Branch Clinic, Model Town, Lahore',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('doctor_appointment_slots', ['consultation_option_id' => $option->id, 'clinic_location' => 'Branch Clinic, Model Town, Lahore']);
    }
}
