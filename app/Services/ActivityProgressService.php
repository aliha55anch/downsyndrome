<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityEnrollment;
use App\Models\ActivityLesson;
use App\Models\ActivityLessonProgress;
use App\Models\ActivityProgress;
use App\Models\ActivityProgressEvent;
use App\Models\ActivitySection;
use App\Models\ActivitySectionProgress;
use App\Models\Child;
use Illuminate\Support\Collection;

/**
 * The only place activity progress is calculated. Every percentage shown to a family comes from
 * what was actually saved for one child: viewed or completed sections, watched video and completed lessons.
 */
class ActivityProgressService
{
    public const VIDEO_THRESHOLD = 75;

    public function enrollment(int $userId, int $childId, int $activityId): ?ActivityEnrollment
    {
        return ActivityEnrollment::where('user_id', $userId)->where('child_id', $childId)->where('activity_id', $activityId)->first();
    }

    public function isVideo(ActivitySection $section): bool
    {
        return in_array($section->content_type, ['video', 'youtube'], true);
    }

    /** Expects the activity's "sections" and "lessons.sections" relations. */
    public function sectionsFor(Activity $activity): Collection
    {
        return $activity->sections->whereNull('lesson_id')
            ->concat($activity->lessons->flatMap->sections)->unique('id')->values();
    }

    /** Reads saved work for one child and measures it. Writes nothing. */
    public function measure(Activity $activity, Child $child): array
    {
        $sections = $this->sectionsFor($activity);
        $states = $sections->isNotEmpty()
            ? ActivitySectionProgress::where('user_id', $child->user_id)->where('child_id', $child->id)
                ->whereIn('activity_section_id', $sections->pluck('id'))->get()->keyBy('activity_section_id')
            : collect();
        $lessonStates = $activity->lessons->isNotEmpty()
            ? ActivityLessonProgress::where('user_id', $child->user_id)->where('child_id', $child->id)
                ->whereIn('activity_lesson_id', $activity->lessons->pluck('id'))->get()->keyBy('activity_lesson_id')
            : collect();
        $progress = ActivityProgress::where('user_id', $child->user_id)->where('child_id', $child->id)
            ->where('activity_id', $activity->id)->first();

        $lessons = $activity->lessons->map(function (ActivityLesson $lesson) use ($states, $lessonStates): array {
            $lessonSections = $lesson->sections->values();
            $done = $lessonSections->filter(fn ($section) => $states->get($section->id)?->status === 'completed')->count();
            $explicit = $lessonStates->get($lesson->id)?->status ?? 'not_started';
            $total = $lessonSections->count();
            $status = $total
                ? ($done === $total ? 'completed' : ($done > 0 ? 'in_progress' : 'not_started'))
                : $explicit;

            return [
                'lesson' => $lesson,
                'total' => $total,
                'completed' => $done,
                'status' => $status,
                'percent' => $total ? (int) floor($done / $total * 100) : ($status === 'completed' ? 100 : 0),
                'sections' => $lessonSections->map(fn ($section) => [
                    'title' => $section->title ?: ucfirst(str_replace('_', ' ', $section->content_type)),
                    'type' => $section->content_type,
                    'status' => $states->get($section->id)?->status === 'completed' ? 'completed' : 'not_started',
                    'method' => $states->get($section->id)?->completion_method,
                    'completed_at' => $states->get($section->id)?->completed_at,
                    'watched' => (int) ($states->get($section->id)?->watched_percent ?? 0),
                ]),
            ];
        })->values();

        // A video section counts by how much was watched; every other section is done or not done.
        $points = $sections->sum(function (ActivitySection $section) use ($states): int {
            $state = $states->get($section->id);
            if ($state?->status === 'completed') {
                return 100;
            }

            return $this->isVideo($section) ? min(99, (int) ($state?->watched_percent ?? 0)) : 0;
        });

        $emptyLessons = $lessons->where('total', 0);
        $emptyDone = $emptyLessons->where('status', 'completed')->count();
        $hasVideo = (bool) ($activity->video_path || $activity->youtube_url);
        $videoPercent = (int) ($progress?->video_progress_percent ?? 0);
        $units = $sections->count() + $emptyLessons->count() + ($hasVideo ? 1 : 0);
        $percent = $units
            ? (int) floor(($points + $emptyDone * 100 + ($hasVideo ? $videoPercent : 0)) / $units)
            : ($progress?->status === 'completed' ? 100 : 0);
        $completedSections = $states->where('status', 'completed')->count();

        return [
            'activity' => $activity,
            'sections' => $sections,
            'states' => $states,
            'lessons' => $lessons,
            'progress' => $progress,
            'completed_lessons' => $lessons->where('status', 'completed')->count(),
            'total_lessons' => $lessons->count(),
            'videos_completed' => $sections->filter(fn ($section) => $this->isVideo($section)
                && (int) ($states->get($section->id)?->watched_percent ?? 0) >= self::VIDEO_THRESHOLD)->count()
                + ($hasVideo && $videoPercent >= self::VIDEO_THRESHOLD ? 1 : 0),
            'video_progress_percent' => $videoPercent,
            'completed' => $completedSections + $emptyDone,
            'total' => $sections->count() + $emptyLessons->count(),
            'percent' => $percent,
            'last_practiced' => $progress?->last_practiced_on,
            'status' => $percent >= 100 ? 'completed' : ($percent > 0 ? 'in_progress' : 'not_started'),
        ];
    }

