<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivitySectionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_direct_sections_are_scoped_editable_deletable_and_reorder_is_persisted(): void
    {
        $activity = $this->activity();
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $lesson = $activity->lessons()->create(['title' => 'Lesson only', 'position' => 1]);

        $this->get(route('admin.activities.sections.index', $activity))->assertOk()->assertDontSee('Lesson only');
        $this->get(route('admin.activities.sections.create', $activity))->assertOk()
            ->assertSee('contenteditable="true"', false)
            ->assertSee('data-command="bold"', false)
            ->assertSee('data-command="italic"', false)
            ->assertSee('data-command="underline"', false)
            ->assertSee('data-command="justifyCenter"', false)
            ->assertSee('data-command="insertUnorderedList"', false)
            ->assertSee('data-command="insertOrderedList"', false)
            ->assertSee('data-command="foreColor"', false);

        $this->post(route('admin.activities.sections.store', $activity), [
            'title' => 'Formatted section', 'content_type' => 'text', 'position' => 1,
            'text_html' => '<p style="color:#123456;text-align:center"><strong>Bold text</strong> <u>underlined text</u></p><script>alert(1)</script><a href="javascript:alert(2)">safe label</a>',
        ])->assertRedirect();
        $first = $activity->sections()->whereNull('lesson_id')->firstOrFail();
        $savedHtml = $first->content['html'];
        $this->assertStringContainsString('<strong>Bold text</strong>', $savedHtml);
        $this->assertStringContainsString('<u>underlined text</u>', $savedHtml);
        $this->assertStringNotContainsString('<script', $savedHtml);
        $this->assertStringNotContainsString('javascript:', $savedHtml);

        $this->post(route('admin.activities.sections.store', $activity), [
            'title' => 'Second section', 'content_type' => 'heading', 'position' => 2,
            'heading_text' => 'Second section', 'font_family' => 'Arial', 'font_size' => 32,
            'font_color' => '#23384D', 'text_align' => 'left',
        ])->assertRedirect();
        $second = $activity->sections()->whereNull('lesson_id')->where('title', 'Second section')->firstOrFail();

        $this->post(route('admin.activities.sections.reorder', $activity), ['order' => [$second->id, $first->id]])
            ->assertRedirect(route('admin.activities.sections.index', $activity));
        $this->assertSame(1, (int) $second->fresh()->position);
        $this->assertSame(2, (int) $first->fresh()->position);
        $this->post(route('admin.activities.sections.reorder', $activity), ['order' => [$first->id]])->assertRedirect()->assertSessionHasErrors('action');

        $this->put(route('admin.activities.sections.update', [$activity, $first]), [
            'title' => 'Edited rich section', 'content_type' => 'text', 'position' => 1,
            'text_html' => '<h2>Updated <em>formatted</em> content</h2>',
        ])->assertRedirect();
        $first->refresh();
        $this->assertSame('Edited rich section', $first->title);
        $this->assertStringContainsString('<h2>Updated <em>formatted</em> content</h2>', $first->content['html']);

        $this->delete(route('admin.activities.sections.destroy', [$activity, $first]))->assertRedirect();
        $this->assertDatabaseMissing('activity_sections', ['id' => $first->id]);
        $this->assertSame(1, (int) $second->fresh()->position);

        $lessonSection = $lesson->sections()->create([
            'activity_id' => $activity->id, 'title' => 'Lesson section', 'content_type' => 'text',
            'content' => ['html' => '<p>Lesson content</p>'], 'position' => 1,
        ]);
        $this->post(route('admin.activities.lessons.sections.store', [$activity, $lesson]), [
            'title' => 'Second lesson section', 'content_type' => 'text', 'position' => 2,
            'text_html' => '<p>Second lesson content</p>',
        ])->assertRedirect(route('admin.activities.lessons.edit', [$activity, $lesson]));
        $secondLessonSection = $lesson->sections()->where('title', 'Second lesson section')->firstOrFail();
        $this->post(route('admin.activities.lessons.sections.reorder', [$activity, $lesson]), [
            'order' => [$secondLessonSection->id, $lessonSection->id],
        ])->assertRedirect(route('admin.activities.lessons.edit', [$activity, $lesson]));
        $this->assertSame(1, (int) $secondLessonSection->fresh()->position);
        $this->assertSame(2, (int) $lessonSection->fresh()->position);
        $this->put(route('admin.activities.lessons.sections.update', [$activity, $lesson, $lessonSection]), [
            'title' => 'Updated lesson section', 'content_type' => 'text', 'position' => 2,
            'text_html' => '<p>Lesson <strong>format persists</strong></p>',
        ])->assertRedirect(route('admin.activities.lessons.edit', [$activity, $lesson]));
        $this->assertStringContainsString('<strong>format persists</strong>', $lessonSection->fresh()->content['html']);
        $this->delete(route('admin.activities.lessons.sections.destroy', [$activity, $lesson, $secondLessonSection]))
            ->assertRedirect(route('admin.activities.lessons.edit', [$activity, $lesson]));
        $this->delete(route('admin.activities.sections.destroy', [$activity, $lessonSection]))->assertNotFound();
        $this->assertDatabaseHas('activity_sections', ['id' => $lessonSection->id, 'lesson_id' => $lesson->id]);
    }

    public function test_draft_preview_publishing_and_public_visibility_use_activity_status(): void
    {
        $activity = $this->activity();
        $activity->sections()->create([
            'title' => 'Preview text', 'content_type' => 'text', 'position' => 1,
            'content' => ['html' => '<p><strong>Preview formatting</strong></p>'],
        ]);
        $mediaPath = 'activity-content/videos/draft-preview.mp4';
        Storage::disk('local')->put($mediaPath, 'video');
        $mediaSection = $activity->sections()->create([
            'title' => 'Preview video', 'content_type' => 'video', 'position' => 2,
            'content' => ['media_path' => $mediaPath],
        ]);
        $staff = $this->makeActivitiesStaff();
        $this->actingAs($staff)->get(route('admin.activities.preview', $activity))->assertOk();
        $this->get(route('activities.section-media', [$activity, $mediaSection]))->assertOk();

        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        $this->get(route('activities.show', $activity))->assertNotFound();
        $this->get(route('activities.index'))->assertOk()->assertDontSee('Draft Activity');
        $this->get(route('admin.activities.preview', $activity))->assertOk()
            ->assertSee('Preview formatting')->assertSee('<strong>Preview formatting</strong>', false);

        $this->from(route('admin.activities.sections.index', $activity))
            ->post(route('admin.activities.publication', $activity), ['status' => Activity::STATUS_PUBLISHED])
            ->assertRedirect(route('admin.activities.sections.index', $activity));
        $this->assertTrue($activity->fresh()->isPublished());
        $this->get(route('activities.show', $activity))->assertOk()->assertSee('<strong>Preview formatting</strong>', false);

        $this->post(route('admin.activities.publication', $activity), ['status' => Activity::STATUS_DRAFT])->assertRedirect();
        $this->assertFalse($activity->fresh()->isPublished());
        $this->get(route('activities.show', $activity))->assertNotFound();
    }

    public function test_published_activity_renders_ordered_rich_content_images_and_responsive_video_players(): void
    {
        $this->actingAs($this->makeAdmin());
        $activity = $this->activity();
        $activity->forceFill(['status' => Activity::STATUS_PUBLISHED, 'published_at' => now()])->save();
        $first = $activity->sections()->create([
            'title' => 'Getting started', 'content_type' => 'text', 'position' => 1,
            'content' => ['html' => '<h2>Try together</h2><p style="text-align:center"><strong>Use bold</strong> and <em>gentle</em> words <u>underline</u>.</p><script>alert(1)</script><img src=x onerror=alert(2)>'],
        ]);
        $activity->sections()->create([
            'title' => 'Picture guide', 'content_type' => 'image', 'position' => 2,
            'content' => ['url' => 'https://example.test/guide.png', 'alt' => 'Picture guide'],
        ]);
        $activity->sections()->create([
            'title' => 'Watch a demonstration', 'content_type' => 'youtube', 'position' => 3,
            'content' => ['url' => 'https://www.youtube-nocookie.com/embed/example-video'],
        ]);
        $activity->sections()->create([
            'title' => 'Practice video', 'content_type' => 'video', 'position' => 4,
            'content' => ['media_path' => 'activity-content/videos/practice.mp4'],
        ]);

        // One section per page, in order, with Previous / Next links between them.
        $page = fn (int $number) => $this->get(route('activities.show', [$activity, 'section' => $number]))->assertOk();
        $page(1)->assertSee('Getting started')->assertSee('Section 1 of 4')
            ->assertSee('<strong>Use bold</strong>', false)->assertSee('<em>gentle</em>', false)->assertSee('<u>underline</u>', false)
            ->assertSee('rel="next"', false)->assertSee(route('activities.show', [$activity, 'section' => 2]), false)
            ->assertDontSee('Picture guide')->assertDontSee('alert(1)', false)->assertDontSee('onerror', false);
        $page(2)->assertSee('Picture guide')->assertSee('https://example.test/guide.png')->assertSee('rel="prev"', false);
        $page(3)->assertSee('Watch a demonstration')->assertSee('youtube-nocookie.com/embed/example-video')->assertSee('allowfullscreen', false);
        $page(4)->assertSee('Practice video')->assertSee('Section 4 of 4')
            ->assertSee(route('activities.section-media', [$activity, $activity->sections()->where('content_type', 'video')->first()]), false)
            ->assertSee('controls', false)->assertDontSee('rel="next"', false);
        $this->assertDatabaseHas('activity_sections', ['id' => $first->id, 'activity_id' => $activity->id, 'position' => 1]);
    }

    private function activity(): Activity
    {
        return Activity::create([
            'title' => 'Draft Activity', 'short_description' => 'Existing activity shape.',
            'age_group' => '3 to 5 years', 'development_area' => 'Cognitive development',
            'status' => Activity::STATUS_DRAFT,
        ]);
    }

    private function makeAdmin(): User
    {
        $admin = User::create([
            'first_name' => 'Section', 'last_name' => 'Admin', 'name' => 'Section Admin',
            'email' => 'section-admin@example.test', 'password' => bcrypt('StrongPassword123'),
        ]);
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $admin->markEmailAsVerified();

        return $admin;
    }

    private function makeActivitiesStaff(): User
    {
        $staff = User::create([
            'first_name' => 'Activity', 'last_name' => 'Staff', 'name' => 'Activity Staff',
            'email' => 'activity-staff@example.test', 'password' => bcrypt('StrongPassword123'),
        ]);
        $staff->forceFill(['role' => User::ROLE_STAFF])->save();
        $staff->markEmailAsVerified();
        $staff->permissions()->create(['permission' => 'activities']);

        return $staff;
    }
}
