@extends('layouts.dashboard')
@section('heading', $child->exists ? 'Edit child profile' : 'Add a child')
@section('dashboard-content')
@php
    $currentAge = $child->date_of_birth ? (int) $child->date_of_birth->diffInYears(now()) : null;
    $age = old('age', $currentAge);
    $select = function (string $name, string $id, string $label, array $options, ?string $current, string $placeholder) {
        $value = old($name, $current);
        if ($value && ! in_array($value, $options, true)) { $options[] = $value; } // keep a value saved before the dropdowns existed
        return compact('name', 'id', 'label', 'options', 'value', 'placeholder');
    };
    $fields = [
        $select('pronouns', 'child-pronouns', 'Pronouns', $pronounOptions, $child->pronouns, 'Prefer not to say'),
        $select('communication_preferences', 'child-communication', 'How does your child communicate?', $communicationOptions, $child->communication_preferences, 'Choose one'),
        $select('learning_goals', 'child-goal', 'What would you like to practice?', $goalOptions, $child->learning_goals, 'Choose an area'),
    ];
@endphp
<form method="POST" action="{{ $child->exists ? route('dashboard.children.update', $child) : route('dashboard.children.store') }}" class="form-box child-profile-form" data-autosave>
    @csrf
    @if($child->exists) @method('PUT') @endif

    <section class="dashboard-panel">
        <div class="child-form-grid">
            <div class="child-form-field">
                <label for="child-name">Child's first name</label>
                <input id="child-name" name="name" value="{{ old('name', $child->name) }}" autocomplete="off" required>
                @error('name')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="child-form-field">
                <label for="child-age">Age</label>
                <select id="child-age" name="age" required>
                    <option value="" disabled @selected($age === null || $age === '')>Choose age</option>
                    @foreach (range(0, 17) as $years)
                        <option value="{{ $years }}" @selected((string) $age === (string) $years)>{{ $years === 0 ? 'Under 1 year' : ($years === 1 ? '1 year' : $years.' years') }}</option>
                    @endforeach
                </select>
                @error('age')<small class="field-error">{{ $message }}</small>@else<small class="hint">Used to suggest suitable activities.</small>@enderror
            </div>

        @foreach ($fields as $f)
            <div class="child-form-field">
            <label for="{{ $f['id'] }}">{{ $f['label'] }} <span class="hint">Optional</span></label>
            <select id="{{ $f['id'] }}" name="{{ $f['name'] }}">
                <option value="">{{ $f['placeholder'] }}</option>
                @foreach ($f['options'] as $option)
                    <option value="{{ $option }}" @selected($f['value'] === $option)>{{ $option }}</option>
                @endforeach
            </select>
            </div>
        @endforeach
        </div>
    </section>

    <button class="btn btn-blue" type="submit">{{ $child->exists ? 'Save changes' : 'Add child' }}</button>
    <a class="btn btn-outline" href="{{ route('dashboard.children.index') }}">Cancel</a>
</form>
@endsection