    /**
     * Measures and stores the result on the progress row, lesson rows and this child's enrollment.
     * Pass $practiced = false to refresh after content changed, without recording new activity.
     */
    public function sync(Activity $activity, Child $child, bool $practiced = true): array
    {
        $result = $this->measure($activity, $child);

        foreach ($result['lessons'] as $row) {
            if ($row['total'] === 0) {
                continue;
            }
            $state = ActivityLessonProgress::firstOrNew([
                'user_id' => $child->user_id,
                'child_id' => $child->id,
                'activity_lesson_id' => $row['lesson']->id,
            ]);
            if ($state->status === $row['status'] || (! $state->exists && $row['status'] === 'not_started')) {
                continue;
            }
            $wasCompleted = $state->status === 'completed';
            $state->fill([
                'activity_id' => $activity->id,
                'status' => $row['status'],
                'completed_at' => $row['status'] === 'completed' ? now() : null,
            ])->save();
            if ($practiced && $row['status'] === 'completed' && ! $wasCompleted) {
                $this->recordEvent($child, $activity, null, 'completed', 'sections_completed', $row['lesson']);
            }
        }

        $progress = $result['progress'] ?? new ActivityProgress([
            'user_id' => $child->user_id, 'child_id' => $child->id, 'activity_id' => $activity->id,
        ]);
        if ($practiced || $progress->exists) {
            $progress->status = $result['status'];
            $progress->progress_percent = $result['percent'];
            if ($practiced) {
                $progress->last_practiced_on = today();
            }
            $progress->save();
        }

        $enrollment = $this->enrollment($child->user_id, $child->id, $activity->id);
        if ($enrollment) {
            $percent = $result['percent'];
            $startedAt = $enrollment->started_at ?? ($percent > 0 || $practiced ? now() : null);
            $enrollment->fill([
                'progress_percent' => $percent,
                'started_at' => $startedAt,
                'status' => $percent >= 100 ? 'completed' : ($startedAt ? 'in_progress' : 'enrolled'),
                'completed_at' => $percent >= 100 ? ($enrollment->completed_at ?? now()) : null,
            ])->save();
        }

        return $result;
    }

    public function recordEvent(Child $child, Activity $activity, ?ActivitySection $section, string $status, ?string $method = null, ?ActivityLesson $lesson = null): void
    {
        ActivityProgressEvent::create([
            'user_id' => $child->user_id,
            'child_id' => $child->id,
            'child_name_snapshot' => $child->name,
            'activity_id' => $activity->id,
            'activity_title_snapshot' => $activity->title,
            'activity_section_id' => $section?->id,
            'section_title_snapshot' => $section?->title ?: ($lesson ? 'Lesson completed' : null),
            'lesson_title_snapshot' => $lesson?->title,
            'status' => $status,
            'completion_method' => $method,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);
    }
}
