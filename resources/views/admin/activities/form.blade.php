@extends('layouts.admin')

@section('title', 'Edit activity')

@section('content')
<div class="page-title admin-dashboard-heading admin-activity-editor-heading"><div><span class="eyebrow">Learning library</span><h1>Edit activity</h1><p>Update the activity details, manage its publication status, and organize lessons.</p></div><a class="btn btn-outline" href="{{ route('admin.activities.index') }}">Back to activities</a></div>

<form method="POST" action="{{ route('admin.activities.update', $activity) }}" data-autosave enctype="multipart/form-data" class="form-box admin-activity-form" data-activity-form>
    @csrf
    @method('PUT')
    <label for="title">Activity title</label>
    <input id="title" name="title" value="{{ old('title', $activity->title) }}" required>

    <label for="activity_icon">Custom activity icon or image <span class="hint">JPG, PNG, or WebP, maximum 500KB</span></label>
    <input type="file" id="activity_icon" name="activity_icon" accept=".jpg,.jpeg,.png,.webp" data-image-preview="#activity-icon-preview">
    <img id="activity-icon-preview" class="admin-icon-preview" src="{{ $activity->icon_path ? route('admin.activities.icon', $activity) : '' }}" alt="Current activity icon" @if(!$activity->icon_path) hidden @endif>
    @if($activity->icon_path)<label class="inline-check"><input type="checkbox" name="remove_activity_icon" value="1"> Remove current icon</label>@endif

    <div class="form-row">
        <div><label for="age_group">Age group label</label><select id="age_group" name="age_group" required>@foreach ($ageGroups as $value)<option value="{{ $value }}" @selected(old('age_group', $activity->age_group) === $value)>{{ $value }}</option>@endforeach</select></div>
        <div><label for="min_age">Minimum age <span class="hint">Years</span></label><input type="number" id="min_age" name="min_age" min="0" max="100" value="{{ old('min_age', $activity->min_age) }}" required></div>
        <div><label for="max_age">Maximum age <span class="hint">Years</span></label><input type="number" id="max_age" name="max_age" min="0" max="100" value="{{ old('max_age', $activity->max_age) }}" required></div>
        <div><label for="category_id">Activity category</label><select id="category_id" name="category_id" required data-category-select><option value="">Choose a category</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $activity->category_id) == $category->id)>{{ $category->name }}</option>@endforeach<option value="other" @selected(old('category_id') === 'other')>Other</option></select><label for="category-name" data-category-label @if(old('category_id') !== 'other') hidden @endif>Custom category name</label><input id="category-name" name="category_name" maxlength="255" value="{{ old('category_name') }}" placeholder="Enter a custom category" data-category-name @if(old('category_id') !== 'other') hidden @endif></div>
    </div>

    <label for="short_description">Short description</label>
    <input id="short_description" name="short_description" value="{{ old('short_description', $activity->short_description) }}" maxlength="500" required>

    <fieldset class="activity-video-fields"><legend>Activity video <span class="hint">Optional: add one video upload or a YouTube link</span></legend>
        <label for="activity_video">Upload video <span class="hint">MP4, WebM, or OGG; maximum 50 MB</span></label>
        <input type="file" id="activity_video" name="activity_video" accept="video/mp4,video/webm,video/ogg,.ogv">
        @if($activity->video_path)<p class="hint">A video is currently saved. Upload a replacement or remove it below.</p><label class="inline-check"><input type="checkbox" name="remove_activity_video" value="1"> Remove current video</label>@endif
        <label for="youtube_url">Or paste a YouTube link</label>
        <input type="url" id="youtube_url" name="youtube_url" value="{{ old('youtube_url', $activity->youtube_url) }}" placeholder="https://www.youtube.com/watch?v=…">
    </fieldset>

    <div class="btn-row"><button class="btn btn-blue" type="submit">Save activity</button><a class="btn btn-outline" href="{{ route('admin.activities.index') }}">Cancel</a></div>
</form>

<section class="form-box editor-publish-controls"><div><span class="eyebrow">Activity status: {{ ucfirst($activity->status) }}</span><p class="hint">{{ $activity->isPublished() ? 'Families can view this activity.' : 'This activity is visible to admins only until published.' }}</p></div><form method="POST" action="{{ route('admin.activities.publication', $activity) }}">@csrf<input type="hidden" name="status" value="{{ $activity->isPublished() ? 'draft' : 'published' }}"><button class="btn {{ $activity->isPublished() ? 'btn-outline' : 'btn-blue' }}" type="submit">{{ $activity->isPublished() ? 'Unpublish activity' : 'Publish activity' }}</button></form></section>

<section class="form-box activity-editor-lessons">
    <div class="panel-heading"><div><span class="eyebrow">Activity editor</span><h2>Lessons</h2></div><a class="btn btn-blue btn-small" href="{{ route('admin.activities.lessons.create', $activity) }}">+ Add lesson</a></div>
    <p class="hint">Open a lesson to view and manage its individual sections.</p>
    @forelse($activity->lessons as $lesson)
        <article class="lesson-admin-card"><div><span class="eyebrow">Lesson {{ $lesson->position }}</span><h3>{{ $lesson->title }}</h3><small>{{ $lesson->sections->count() }} saved section(s)</small></div><div class="btn-row"><a class="btn btn-blue btn-small" href="{{ route('admin.activities.lessons.edit', [$activity, $lesson]) }}">Open lesson</a></div></article>
    @empty
        <div class="empty-state"><h3>No lessons have been added.</h3><p>This activity contains no default lessons or sections.</p><a class="btn btn-blue" href="{{ route('admin.activities.lessons.create', $activity) }}">Add the first lesson</a></div>
    @endforelse
</section>

<script>(function(){var form=document.querySelector('[data-activity-form]');if(!form)return;form.querySelectorAll('[data-image-preview]').forEach(function(file){file.addEventListener('change',function(){var image=document.querySelector(file.dataset.imagePreview),selected=file.files[0];if(selected&&image){image.src=URL.createObjectURL(selected);image.hidden=false;}});});var category=form.querySelector('[data-category-select]'),customCategory=form.querySelector('[data-category-name]'),customCategoryLabel=form.querySelector('[data-category-label]');if(category&&customCategory){function updateCategoryField(){var isOther=category.value==='other';customCategory.hidden=!isOther;customCategory.required=isOther;if(customCategoryLabel)customCategoryLabel.hidden=!isOther;}category.addEventListener('change',updateCategoryField);updateCategoryField();}})();</script>
@endsection
