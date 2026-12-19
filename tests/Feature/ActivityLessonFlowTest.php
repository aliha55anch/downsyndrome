<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityEnrollment;
use App\Models\ActivityLesson;
use App\Models\ActivitySection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Activity -> Lessons -> Sections: the activity page lists lessons and each lesson
 * shows one section at a time with Previous / Next navigation.
 */
class ActivityLessonFlowTest extends TestCase
{
    use RefreshDatabase;

    private Activity $activity;
    private ActivityLesson $first;
    private ActivityLesson $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activity = Activity::create([
            'title' => 'Building words', 'short_description' => 'Words for everyday life.',
            'age_group' => '2 to 3 years', 'development_area' => 'Communication and language',
            'status' => Activity::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $this->first = $this->activity->lessons()->create(['title' => 'Naming things', 'description' => 'Say what you see.', 'position' => 1]);
        $this->second = $this->activity->lessons()->create(['title' => 'Asking for help', 'position' => 2]);
        foreach (['Look around', 'Point and say', 'Celebrate'] as $i => $title) {
            $this->section($this->first, $title, $i + 1);
        }
        $this->section($this->second, 'Use a gesture', 1);

        // Activities are only for signed-in users.
        $viewer = User::create(['first_name' => 'Reader', 'last_name' => 'Viewer', 'name' => 'Reader Viewer',
            'email' => 'flow-viewer@example.test', 'password' => Hash::make('password-example')]);
        $viewer->forceFill(['role' => User::ROLE_PARENT, 'email_verified_at' => now()])->save();
        $this->actingAs($viewer);
    }

    private function section(ActivityLesson $lesson, string $title, int $position, array $attributes = []): ActivitySection
    {
        return $lesson->sections()->create($attributes + [
            'activity_id' => $this->activity->id, 'title' => $title, 'content_type' => 'text', 'position' => $position,
            'content' => ['html' => '<p>Body of '.$title.'</p>'],
        ]);
    }

    private function parent(): User
    {
        $user = User::create([
            'first_name' => 'Flow', 'last_name' => 'Parent', 'name' => 'Flow Parent',
            'email' => 'flow-parent@example.test', 'password' => Hash::make('password-example'),
        ]);
        $user->forceFill(['role' => User::ROLE_PARENT, 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_reader_has_titled_outline_without_duplicate_decorative_heading_and_only_loads_current_content(): void
    {
        $response = $this->get(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 2]));
        $response->assertOk()->assertSee('id="lesson-outline"', false)
            ->assertSee('aria-controls="lesson-outline"', false)->assertSee('Hide outline')
            ->assertSee('Point and say')->assertSee('Body of Point and say')
            ->assertDontSee('Body of Look around')->assertDontSee('activity-section-bar')
            ->assertSee('lesson-reader.js')->assertSee('aria-current="step"', false);
        foreach ($response->viewData('sections') as $outlineSection) {
            $this->assertArrayNotHasKey('content', $outlineSection->getAttributes());
        }
        $this->assertNotEmpty($response->viewData('section')->content);
    }

    public function test_reader_video_uses_responsive_frame_and_allows_youtube_progress_api(): void
    {
        $this->first->sections()->first()->update(['content_type' => 'youtube', 'content' => ['url' => 'https://www.youtube.com/embed/example']]);
        $response = $this->get(route('activities.lessons.show', [$this->activity, $this->first]));
        $response->assertOk()->assertSee('class="video-frame"', false)->assertSee('enablejsapi=1');
        $this->assertStringContainsString('https://www.youtube.com https://s.ytimg.com', $response->headers->get('Content-Security-Policy'));
    }

    public function test_activity_page_lists_lessons_without_dumping_every_section(): void
    {
        $this->get(route('activities.show', $this->activity))->assertOk()
            ->assertSee('Naming things')->assertSee('Asking for help')
            ->assertSee('3 sections')->assertSee('1 section')
            ->assertSee('Start learning')
            ->assertSee(route('activities.lessons.show', [$this->activity, $this->first]), false)
            ->assertDontSee('Body of Look around')->assertDontSee('Point and say');
    }

    public function test_lesson_page_shows_one_section_with_position_and_previous_next_links(): void
    {
        $url = fn (int $n) => route('activities.lessons.show', [$this->activity, $this->first, 'section' => $n]);

        $this->get($url(1))->assertOk()
            ->assertSee('Lesson 1 of 2')->assertSee('Section 1 of 3')->assertSee('Body of Look around')
            ->assertDontSee('Body of Point and say')
            ->assertSee('aria-label="Breadcrumb"', false)->assertSee('Building words')
            ->assertSee('rel="next"', false)->assertSee($url(2), false)
            ->assertSee('is-disabled', false); // Previous is unavailable on the first section of the first lesson

        $this->get($url(2))->assertOk()
            ->assertSee('Section 2 of 3')->assertSee('Body of Point and say')->assertDontSee('Body of Look around')
            ->assertSee($url(1), false)->assertSee($url(3), false);

        // The last section leads on to the next lesson.
        $this->get($url(3))->assertOk()
            ->assertSee('Next lesson')
            ->assertSee(route('activities.lessons.show', [$this->activity, $this->second, 'section' => 1]), false);

        // Page numbers outside the range are corrected instead of failing.
        $this->get($url(99))->assertOk()->assertSee('Section 3 of 3');
        $this->get($url(0))->assertOk()->assertSee('Section 1 of 3');
    }

    public function test_first_section_of_a_later_lesson_goes_back_to_the_previous_lesson_and_last_lesson_can_finish(): void
    {
        $this->get(route('activities.lessons.show', [$this->activity, $this->second]))->assertOk()
            ->assertSee('Lesson 2 of 2')->assertSee('Previous lesson')->assertSee('Finish')
            ->assertSee(route('activities.show', $this->activity), false);

        // "Previous lesson" lands on the last section of the lesson before.
        $this->get(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 'last']))->assertOk()->assertSee('Section 3 of 3');
    }

