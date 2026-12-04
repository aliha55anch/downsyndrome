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
