@extends(\App\Support\Studio::layout())

@section('title', 'Create activity')

@section('content')
<div class="page-title admin-dashboard-heading admin-activity-editor-heading">
    <div>
        <span class="eyebrow">Learning library</span>
        <h1>Create a new activity</h1>
        <p>Start with the activity details. You can add lessons and sections after saving.</p>
    </div>
    <a class="btn btn-outline" href="{{ \App\Support\Studio::route('activities.index') }}">Back to activities</a>
</div>

<form method="POST" action="{{ \App\Support\Studio::route('activities.store') }}" data-autosave enctype="multipart/form-data" class="form-box admin-activity-form" data-activity-form>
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
            <label for="category_id">Activity category</label>
            <select id="category_id" name="category_id" required data-category-select>
                <option value="">Choose a category</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                @endforeach
                @unless(\App\Support\Studio::isDoctor())<option value="other" @selected(old('category_id') === 'other')>Other</option>@endunless
            </select>
            <label for="category-name" data-category-label @if(old('category_id') !== 'other') hidden @endif>Custom category name</label>
            <input id="category-name" name="category_name" maxlength="255" value="{{ old('category_name') }}" placeholder="Enter a custom category" data-category-name @if(old('category_id') !== 'other') hidden @endif>
        </div>
    </div>

    <label for="short_description">Short description</label>
    <textarea id="short_description" name="short_description" maxlength="500" required>{{ old('short_description') }}</textarea>

    <input type="hidden" name="status" value="draft">
    <div class="btn-row">
        <button class="btn btn-blue" type="submit">Save and continue</button>
        <a class="btn btn-outline" href="{{ \App\Support\Studio::route('activities.index') }}">Cancel</a>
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
    var category = form.querySelector('[data-category-select]');
    var customCategory = form.querySelector('[data-category-name]');
    var customCategoryLabel = form.querySelector('[data-category-label]');
    if (category && customCategory) {
        function updateCategoryField() {
            var isOther = category.value === 'other';
            customCategory.hidden = !isOther;
            if (customCategoryLabel) customCategoryLabel.hidden = !isOther;
            customCategory.required = isOther;
        }
        category.addEventListener('change', updateCategoryField);
        updateCategoryField();
    }
})();
</script>
@endsection
