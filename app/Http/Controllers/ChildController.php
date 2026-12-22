<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\Child;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChildController extends Controller
{
    public const PRONOUNS = ['She/her', 'He/him', 'They/them'];

    public const COMMUNICATION = [
        'Speaks in words or sentences',
        'Uses a few words and gestures',
        'Uses signs or gestures',
        'Uses pictures or a communication device',
        'Still learning to communicate',
    ];

    public function index(Request $request): View
    {
        return view('dashboard.children.index', ['children' => $request->user()->children()->latest()->get()]);
    }

    public function create(): View { return view('dashboard.children.form', ['child' => new Child] + $this->options()); }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->children()->create($this->validated($request));
        // Set by the server when enrollment sent the parent here to add a profile first.
        if ($returnTo = $request->session()->pull('child_return_to')) {
            return redirect($returnTo)->with('status', 'Child profile added. You can now enroll in this activity.');
        }

        return redirect()->route('dashboard.children.index')->with('status', 'Child profile added.');
    }

    public function edit(Request $request, Child $child): View
    {
        $this->authorize('update', $child);
        return view('dashboard.children.form', compact('child') + $this->options());
    }

    public function update(Request $request, Child $child): RedirectResponse
    {
        $this->authorize('update', $child);
        $child->update($this->validated($request));
        return redirect()->route('dashboard.children.index')->with('status', 'Child profile updated.');
    }

    public function destroy(Request $request, Child $child): RedirectResponse
    {
        $this->authorize('delete', $child);
        $child->delete();
        return redirect()->route('dashboard.children.index')->with('status', 'Child profile deleted. Previous progress history was retained anonymously.');
    }

    private function options(): array
    {
        $goals = ActivityCategory::orderBy('name')->pluck('name')->all() ?: Activity::DEVELOPMENT_AREAS;

        return ['pronounOptions' => self::PRONOUNS, 'communicationOptions' => self::COMMUNICATION, 'goalOptions' => $goals];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'age' => ['nullable', 'integer', 'between:0,17', 'required_without:date_of_birth'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'pronouns' => ['nullable', 'string', 'max:80'],
            'communication_preferences' => ['nullable', 'string', 'max:2000'],
            'learning_goals' => ['nullable', 'string', 'max:2000'],
        ]);

        // The age dropdown stores a date of birth in the middle of that year of age, so the
        // child stays in the chosen age for roughly six months and existing age logic keeps working.
        if (isset($data['age']) && $data['age'] !== null && empty($data['date_of_birth'])) {
            $data['date_of_birth'] = now()->subYears((int) $data['age'])->subMonths(6)->toDateString();
        }
        unset($data['age']);

        return $data;
    }
}
