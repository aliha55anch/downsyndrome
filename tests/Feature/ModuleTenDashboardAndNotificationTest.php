<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Activity;
use App\Models\ActivityEnrollment;
use App\Models\ActivitySectionProgress;
use App\Models\ActivityTrackingPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModuleTenDashboardAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $email): User
    {
        $user = User::create([
            'first_name' => 'Test', 'last_name' => 'User', 'name' => 'Test User',
            'email' => $email, 'password' => Hash::make('password-example'),
        ]);
        $user->forceFill(['role' => $role, 'email_verified_at' => now()])->save();
        return $user;
    }

    public function test_patient_dashboard_has_compact_navigation_and_notification_bell(): void
    {
        $patient = $this->account(User::ROLE_PARENT, 'patient-dashboard@example.test');
        $this->actingAs($patient)->withSession(['profile_deferred' => true])->get(route('dashboard'))
            ->assertOk()->assertSee('Upcoming appointments')->assertSee('Activity Progress')
            ->assertSee('notification-bell')->assertSee('Consultation History')->assertSee('Back to main website')->assertSee(url('/'))
            ->assertDontSee('Professional support')->assertDontSee('My Activities');
    }

    public function test_public_session_endpoint_returns_only_the_current_patients_notification_preview(): void
    {
        $patient = $this->account(User::ROLE_PARENT, 'patient-session-bell@example.test');
        $patient->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'admin_broadcast',
            'data' => ['title' => 'Appointment update', 'message' => 'Please check your booking.', 'url' => '/appointments'],
        ]);

        $this->actingAs($patient)->getJson('/api/session')->assertOk()
            ->assertJsonPath('unread_notifications_count', 1)
            ->assertJsonPath('recent_notifications.0.title', 'Appointment update')
            ->assertJsonPath('recent_notifications.0.url', '/appointments');
    }

    public function test_approved_doctor_login_opens_appointments(): void
    {
        $this->account(User::ROLE_APPROVED_DOCTOR, 'doctor-login@example.test');
        $this->post(route('login'), ['email' => 'doctor-login@example.test', 'password' => 'password-example'])
            ->assertRedirect(route('doctor.appointments.index'));
    }

    public function test_activity_progress_shows_only_activities_the_child_is_enrolled_in(): void
    {
        $patient = $this->account(User::ROLE_PARENT, 'patient-progress@example.test');
        $child = $patient->children()->create(['name' => 'Alex', 'date_of_birth' => '2021-01-01']);
        $enrolled = Activity::create(['title' => 'Enrolled learning', 'short_description' => 'Joined activity', 'age_group' => '3 to 5 years', 'development_area' => 'Communication and language', 'status' => 'published', 'published_at' => now()]);
        Activity::create(['title' => 'Not joined learning', 'short_description' => 'Not joined', 'age_group' => '3 to 5 years', 'development_area' => 'Motor skills', 'status' => 'published', 'published_at' => now()]);
        ActivityEnrollment::create(['user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $enrolled->id, 'status' => 'in_progress']);

        $this->actingAs($patient)->get(route('dashboard.progress'))
            ->assertOk()->assertSee('Enrolled learning')->assertDontSee('Not joined learning')
            ->assertDontSee('Choose activities to track')->assertDontSee('Track this activity');
    }

    public function test_progress_chart_uses_saved_section_records_and_labels_completion_and_average_separately(): void
    {
        $patient = $this->account(User::ROLE_PARENT, 'patient-saved-progress@example.test');
        $child = $patient->children()->create(['name' => 'Sam', 'date_of_birth' => '2021-01-01']);
        $activity = Activity::create([
            'title' => 'Shared story time', 'short_description' => 'Read together.',
            'age_group' => '3 to 5 years', 'development_area' => 'Communication and language',
            'status' => 'published', 'published_at' => now(),
        ]);
        $sections = collect([
            $activity->sections()->create(['title' => 'Choose a story', 'content_type' => 'text', 'position' => 1, 'content' => ['text' => 'Choose.']]),
            $activity->sections()->create(['title' => 'Read aloud', 'content_type' => 'text', 'position' => 2, 'content' => ['text' => 'Read.']]),
        ]);
        ActivityEnrollment::create(['user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id, 'status' => 'in_progress']);
        ActivitySectionProgress::create([
            'user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id,
            'activity_section_id' => $sections[0]->id, 'section_title_snapshot' => $sections[0]->title, 'status' => 'completed',
        ]);

        $this->actingAs($patient)->get(route('dashboard.progress'))
            ->assertOk()->assertSee('Shared story time')
            ->assertSee('0 of 1 activities complete')
            ->assertSee('50% average progress')
            ->assertSee('Average progress across 1 tracked activities in Communication and language', false)
            ->assertSee('role="progressbar"', false)->assertSee('aria-valuenow="50"', false);
    }

    public function test_saved_video_watch_progress_keeps_the_existing_completion_threshold(): void
    {
        $patient = $this->account(User::ROLE_PARENT, 'patient-video-progress@example.test');
        $child = $patient->children()->create(['name' => 'Jamie', 'date_of_birth' => '2021-01-01']);
        $activity = Activity::create([
            'title' => 'Copy the movement', 'short_description' => 'Watch and practice.',
            'age_group' => '3 to 5 years', 'development_area' => 'Motor skills',
            'status' => 'published', 'published_at' => now(),
        ]);
        $section = $activity->sections()->create([
            'title' => 'Demonstration', 'content_type' => 'video', 'position' => 1,
            'content' => ['media_path' => 'activity-content/videos/demo.mp4'],
        ]);
        ActivityEnrollment::create([
            'user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id, 'status' => 'in_progress',
        ]);
        ActivityTrackingPreference::create([
            'user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id, 'is_tracking' => true,
        ]);

        $this->actingAs($patient)->postJson(route('dashboard.progress.section.track', [$activity, $section]), [
            'child_id' => $child->id, 'method' => 'video_progress', 'watched_percent' => 50,
        ])->assertOk()->assertJson(['ok' => true, 'status' => 'in_progress', 'watched_percent' => 50, 'threshold' => 75]);
        $this->assertDatabaseHas('activity_section_progress', [
            'user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id,
            'activity_section_id' => $section->id, 'watched_percent' => 50, 'status' => 'not_started',
        ]);

        $this->postJson(route('dashboard.progress.section.track', [$activity, $section]), [
            'child_id' => $child->id, 'method' => 'video_progress', 'watched_percent' => 75,
        ])->assertOk()->assertJson([
            'ok' => true, 'status' => 'completed', 'method' => 'video_threshold', 'watched_percent' => 75, 'threshold' => 75,
        ]);
        $this->assertDatabaseHas('activity_section_progress', [
            'user_id' => $patient->id, 'child_id' => $child->id, 'activity_id' => $activity->id,
            'activity_section_id' => $section->id, 'watched_percent' => 75, 'status' => 'completed',
        ]);
    }

    public function test_admin_sends_one_audited_in_app_notification_to_the_selected_audience(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-notifications@example.test');
        $patient = $this->account(User::ROLE_PARENT, 'patient-notifications@example.test');
        $doctor = $this->account(User::ROLE_APPROVED_DOCTOR, 'approved-notifications@example.test');
        $pendingDoctor = $this->account(User::ROLE_PENDING_DOCTOR, 'pending-notifications@example.test');

        $this->actingAs($admin)->get(route('admin.notifications.create'))->assertOk()->assertSee('Send a notification');
        $send = [
            'send_key' => (string) Str::uuid(),
            'audience' => 'patients', 'title' => 'Clinic update', 'message' => 'The clinic schedule changed.',
            'internal_url' => '/appointments',
        ];
        $this->post(route('admin.notifications.store'), $send)->assertRedirect(route('admin.notifications.create'));
        $this->post(route('admin.notifications.store'), $send)->assertRedirect(route('admin.notifications.create'))->assertSessionHas('status', 'This notification form was already submitted. No duplicate notifications were sent.');

        $this->assertCount(1, $patient->fresh()->notifications);
        $this->assertCount(0, $doctor->fresh()->notifications);
        $this->assertCount(0, $pendingDoctor->fresh()->notifications);
        $this->assertDatabaseHas('admin_notification_batches', ['admin_user_id' => $admin->id, 'audience' => 'patients', 'recipient_count' => 1]);

        $this->actingAs($patient)->withSession(['profile_deferred' => true])->get(route('dashboard'))->assertOk()->assertSee('Clinic update')->assertSee('The clinic schedule changed.');
        $notification = $patient->fresh()->notifications()->firstOrFail();
        $this->actingAs($patient)->patch(route('notifications.read-all'))->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_admin_notification_rejects_external_destination_and_non_admin_senders(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-invalid-notifications@example.test');
        $patient = $this->account(User::ROLE_PARENT, 'patient-invalid-notifications@example.test');
        $this->actingAs($admin)->from(route('admin.notifications.create'))->post(route('admin.notifications.store'), [
            'send_key' => (string) Str::uuid(), 'audience' => 'patients', 'title' => 'Reminder', 'message' => 'Please review your appointment.',
            'internal_url' => 'https://evil.example/redirect',
        ])->assertSessionHasErrors('internal_url');
        $this->actingAs($patient)->post(route('admin.notifications.store'), [
            'send_key' => (string) Str::uuid(), 'audience' => 'patients', 'title' => 'Reminder', 'message' => 'Please review your appointment.',
        ])->assertForbidden();
    }
}
