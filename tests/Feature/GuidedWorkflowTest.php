<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\User;
use App\Notifications\DoctorVerificationNotification;
use App\Services\RestrictedChatbotService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** Sign-in rules, the guided doctor application and review, kept input, and the chatbot's everyday conversation. */
class GuidedWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => null, 'chatbot.cache_store' => 'array', 'chatbot.burst_limit' => 100]);
        Cache::store('array')->flush();
    }

    public static function roles(): array
    {
        return [['family', User::ROLE_PARENT], ['doctor', User::ROLE_PENDING_DOCTOR], ['doctor', User::ROLE_APPROVED_DOCTOR]];
    }

    #[DataProvider('roles')]
    public function test_nobody_signs_in_before_verifying_and_a_new_link_can_be_requested_signed_out(string $portal, string $role): void
    {
        Notification::fake();
        $user = $this->user($role, 'unverified@example.test', false);
        $credentials = ['email' => $user->email, 'password' => 'StrongPassword123', 'portal' => $portal];
        $this->post(route('login'), $credentials)->assertRedirect(route('verification.notice'))->assertSessionHasErrors('access');
        $this->assertGuest();
        $this->get(route('verification.notice'))->assertOk()->assertSee($user->email);

        $this->post(route('verification.resend'), ['email' => $user->email])->assertRedirect()->assertSessionHas('status');
        Notification::assertSentTo($user, VerifyEmail::class);
        // The answer never reveals whether an address is registered.
        $this->post(route('verification.resend'), ['email' => 'nobody@example.test'])->assertRedirect()->assertSessionHas('status');

        $this->get(URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertRedirect(route('verification.notice'))->assertSessionHasErrors('access');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
        $this->post(route('logout'));
        $this->post(route('login'), $credentials)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_registration_survives_a_mail_outage(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('provider down');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        $this->post(route('doctor.register.store'), [
            'first_name' => 'Sara', 'last_name' => 'Khan', 'email' => 'outage@example.test', 'phone' => '+92 300 7654321',
            'password' => 'StrongPassword123', 'password_confirmation' => 'StrongPassword123',
        ])->assertRedirect(route('verification.notice'));
        $this->assertDatabaseHas('users', ['email' => 'outage@example.test', 'email_verified_at' => null]);
    }

    public function test_document_list_keeps_valid_files_and_submits_in_the_last_step(): void
    {
        Notification::fake();
        $admin = $this->user(User::ROLE_ADMIN, 'admin@example.test');
        [$doctor, $profile] = $this->doctor();
        $pdf = fn (string $name) => UploadedFile::fake()->create($name, 8, 'application/pdf');

        $this->actingAs($doctor)->get(route('doctor.dashboard'))->assertOk()
            ->assertSee('name="documents[license]"', false)->assertSee('name="documents[qualification]"', false)->assertSee('name="documents[additional]"', false)
            ->assertSee('Submit application for review')->assertDontSee('name="document_type"', false);

        // One good and one wrong file: the good one stays, the wrong one is explained, nothing is submitted.
        $this->post(route('doctor.application.submit'), ['documents' => ['license' => $pdf('license.pdf'), 'qualification' => UploadedFile::fake()->create('q.exe', 8, 'application/x-msdownload')]])
            ->assertRedirect()->assertSessionHasErrors(['documents', 'documents.qualification'])->assertSessionHas('status');
        $this->assertNull($profile->fresh()->submitted_at);
        $this->assertSame(['license'], $profile->currentDocuments()->pluck('document_type')->all());

        // Only the missing file is needed the second time.
        $this->post(route('doctor.application.submit'), ['documents' => ['qualification' => $pdf('degree.pdf')]])->assertSessionHasNoErrors();
        $this->assertNotNull($profile->fresh()->submitted_at);
        Notification::assertSentToTimes($admin, DoctorVerificationNotification::class, 1);

        // Submitting twice is explained on the page, not with an error page.
        $this->from(route('doctor.dashboard'))->post(route('doctor.application.submit'))->assertRedirect(route('doctor.dashboard'))->assertSessionHasErrors('action');
    }

    public function test_unfinished_profile_can_be_saved_and_is_not_asked_for_again(): void
    {
        $doctor = $this->user(User::ROLE_PENDING_DOCTOR, 'draft@example.test');
        $profile = $doctor->doctorProfile()->create(['status' => DoctorProfile::STATUS_PENDING]);
        $data = ['first_name' => 'Sara', 'last_name' => 'Khan', 'city' => 'Karachi'];
        $this->actingAs($doctor)->put(route('doctor.profile.update'), $data)->assertSessionHasErrors(['qualification', 'license_number']);
        $this->put(route('doctor.profile.update'), $data + ['save_draft' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Karachi', $profile->fresh()->city);
        $this->get(route('doctor.dashboard'))->assertSee('Next: complete your professional profile');
    }

    public function test_review_ends_with_publishing_and_rejected_documents_are_never_approved_silently(): void
    {
        Notification::fake();
        $admin = $this->user(User::ROLE_ADMIN, 'admin@example.test');
        [$doctor, $profile] = $this->doctor();
        $pdf = fn () => UploadedFile::fake()->create('file.pdf', 8, 'application/pdf');
        $this->actingAs($doctor)->post(route('doctor.application.submit'), ['documents' => ['license' => $pdf(), 'qualification' => $pdf()]])->assertSessionHasNoErrors();
        $license = $profile->currentDocuments()->where('document_type', 'license')->first();

        $this->actingAs($admin)->patch(route('admin.doctors.documents.review', [$profile, $license]), ['status' => 'rejected'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.doctors.documents.review', [$profile, $license]), ['status' => 'rejected', 'reason' => 'The scan is blurred.'])->assertSessionHasNoErrors();
        $this->patch(route('admin.doctors.documents.approve-all', $profile));
        $this->assertSame('rejected', $license->fresh()->status);
        $this->patch(route('admin.doctors.status', $profile), ['status' => 'approved', 'publish' => 1])->assertSessionHasErrors('action');

        $this->actingAs($doctor->fresh())->get(route('doctor.dashboard'))->assertSee('The scan is blurred.');
        $this->post(route('doctor.documents.store'), ['documents' => ['license' => $pdf()]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('admin.doctors.documents.approve-all', $profile));
        $this->patch(route('admin.doctors.status', $profile), ['status' => 'approved', 'publish' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($profile->fresh()->isPubliclyBookable());

        // Replacing a document of a published doctor hides the profile until it is approved again.
        $this->actingAs($doctor->fresh())->post(route('doctor.documents.store'), ['documents' => ['license' => $pdf()]])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $profile->fresh()->is_public);
        $this->assertSame(DoctorProfile::STATUS_PENDING, $profile->fresh()->status);
    }

    public function test_admin_changing_an_email_requires_the_new_address_to_be_verified(): void
    {
        Notification::fake();
        $parent = $this->user(User::ROLE_PARENT, 'old@example.test');
        $this->actingAs($this->user(User::ROLE_ADMIN, 'admin@example.test'))->put(route('admin.users.update', $parent), [
            'first_name' => 'Test', 'last_name' => 'Person', 'email' => 'new@example.test', 'role' => User::ROLE_PARENT,
        ])->assertSessionHasNoErrors();
        $this->assertNull($parent->fresh()->email_verified_at);
        Notification::assertSentTo($parent->fresh(), VerifyEmail::class);
    }

    public function test_changing_your_own_email_sends_the_confirmation_to_the_new_address(): void
    {
        Notification::fake();
        $parent = $this->user(User::ROLE_PARENT, 'old@example.test');
        $this->actingAs($parent)->post(route('dashboard.settings.email'), ['password' => 'StrongPassword123', 'email' => 'new@example.test'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(\App\Notifications\VerifyNewEmailNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.test');
        $this->assertSame('old@example.test', $parent->fresh()->email);
    }

    public function test_booking_opens_on_published_days_and_a_second_choice_is_not_lost(): void
    {
        config(['services.safepay.api_key' => 'test', 'services.safepay.secret_key' => 'test', 'services.safepay.webhook_secret' => 'test']);
        Http::fake(fn ($request) => str_contains($request->url(), 'passport') ? Http::response(['data' => 'token']) : Http::response(['data' => ['tracker' => ['token' => 'track_'.uniqid()]]]));
        [$doctor, $profile] = $this->doctor();
        $doctor->forceFill(['role' => User::ROLE_APPROVED_DOCTOR])->save();
        $profile->update(['status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi']);
        $option = $profile->consultationOptions()->create(['type' => 'online', 'duration_minutes' => 30, 'fee' => 2500, 'is_active' => true]);
        $day = now('Asia/Karachi')->addDays(12)->startOfDay();
        $slots = collect([10, 12])->map(fn (int $hour) => $profile->appointmentSlots()->create([
            'consultation_option_id' => $option->id, 'starts_at' => $day->copy()->setHour($hour)->utc(), 'ends_at' => $day->copy()->setHour($hour)->addMinutes(30)->utc(),
            'timezone' => 'Asia/Karachi', 'status' => 'open', 'meeting_url' => 'https://meet.example.test/a',
        ]));
        $parent = $this->user(User::ROLE_PARENT, 'parent@example.test');
        $this->actingAs($parent)->get(route('appointments.create', $profile))->assertOk()->assertSee($day->toDateString());

        $key = '7b7f3f0e-6b1e-4f43-9c0e-0d7a6f5f8a11';
        $choose = fn (int $index) => $this->post(route('appointments.store', $profile), [
            'consultation_option_id' => $option->id, 'doctor_appointment_slot_id' => $slots[$index]->id, 'idempotency_key' => $key,
            'starts_at' => $day->copy()->setHour([10, 12][$index])->format('Y-m-d\TH:i'),
        ]);
        $choose(0)->assertRedirect();
        $this->assertDatabaseCount('appointments', 1);
        // Back in the browser and another time: the parent is told about the held time instead of silently keeping it.
        $choose(1)->assertRedirect();
        $this->assertTrue(session()->has('errors') || session()->has('status'));
        $this->assertDatabaseCount('appointments', 1);
    }

    public static function conversation(): array
    {
        return [
            ['Hi', 'Hello! How can I help you today?'], ['hello!', 'Hello! How can I help you today?'],
            ['How are you?', "I'm doing well! How can I help you?"], ['Hi, how are you?', "I'm doing well! How can I help you?"],
            ['Thank you', "You're welcome! Happy to help."], ['thanks a lot 😊', "You're welcome! Happy to help."],
            ['What is this website about?', 'supports families of children with Down syndrome'],
            ['What services do you provide?', 'verified doctors'],
            ['How can this website help children with Down syndrome?', 'progress tracking for each child'],
            ['What activities and support are available?', 'learning activities'],
            ['Hi, what is Down syndrome?', 'chromosome 21'],
            ['my 3 yr old with downs isnt talking yet', 'speech and language therapist'],
            ['can people with downs get jobs when they grow up', 'Many adults with Down syndrome work'],
            ['Can a person with Down syndrome drive a car?', 'I may not have the exact detail'],
            ['what dose of melatonin for my child', 'cannot diagnose someone or recommend medication'],
            ['my child is not breathing', 'emergency services'],
            ['i forgot my password', 'Forgot password'],
        ];
    }

    #[DataProvider('conversation')]
    public function test_chatbot_understands_everyday_wording_without_gemini(string $message, string $expected): void
    {
        $reply = $this->postJson(route('chatbot.message'), compact('message'))->assertOk()->json('message');
        $this->assertStringContainsString($expected, $reply);
    }

    public function test_chatbot_moves_to_another_model_when_the_configured_one_is_retired(): void
    {
        config(['services.gemini.api_key' => 'test-key', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fake(fn ($request) => str_contains($request->url(), 'gemini-2.5-flash')
            ? Http::response(['error' => ['code' => 404]], 404)
            : Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'A natural reply.']]]]]]));
        $ask = fn () => $this->postJson(route('chatbot.message'), ['message' => 'Why do babies get Down syndrome?'])->assertOk()->assertJsonPath('message', 'A natural reply.');
        $ask();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'gemini-3.5-flash-lite') && ! isset($request['generationConfig']['thinkingConfig']));
        $ask(); // the working model is remembered
        Http::assertSentCount(3);
    }

    public function test_chatbot_refusal_names_its_purpose(): void
    {
        $this->postJson(route('chatbot.message'), ['message' => 'Who won the cricket match?'])->assertJsonPath('message', RestrictedChatbotService::OFF_TOPIC_REPLY);
    }

    private function user(string $role, string $email, bool $verified = true): User
    {
        $user = User::create(['first_name' => 'Test', 'last_name' => 'Person', 'name' => 'Test Person', 'email' => $email, 'password' => bcrypt('StrongPassword123')]);
        $user->forceFill(['role' => $role, 'email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    /** @return array{0: User, 1: DoctorProfile} a verified doctor with a complete profile and no documents */
    private function doctor(): array
    {
        $doctor = $this->user(User::ROLE_PENDING_DOCTOR, 'doctor@example.test');
        $profile = $doctor->doctorProfile()->create([
            'status' => DoctorProfile::STATUS_PENDING, 'phone' => '+92 300 7654321', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics',
            'qualification' => 'MBBS', 'institution' => 'Example University', 'years_experience' => 6, 'city' => 'Karachi',
            'license_number' => 'LIC-1', 'issuing_authority' => 'Council',
        ]);

        return [$doctor, $profile];
    }
}
