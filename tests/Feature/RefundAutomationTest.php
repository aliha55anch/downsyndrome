<?php

namespace Tests\Feature;

use App\Contracts\MeetingProvider;
use App\Models\Appointment;
use App\Models\AppointmentRefundCase;
use App\Models\DoctorProfile;
use App\Models\PaymentRefund;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Admin-approved refunds sent to Safepay's Refund API, confirmed only by signed webhooks. */
class RefundAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $admin;
    private User $parent;
    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google_apps_script.web_app_url' => '', 'services.google_apps_script.shared_secret' => '',
            'services.safepay.environment' => 'sandbox', 'services.safepay.production_enabled' => false,
            'services.safepay.api_key' => 'sandbox-key', 'services.safepay.secret_key' => 'sandbox-secret',
            'services.safepay.webhook_secret' => 'refund-webhook-secret',
        ]);
        $this->doctor = $this->user('Refund Doctor', User::ROLE_APPROVED_DOCTOR);
        $this->admin = $this->user('Refund Admin', User::ROLE_ADMIN);
        $this->parent = $this->user('Refund Parent', User::ROLE_PARENT);
        $this->profile = $this->doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics',
            'qualification' => 'MBBS', 'institution' => 'Test University', 'years_experience' => 7, 'city' => 'Lahore',
            'license_number' => 'REF-'.Str::upper(Str::random(10)), 'issuing_authority' => 'Council',
            'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
            'availability_published_at' => now(),
        ]);
    }

    public function test_cancelling_a_paid_appointment_opens_a_refund_case_but_free_and_unpaid_ones_do_not(): void
    {
        [$paid, $payment] = $this->paidAppointment();
        $free = $this->appointment(0);
        $unpaid = $this->appointment(250000);
        $unpaid->payments()->create(['payer_user_id' => $this->parent->id, 'provider' => 'safepay', 'status' => PaymentTransaction::FAILED,
            'amount_minor' => 250000, 'currency' => 'PKR', 'idempotency_key' => (string) Str::uuid(), 'provider_reference' => 'track_unpaid']);

        foreach ([$paid, $free, $unpaid] as $appointment) {
            $this->actingAs($this->doctor)->post(route('doctor.appointments.cancel', $appointment), ['reason' => 'Doctor is unavailable that day.'])->assertRedirect();
        }

        $this->assertSame(1, AppointmentRefundCase::count());
        $case = AppointmentRefundCase::firstOrFail();
        $this->assertSame([$paid->id, $payment->id, 250000, AppointmentRefundCase::PENDING_REVIEW],
            [$case->appointment_id, $case->payment_transaction_id, $case->amount_minor, $case->status]);
        $this->assertNotNull($case->requested_at);
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $paid->id, 'event_type' => 'refund_case_opened']);
    }

    public function test_admin_approval_sends_the_refund_to_safepay_and_the_signed_webhook_completes_it(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        $this->fakeRefund(['data' => ['tracker' => ['state' => 'TRACKER_REFUNDED']], 'status' => ['errors' => [], 'message' => 'success']]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case), ['admin_note' => 'Doctor cancelled; full refund.'])
            ->assertRedirect()->assertSessionHas('status');

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://sandbox.api.getsafepay.com/order/payments/v3/'.$payment->provider_reference.'/refund'
            && $request['amount'] === 250000 && $request['currency'] === 'PKR'
            && $request->hasHeader('Authorization', 'Bearer tbt-refund') && $request->hasHeader('X-SFPY-MERCHANT-SECRET', 'sandbox-secret'));
        $case->refresh();
        $this->assertSame(AppointmentRefundCase::PROCESSING, $case->status);
        $this->assertSame('TRACKER_REFUNDED', $case->provider_state);
        $this->assertSame(1, $case->attempt_count);
        $this->assertSame($this->admin->id, $case->approved_by);
        $this->assertNotNull($case->approved_at);
        $this->assertSame(PaymentTransaction::PAID, $payment->fresh()->status, 'Money is not counted as refunded until the webhook arrives.');
        $this->assertDatabaseHas('appointment_email_outbox', ['appointment_id' => $appointment->id, 'recipient_user_id' => $this->parent->id, 'email_type' => 'refund_processing']);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->parent->id]);

        $this->webhook(['token' => 'evt_refund_1', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'state' => 'TRACKER_REFUNDED', 'refund_amount' => 250000, 'currency' => 'PKR',
            'refunded_at' => ['seconds' => now()->timestamp, 'nanos' => 0],
        ]])->assertOk();

        $case->refresh();
        $this->assertSame(AppointmentRefundCase::SUCCEEDED, $case->status);
        $this->assertNotNull($case->completed_at);
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame($case->id, PaymentRefund::firstOrFail()->appointment_refund_case_id);
        $this->assertDatabaseHas('appointment_email_outbox', ['appointment_id' => $appointment->id, 'recipient_user_id' => $this->parent->id, 'email_type' => 'payment_refunded_'.substr(hash('sha256', 'evt_refund_1'), 0, 16)]);

        $this->get(route('admin.refunds.index'))->assertOk()->assertSee('Succeeded')->assertSee($payment->provider_reference)
            ->assertSee('PKR 2,500.00')->assertSee('evt_refund_1');
        $this->actingAs($this->parent)->get(route('appointments.show', $appointment))->assertOk()->assertSee('Refunded (confirmed by Safepay)');
        $this->get(route('payments.history'))->assertOk();
    }

    public function test_a_refund_cannot_be_sent_twice(): void
    {
        [$appointment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        $this->fakeRefund(['data' => ['tracker' => ['state' => 'TRACKER_REFUNDED']]]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case))->assertSessionHasNoErrors();
        $this->post(route('admin.refunds.approve', $case))->assertSessionHasErrors('refund');
        $this->patch(route('admin.refunds.update', $case), ['status' => 'rejected', 'admin_note' => 'Trying to reject.'])->assertSessionHasErrors('refund');

        Http::assertSentCount(2); // one token request and one refund request
        $this->assertSame(1, $case->fresh()->attempt_count);
        // Re-cancelling the same appointment never opens a second case.
        $this->assertNull(app(\App\Services\AppointmentRefundCaseService::class)->requestRemainingAmount($appointment->fresh(), $this->admin, 'again')?->wasRecentlyCreated ?: null);
        $this->assertSame(1, AppointmentRefundCase::count());
    }

    public function test_refund_amount_never_exceeds_what_is_left_on_the_payment(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        // Safepay already returned part of the money (for example from its dashboard) before approval.
        $this->webhook(['token' => 'evt_partial_first', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 50000, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->fakeRefund(['data' => ['tracker' => ['state' => 'TRACKER_REFUNDED']]]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case))->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/refund') && $request['amount'] === 200000);
        $this->assertSame(200000, $case->fresh()->amount_minor);
        $this->assertSame(50000, $case->fresh()->amount_previously_refunded_minor);

        // A webhook that would refund more than was paid is rejected and changes nothing.
        $this->webhook(['token' => 'evt_too_much', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 250000, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(1, PaymentRefund::count());
        $this->webhook(['token' => 'evt_rest', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 200000, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(AppointmentRefundCase::SUCCEEDED, $case->fresh()->status);
        $this->assertSame(250000, (int) PaymentRefund::sum('amount_minor'));
    }

    public function test_a_refused_refund_is_marked_failed_and_can_be_retried(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        Http::fakeSequence()
            ->push(['data' => 'tbt-1'])
            ->push(['data' => null, 'status' => ['errors' => ['payment is not yet settled'], 'message' => 'error']], 422)
            ->push(['data' => 'tbt-2'])
            ->push(['data' => ['tracker' => ['state' => 'TRACKER_REFUNDED']]]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case))->assertRedirect();
        $case->refresh();
        $this->assertSame(AppointmentRefundCase::FAILED, $case->status);
        $this->assertStringContainsString('payment is not yet settled', $case->failure_reason);
        $this->assertDatabaseHas('appointment_email_outbox', ['appointment_id' => $appointment->id, 'email_type' => 'refund_failed']);
        $this->get(route('admin.refunds.index'))->assertSee('Retry refund through Safepay');

        $this->post(route('admin.refunds.approve', $case), ['admin_note' => 'Retry after settlement.'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(AppointmentRefundCase::PROCESSING, $case->status);
        $this->assertSame(2, $case->attempt_count);
        $this->assertNull($case->failure_reason);

        // Safepay's webhook settles it.
        $this->webhook(['token' => 'evt_after_retry', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 250000, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(AppointmentRefundCase::SUCCEEDED, $case->fresh()->status);
    }

    public function test_an_unconfirmed_outcome_stays_processing_until_safepay_answers_or_an_admin_checks(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        Http::fake([
            '*/client/passport/v1/token' => Http::response(['data' => 'tbt-refund']),
            '*/refund' => fn () => throw new ConnectionException('timed out'),
        ]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case))->assertRedirect();
        $case->refresh();
        $this->assertSame(AppointmentRefundCase::PROCESSING, $case->status, 'A timeout is never treated as a failure, so the refund cannot be sent twice.');
        $this->assertStringContainsString('did not confirm', $case->failure_reason);
        $this->post(route('admin.refunds.approve', $case))->assertSessionHasErrors('refund');

        // The admin checked Safepay, saw no refund, and marks it failed so it can be retried.
        $this->patch(route('admin.refunds.update', $case), ['status' => 'failed', 'admin_note' => 'No refund visible in Safepay dashboard.'])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentRefundCase::FAILED, $case->fresh()->status);

        // A late webhook still settles a case marked failed.
        $this->webhook(['token' => 'evt_late_refund', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 250000, 'currency' => 'PKR',
        ]])->assertOk();
        $this->assertSame(AppointmentRefundCase::SUCCEEDED, $case->fresh()->status);
        $this->post(route('admin.refunds.approve', $case))->assertSessionHasErrors('refund');
    }

    public function test_admin_can_reject_a_refund_and_the_parent_is_told(): void
    {
        [$appointment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        Http::fake();

        $this->actingAs($this->admin)->patch(route('admin.refunds.update', $case), ['status' => 'rejected', 'admin_note' => 'Refund handled offline.'])->assertSessionHasNoErrors();

        $this->assertSame(AppointmentRefundCase::REJECTED, $case->fresh()->status);
        Http::assertNothingSent();
        $this->assertDatabaseHas('appointment_email_outbox', ['appointment_id' => $appointment->id, 'email_type' => 'refund_rejected']);
        $this->post(route('admin.refunds.approve', $case))->assertSessionHasErrors('refund');
    }

    public function test_refund_webhooks_need_a_valid_signature(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        $body = json_encode(['token' => 'evt_forged', 'type' => 'payment.refunded', 'data' => ['tracker' => $payment->provider_reference, 'refund_amount' => 250000, 'currency' => 'PKR']]);

        $this->call('POST', route('webhooks.safepay'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SFPY_SIGNATURE' => hash_hmac('sha512', $body, 'wrong-secret')], $body)->assertStatus(400);
        $this->call('POST', route('webhooks.safepay'), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);

        $this->assertSame(0, PaymentRefund::count());
        $this->assertSame(PaymentTransaction::PAID, $payment->fresh()->status);
        $this->assertSame(AppointmentRefundCase::PENDING_REVIEW, $case->fresh()->status);
    }

    public function test_refunds_are_blocked_without_credentials_or_when_live_payments_are_off(): void
    {
        [$appointment] = $this->paidAppointment();
        $case = $this->cancelAndOpenCase($appointment);
        Http::fake();
        config(['services.safepay.environment' => 'production', 'services.safepay.production_enabled' => false]);

        $this->actingAs($this->admin)->post(route('admin.refunds.approve', $case))->assertRedirect();

        Http::assertNothingSent();
        $this->assertSame(AppointmentRefundCase::FAILED, $case->fresh()->status);
        $this->assertStringContainsString('Production payments are disabled', $case->fresh()->failure_reason);
    }

    public function test_doctor_revenue_subtracts_verified_refunds_only(): void
    {
        [$appointment, $payment] = $this->paidAppointment();
        $appointment->update(['status' => Appointment::COMPLETED, 'starts_at' => now('UTC')->subDays(2), 'ends_at' => now('UTC')->subDays(2)->addMinutes(30)]);
        $this->actingAs($this->doctor)->get(route('doctor.revenue'))->assertOk()
            ->assertViewHas('totals', fn ($totals) => $totals['PKR']['net_minor'] === 250000);

        $this->webhook(['token' => 'evt_goodwill', 'type' => 'payment.refunded', 'data' => [
            'tracker' => $payment->provider_reference, 'refund_amount' => 50000, 'currency' => 'PKR',
        ]])->assertOk();

        $this->get(route('doctor.revenue'))->assertOk()->assertViewHas('totals', fn ($totals) => $totals['PKR']['gross_minor'] === 250000
            && $totals['PKR']['refunded_minor'] === 50000 && $totals['PKR']['net_minor'] === 200000);
    }

    public function test_meeting_links_are_added_automatically_and_a_provider_failure_can_be_retried(): void
    {
        $provider = new class implements MeetingProvider {
            public bool $fail = true;
            public function provision(Appointment $appointment): ?string
            {
                if ($this->fail) throw new RuntimeException('Meeting service unavailable');
                return 'https://meet.example.test/auto-'.$appointment->id;
            }
            public function revoke(Appointment $appointment): void {}
        };
        $this->app->instance(MeetingProvider::class, $provider);
        $appointment = $this->appointment(0);
        $appointment->update(['meeting_link' => null]);

        $this->assertFalse(app(\App\Services\AppointmentMeetingService::class)->provision($appointment->fresh()));
        $this->assertNull($appointment->fresh()->meeting_link);
        $this->assertSame(Appointment::CONFIRMED, $appointment->fresh()->status, 'A provider failure never undoes the booking.');
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $appointment->id, 'event_type' => 'meeting_provider_failed']);

        $provider->fail = false;
        $this->assertTrue(app(\App\Services\AppointmentMeetingService::class)->provision($appointment->fresh()));
        $this->assertSame('https://meet.example.test/auto-'.$appointment->id, $appointment->fresh()->meeting_link);
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $appointment->id, 'event_type' => 'meeting_provider_link_created']);
    }

    /** @return array{0: Appointment, 1: PaymentTransaction} */
    private function paidAppointment(): array
    {
        $appointment = $this->appointment(250000);
        $payment = $appointment->payments()->create([
            'payer_user_id' => $this->parent->id, 'provider' => 'safepay', 'status' => PaymentTransaction::PAID,
            'amount_minor' => 250000, 'currency' => 'PKR', 'idempotency_key' => (string) Str::uuid(),
            'provider_reference' => 'track_'.Str::lower(Str::random(12)), 'paid_at' => now(),
        ]);

        return [$appointment, $payment];
    }

    private function appointment(int $amountMinor): Appointment
    {
        static $hour = 9;
        $start = CarbonImmutable::now('Asia/Karachi')->addDays(5)->setTime($hour++, 0);
        $option = $this->profile->consultationOptions()->firstOrCreate(['type' => 'online'], ['duration_minutes' => 30, 'fee' => $amountMinor / 100, 'is_active' => true]);

        return Appointment::create([
            'patient_user_id' => $this->parent->id, 'doctor_profile_id' => $this->profile->id, 'consultation_option_id' => $option->id,
            'consultation_type' => 'online', 'duration_minutes' => 30, 'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(30)->utc(),
            'timezone' => 'Asia/Karachi', 'amount_minor' => $amountMinor, 'currency' => 'PKR', 'status' => Appointment::CONFIRMED,
            'slot_lock_key' => 'doctor:'.$this->profile->id.':'.$start->utc()->format('YmdHis'), 'idempotency_key' => (string) Str::uuid(),
            'meeting_link' => 'https://meet.example.test/room',
        ]);
    }

    private function cancelAndOpenCase(Appointment $appointment): AppointmentRefundCase
    {
        $this->actingAs($this->doctor)->post(route('doctor.appointments.cancel', $appointment), ['reason' => 'Doctor is unavailable that day.'])->assertRedirect();

        return AppointmentRefundCase::where('appointment_id', $appointment->id)->firstOrFail();
    }

    private function fakeRefund(array $refundResponse): void
    {
        Http::fake([
            '*/client/passport/v1/token' => Http::response(['data' => 'tbt-refund']),
            '*/refund' => Http::response($refundResponse),
        ]);
    }

    private function webhook(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', route('webhooks.safepay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_SFPY_SIGNATURE' => hash_hmac('sha512', $body, 'refund-webhook-secret'),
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
}
