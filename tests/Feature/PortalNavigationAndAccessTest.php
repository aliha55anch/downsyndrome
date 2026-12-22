<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorAppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Navigation consolidation, doctor registration workflow, access management and slot management. */
class PortalNavigationAndAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
    }

    private function account(string $role, string $email, bool $verified = true): User
    {
        $user = User::create(['first_name' => 'Test', 'last_name' => ucfirst($role), 'name' => 'Test '.ucfirst($role), 'email' => $email, 'password' => bcrypt('StrongPassword123')]);
        $user->forceFill(['role' => $role, 'email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    public function test_public_navigation_keeps_login_and_register_together_and_offers_logout(): void
    {
        foreach (['/', route('login'), route('register'), route('doctor.login'), route('doctors.index')] as $url) {
            $this->get($url)->assertOk()->assertSee('nav-login', false)->assertSee('nav-register', false)->assertDontSee('nav-logout', false);
        }

        $parent = $this->account(User::ROLE_PARENT, 'nav-parent@example.test');
        $this->actingAs($parent)->get('/')->assertOk()->assertSee('My dashboard')->assertSee('nav-logout', false)->assertDontSee('nav-register', false);
        $this->actingAs($parent)->withSession(['profile_deferred' => true])->get(route('dashboard'))->assertOk()->assertHeader('Cache-Control', 'must-revalidate, no-cache, no-store, private');

        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get('/')->assertSee('nav-login', false)->assertSee('nav-register', false);
    }

    public function test_parent_consultation_history_combines_appointments_payments_and_requests(): void
    {
        $parent = $this->account(User::ROLE_PARENT, 'history-parent@example.test');
        foreach (['appointments.history', 'appointments.doctors-consulted', 'payments.history', 'consultations.mine'] as $route) {
            $this->actingAs($parent)->get(route($route))->assertOk()
                ->assertSee('Consultation History')
                ->assertSee('All appointments')->assertSee('Doctors consulted')->assertSee('Payments')->assertSee('Consultation requests')
                ->assertDontSee('care-hero', false);
        }
        // "Your appointments" is its own page, not the dashboard, and links on to the full history.
        $this->get(route('appointments.index'))->assertOk()
            ->assertSee('Your appointments')->assertSee('Previously booked')
            ->assertSee(route('appointments.history'), false)->assertDontSee('dashboard-rail', false);
        // The duplicate "Dashboard" and separate history links are no longer in the sidebar.
        $this->withSession(['profile_deferred' => true])->get(route('dashboard'))->assertOk()->assertDontSee('>Appointment history</a>', false)->assertDontSee('>Payment history</a>', false);
    }

    public function test_doctor_registers_logs_in_completes_profile_uploads_documents_and_submits(): void
    {
        $this->post(route('doctor.register.store'), [
            'first_name' => 'Sara', 'last_name' => 'Clinician', 'email' => 'new-doctor@example.test',
            'password' => 'StrongPassword123', 'password_confirmation' => 'StrongPassword123', 'phone' => '+92 300 7654321',
        ])->assertRedirect(route('verification.notice'));

        $doctor = User::where('email', 'new-doctor@example.test')->firstOrFail();
        $profile = $doctor->doctorProfile;
        $this->assertGuest();
        $this->assertFalse($doctor->hasVerifiedEmail());
        $this->assertNull($profile->submitted_at);
        $this->assertSame('not_submitted', $profile->verificationState());

        // Nobody signs in before verifying their email address.
        $credentials = ['email' => 'new-doctor@example.test', 'password' => 'StrongPassword123', 'portal' => 'doctor'];
        $this->post(route('login'), $credentials)->assertRedirect(route('verification.notice'))->assertSessionHasErrors('access');
        $this->assertGuest();
        $this->actingAs($doctor)->get(route('doctor.dashboard'))->assertRedirect(route('verification.notice'));
        $this->post(route('logout'));

        $doctor->markEmailAsVerified();
        $this->post(route('login'), ['email' => 'new-doctor@example.test', 'password' => 'StrongPassword123', 'portal' => 'doctor'])
            ->assertRedirect(route('doctor.dashboard'));
        // Submission is blocked, with an explanation, until the requirements are met.
        $this->get(route('doctor.dashboard'))->assertOk()->assertSee('Application not submitted')->assertSee('Next: complete your professional profile');
        $this->post(route('doctor.application.submit'))->assertSessionHasErrors('documents');

        $this->put(route('doctor.profile.update'), [
            'first_name' => 'Sara', 'last_name' => 'Clinician', 'phone' => '+92 300 7654321', 'professional_title' => 'Dr.',
            'specialty' => 'Pediatrics', 'qualification' => 'MBBS', 'institution' => 'Example University', 'years_experience' => 6,
            'city' => 'Karachi', 'license_number' => 'NEW-DOC-1', 'issuing_authority' => 'Council',
        ])->assertSessionHasNoErrors();
        foreach (['license', 'qualification'] as $type) {
            $this->post(route('doctor.documents.store'), [
                'document_type' => $type, 'document' => UploadedFile::fake()->create($type.'.pdf', 8, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }

        // Not yet visible publicly, and administrators cannot decide on an unsubmitted application.
        $this->get(route('doctors.index'))->assertDontSee('Sara Clinician');
        $admin = $this->account(User::ROLE_ADMIN, 'workflow-admin@example.test');
        $this->actingAs($admin)->patch(route('admin.doctors.status', $profile), ['status' => 'under_review'])->assertRedirect()->assertSessionHasErrors('action');

        $this->actingAs($doctor)->post(route('doctor.application.submit'))->assertSessionHasNoErrors();
        $this->assertNotNull($profile->fresh()->submitted_at);
        $this->get(route('doctor.dashboard'))->assertSee('Application pending');
        $this->assertSame(1, $admin->notifications()->count());

        $doctor->markEmailAsVerified();
        foreach ($profile->currentDocuments as $document) {
            $this->actingAs($admin)->patch(route('admin.doctors.documents.review', [$profile, $document]), ['status' => 'approved']);
        }
        $this->actingAs($admin)->patch(route('admin.doctors.status', $profile), ['status' => 'approved', 'publish' => 1])->assertRedirect();
        $this->assertTrue($profile->fresh()->is_public);
        $this->get(route('doctors.index'))->assertSee('Sara Clinician');
    }

    public function test_staff_only_reach_granted_areas_and_cannot_manage_permissions(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'access-admin@example.test');
        $person = $this->account(User::ROLE_PARENT, 'access-staff@example.test');

        $this->actingAs($admin)->put(route('admin.users.permissions', $person), ['permissions' => ['consultations']])->assertSessionHasErrors('permissions');
        $this->put(route('admin.users.update', $person), ['first_name' => 'Test', 'last_name' => 'Staff', 'email' => $person->email, 'role' => User::ROLE_STAFF])->assertSessionHasNoErrors();
        $this->get(route('admin.users.show', $person))->assertOk()->assertSee('Portal access');

        // A staff account without permissions cannot open the portal.
        $this->actingAs($person->fresh())->get(route('admin.consultations.index'))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.users.permissions', $person), ['permissions' => ['consultations', 'not-a-permission']])->assertSessionHasErrors('permissions.1');
        $this->put(route('admin.users.permissions', $person), ['permissions' => ['consultations']])->assertSessionHasNoErrors();

        $staff = $person->fresh();
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertRedirect(route('admin.consultations.index'));
        $this->get(route('admin.consultations.index'))->assertOk()->assertSee('Consultation Management')->assertSee('Refunds')->assertDontSee('Users &amp; access', false);
        $this->get(route('admin.appointments.index'))->assertOk();
        $this->get(route('admin.refunds.index'))->assertOk();
        $this->get(route('admin.doctors.index'))->assertForbidden();
        $this->get(route('admin.activities.index'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->put(route('admin.users.permissions', $staff), ['permissions' => ['consultations', 'doctors']])->assertForbidden();
        $this->assertFalse($staff->fresh()->hasPermission('doctors'));

        // Changing the role away from staff removes every granted permission.
        $this->actingAs($admin)->put(route('admin.users.update', $staff), ['first_name' => 'Test', 'last_name' => 'Staff', 'email' => $staff->email, 'role' => User::ROLE_PARENT]);
        $this->assertSame(0, $staff->permissions()->count());
        $this->actingAs($staff->fresh())->get(route('admin.consultations.index'))->assertForbidden();
    }

    public function test_admin_navigation_combines_consultation_management(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'nav-admin@example.test');
        $page = $this->actingAs($admin)->get(route('admin.appointments.index'))->assertOk()->assertSee('Consultation Management');
        $this->assertSame(1, substr_count($page->getContent(), '>Consultation Management</a>'));
        $page->assertDontSee('>Refunds</a></nav>', false);
    }

    public function test_doctor_can_edit_and_remove_slots_without_conflicts(): void
    {
        $doctor = $this->account(User::ROLE_APPROVED_DOCTOR, 'slots-doctor@example.test');
        $profile = $doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics', 'qualification' => 'MBBS',
            'institution' => 'University', 'years_experience' => 5, 'city' => 'Lahore', 'license_number' => 'SLOT-1',
            'issuing_authority' => 'Council', 'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
            'submitted_at' => now(),
        ]);
        $this->actingAs($doctor)->put(route('doctor.consultations.settings', 'online'), ['is_active' => 1, 'duration_minutes' => 30, 'fee' => 500])->assertSessionHasNoErrors();
        $option = $profile->consultationOptions()->where('type', 'online')->firstOrFail();
        $date = CarbonImmutable::now('Asia/Karachi')->addDays(3)->toDateString();

        // The end time follows from the consultation length.
        $this->post(route('doctor.availability.slots.store'), ['consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '10:00', 'meeting_url' => 'https://meet.example.test/a'])->assertSessionHasNoErrors();
        $this->post(route('doctor.availability.slots.store'), ['consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '11:00', 'meeting_url' => 'https://meet.example.test/b'])->assertSessionHasNoErrors();
        [$first, $second] = DoctorAppointmentSlot::orderBy('starts_at')->get()->all();
        $this->assertSame(30, (int) $first->starts_at->diffInMinutes($first->ends_at));

        // Editing into another slot's time is rejected; a free time is accepted.
        $this->put(route('doctor.availability.slots.update', $first), ['date' => $date, 'starts_at' => '11:15', 'meeting_url' => 'https://meet.example.test/a'])->assertSessionHasErrors('starts_at');
        $this->put(route('doctor.availability.slots.update', $first), ['date' => $date, 'starts_at' => '09:00', 'meeting_url' => 'https://meet.example.test/a'])->assertSessionHasNoErrors();
        $this->assertSame('09:00', $first->fresh()->localStartsAt()->format('H:i'));

        // Reserved slots cannot be edited and appear under Reserved slots.
        $patient = $this->account(User::ROLE_PARENT, 'slots-patient@example.test');
        $second->update(['status' => DoctorAppointmentSlot::BOOKED]);
        Appointment::forceCreate([
            'patient_user_id' => $patient->id, 'doctor_profile_id' => $profile->id, 'consultation_option_id' => $option->id,
            'doctor_appointment_slot_id' => $second->id, 'consultation_type' => 'online', 'starts_at' => $second->starts_at, 'ends_at' => $second->ends_at,
            'timezone' => 'Asia/Karachi', 'duration_minutes' => 30, 'amount_minor' => 0, 'currency' => 'PKR', 'status' => Appointment::CONFIRMED, 'idempotency_key' => (string) Str::uuid(), 'slot_lock_key' => 'test-lock-'.$second->id,
        ]);
        $this->put(route('doctor.availability.slots.update', $second), ['date' => $date, 'starts_at' => '13:00', 'meeting_url' => 'https://meet.example.test/b'])->assertSessionHasErrors('slot');
        $this->get(route('doctor.consultations.online'))->assertOk()->assertSee('Reserved slots')->assertSee('Test Parent')
            ->assertDontSee('Holidays, leave, and unavailable time')->assertDontSee('Earnings from completed consultations');

        // Removing an open slot frees its time for a new slot.
        $this->delete(route('doctor.availability.slots.close', $first))->assertSessionHasNoErrors();
        $this->post(route('doctor.availability.slots.store'), ['consultation_option_id' => $option->id, 'date' => $date, 'starts_at' => '09:00', 'meeting_url' => 'https://meet.example.test/c'])->assertSessionHasNoErrors();
    }

    public function test_signed_in_users_opening_login_go_to_their_own_portal(): void
    {
        $this->actingAs($this->account(User::ROLE_PENDING_DOCTOR, 'redirect-doctor@example.test'))->get(route('login'))->assertRedirect(route('doctor.dashboard'));
        $this->actingAs($this->account(User::ROLE_ADMIN, 'redirect-admin@example.test'))->get(route('login'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($this->account(User::ROLE_PARENT, 'redirect-parent@example.test'))->get(route('register'))->assertRedirect(route('dashboard'));
    }
    public function test_activities_require_sign_in_and_return_guests_to_them_after_login(): void
    {
        $activity = \App\Models\Activity::create(['title' => 'Guarded activity', 'short_description' => 'Only for members.', 'age_group' => '2 to 3 years',
            'development_area' => 'Motor skills', 'status' => \App\Models\Activity::STATUS_PUBLISHED, 'published_at' => now()]);
        $lesson = $activity->lessons()->create(['title' => 'First lesson', 'position' => 1]);
        $section = $lesson->sections()->create(['activity_id' => $activity->id, 'title' => 'Intro', 'content_type' => 'text', 'position' => 1, 'content' => ['html' => '<p>Hi</p>']]);
        foreach ([route('activities.index'), route('activities.show', $activity), route('activities.lessons.show', [$activity, $lesson]),
            route('activities.slideshow', $activity), route('activities.icon', $activity), route('activities.video', $activity),
            route('activities.section-icon', [$activity, $section]), route('activities.section-media', [$activity, $section])] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        // The cover image stays public for the home page cards (404 here only because no image is stored).
        $this->get(route('activities.image', $activity))->assertNotFound();

        $this->get(route('activities.show', $activity))->assertRedirect(route('login'));
        $parent = $this->account(User::ROLE_PARENT, 'guarded-parent@example.test');
        $this->post('/login', ['email' => $parent->email, 'password' => 'StrongPassword123'])->assertRedirect(route('activities.show', $activity));
        $this->get(route('activities.index'))->assertOk()->assertSee('Guarded activity')->assertDontSee('site-hero__inner', false);
        $this->get(route('doctors.index'))->assertOk()->assertDontSee('site-hero__inner', false)->assertSee('pc-directory--direct', false);
        $this->post(route('logout'));
        $this->get(route('doctors.index'))->assertOk()->assertSee('site-hero__inner', false);
    }

    public function test_admin_sign_in_is_reached_through_admin_url_and_not_offered_publicly(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/activities')->assertRedirect(route('admin.login'));
        $this->get(route('admin.login'))->assertOk()->assertSee('Administrator sign in');
        $this->get(route('login'))->assertOk()->assertDontSee(route('admin.login'), false)->assertDontSee('Administrator sign in');
        $this->get(route('doctor.login'))->assertOk()->assertDontSee(route('admin.login'), false);
        $this->get(route('register'))->assertOk()->assertDontSee(route('admin.login'), false)->assertDontSee('name="role"', false);
        // Registering can never create an admin, even with a forged role field.
        $this->post(route('register'), ['first_name' => 'Sneaky', 'last_name' => 'User', 'email' => 'sneaky@example.test',
            'password' => 'StrongPassword123', 'password_confirmation' => 'StrongPassword123', 'role' => User::ROLE_ADMIN]);
        $this->assertSame(User::ROLE_PARENT, User::where('email', 'sneaky@example.test')->value('role'));
    }
}
