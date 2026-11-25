@extends('layouts.admin')

@section('title', 'Create activity')

@section('content')
<div class="page-title admin-dashboard-heading admin-activity-editor-heading">
    <div>
        <span class="eyebrow">Learning library</span>
        <h1>Create a new activity</h1>
        <p>Start with the activity details. You can add lessons and sections after saving.</p>
    </div>
    <a class="btn btn-outline" href="{{ route('admin.activities.index') }}">Back to activities</a>
</div>

<form method="POST" action="{{ route('admin.activities.store') }}" enctype="multipart/form-data" class="form-box admin-activity-form" data-activity-form>
    @csrf

    <label for="title">Activity title</label>
    <input id="title" name="title" value="{{ old('title') }}" required>

    <label for="activity_icon">Custom activity icon or image <span class="hint">JPG, PNG, or WebP, maximum 500KB</span></label>
    <input type="file" id="activity_icon" name="activity_icon" accept=".jpg,.jpeg,.png,.webp" data-image-preview="#activity-icon-preview">
    <img id="activity-icon-preview" class="admin-icon-preview" alt="Selected activity icon preview" hidden>

    <div class="form-row">
        <div>
            <label for="age_group">Age group label</label>
            <select id="age_group" name="age_group" required>
                @foreach($ageGroups as $value)
                    <option value="{{ $value }}" @selected(old('age_group') === $value)>{{ $value }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="min_age">Minimum age <span class="hint">Years</span></label>
            <input type="number" id="min_age" name="min_age" min="0" max="100" required value="{{ old('min_age') }}">
        </div>
        <div>
            <label for="max_age">Maximum age <span class="hint">Years</span></label>
            <input type="number" id="max_age" name="max_age" min="0" max="100" required value="{{ old('max_age') }}">
        </div>
        <div>
            <label for="development_area">Development area</label>
            <select id="development_area" name="development_area" required>
                @foreach($developmentAreas as $value)
                    <option value="{{ $value }}" @selected(old('development_area') === $value)>{{ $value }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <label for="short_description">Short description</label>
    <textarea id="short_description" name="short_description" maxlength="500" required>{{ old('short_description') }}</textarea>

    <fieldset class="activity-video-fields">
        <legend>Activity video <span class="hint">Optional: add one video upload or a YouTube link</span></legend>
        <label for="activity_video">Upload video <span class="hint">MP4, WebM, or OGG; maximum 50 MB</span></label>
        <input type="file" id="activity_video" name="activity_video" accept="video/mp4,video/webm,video/ogg,.ogv">
        <label for="youtube_url">Or paste a YouTube link</label>
        <input type="url" id="youtube_url" name="youtube_url" value="{{ old('youtube_url') }}" placeholder="https://www.youtube.com/watch?v=…">
    </fieldset>

    <input type="hidden" name="status" value="draft">
    <div class="btn-row">
        <button class="btn btn-blue" type="submit">Save and continue</button>
        <a class="btn btn-outline" href="{{ route('admin.activities.index') }}">Cancel</a>
    </div>
</form>

<script>
(function () {
    var form = document.querySelector('[data-activity-form]');
    if (!form) return;

    form.querySelectorAll('[data-image-preview]').forEach(function (file) {
        file.addEventListener('change', function () {
            var image = document.querySelector(file.dataset.imagePreview);
            var selected = file.files[0];
            if (selected && image) {
                image.src = URL.createObjectURL(selected);
                image.hidden = false;
            }
        });
    });
})();
</script>
@endsection
