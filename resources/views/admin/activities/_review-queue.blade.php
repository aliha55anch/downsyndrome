@if($submissions->isNotEmpty())
<section class="admin-panel activity-review-queue" aria-labelledby="review-title">
    <div class="panel-heading"><div><span class="eyebrow">From doctors</span><h2 id="review-title">Waiting for your review</h2><p>Nothing here is visible to families until you approve it.</p></div><span class="admin-users-count">{{ $submissions->count() }}</span></div>
    @foreach($submissions as $submission)
        <article class="lesson-admin-card activity-review-card">
            <div>
                <h3>{{ $submission->title }}</h3>
                <p>{{ $submission->author?->name ?? 'Unknown author' }} · {{ $submission->development_area }} · {{ $submission->age_group }} · submitted {{ $submission->submitted_at?->format('d M Y') }}</p>
                <p>{{ $submission->short_description }}</p>
            </div>
            <div class="activity-review-actions">
                <div class="btn-row">
                    <a class="btn btn-outline btn-small" href="{{ route('admin.activities.preview', $submission) }}" target="_blank" rel="noopener">Preview</a>
                    <form method="POST" action="{{ route('admin.activities.review', $submission) }}">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-blue btn-small" type="submit">Approve and publish</button></form>
                </div>
                <form method="POST" action="{{ route('admin.activities.review', $submission) }}" class="activity-review-note">
                    @csrf
                    <label for="note-{{ $submission->id }}">Note to the doctor (needed to send back or reject)</label>
                    <textarea id="note-{{ $submission->id }}" name="note" rows="2" maxlength="2000" required></textarea>
                    <div class="btn-row"><button class="btn btn-outline btn-small" name="decision" value="changes" type="submit">Request changes</button><button class="btn btn-red btn-small" name="decision" value="reject" type="submit">Reject</button></div>
                </form>
            </div>
        </article>
    @endforeach
</section>
@endif
