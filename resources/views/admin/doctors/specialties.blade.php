@extends('layouts.admin')

@section('title', 'Doctor specialties')

@section('content')
<div class="page-title admin-dashboard-heading admin-doctors-heading">
    <div>
        <span class="eyebrow">Professional access</span>
        <h1>Doctor specialty options</h1>
        <p>Manage reusable specialties shown on doctor profiles. Deactivate an option to keep history while hiding it from selection.</p>
    </div>
    <a class="btn btn-outline" href="{{ route('admin.doctors.index') }}">Back to doctor management</a>
</div>

<section class="admin-panel admin-specialties-panel">
    <div class="panel-heading">
        <div>
            <span class="eyebrow">Specialty library</span>
            <h2>Add a specialty</h2>
            <p>New options become available for doctor profiles immediately.</p>
        </div>
    </div>
    <form class="admin-specialty-create" method="POST" action="{{ route('admin.doctors.specialties.store') }}">
        @csrf
        <div>
            <label for="name">Specialty name</label>
            <input id="name" name="name" value="{{ old('name') }}" maxlength="120" placeholder="e.g. Developmental pediatrics" required>
        </div>
        <button class="btn btn-blue" type="submit">Add specialty</button>
    </form>
</section>

<section class="admin-panel admin-specialties-panel">
    <div class="panel-heading">
        <div>
            <span class="eyebrow">Manage options</span>
            <h2>Doctor specialties</h2>
            <p>Active options appear in doctor profile specialty selection.</p>
        </div>
        <span class="admin-users-count">{{ $specialties->count() }} {{ \Illuminate\Support\Str::plural('specialty', $specialties->count()) }}</span>
    </div>
    <div class="admin-specialty-list">
        @forelse($specialties as $specialty)
            <form class="admin-specialty-row" method="POST" action="{{ route('admin.doctors.specialties.update', $specialty) }}">
                @csrf
                @method('PUT')
                <div class="admin-specialty-name">
                    <label class="sr-only" for="specialty-{{ $specialty->id }}">Specialty name</label>
                    <input id="specialty-{{ $specialty->id }}" name="name" value="{{ $specialty->name }}" maxlength="120" required>
                </div>
                <span class="admin-specialty-count">{{ $specialty->doctor_profiles_count }} {{ \Illuminate\Support\Str::plural('profile', $specialty->doctor_profiles_count) }}</span>
                <input type="hidden" name="is_active" value="0">
                <label class="inline-check admin-specialty-active"><input type="checkbox" name="is_active" value="1" @checked($specialty->is_active)> Active</label>
                <button class="btn btn-outline btn-small" type="submit">Save changes</button>
            </form>
        @empty
            <div class="empty-state">
                <h3>No specialties yet</h3>
                <p>Add the first specialty above to make it available on doctor profiles.</p>
            </div>
        @endforelse
    </div>
</section>
@endsection
