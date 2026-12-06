<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActivityManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_creation_uses_saved_categories_and_lesson_workflow_returns_to_listing(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        $this->get(route('admin.activities.create'))
            ->assertOk()->assertSee('Other')->assertDontSee('activity_video')->assertDontSee('youtube_url');

        $category = ActivityCategory::where('name', 'Motor skills')->firstOrFail();
        $this->post(route('admin.activities.store'), [
            'title' => 'Reach and Move',
            'short_description' => 'Practice reaching for a toy.',
            'age_group' => '1 to 2 years',
            'min_age' => 1,
            'max_age' => 2,
            'category_id' => (string) $category->id,
            'status' => 'draft',
        ])->assertRedirect();

        $activity = Activity::where('title', 'Reach and Move')->firstOrFail();
        $this->assertSame($category->id, $activity->category_id);
        $this->assertSame('Motor skills', $activity->development_area);
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'category_id' => $category->id]);

        $this->get(route('admin.activities.lessons.index', $activity))->assertOk();
        $this->get(route('admin.activities.lessons.create', $activity))->assertOk();
        $this->post(route('admin.activities.lessons.store', $activity), [
            'title' => 'First lesson', 'position' => 1, 'submission_key' => (string) Str::uuid(),
        ])->assertRedirect(route('admin.activities.lessons.index', $activity));
        $lesson = $activity->lessons()->firstOrFail();
        $this->get(route('admin.activities.lessons.index', $activity))->assertOk()->assertSee('First lesson');

        $this->put(route('admin.activities.lessons.update', [$activity, $lesson]), [
            'title' => 'Updated lesson', 'position' => 1,
        ])->assertRedirect(route('admin.activities.lessons.edit', [$activity, $lesson]));
        $this->assertDatabaseHas('activity_lessons', ['id' => $lesson->id, 'activity_id' => $activity->id, 'title' => 'Updated lesson']);

        $this->from(route('admin.activities.lessons.index', $activity))
            ->delete(route('admin.activities.lessons.destroy', [$activity, $lesson]))
            ->assertRedirect(route('admin.activities.lessons.index', $activity));
        $this->assertDatabaseMissing('activity_lessons', ['id' => $lesson->id]);
    }

    public function test_custom_categories_are_deduplicated_managed_and_legacy_video_display_is_preserved(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $this->post(route('admin.activity-categories.store'), ['name' => 'Sensory Routines'])->assertRedirect();
        $category = ActivityCategory::where('normalized_name', 'sensory routines')->firstOrFail();

        $this->post(route('admin.activities.store'), [
            'title' => 'Sensory discovery', 'short_description' => 'Explore textures.',
            'age_group' => '3 to 5 years', 'min_age' => 3, 'max_age' => 5,
            'category_id' => 'other', 'category_name' => ' sensory routines ', 'status' => 'draft',
        ])->assertRedirect();
        $this->assertSame(1, ActivityCategory::where('normalized_name', 'sensory routines')->count());

        $activity = Activity::where('title', 'Sensory discovery')->firstOrFail();
        $this->assertSame($category->id, $activity->category_id);
        $this->put(route('admin.activity-categories.update', $category), ['name' => 'Sensory Play'])
            ->assertRedirect(route('admin.activity-categories.index'));
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'development_area' => 'Sensory Play']);
        $this->delete(route('admin.activity-categories.destroy', $category->fresh()))->assertSessionHasErrors('category');

        $videoPath = 'activity-videos/existing.mp4';
        $activity->forceFill([
            'status' => 'published', 'published_at' => now(), 'video_path' => $videoPath,
            'youtube_url' => 'https://www.youtube.com/embed/existing-video',
        ])->save();
        $this->get(route('admin.activities.edit', $activity))->assertOk()->assertSee('activity_video')->assertSee('youtube_url');
        $this->get(route('activities.show', $activity->fresh()))
            ->assertOk()->assertSee(route('activities.video', $activity))->assertSee('https://www.youtube.com/embed/existing-video');
    }

    public function test_administrator_can_complete_the_activity_authoring_and_publishing_workflow(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $category = ActivityCategory::where('name', 'Motor skills')->firstOrFail();

        $this->post(route('admin.activities.store'), [
            'title' => 'Reach and move together',
            'short_description' => 'Practice reaching for a favorite toy.',
            'age_group' => '1 to 2 years',
            'min_age' => 1,
            'max_age' => 2,
            'category_id' => (string) $category->id,
            'status' => 'draft',
        ])->assertRedirect();
        $activity = Activity::where('title', 'Reach and move together')->firstOrFail();
        $this->assertSame($category->id, $activity->category_id);
        $this->assertSame('draft', $activity->status);

        $this->get(route('admin.activities.lessons.index', $activity))->assertOk();
        $this->post(route('admin.activities.lessons.store', $activity), [
            'title' => 'First practice', 'position' => 1, 'submission_key' => (string) Str::uuid(),
        ])->assertRedirect(route('admin.activities.lessons.index', $activity));
        $lesson = $activity->lessons()->firstOrFail();
        $this->assertSame($activity->id, $lesson->activity_id);
        $this->get(route('admin.activities.lessons.index', $activity))->assertSee('First practice');

        $this->from(route('admin.activities.sections.index', $activity))->post(route('admin.activities.sections.store', $activity), [
            'title' => 'Prepare the activity', 'content_type' => 'text', 'position' => 1,
            'text_html' => '<p>Place a <strong>favorite toy</strong> nearby.</p>',
        ])->assertRedirect(route('admin.activities.sections.index', $activity));
        $first = $activity->sections()->whereNull('lesson_id')->firstOrFail();
        $this->from(route('admin.activities.sections.index', $activity))->post(route('admin.activities.sections.store', $activity), [
            'title' => 'Take turns reaching', 'content_type' => 'text', 'position' => 2,
            'text_html' => '<p>Invite your child to reach and celebrate each try.</p>',
        ])->assertRedirect(route('admin.activities.sections.index', $activity));
        $second = $activity->sections()->whereNull('lesson_id')->where('title', 'Take turns reaching')->firstOrFail();

        $this->put(route('admin.activities.sections.update', [$activity, $first]), [
            'title' => 'Get ready', 'content_type' => 'text', 'position' => 1,
            'text_html' => '<h2>Set up together</h2><p>Place a <strong>favorite toy</strong> nearby.</p>',
        ])->assertRedirect();
        $this->post(route('admin.activities.sections.reorder', $activity), ['order' => [$second->id, $first->id]])
            ->assertRedirect(route('admin.activities.sections.index', $activity));
        $this->assertSame(1, (int) $second->fresh()->position);
        $this->assertSame(2, (int) $first->fresh()->position);
        $this->assertStringContainsString('<strong>favorite toy</strong>', $first->fresh()->content['html']);

        // Sections are shown one at a time, so each page is checked on its own.
        $this->get(route('admin.activities.preview', $activity))->assertOk()->assertSee('Take turns reaching');
        $this->get(route('admin.activities.preview', [$activity, 'section' => 2]))->assertOk()
            ->assertSee('<h2>Set up together</h2>', false);
        $this->get(route('activities.show', $activity))->assertNotFound();
        $this->from(route('admin.activities.sections.index', $activity))
            ->post(route('admin.activities.publication', $activity), ['status' => Activity::STATUS_PUBLISHED])
            ->assertRedirect(route('admin.activities.sections.index', $activity));

        $activity->refresh();
        $this->assertTrue($activity->isPublished());
        $this->assertDatabaseHas('activity_sections', ['id' => $first->id, 'activity_id' => $activity->id, 'position' => 2]);
        $this->assertDatabaseHas('activity_sections', ['id' => $second->id, 'activity_id' => $activity->id, 'position' => 1]);
        $this->get(route('activities.show', $activity))->assertOk()->assertSee('Take turns reaching');
        $this->get(route('activities.show', [$activity, 'section' => 2]))->assertOk()
            ->assertSee('<h2>Set up together</h2>', false)
            ->assertSee('<strong>favorite toy</strong>', false);
        $this->assertTrue($lesson->fresh()->activity_id === $activity->id);
    }

    private function makeAdmin(): User
    {
        $admin = User::create([
            'first_name' => 'Activity', 'last_name' => 'Admin', 'name' => 'Activity Admin',
            'email' => 'activity-admin@example.test', 'password' => bcrypt('StrongPassword123'),
        ]);
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $admin->markEmailAsVerified();

        return $admin;
    }
}
