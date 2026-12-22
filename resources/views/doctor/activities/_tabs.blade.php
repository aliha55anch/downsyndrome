<nav class="section-tabs" aria-label="Activity sections">
    <a href="{{ route('doctor.recommendations.index') }}" @if($active === 'recommend') aria-current="page" @endif>Recommend to patients</a>
    <a href="{{ route('doctor.activities.index') }}" @if($active === 'mine') aria-current="page" @endif>My activities</a>
</nav>
