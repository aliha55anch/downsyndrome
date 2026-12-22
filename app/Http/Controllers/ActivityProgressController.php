<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityEnrollment;
use App\Models\ActivityLesson;
use App\Models\ActivityLessonProgress;
use App\Models\ActivityProgress;
use App\Models\ActivityProgressEvent;
use App\Models\ActivitySection;
use App\Models\ActivitySectionProgress;
use App\Models\Child;
use App\Services\ActivityProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ActivityProgressController extends Controller
{
    public function __construct(private readonly ActivityProgressService $progress) {}

    public function index(Request $request): View
    {
        $children = $request->user()->children()->orderBy('name')->get();
        $selectedChild = $children->firstWhere('id', (int) $request->integer('child_id')) ?? $children->first();
        $activities = $selectedChild
            ? Activity::published()
                ->whereIn('id', ActivityEnrollment::where('user_id', $request->user()->id)->where('child_id', $selectedChild->id)->select('activity_id'))
                ->with(['sections' => fn ($query) => $query->whereNull('lesson_id'), 'lessons.sections'])->orderBy('title')->get()
            : collect();
        // Refresh stored figures first: content may have changed since the last visit.
        $cards = $activities->map(fn (Activity $activity) => $this->progress->sync($activity, $selectedChild, false))->values();
        $history = $cards->isNotEmpty()
            ? ActivityProgressEvent::where('user_id', $request->user()->id)->where('child_id', $selectedChild->id)->whereIn('activity_id', $activities->pluck('id'))->latest()->limit(20)->get()
            : collect();
        $areaSummary = $cards->groupBy(fn ($card) => $card['activity']->development_area)
            ->map(fn ($group) => [
                'completed' => $group->where('status', 'completed')->count(),
                'total' => $group->count(),
                'percent' => (int) round($group->avg('percent')),
            ]);

        return view('dashboard.progress', compact('children', 'selectedChild', 'cards', 'history', 'areaSummary'));
    }

    public function toggleSection(Request $request, Activity $activity, ActivitySection $section): RedirectResponse
    {
        abort_unless($activity->isPublished() && $section->activity_id === $activity->id, 404);
        $child = $this->ownedChild($request, $request->integer('child_id'));
        $this->requireEnrollment($request, $activity, $child);
        $status = $request->validate(['status' => ['required', 'in:not_started,completed']])['status'];
        if ($status === 'completed' && $this->progress->isVideo($section)) {
            $watchedPercent = ActivitySectionProgress::where('user_id', $request->user()->id)
                ->where('child_id', $child->id)->where('activity_section_id', $section->id)->value('watched_percent') ?? 0;
            abort_unless($watchedPercent >= 75, 409, 'Watch at least 75% of this video before completing the section.');
        }

        DB::transaction(function () use ($request, $activity, $section, $child, $status): void {
            $current = ActivitySectionProgress::firstOrNew([
                'user_id' => $request->user()->id,
                'child_id' => $child->id,
                'activity_section_id' => $section->id,
            ]);
            $changed = $current->status !== $status;
            $current->fill([
                'activity_id' => $activity->id,
                'section_title_snapshot' => $section->title ?: ucfirst(str_replace('_', ' ', $section->content_type)),
                'status' => $status,
                'completion_method' => $status === 'completed' ? 'manual' : null,
                'completed_at' => $status === 'completed' ? ($current->completed_at ?? now()) : null,
            ])->save();
            $this->saveEnrollmentPosition($child, $activity, $section);
            if ($changed) {
                $this->progress->recordEvent($child, $activity, $section, $status, $status === 'completed' ? 'manual' : null);
            }
            $this->progress->sync($activity, $child);
        });

        return back()->with('status', 'Section progress updated.');
    }

    public function trackSection(Request $request, Activity $activity, ActivitySection $section): JsonResponse
    {
        abort_unless($activity->isPublished() && $section->activity_id === $activity->id, 404);
        $data = $request->validate([
            'child_id' => ['required', 'integer'],
            'method' => ['required', 'in:content_viewed,video_progress'],
            'watched_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        // A video can only be completed by watching it, never by reporting it as "viewed".
        abort_unless(($data['method'] === 'video_progress') === $this->progress->isVideo($section), 422);
        if ($data['method'] === 'video_progress') {
            abort_unless(isset($data['watched_percent']), 422);
        }
        $child = $this->ownedChild($request, (int) $data['child_id']);
        $this->requireEnrollment($request, $activity, $child);

        DB::transaction(function () use ($request, $activity, $section, $child, $data): void {
            if ($data['method'] === 'video_progress') {
                $progress = ActivitySectionProgress::firstOrNew([
                    'user_id' => $request->user()->id,
                    'child_id' => $child->id,
                    'activity_section_id' => $section->id,
                ]);
                $progress->fill([
                    'activity_id' => $activity->id,
                    'section_title_snapshot' => $section->title ?: 'Activity video',
                    'watched_percent' => max((int) $progress->watched_percent, (int) $data['watched_percent']),
                ])->save();
                if ($progress->watched_percent >= 75) {
                    $this->saveSectionCompletion($request, $child, $activity, $section, 'video_threshold');
                }
            } else {
                $this->saveSectionCompletion($request, $child, $activity, $section, $data['method']);
            }
            $this->progress->sync($activity, $child);
        });

        $sectionProgress = ActivitySectionProgress::where('user_id', $request->user()->id)
            ->where('child_id', $child->id)->where('activity_section_id', $section->id)->first();
        return response()->json([
            'ok' => true,
            'status' => $sectionProgress?->status === 'completed' ? 'completed' : 'in_progress',
            'method' => $sectionProgress?->completion_method,
            'watched_percent' => (int) ($sectionProgress?->watched_percent ?? 0),
            'threshold' => 75,
        ]);
    }

    public function trackActivityVideo(Request $request, Activity $activity): JsonResponse
    {
        abort_unless($activity->isPublished() && ($activity->video_path || $activity->youtube_url), 404);
        $data = $request->validate([
            'child_id' => ['required', 'integer'],
            'watched_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $child = $this->ownedChild($request, (int) $data['child_id']);
        $this->requireEnrollment($request, $activity, $child);

        $progress = ActivityProgress::firstOrNew([
            'user_id' => $request->user()->id,
            'child_id' => $child->id,
            'activity_id' => $activity->id,
        ]);
        // Keep a watched-to-100 video in progress until the parent presses Complete.
        $progress->video_progress_percent = max((int) $progress->video_progress_percent, min(99, (int) $data['watched_percent']));
        $progress->last_practiced_on = today();
        $progress->save();

        $this->progress->sync($activity, $child);
        $progress->refresh();
        $overallPercent = (int) (ActivityProgress::where('user_id', $request->user()->id)
            ->where('child_id', $child->id)->where('activity_id', $activity->id)->value('progress_percent') ?? 0);

        return response()->json([
            'ok' => true,
            'watched_percent' => (int) $progress->video_progress_percent,
            'completion_unlocked' => $progress->video_progress_percent >= 75,
            'progress_percent' => $overallPercent,
            'threshold' => 75,
        ]);
    }

    public function completeLesson(Request $request, Activity $activity, ActivityLesson $lesson): RedirectResponse
    {
        abort_unless($activity->isPublished() && $lesson->activity_id === $activity->id, 404);
        $data = $request->validate([
            'child_id' => ['required', 'integer'],
            'lesson_id' => ['required', 'integer', 'exists:activity_lessons,id'],
        ]);
        abort_unless((int) $data['lesson_id'] === $lesson->id, 422);
        $child = $this->ownedChild($request, (int) $data['child_id']);
        $this->requireEnrollment($request, $activity, $child);
        $lesson->loadMissing('sections');
        $remaining = $this->incompleteSections($request, $child, $lesson->sections);
        abort_unless($remaining->isEmpty(), 409, 'Go through every section of this lesson first. '.$remaining->count().' left.');

        DB::transaction(function () use ($request, $activity, $lesson, $child): void {
            $lessonState = ActivityLessonProgress::firstOrNew([
                'user_id' => $request->user()->id,
                'child_id' => $child->id,
                'activity_lesson_id' => $lesson->id,
            ]);
            $lessonWasComplete = $lessonState->status === 'completed';
            $lessonState->fill([
                'activity_id' => $activity->id,
                'status' => 'completed',
                'completed_at' => $lessonState->completed_at ?? now(),
            ])->save();

            if (! $lessonWasComplete) {
                $this->progress->recordEvent($child, $activity, null, 'completed', 'lesson_completed', $lesson);
            }
            $this->progress->sync($activity, $child);
        });

        return back()->with('status', 'Lesson marked complete for '.$child->name.'.');
    }

    public function completeActivity(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($activity->isPublished(), 404);
        $child = $this->ownedChild($request, $request->integer('child_id'));
        $this->requireEnrollment($request, $activity, $child);
        if ($activity->video_path || $activity->youtube_url) {
            $watchedPercent = ActivityProgress::where('user_id', $request->user()->id)
                ->where('child_id', $child->id)->where('activity_id', $activity->id)->value('video_progress_percent') ?? 0;
            abort_unless($watchedPercent >= 75, 409, 'Watch at least 75% of this activity video before completing the activity.');
        }
        $activity->loadMissing(['sections' => fn ($query) => $query->whereNull('lesson_id'), 'lessons.sections']);
        $remaining = $this->incompleteSections($request, $child, $this->progress->sectionsFor($activity));
        abort_unless($remaining->isEmpty(), 409, 'Go through every lesson and section first. '.$remaining->count().' left.');
        DB::transaction(function () use ($request, $child, $activity): void {
            $previousStatus = ActivityProgress::where('user_id', $request->user()->id)
                ->where('child_id', $child->id)->where('activity_id', $activity->id)->value('status');

            foreach ($activity->lessons->filter(fn ($lesson) => $lesson->sections->isEmpty()) as $lesson) {
                $lessonState = ActivityLessonProgress::firstOrNew([
                    'user_id' => $request->user()->id,
                    'child_id' => $child->id,
                    'activity_lesson_id' => $lesson->id,
                ]);
                $wasComplete = $lessonState->status === 'completed';
                $lessonState->fill(['activity_id' => $activity->id, 'status' => 'completed', 'completed_at' => $lessonState->completed_at ?? now()])->save();
                if (! $wasComplete) {
                    $this->progress->recordEvent($child, $activity, null, 'completed', 'manual', $lesson);
                }
            }

            if ($activity->video_path || $activity->youtube_url) {
                ActivityProgress::where('user_id', $request->user()->id)
                    ->where('child_id', $child->id)->where('activity_id', $activity->id)
                    ->update(['video_progress_percent' => 100]);
            } elseif ($this->progress->sectionsFor($activity)->isEmpty() && $activity->lessons->isEmpty()) {
                // Nothing inside to measure: pressing Complete is the only interaction there is.
                ActivityProgress::updateOrCreate(
                    ['user_id' => $request->user()->id, 'child_id' => $child->id, 'activity_id' => $activity->id],
                    ['status' => 'completed']
                );
            }
            $this->progress->sync($activity, $child);

            if ($previousStatus !== 'completed') {
                $this->progress->recordEvent($child, $activity, null, 'completed', 'manual');
            }
        });

        return back()->with('status', 'Activity marked completed.');
    }

    private function saveSectionCompletion(Request $request, Child $child, Activity $activity, ActivitySection $section, string $method): void
    {
        $current = ActivitySectionProgress::firstOrNew([
            'user_id' => $request->user()->id,
            'child_id' => $child->id,
            'activity_section_id' => $section->id,
        ]);
        if ($current->status === 'completed') {
            return;
        }

        $current->fill([
            'activity_id' => $activity->id,
            'section_title_snapshot' => $section->title ?: ucfirst(str_replace('_', ' ', $section->content_type)),
            'status' => 'completed',
            'completion_method' => $method,
            'completed_at' => now(),
        ])->save();
        $this->saveEnrollmentPosition($child, $activity, $section);
        $this->progress->recordEvent($child, $activity, $section, 'completed', $method);
    }

    private function saveEnrollmentPosition(Child $child, Activity $activity, ActivitySection $section): void
    {
        $this->progress->enrollment($child->user_id, $child->id, $activity->id)
            ?->fill(['last_lesson_id' => $section->lesson_id, 'last_section_id' => $section->id])->save();
    }

    private function ownedChild(Request $request, int $childId): Child
    {
        abort_if($childId < 1, 422, 'Select a child first.');
        return $request->user()->children()->findOrFail($childId);
    }

    /** Progress is only ever recorded against this child's own enrollment. */
    private function requireEnrollment(Request $request, Activity $activity, Child $child): void
    {
        abort_unless($this->progress->enrollment($request->user()->id, $child->id, $activity->id), 409, 'Enroll '.$child->name.' in this activity first.');
    }

    /** Sections the child has not completed yet (video sections complete once 75% is watched). */
    private function incompleteSections(Request $request, Child $child, $sections)
    {
        $done = ActivitySectionProgress::where('user_id', $request->user()->id)->where('child_id', $child->id)
            ->whereIn('activity_section_id', $sections->pluck('id'))->where('status', 'completed')->pluck('activity_section_id');

        return $sections->filter(fn ($section) => ! $done->contains($section->id))->values();
    }
}
