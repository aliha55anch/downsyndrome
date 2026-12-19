{{-- Where the doctor is in the application. $current: 2 profile, 3 documents and submission. --}}
<ol class="application-steps" aria-label="Application steps">
    <li class="is-done"><span aria-hidden="true">✓</span><div><strong>Account and email</strong><small>Verified</small></div></li>
    <li class="{{ $profileDone ? 'is-done' : ($current === 2 ? 'is-current' : 'is-todo') }}" @if($current === 2) aria-current="step" @endif><span aria-hidden="true">{{ $profileDone ? '✓' : '2' }}</span><div><strong>Professional profile</strong><small>{{ $profileDone ? 'Complete' : 'Details needed' }}</small></div></li>
    <li class="{{ $current === 3 ? 'is-current' : 'is-todo' }}" @if($current === 3) aria-current="step" @endif><span aria-hidden="true">3</span><div><strong>Documents and submit</strong><small>Upload and send for review</small></div></li>
    <li class="is-todo"><span aria-hidden="true">4</span><div><strong>Review</strong><small>By an administrator</small></div></li>
</ol>