    public function test_lesson_must_belong_to_a_published_activity(): void
    {
        $other = Activity::create([
            'title' => 'Other', 'short_description' => 'Other activity.', 'age_group' => '2 to 3 years',
            'development_area' => 'Motor skills', 'status' => Activity::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $this->get(route('activities.lessons.show', [$other, $this->first]))->assertNotFound();

        $this->activity->forceFill(['status' => Activity::STATUS_DRAFT, 'published_at' => null])->save();
        $this->get(route('activities.lessons.show', [$this->activity, $this->first]))->assertNotFound();
    }

    public function test_older_links_with_lesson_and_section_ids_lead_to_the_lesson_page(): void
    {
        $target = $this->first->sections()->orderBy('position')->get()[1];

        $this->get(route('activities.show', [$this->activity, 'lesson_id' => $this->second->id]))
            ->assertRedirect(route('activities.lessons.show', [$this->activity, $this->second, 'section' => 1]));
        $this->get(route('activities.show', [$this->activity, 'section_id' => $target->id]))
            ->assertRedirect(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 2]));
    }

    public function test_signed_in_family_resumes_where_they_stopped_and_tracking_survives_paging(): void
    {
        $parent = $this->parent();
        $child = $parent->children()->create(['name' => 'Sam', 'date_of_birth' => '2023-01-15']);
        $video = $this->section($this->first, 'Watch me', 4, [
            'content_type' => 'video', 'content' => ['media_path' => 'activity-content/videos/watch.mp4'],
        ]);
        $this->actingAs($parent)->post(route('activities.enroll', $this->activity), ['child_id' => $child->id])->assertRedirect();

        // Opening a section remembers it as the place to continue from.
        $this->get(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 2]))->assertOk()
            ->assertSee('data-track-section', false)->assertSee('Mark section complete');
        $enrollment = ActivityEnrollment::where('user_id', $parent->id)->firstOrFail();
        $this->assertSame($this->first->id, $enrollment->last_lesson_id);
        $this->assertSame($this->first->sections()->orderBy('position')->get()[1]->id, $enrollment->last_section_id);

        // Without a section in the link, the lesson reopens on the saved section.
        $this->get(route('activities.lessons.show', [$this->activity, $this->first]))->assertOk()->assertSee('Section 2 of 4');
        $this->get(route('activities.show', [$this->activity, 'resume' => 1]))
            ->assertRedirect(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 2]));

        // On the last section the lesson cannot be completed until the video is watched.
        $this->get(route('activities.lessons.show', [$this->activity, $this->first, 'section' => 4]))->assertOk()
            ->assertSee('Mark lesson complete')->assertSee('data-pending-sections=', false)->assertSee('sections to unlock completion');
    }

    public function test_admin_preview_uses_the_same_lesson_flow(): void
    {
        $admin = User::create([
            'first_name' => 'Flow', 'last_name' => 'Admin', 'name' => 'Flow Admin',
            'email' => 'flow-admin@example.test', 'password' => Hash::make('password-example'),
        ]);
        $admin->forceFill(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()])->save();
        $this->activity->forceFill(['status' => Activity::STATUS_DRAFT, 'published_at' => null])->save();

        $this->actingAs($admin)->get(route('admin.activities.preview', $this->activity))->assertOk()
            ->assertSee('Naming things')->assertSee(route('admin.activities.lessons.preview', [$this->activity, $this->first]), false);
        $this->get(route('admin.activities.lessons.preview', [$this->activity, $this->first, 'section' => 2]))->assertOk()
            ->assertSee('Body of Point and say')->assertSee('Section 2 of 3');
    }

    public function test_lesson_and_activity_cannot_be_completed_until_every_section_is_done(): void
    {
        $parent = $this->parent();
        $child = $parent->children()->create(['name' => 'Sam', 'date_of_birth' => '2023-01-15']);
        $this->actingAs($parent)->post(route('activities.enroll', $this->activity), ['child_id' => $child->id])->assertRedirect();
        $lessonPost = fn ($lesson) => $this->post(route('dashboard.progress.lesson.complete', [$this->activity, $lesson]), ['child_id' => $child->id, 'lesson_id' => $lesson->id]);
        $activityPost = fn () => $this->post(route('dashboard.progress.complete', $this->activity), ['child_id' => $child->id]);

        // The activity page does not offer completion yet.
        $this->get(route('activities.show', [$this->activity, 'child_id' => $child->id]))->assertOk()
            ->assertSee('Go through every lesson and section')->assertSee('data-sections-left="4"', false);
        $lessonPost($this->first)->assertRedirect()->assertSessionHasErrors('action');
        $activityPost()->assertRedirect()->assertSessionHasErrors('action');

        // Finish lesson 1 section by section; one section short is still blocked.
        $sections = $this->first->sections()->orderBy('position')->get();
        foreach ($sections->take(2) as $section) {
            $this->postJson(route('dashboard.progress.section.track', [$this->activity, $section]), ['child_id' => $child->id, 'method' => 'content_viewed'])->assertOk();
        }
        $lessonPost($this->first)->assertRedirect()->assertSessionHasErrors('action');
        $this->postJson(route('dashboard.progress.section.track', [$this->activity, $sections[2]]), ['child_id' => $child->id, 'method' => 'content_viewed'])->assertOk();
        $lessonPost($this->first)->assertRedirect();

        // Lesson 2 still open, so the activity stays blocked until it is done too.
        $activityPost()->assertRedirect()->assertSessionHasErrors('action');
        $last = $this->second->sections()->firstOrFail();
        $this->postJson(route('dashboard.progress.section.track', [$this->activity, $last]), ['child_id' => $child->id, 'method' => 'content_viewed'])->assertOk();
        $activityPost()->assertRedirect();

        // The parent's progress page shows every lesson and section.
        $this->get(route('dashboard.progress', ['child_id' => $child->id]))->assertOk()
            ->assertSee('Naming things')->assertSee('Look around')->assertSee('Use a gesture')->assertSee('100%');
    }
}
