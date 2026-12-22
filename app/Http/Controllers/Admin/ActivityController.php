<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $activities = Activity::query()
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('short_description', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('age_group'), fn ($query) => $query->where('age_group', $request->string('age_group')->toString()))
            ->when($request->filled('development_area'), fn ($query) => $query->where('development_area', $request->string('development_area')->toString()))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.activities.index', [
            'submissions' => Activity::with('author')->where('review_status', Activity::REVIEW_SUBMITTED)->oldest('submitted_at')->get(),
            'activities' => $activities,
            'ageGroups' => Activity::AGE_GROUPS,
            'developmentAreas' => ActivityCategory::query()->orderBy('name')->pluck('name')->all(),
            'categories' => ActivityCategory::query()->orderBy('name')->get(),
            'statuses' => Activity::STATUSES,
        ]);
    }

    public function create(): View
    {
        return view('admin.activities.basic', $this->formData(new Activity));
    }

    public function store(Request $request): RedirectResponse
    {
        $activity = new Activity;
        if (\App\Support\Studio::isDoctor()) {
            // A doctor can never publish: the activity starts as their private draft whatever was posted.
            $request->merge(['status' => Activity::STATUS_DRAFT, 'save_action' => null]);
            $activity->forceFill(['author_id' => $request->user()->id, 'review_status' => Activity::REVIEW_DRAFT]);
        }
        $this->saveActivity($request, $activity);

        return redirect(\App\Support\Studio::route('activities.lessons.index', $activity))->with('status', 'Basic activity created. Add lessons when you are ready.');
    }

    public function edit(Activity $activity): View
    {
        $activity->load(['lessons' => fn ($query) => $query->with('sections')]);
        return view('admin.activities.form', $this->formData($activity));
    }

    public function preview(Activity $activity): View
    {
        return app(\App\Http\Controllers\ActivityController::class)->overview($activity, true);
    }

    public function previewLesson(Activity $activity, \App\Models\ActivityLesson $lesson): View
    {
        return app(\App\Http\Controllers\ActivityController::class)->lessonPage($activity, $lesson, true);
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        $this->saveBasicActivity($request, $activity);

        return redirect(\App\Support\Studio::route('activities.edit', $activity))->with('status', 'Basic activity information updated successfully.');
    }

    public function publication(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(Activity::STATUSES)]]);
        $activity->status = $data['status'];
        $activity->published_at = $data['status'] === Activity::STATUS_PUBLISHED
            ? ($activity->published_at ?? now())
            : null;
        if ($activity->author_id) {
            $activity->forceFill([
                'review_status' => $activity->isPublished() ? Activity::REVIEW_APPROVED : Activity::REVIEW_CHANGES,
                'reviewed_at' => now(), 'reviewed_by' => $request->user()->id,
            ]);
        }
        $activity->save();

        $message = $activity->isPublished() ? 'Activity published successfully.' : 'Activity moved back to draft.';
        return back()->with('status', $message);
    }

    /** Decide on an activity a doctor submitted. */
    public function review(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,changes,reject'],
            'note' => ['required_unless:decision,approve', 'nullable', 'string', 'max:2000'],
        ]);
        abort_unless($activity->review_status === Activity::REVIEW_SUBMITTED, 409, 'This activity is no longer waiting for review.');

        $approved = $data['decision'] === 'approve';
        $activity->forceFill([
            'status' => $approved ? Activity::STATUS_PUBLISHED : Activity::STATUS_DRAFT,
            'published_at' => $approved ? now() : null,
            'review_status' => $approved ? Activity::REVIEW_APPROVED : ($data['decision'] === 'reject' ? Activity::REVIEW_REJECTED : Activity::REVIEW_CHANGES),
            'review_note' => $data['note'] ?? null,
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
        ])->save();

        $activity->author?->notify(new \App\Notifications\InAppNotification(
            $approved ? 'Activity approved' : ($data['decision'] === 'reject' ? 'Activity rejected' : 'Changes requested'),
            '"'.$activity->title.'": '.($approved ? 'it is now published for families.' : $data['note']),
            route('doctor.activities.index', [], false)
        ));

        return back()->with('status', $approved ? 'Activity approved and published.' : 'The doctor has been told what to change.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        foreach ($activity->lessons()->with('sections')->get()->flatMap->sections as $section) {
            if ($section->icon_path) Storage::disk('local')->delete($section->icon_path);
            if ($section->content['media_path'] ?? null) Storage::disk('local')->delete($section->content['media_path']);
        }
        foreach ($activity->sections()->whereNull('lesson_id')->get() as $section) {
            if ($section->icon_path) Storage::disk('local')->delete($section->icon_path);
            if ($section->content['media_path'] ?? null) Storage::disk('local')->delete($section->content['media_path']);
        }
        foreach ([$activity->featured_image_path, $activity->pptx_path, $activity->pdf_path, $activity->video_path] as $path) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
        }

        $activity->delete();

        return back()->with('status', 'Activity deleted successfully.');
    }

    public function icon(Activity $activity): BinaryFileResponse
    {
        abort_unless($activity->icon_path, 404);
        $path = Storage::disk('local')->path($activity->icon_path);
        abort_unless(is_file($path), 404);
        return response()->file($path);
    }

    private function formData(Activity $activity): array
    {
        return [
            'activity' => $activity,
            'ageGroups' => Activity::AGE_GROUPS,
            'developmentAreas' => ActivityCategory::query()->orderBy('name')->pluck('name')->all(),
            'categories' => ActivityCategory::query()->orderBy('name')->get(),
            'statuses' => Activity::STATUSES,
        ];
    }

    private function saveActivity(Request $request, Activity $activity): void
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'activity_icon' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:500'],
            'remove_activity_icon' => ['nullable', 'boolean'],
            'short_description' => ['required', 'string', 'max:500'],
            'detailed_description' => ['nullable', 'string', 'max:10000'],
            'age_group' => ['required', 'in:'.implode(',', Activity::AGE_GROUPS)],
            'min_age' => ['required', 'integer', 'min:0', 'max:100'],
            'max_age' => ['required', 'integer', 'min:0', 'max:100', 'gte:min_age'],
            'category_id' => ['required', 'string'],
            'category_name' => ['required_if:category_id,other', 'nullable', 'string', 'max:255'],
            'difficulty' => ['nullable', 'string', 'max:50'],
            'estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'materials' => ['nullable', 'string', 'max:10000'],
            'learning_objective' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'parent_tips' => ['nullable', 'string', 'max:10000'],
            'disclaimer' => ['nullable', 'string', 'max:5000'],
            'content_source' => ['nullable', 'string', 'max:255'],
            'reviewer_name' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:'.implode(',', Activity::STATUSES)],
            'save_action' => ['nullable', 'in:draft,published'],
            'content_blocks' => ['nullable', 'json', 'max:50000'],
            'slides_json' => ['nullable', 'json', 'max:50000'],
            'featured_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'pptx' => ['nullable', 'file', 'mimes:pptx', 'max:20480'],
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $category = $this->resolveCategory($validated['category_id'], $validated['category_name'] ?? null);
        $validated['category_id'] = $category->id;
        $validated['development_area'] = $category->name;
        unset($validated['category_name']);

        $blocks = $this->decodeBlocks($validated['content_blocks'] ?? null);
        $slides = $this->decodeSlides($validated['slides_json'] ?? null);
        if ($slides !== []) {
            $blocks[] = ['type' => 'presentation', 'slides' => $slides];
        }

        if (! empty($validated['save_action'])) {
            $validated['status'] = $validated['save_action'];
        }

        if (($validated['min_age'] ?? null) !== null xor ($validated['max_age'] ?? null) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['min_age' => 'Enter both minimum and maximum ages.']);
        }

        $removeActivityIcon = (bool) ($validated['remove_activity_icon'] ?? false);
        unset($validated['featured_image'], $validated['pptx'], $validated['pdf'], $validated['activity_icon'], $validated['remove_activity_icon'], $validated['content_blocks'], $validated['slides_json'], $validated['save_action']);
        $validated['content_blocks'] = $blocks;
        $validated['published_at'] = $validated['status'] === Activity::STATUS_PUBLISHED
            ? ($activity->published_at ?? now())
            : null;

        foreach (['featured_image' => 'featured_image_path', 'pptx' => 'pptx_path', 'pdf' => 'pdf_path'] as $input => $column) {
            if ($request->hasFile($input)) {
                if ($activity->{$column}) {
                    Storage::disk('local')->delete($activity->{$column});
                }
                $validated[$column] = $request->file($input)->store('activities', 'local');
            }
        }

        if ($request->hasFile('activity_icon')) {
            if ($activity->icon_path) Storage::disk('local')->delete($activity->icon_path);
            $validated['icon_path'] = $request->file('activity_icon')->store('activity-icons', 'local');
        } elseif ($removeActivityIcon && $activity->icon_path) {
            Storage::disk('local')->delete($activity->icon_path);
            $validated['icon_path'] = null;
        }

        $activity->fill($validated)->save();
    }

    private function saveBasicActivity(Request $request, Activity $activity): void
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'activity_icon' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:500'],
            'remove_activity_icon' => ['nullable', 'boolean'],
            'age_group' => ['required', 'in:'.implode(',', Activity::AGE_GROUPS)],
            'min_age' => ['required', 'integer', 'min:0', 'max:100'],
            'max_age' => ['required', 'integer', 'min:0', 'max:100', 'gte:min_age'],
            'category_id' => ['required', 'string'],
            'category_name' => ['required_if:category_id,other', 'nullable', 'string', 'max:255'],
            'short_description' => ['required', 'string', 'max:500'],
            'youtube_url' => ['nullable', 'url', 'max:2048'],
            'activity_video' => ['nullable', 'file', 'mimes:mp4,webm,ogv,ogg', 'max:51200'],
            'remove_activity_video' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['youtube_url']) && $request->hasFile('activity_video')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['activity_video' => 'Choose a video upload or a YouTube link, not both.']);
        }

        if (! empty($validated['youtube_url'])) {
            $validated['youtube_url'] = $this->youtubeEmbedUrl($validated['youtube_url']);
        }

        $category = $this->resolveCategory($validated['category_id'], $validated['category_name'] ?? null);
        $validated['category_id'] = $category->id;
        $validated['development_area'] = $category->name;
        unset($validated['category_name']);

        $removeIcon = (bool) ($validated['remove_activity_icon'] ?? false);
        $removeVideo = (bool) ($validated['remove_activity_video'] ?? false);
        unset($validated['activity_icon'], $validated['remove_activity_icon'], $validated['activity_video'], $validated['remove_activity_video']);
        $activity->fill($validated);

        if ($request->hasFile('activity_icon')) {
            if ($activity->icon_path) Storage::disk('local')->delete($activity->icon_path);
            $activity->icon_path = $request->file('activity_icon')->store('activity-icons', 'local');
        } elseif ($removeIcon && $activity->icon_path) {
            Storage::disk('local')->delete($activity->icon_path);
            $activity->icon_path = null;
        }

        if ($request->hasFile('activity_video')) {
            if ($activity->video_path) Storage::disk('local')->delete($activity->video_path);
            $activity->video_path = $request->file('activity_video')->store('activity-videos', 'local');
        } elseif (($removeVideo || ! empty($validated['youtube_url'])) && $activity->video_path) {
            Storage::disk('local')->delete($activity->video_path);
            $activity->video_path = null;
        }

        $activity->save();
    }

    private function resolveCategory(string $categoryId, ?string $customName): ActivityCategory
    {
        abort_if($categoryId === 'other' && \App\Support\Studio::isDoctor(), 422, 'Choose one of the existing categories.');
        if ($categoryId !== 'other') {
            $category = ActivityCategory::query()->find((int) $categoryId);
            if ($category) {
                return $category;
            }
            throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'Choose a valid category.']);
        }

        $name = trim((string) $customName);
        if ($name === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['category_name' => 'Enter a custom category name.']);
        }
        return ActivityCategory::firstOrCreate(
            ['normalized_name' => Str::lower($name)],
            ['name' => $name, 'is_predefined' => false]
        );
    }

    private function decodeBlocks(?string $json): array
    {
        if (! $json) {
            return [];
        }

        $blocks = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(is_array($blocks), 422, 'Content blocks must be a JSON array.');

        return collect($blocks)->map(function ($block): array {
            abort_unless(is_array($block) && isset($block['type']), 422, 'Each content block needs a type.');
            abort_unless(in_array($block['type'], ['heading', 'paragraph', 'image', 'steps', 'materials', 'tips', 'video', 'matching', 'routine'], true), 422, 'Unsupported content block type.');

            if ($block['type'] === 'video') {
                $block['url'] = $this->youtubeEmbedUrl((string) ($block['url'] ?? ''));
            }

            if ($block['type'] === 'image') {
                $imageUrl = (string) ($block['url'] ?? '');
                abort_unless(filter_var($imageUrl, FILTER_VALIDATE_URL) && in_array(parse_url($imageUrl, PHP_URL_SCHEME), ['http', 'https'], true), 422, 'Image blocks need a valid HTTP or HTTPS URL.');
                $block['url'] = $imageUrl;
            }

            return collect($block)->only(['type', 'text', 'items', 'url', 'title'])->all();
        })->values()->all();
    }

    private function decodeSlides(?string $json): array
    {
        if (! $json) {
            return [];
        }

        $slides = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(is_array($slides), 422, 'Presentation slides must be a JSON array.');

        return collect($slides)->map(function ($slide): array {
            abort_unless(is_array($slide), 422, 'Each slide must be an object.');

            $slide = collect($slide)->only(['title', 'text', 'image_url', 'steps'])->all();
            if (! empty($slide['image_url'])) {
                abort_unless(filter_var($slide['image_url'], FILTER_VALIDATE_URL) && in_array(parse_url($slide['image_url'], PHP_URL_SCHEME), ['http', 'https'], true), 422, 'Slide images need valid HTTP or HTTPS URLs.');
            }

            return $slide;
        })->values()->all();
    }

    private function youtubeEmbedUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $videoId = null;

        if ($host === 'youtu.be') {
            $videoId = trim($parts['path'] ?? '', '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $videoId = $query['v'] ?? null;
            if (! $videoId && str_starts_with($parts['path'] ?? '', '/embed/')) {
                $videoId = basename($parts['path']);
            }
        }

        abort_unless(is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId), 422, 'Enter a valid YouTube video link.');

        return 'https://www.youtube-nocookie.com/embed/'.$videoId;
    }
}
