<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityLesson;
use App\Models\ActivitySectionProgress;
use App\Models\ActivityLessonProgress;
use App\Models\ActivityProgress;
use App\Models\ActivityEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ActivityController extends Controller
{
    public function index(): View
    {
        $tab = request()->query('tab', 'all');
        if (! in_array($tab, ['my', 'all', 'completed'], true)) {
            $tab = 'all';
        }
        $totalActivities = Activity::published()->count();
        $query = Activity::published()->withCount('lessons')
            ->when(request('search'), function ($query, string $search): void {
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('short_description', 'like', "%{$search}%");
                });
            })
            ->when(request('age_group'), fn ($query, string $ageGroup) => $query->where('age_group', $ageGroup))
            ->when(request('development_area'), fn ($query, string $area) => $query->where('development_area', $area))
            ->latest('published_at');

        $allActivities = $query->get();
        $selectedChild = null;
        $enrollmentByActivity = collect();
        if (auth()->check() && auth()->user()->hasRole('parent')) {
            $children = auth()->user()->children()->orderBy('name')->get();
            $selectedChild = $children->firstWhere('id', (int) request('child_id')) ?? $children->first();
            $enrollmentByActivity = $selectedChild
                ? ActivityEnrollment::where('user_id', auth()->id())->where('child_id', $selectedChild->id)->get()->keyBy('activity_id')
                : collect();
            if ($selectedChild?->date_of_birth) {
                $age = Carbon::parse($selectedChild->date_of_birth)->age;
                $allActivities = $allActivities->sortByDesc(fn (Activity $activity) => $activity->min_age !== null && $activity->max_age !== null && $age >= $activity->min_age && $age <= $activity->max_age)->values();
            }
        }

        if ($tab === 'my') {
            $allActivities = $allActivities->filter(function (Activity $activity) use ($enrollmentByActivity): bool {
                $enrollment = $enrollmentByActivity->get($activity->id);
                return $enrollment && $enrollment->status !== 'completed';
            })->values();
        } elseif ($tab === 'completed') {
            $allActivities = $allActivities->filter(fn (Activity $activity) => $enrollmentByActivity->get($activity->id)?->status === 'completed')->values();
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $activities = new LengthAwarePaginator(
            $allActivities->forPage($page, 12)->values(),
            $allActivities->count(),
            12,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return view('activities.index', [
            'activities' => $activities,
            'totalActivities' => $totalActivities,
            'ageGroups' => Activity::AGE_GROUPS,
            'developmentAreas' => ActivityCategory::query()->orderBy('name')->pluck('name')->all(),
            'filters' => request()->only(['search', 'age_group', 'development_area']),
            'children' => $children ?? collect(),
            'selectedChild' => $selectedChild,
            'enrollmentByActivity' => $enrollmentByActivity,
            'tab' => $tab,
        ]);
    }

    public function show(Activity $activity): View|RedirectResponse
    {
        $this->loadActivity($activity);
        abort_unless($activity->isPublished(), 404);

        return $this->legacyRedirect($activity) ?? $this->overview($activity, false);
    }

    public function lesson(Activity $activity, ActivityLesson $lesson): View
    {
        return $this->lessonPage($activity, $lesson, false);
    }

    /**
     * Activity page: a short summary and the list of lessons. Also used for the admin preview.
     */
    public function overview(Activity $activity, bool $preview = false): View
    {
        $this->loadActivity($activity);
        abort_unless($preview || $activity->isPublished(), 404);
        $allSections = $activity->sections->concat($activity->lessons->flatMap->sections);
        $context = $this->context($activity, $allSections, $preview);

        $lessonSummaries = $activity->lessons->mapWithKeys(function (ActivityLesson $lesson) use ($context): array {
            $total = $lesson->sections->count();
            $done = $lesson->sections->filter(fn ($section) => ($context['sectionStates']->get($section->id)?->status ?? '') === 'completed')->count();
            $explicit = $context['lessonStates']->get($lesson->id)?->status ?? 'not_started';
            $status = $total ? ($done === $total ? 'completed' : ($done ? 'in_progress' : $explicit)) : $explicit;

            return [$lesson->id => [
                'total' => $total,
                'done' => $done,
                'status' => $status,
                'percent' => $total ? (int) round(($done / $total) * 100) : ($status === 'completed' ? 100 : 0),
            ]];
        });

        // Sections that belong to the activity itself (no lesson) are paged one at a time as well.
        $looseSections = $activity->sections->values();
        $sectionNumber = max(1, min(max(1, $looseSections->count()), request()->integer('section', 1)));

        // The lesson to open from the "Start" / "Continue" button.
        $enrollment = $context['enrollment'];
        $startLesson = $activity->lessons->firstWhere('id', $enrollment?->last_lesson_id) ?? $activity->lessons->first();

        return view('activities.show', $context + [
            'activity' => $activity,
            'isPreview' => $preview,
            'allSections' => $allSections,
            'lessonSummaries' => $lessonSummaries,
            'startLesson' => $startLesson,
            'looseSections' => $looseSections,
            'looseSection' => $looseSections->get($sectionNumber - 1),
            'looseSectionNumber' => $sectionNumber,
            'lessonUrl' => $this->lessonUrlBuilder($activity, $context['selectedChild'], $preview),
        ]);
    }

    /**
     * Lesson page: one section at a time with Previous / Next navigation.
     */
    public function lessonPage(Activity $activity, ActivityLesson $lesson, bool $preview = false): View
    {
        abort_unless(($preview || $activity->isPublished()) && $lesson->activity_id === $activity->id, 404);
        // Only load outline/progress metadata for other sections, not every lesson's media/content.
        $columns = ['id', 'activity_id', 'lesson_id', 'title', 'content_type', 'position'];
        $activity->load([
            'sections' => fn ($q) => $q->whereNull('lesson_id')->select($columns),
            'lessons.sections' => fn ($q) => $q->select($columns),
        ]);
        $lesson = $activity->lessons->firstWhere('id', $lesson->id);

        $sections = $lesson->sections->values();
        $total = $sections->count();
        $context = $this->context($activity, $sections, $preview);
        $enrollment = $context['enrollment'];

        if (request()->query('section') === 'last') {
            $number = $total;
        } elseif (request()->filled('section')) {
            $number = request()->integer('section');
        } elseif ($enrollment && $enrollment->last_lesson_id === $lesson->id
            && ($saved = $sections->search(fn ($section) => $section->id === $enrollment->last_section_id)) !== false) {
            $number = $saved + 1;
        } else {
            $number = 1;
        }
        $number = max(1, min(max(1, $total), $number));
        $section = $sections->get($number - 1);
        if ($section) $section = $lesson->sections()->whereKey($section->id)->firstOrFail();

        if ($enrollment) {
            $enrollment->forceFill([
                'status' => $enrollment->status === 'completed' ? 'completed' : 'in_progress',
                'started_at' => $enrollment->started_at ?? now(),
                'last_lesson_id' => $lesson->id,
                'last_section_id' => $section?->id,
            ])->save();
        }

        $lessons = $activity->lessons->values();
        $position = $lessons->search(fn ($item) => $item->id === $lesson->id);
        $sectionStates = $context['sectionStates'];
        $pendingSectionIds = $sections
            ->filter(fn ($item) => ($sectionStates->get($item->id)?->status ?? '') !== 'completed')
            ->pluck('id')->all();
        $completedSections = $sections->filter(fn ($item) => ($sectionStates->get($item->id)?->status ?? '') === 'completed')->count();
        $lessonStatus = $total && $completedSections === $total
            ? 'completed'
            : ($context['lessonStates']->get($lesson->id)?->status ?? 'not_started');

        return view('activities.lesson', $context + [
            'activity' => $activity,
            'lesson' => $lesson,
            'isPreview' => $preview,
            'sections' => $sections,
            'section' => $section,
            'sectionNumber' => $number,
            'sectionTotal' => $total,
            'lessonPosition' => $position + 1,
            'lessonTotal' => $lessons->count(),
            'previousLesson' => $position > 0 ? $lessons[$position - 1] : null,
            'nextLesson' => $lessons[$position + 1] ?? null,
            'pendingSectionIds' => $pendingSectionIds,
            'lessonStatus' => $lessonStatus,
            'lessonUrl' => $this->lessonUrlBuilder($activity, $context['selectedChild'], $preview),
        ]);
    }

    private function loadActivity(Activity $activity): void
    {
        $activity->load(['sections' => fn ($query) => $query->whereNull('lesson_id'), 'lessons.sections']);
    }

    /**
     * Builds links to a lesson page (public or admin preview), keeping the chosen child.
     */
    private function lessonUrlBuilder(Activity $activity, $selectedChild, bool $preview): \Closure
    {
        return function (ActivityLesson $lesson, array $query = []) use ($activity, $selectedChild, $preview): string {
            if ($selectedChild && ! $preview) {
                $query += ['child_id' => $selectedChild->id];
            }

            return $preview
                ? \App\Support\Studio::route('activities.lessons.preview', array_merge([$activity, $lesson], $query))
                : route('activities.lessons.show', array_merge([$activity, $lesson], $query));
        };
    }

    /**
     * Older links used ?lesson_id=, ?section_id= or ?resume=1 on the activity page.
     * They now lead to the matching lesson page.
     */
    private function legacyRedirect(Activity $activity): ?RedirectResponse
    {
        if (! request()->filled('lesson_id') && ! request()->filled('section_id') && ! request()->boolean('resume')) {
            return null;
        }

        $child = request()->filled('child_id') ? ['child_id' => request()->integer('child_id')] : [];
        $allSections = $activity->sections->concat($activity->lessons->flatMap->sections);
        $lesson = null;
        $number = 1;

        if (request()->filled('section_id') && ($section = $allSections->firstWhere('id', request()->integer('section_id')))) {
            if (! $section->lesson_id) {
                $index = $activity->sections->values()->search(fn ($item) => $item->id === $section->id);

                return redirect()->route('activities.show', [$activity] + $child + ['section' => $index + 1]);
            }
            $lesson = $activity->lessons->firstWhere('id', $section->lesson_id);
            $number = $lesson ? $lesson->sections->values()->search(fn ($item) => $item->id === $section->id) + 1 : 1;
        } elseif (request()->filled('lesson_id')) {
            $lesson = $activity->lessons->firstWhere('id', request()->integer('lesson_id'));
        } elseif (auth()->check() && auth()->user()->hasRole('parent')) {
            $enrollment = ActivityEnrollment::where('user_id', auth()->id())->where('activity_id', $activity->id)
                ->when($child, fn ($query) => $query->where('child_id', $child['child_id']))->latest('updated_at')->first();
            $lesson = $activity->lessons->firstWhere('id', $enrollment?->last_lesson_id);
            if ($lesson && $enrollment->last_section_id) {
                $index = $lesson->sections->values()->search(fn ($item) => $item->id === $enrollment->last_section_id);
                $number = $index === false ? 1 : $index + 1;
            }
        }

        if (! $lesson) {
            return null;
        }

        return redirect()->route('activities.lessons.show', [$activity, $lesson] + $child + ['section' => $number]);
    }

    /**
     * Enrollment, child and saved-progress data shared by the activity and lesson pages.
     */
    private function context(Activity $activity, $allSections, bool $preview): array
    {
        $context = [
            'enrollment' => null,
            'children' => collect(),
            'selectedChild' => null,
            'isTracking' => false,
            'activityVideoProgressPercent' => 0,
            'sectionStates' => collect(),
            'lessonStates' => collect(),
            'videoSectionCount' => 0,
            'readyVideoSectionCount' => 0,
        ];
        if ($preview || ! auth()->check() || ! auth()->user()->hasRole('parent')) {
            return $context;
        }

        $children = auth()->user()->children()->orderBy('name')->get();
        // Without a choice in the link, prefer a child who is already enrolled.
        $selectedChild = $children->firstWhere('id', (int) request('child_id'))
            ?? $children->firstWhere('id', ActivityEnrollment::where('user_id', auth()->id())
                ->where('activity_id', $activity->id)->whereNotNull('child_id')->latest('updated_at')->value('child_id'))
            ?? $children->first();
        $enrollment = $selectedChild
            ? ActivityEnrollment::where('user_id', auth()->id())->where('child_id', $selectedChild->id)->where('activity_id', $activity->id)->first()
            : null;
        $isTracking = $enrollment !== null;
        $videoPercent = 0;
        $sectionStates = collect();
        $lessonStates = collect();

        if ($isTracking) {
            $videoPercent = (int) ActivityProgress::where('user_id', auth()->id())
                ->where('child_id', $selectedChild->id)->where('activity_id', $activity->id)
                ->value('video_progress_percent');
            $sectionStates = ActivitySectionProgress::where('user_id', auth()->id())
                ->where('child_id', $selectedChild->id)
                ->whereIn('activity_section_id', $activity->sections->concat($activity->lessons->flatMap->sections)->pluck('id'))
                ->get()->keyBy('activity_section_id');
            $lessonStates = ActivityLessonProgress::where('user_id', auth()->id())
                ->where('child_id', $selectedChild->id)
                ->whereIn('activity_lesson_id', $activity->lessons->pluck('id'))
                ->get()->keyBy('activity_lesson_id');
        }

        $everySection = $activity->sections->concat($activity->lessons->flatMap->sections);
        $videoSectionIds = $everySection
            ->filter(fn ($section) => in_array($section->content_type, ['video', 'youtube'], true))
            ->pluck('id');

        return [
            'enrollment' => $enrollment,
            'children' => $children,
            'selectedChild' => $selectedChild,
            'isTracking' => $isTracking,
            'activityVideoProgressPercent' => $videoPercent,
            'sectionStates' => $sectionStates,
            'lessonStates' => $lessonStates,
            'videoSectionCount' => $videoSectionIds->count(),
            'readyVideoSectionCount' => $sectionStates
                ->filter(fn ($state) => $videoSectionIds->contains($state->activity_section_id) && (int) $state->watched_percent >= 75)
                ->count(),
        ];
    }

    public function slideshow(Activity $activity): View
    {
        abort_unless($activity->isPublished(), 404);

        $presentation = collect($activity->content_blocks ?? [])->firstWhere('type', 'presentation');
        abort_unless(is_array($presentation) && ! empty($presentation['slides']), 404);

        return view('activities.slideshow', [
            'activity' => $activity,
            'slides' => $presentation['slides'],
        ]);
    }

    public function image(Activity $activity): BinaryFileResponse
    {
        abort_unless(($activity->isPublished() || $activity->previewableBy(auth()->user())) && $activity->featured_image_path, 404);

        $path = storage_path('app/private/'.$activity->featured_image_path);
        abort_unless(is_file($path), 404);

        return response()->file($path);
    }

    public function icon(Activity $activity): BinaryFileResponse
    {
        abort_unless(($activity->isPublished() || $activity->previewableBy(auth()->user())) && $activity->icon_path, 404);
        $path = Storage::disk('local')->path($activity->icon_path);
        abort_unless(is_file($path), 404);
        return response()->file($path);
    }

    public function video(Activity $activity): BinaryFileResponse
    {
        abort_unless(($activity->isPublished() || $activity->previewableBy(auth()->user())) && $activity->video_path, 404);
        $path = Storage::disk('local')->path($activity->video_path);
        abort_unless(is_file($path), 404);
        return response()->file($path, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function sectionMedia(Activity $activity, \App\Models\ActivitySection $section): BinaryFileResponse
    {
        abort_unless(($activity->isPublished() || $activity->previewableBy(auth()->user())) && $section->activity_id === $activity->id && ($section->content['media_path'] ?? null), 404);
        $path = Storage::disk('local')->path($section->content['media_path']);
        abort_unless(is_file($path), 404);
        if ($section->content_type === 'pdf') {
            return response()->file($path, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
        }
        if ($section->content_type === 'word') {
            $filename = $section->content['media_filename'] ?? 'document.docx';
            return response()->download($path, basename($filename), ['X-Content-Type-Options' => 'nosniff']);
        }
        return response()->file($path);
    }

    public function sectionIcon(Activity $activity, \App\Models\ActivitySection $section): BinaryFileResponse
    {
        abort_unless(($activity->isPublished() || $activity->previewableBy(auth()->user())) && $section->activity_id === $activity->id && $section->icon_path, 404);
        $path = Storage::disk('local')->path($section->icon_path);
        abort_unless(is_file($path), 404);
        return response()->file($path);
    }
}
