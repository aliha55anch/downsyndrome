<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityEnrollment;
use App\Models\ActivityRecommendation;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrollment_needs_a_child_and_progress_is_kept_per_child(): void
    {
        $parent = $this->user(User::ROLE_PARENT);
        $activity = $this->activity();
        $text = $activity->sections()->create(['title' => 'Read', 'content_type' => 'text', 'content' => ['html' => '<p>a</p>'], 'position' => 1]);
        $video = $activity->sections()->create(['title' => 'Watch', 'content_type' => 'video', 'content' => ['media_path' => 'x.mp4'], 'position' => 2]);

        $this->actingAs($parent)->post(route('activities.enroll', $activity))->assertRedirect(route('dashboard.children.create'));
        $this->assertSame(0, ActivityEnrollment::count());
        $this->post(route('dashboard.children.store'), ['name' => 'Ali', 'age' => 3])->assertRedirect(route('activities.show', $activity, false));

        // Exactly one child is picked automatically.
        $this->post(route('activities.enroll', $activity))->assertSessionHasNoErrors();
        $ali = $parent->children()->firstOrFail();
        $this->assertDatabaseHas('activity_enrollments', ['child_id' => $ali->id, 'activity_id' => $activity->id]);

        $sara = $parent->children()->create(['name' => 'Sara', 'date_of_birth' => '2022-01-01']);
        $this->post(route('activities.enroll', $activity))->assertSessionHasErrors('child_id');
        $track = fn ($child, $section, array $data) => $this->postJson(route('dashboard.progress.section.track', [$activity, $section]), ['child_id' => $child->id] + $data);
        $track($sara, $text, ['method' => 'content_viewed'])->assertStatus(409);
        $this->post(route('activities.enroll', $activity), ['child_id' => $sara->id])->assertSessionHasNoErrors();

        $track($ali, $video, ['method' => 'content_viewed'])->assertStatus(422);
        $track($sara, $text, ['method' => 'content_viewed'])->assertOk();
        $track($ali, $video, ['method' => 'video_progress', 'watched_percent' => 40])->assertOk();
        $this->assertSame(20, ActivityEnrollment::where('child_id', $ali->id)->value('progress_percent'));
        $this->assertSame(50, ActivityEnrollment::where('child_id', $sara->id)->value('progress_percent'));

        // New content lowers the saved figure instead of leaving it stale.
        $activity->sections()->create(['title' => 'More', 'content_type' => 'text', 'content' => ['html' => '<p>b</p>'], 'position' => 3]);
        $this->get(route('dashboard.progress', ['child_id' => $sara->id]))->assertOk()->assertSee('33%');
        $this->assertSame(33, ActivityEnrollment::where('child_id', $sara->id)->value('progress_percent'));
    }

    public function test_doctor_activity_is_hidden_until_an_administrator_approves_it(): void
    {
        [$doctor] = $this->doctor();
        [$other] = $this->doctor();
        $admin = $this->user(User::ROLE_ADMIN);
        $parent = $this->user(User::ROLE_PARENT);
        $category = ActivityCategory::query()->firstOrCreate(['normalized_name' => 'motor skills'], ['name' => 'Motor skills']);

        $this->actingAs($doctor)->get(route('doctor.activities.create'))->assertOk()->assertDontSee('value="other"', false);
        $this->post(route('doctor.activities.store'), [
            'title' => 'Doctor activity', 'short_description' => 'Short', 'age_group' => '2 to 3 years', 'min_age' => 2, 'max_age' => 3,
            'category_id' => (string) $category->id, 'status' => 'published', 'save_action' => 'published',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $activity = Activity::where('title', 'Doctor activity')->firstOrFail();
        $this->assertFalse($activity->isPublished());
        $this->assertSame($doctor->id, $activity->author_id);

        $this->post(route('doctor.activities.submit', $activity))->assertSessionHasErrors('action');
        $this->post(route('doctor.activities.lessons.store', $activity), ['title' => 'One', 'position' => 1, 'submission_key' => (string) Str::uuid()])->assertRedirect();
        $lesson = $activity->lessons()->firstOrFail();
        $this->post(route('doctor.activities.lessons.sections.store', [$activity, $lesson]), ['content_type' => 'text', 'position' => 1, 'text_html' => '<p>Do this</p>'])->assertSessionHasNoErrors();
        foreach (['doctor.activities.index', 'doctor.activities.edit', 'doctor.activities.preview', 'doctor.activities.lessons.index'] as $name) {
            $this->get(route($name, $name === 'doctor.activities.index' ? [] : $activity))->assertOk();
        }
        $this->get(route('doctor.activities.lessons.edit', [$activity, $lesson]))->assertOk();
        $this->get(route('doctor.activities.lessons.sections.create', [$activity, $lesson]))->assertOk();

        $this->actingAs($other)->get(route('doctor.activities.edit', $activity))->assertNotFound();
        $this->post(route('doctor.activities.submit', $activity))->assertNotFound();
        $this->actingAs($doctor)->post(route('admin.activities.publication', $activity), ['status' => 'published'])->assertForbidden();
        $this->post(route('admin.activities.review', $activity), ['decision' => 'approve'])->assertForbidden();

        $this->post(route('doctor.activities.submit', $activity))->assertSessionHasNoErrors();
        // Locked while under review.
        $this->delete(route('doctor.activities.destroy', $activity))->assertSessionHasErrors('action');
        $this->actingAs($parent)->get(route('activities.show', $activity))->assertNotFound();

        $this->actingAs($admin)->get(route('admin.activities.index'))->assertOk()->assertSee('Waiting for your review')->assertSee('Doctor activity');
        $this->post(route('admin.activities.review', $activity), ['decision' => 'changes'])->assertSessionHasErrors('note');
        $this->post(route('admin.activities.review', $activity), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($parent)->get(route('activities.show', $activity))->assertOk();
        $this->actingAs($doctor)->put(route('doctor.activities.update', $activity), ['title' => 'Changed after approval'])->assertSessionHasErrors('action');
        $this->assertSame('Doctor activity', $activity->fresh()->title);
    }

    public function test_doctors_recommend_only_to_their_own_patients(): void
    {
        [$doctor, $profile] = $this->doctor();
        $patient = $this->user(User::ROLE_PARENT);
        $stranger = $this->user(User::ROLE_PARENT);
        $this->appointment($profile, $patient, Appointment::COMPLETED, now('UTC')->subDay());
        $activity = $this->activity();
        $child = $patient->children()->create(['name' => 'Ali', 'date_of_birth' => '2022-01-01']);

        $this->actingAs($doctor)->get(route('doctor.recommendations.index', ['patient' => $patient->id]))->assertOk()->assertSee($activity->title);
        $this->post(route('doctor.recommendations.store'), ['patient_user_id' => $stranger->id, 'activity_id' => $activity->id])->assertNotFound();
        $this->post(route('doctor.recommendations.store'), ['patient_user_id' => $patient->id, 'activity_id' => $activity->id, 'note' => 'Try daily'])->assertSessionHasNoErrors();
        $this->actingAs($patient)->get(route('dashboard.recommendations'))->assertOk()->assertSee('Try daily')->assertSee('Enroll Ali');
        $this->actingAs($stranger)->get(route('dashboard.recommendations'))->assertOk()->assertDontSee('Try daily');

        [$other] = $this->doctor();
        $this->actingAs($other)->delete(route('doctor.recommendations.destroy', ActivityRecommendation::firstOrFail()))->assertNotFound();
    }

    public function test_doctor_account_is_deleted_only_by_an_administrator(): void
    {
        [$doctor, $profile] = $this->doctor();
        $admin = $this->user(User::ROLE_ADMIN);
        $staff = $this->user(User::ROLE_STAFF);
        $staff->permissions()->create(['permission' => 'doctors']);
        $patient = $this->user(User::ROLE_PARENT);
        $upcoming = $this->appointment($profile, $patient, Appointment::CONFIRMED, now('UTC')->addDays(3));

        $this->actingAs($doctor)->post(route('dashboard.settings.delete'), ['password' => 'StrongPassword123'])->assertForbidden();
        $this->post(route('doctor.settings.deletion'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('doctor.settings.deletion'), ['password' => 'StrongPassword123'])->assertSessionHasNoErrors();
        $this->assertFalse($profile->fresh()->isPubliclyBookable());
        $this->delete(route('admin.doctors.destroy', $profile), ['password' => 'StrongPassword123'])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.doctors.deletion', $profile), ['decision' => 'approve', 'password' => 'StrongPassword123'])->assertForbidden();
        $this->get(route('admin.doctors.show', $profile))->assertOk()->assertSee('Only an administrator');

        $this->actingAs($admin)->get(route('admin.doctors.show', $profile))->assertOk()->assertSee('Approve and delete account');
        $this->post(route('admin.doctors.deletion', $profile), ['decision' => 'approve', 'password' => 'StrongPassword123'])->assertSessionHasErrors('action');
        $upcoming->update(['status' => Appointment::CANCELLED]);
        $this->post(route('admin.doctors.deletion', $profile), ['decision' => 'approve', 'password' => 'StrongPassword123'])->assertSessionHasNoErrors();

        $doctor->refresh();
        $this->assertSame(User::ROLE_CLOSED, $doctor->role);
        $this->assertStringEndsWith('@deleted.invalid', $doctor->email);
        $this->assertDatabaseHas('appointments', ['id' => $upcoming->id]);
        $this->get(route('admin.doctors.show', $profile))->assertOk()->assertSee('This account was deleted');
        $this->patch(route('admin.doctors.status', $profile), ['status' => 'approved'])->assertSessionHasErrors('action');
        $this->actingAs($doctor)->get(route('doctor.dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_doctor_pages_render(): void
    {
        [$doctor, $profile] = $this->doctor();
        foreach (['doctor.settings', 'doctor.revenue', 'doctor.recommendations.index', 'doctor.activities.index', 'doctor.profile.preview'] as $name) {
            $this->actingAs($doctor)->get(route($name))->assertOk();
        }
        $this->get(route('doctors.show', $profile))->assertOk()->assertSee('Regular availability');
    }

    private function user(string $role): User
    {
        $user = User::create(['first_name' => 'Test', 'last_name' => 'Person', 'name' => 'Test Person', 'email' => Str::uuid().'@example.test', 'password' => bcrypt('StrongPassword123')]);
        $user->forceFill(['role' => $role, 'email_verified_at' => now()])->save();

        return $user;
    }

    /** @return array{User, DoctorProfile} */
    private function doctor(): array
    {
        $user = $this->user(User::ROLE_APPROVED_DOCTOR);
        $profile = $user->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics', 'qualification' => 'MBBS',
            'institution' => 'University', 'years_experience' => 5, 'city' => 'Lahore', 'license_number' => (string) Str::uuid(),
            'issuing_authority' => 'Council', 'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
            'submitted_at' => now(),
        ]);

        return [$user, $profile];
    }

    private function activity(): Activity
    {
        return Activity::create(['title' => 'Stacking blocks', 'short_description' => 'Practice.', 'age_group' => '2 to 3 years',
            'development_area' => 'Motor skills', 'status' => Activity::STATUS_PUBLISHED, 'published_at' => now()]);
    }

    private function appointment(DoctorProfile $profile, User $patient, string $status, $start): Appointment
    {
        return Appointment::create([
            'patient_user_id' => $patient->id, 'doctor_profile_id' => $profile->id, 'consultation_type' => 'online', 'duration_minutes' => 30,
            'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30), 'timezone' => 'Asia/Karachi',
            'amount_minor' => 0, 'currency' => 'PKR', 'status' => $status, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }
}
