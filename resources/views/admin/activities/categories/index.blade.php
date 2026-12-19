@extends('layouts.admin')

@section('title', 'Manage activity categories')

@section('content')
<div class="page-title admin-dashboard-heading">
    <div><span class="eyebrow">Learning library</span><h1>Activity categories</h1><p>Manage the development areas used to organize activities.</p></div>
    <a class="btn btn-outline" href="{{ route('admin.activities.index') }}">Back to activities</a>
</div>

<section class="form-box">
    <h2>Add a category</h2>
    <form method="POST" action="{{ route('admin.activity-categories.store') }}" class="form-row">
        @csrf
        <div><label for="new-category-name">Category name</label><input id="new-category-name" name="name" maxlength="255" required value="{{ old('name') }}"></div>
        <div class="admin-activities-filter-submit"><button class="btn btn-blue" type="submit">Add category</button></div>
    </form>
</section>

<section class="admin-panel" style="margin-top:1.5rem">
    <div class="panel-heading"><div><span class="eyebrow">Category list</span><h2>{{ $categories->count() }} categories</h2></div></div>
    <div class="table-wrap"><table class="admin-categories-table"><thead><tr><th scope="col">Name</th><th scope="col">Activities</th><th scope="col">Type</th><th scope="col">Actions</th></tr></thead><tbody>
    @foreach($categories as $category)
        <tr>
            <td><form id="category-{{ $category->id }}" method="POST" action="{{ route('admin.activity-categories.update', $category) }}">@csrf @method('PUT')<label class="sr-only" for="category-name-{{ $category->id }}">Category name</label><input id="category-name-{{ $category->id }}" name="name" maxlength="255" required value="{{ $category->name }}"></form></td>
            <td data-label="Activities">{{ $category->activities_count }}</td>
            <td data-label="Type">{{ $category->is_predefined ? 'Predefined' : 'Custom' }}</td>
            <td><div class="btn-row"><button class="btn btn-blue btn-small" type="submit" form="category-{{ $category->id }}">Save</button>@unless($category->is_predefined)<form method="POST" action="{{ route('admin.activity-categories.destroy', $category) }}" onsubmit="return confirm('Delete this category?')" @if($category->activities_count) data-why="This category is used by {{ $category->activities_count }} {{ $category->activities_count === 1 ? 'activity' : 'activities' }}. Move them to another category first, then delete it." @endif>@csrf @method('DELETE')<button class="btn btn-red btn-small" type="submit" @disabled($category->activities_count > 0)>Delete</button></form>@endunless</div></td>
        </tr>
    @endforeach
    </tbody></table></div>
</section>
@endsection
