{{-- Publish controls for administrators; submit-for-review for the doctor who wrote the activity. --}}
<section class="editor-publish-controls admin-lesson-publish-controls">
    @if(\App\Support\Studio::isDoctor())
        <div><span class="eyebrow">{{ $activity->reviewLabel() }}</span><p class="hint">Only you can see this draft. Submit it when the lessons are ready; an administrator decides whether it is published.</p>@if($activity->review_note)<p><strong>Reviewer’s note:</strong> {{ $activity->review_note }}</p>@endif</div>
        <form method="POST" action="{{ route('doctor.activities.submit', $activity) }}">@csrf<button class="btn btn-blue" type="submit">Submit for review</button></form>
    @else
        <div><span class="eyebrow">Activity status: {{ ucfirst($activity->status) }}</span><p class="hint">{{ $activity->isPublished() ? 'Families can view this activity.' : 'Draft · families cannot see it until it is published.' }}</p>@if($activity->author_id)<p class="hint">Written by {{ $activity->author?->name ?? 'a former doctor' }} · {{ $activity->reviewLabel() }}</p>@endif</div>
        <form method="POST" action="{{ route('admin.activities.publication', $activity) }}">@csrf<input type="hidden" name="status" value="{{ $activity->isPublished() ? 'draft' : 'published' }}"><button class="btn {{ $activity->isPublished() ? 'btn-outline' : 'btn-blue' }}" type="submit">{{ $activity->isPublished() ? 'Unpublish activity' : ($activity->review_status === \App\Models\Activity::REVIEW_SUBMITTED ? 'Approve and publish' : 'Publish activity') }}</button></form>
    @endif
</section>
